/* =====================================================================
   Tickets: πλήρης editor (επικεφαλίδες, χρώματα, πίνακες, checklist, εικόνες μέσα στο κείμενο,
   πλήρης οθόνη, μετρητής) και η φόρμα «Νέο ticket»: πρόχειρο, κάρτα πελάτη, διπλότυπα, άρθρα,
   νέα επαφή, email παραλαβής, macros, SoftiAI, ακόλουθοι, ετικέτες, προθεσμία με ελληνική μορφή.
   Όλο το HTML καθαρίζεται στον server (HtmlSanitizer).
   ===================================================================== */
(() => {
    'use strict';
    if (!window.CRM) return;
    const { api, esc, toast, $, $$ } = window.CRM;
    const APP = window.APP || { base: '' };
    const u = (p) => (APP.base || '') + p;
    const debounce = (fn, ms) => { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; };
    const rnd = () => Math.random().toString(36).slice(2, 12).replace(/[^a-z0-9]/g, 'x').padEnd(10, '0');
    const IMG = /^image\/(png|jpe?g|gif|webp)$/;

    // ================================================================= πλήρης editor
    function initRich(box) {
        const area = $('.tk-rte-area', box);
        const bar = $('.tk-rte-bar', box);
        const ed = () => box.tkEditor;
        const sync = () => ed()?.get();
        let range = null;
        const save = () => {
            const s = window.getSelection();
            if (s.rangeCount && area.contains(s.anchorNode)) range = s.getRangeAt(0).cloneRange();
        };
        const restore = () => {
            area.focus();
            if (range) { const s = window.getSelection(); s.removeAllRanges(); s.addRange(range); }
        };
        document.addEventListener('selectionchange', save);
        const exec = (cmd, arg = null) => { restore(); document.execCommand(cmd, false, arg); save(); sync(); };
        const insert = (html) => { restore(); document.execCommand('insertHTML', false, html); save(); sync(); };
        box.tkRich = { insert, restore };

        // Μορφή παραγράφου
        const block = $('[data-rx="block"]', bar);
        block?.addEventListener('mousedown', save);
        block?.addEventListener('change', () => { exec('formatBlock', block.value); block.value = 'p'; });
        const syncBlock = () => {
            if (!block) return;
            const s = window.getSelection();
            let n = s.anchorNode;
            while (n && n !== area && !(n.nodeType === 1 && /^(H2|H3|PRE)$/.test(n.tagName))) n = n.parentNode;
            block.value = n && n !== area ? n.tagName.toLowerCase() : 'p';
        };
        area.addEventListener('keyup', syncBlock);
        area.addEventListener('mouseup', syncBlock);

        // Αναδυόμενα (χρώματα)
        const closePops = () => $$('.tk-rte-pop', bar).forEach((p) => { p.hidden = true; p.previousElementSibling?.setAttribute('aria-expanded', 'false'); });
        document.addEventListener('click', (e) => { if (!e.target.closest('.tk-rte-menu')) closePops(); });

        bar.addEventListener('mousedown', (e) => {
            const b = e.target.closest('button');
            if (b && (b.dataset.rx || b.dataset.color !== undefined || b.dataset.mark !== undefined)) e.preventDefault(); // κρατά την επιλογή
        });
        bar.addEventListener('click', (e) => {
            const b = e.target.closest('button');
            if (!b || !bar.contains(b)) return;
            if (b.dataset.color !== undefined) {
                document.execCommand('styleWithCSS', false, true);
                exec('foreColor', b.dataset.color);
                closePops();
                return;
            }
            if (b.dataset.mark !== undefined) {
                document.execCommand('styleWithCSS', false, true);
                exec('hiliteColor', b.dataset.mark || 'transparent');
                closePops();
                return;
            }
            switch (b.dataset.rx) {
                case 'color': {
                    const pop = b.nextElementSibling;
                    const open = pop.hidden;
                    closePops();
                    pop.hidden = !open;
                    b.setAttribute('aria-expanded', String(open));
                    break;
                }
                case 'checklist': {
                    restore();
                    const s = window.getSelection();
                    const text = s.toString();
                    const items = (text ? text.split(/\n+/) : ['']).map((t) => `<li>☐ ${esc(t.trim())}</li>`).join('');
                    insert(`<ul class="tk-checklist">${items}</ul><p><br></p>`);
                    break;
                }
                case 'code': {
                    restore();
                    const t = window.getSelection().toString();
                    insert(`<code>${esc(t || 'κώδικας')}</code>&nbsp;`);
                    break;
                }
                case 'table': {
                    const cells = (tag) => `<tr>${[1, 2, 3].map(() => `<${tag}><br></${tag}>`).join('')}</tr>`;
                    insert(`<table class="tk-table-ed"><thead>${cells('th')}</thead><tbody>${cells('td')}${cells('td')}</tbody></table><p><br></p>`);
                    break;
                }
                case 'hr':
                    insert('<hr><p><br></p>');
                    break;
                case 'image':
                    $('[data-rx-image-file]', box)?.click();
                    break;
                case 'full': {
                    const on = !box.classList.contains('is-full');
                    box.classList.toggle('is-full', on);
                    document.documentElement.classList.toggle('tk-rte-noscroll', on);
                    b.setAttribute('aria-pressed', String(on));
                    area.focus();
                    break;
                }
                default:
            }
        });
        $('[data-rx-image-file]', box)?.addEventListener('change', (e) => {
            const f = [...e.target.files].filter((x) => IMG.test(x.type));
            if (f.length) inlineImages(f);
            e.target.value = '';
        });

        // Checklist: κλικ στο ☐ / ☑
        area.addEventListener('click', (e) => {
            const li = e.target.closest('.tk-checklist > li');
            if (!li) return;
            const r = li.getBoundingClientRect();
            if (e.clientX - r.left > 26) return;
            const first = li.firstChild;
            if (first?.nodeType === 3 && /^[☐☑]/.test(first.textContent)) {
                first.textContent = (first.textContent[0] === '☐' ? '☑' : '☐') + first.textContent.slice(1);
                sync();
            }
        });

        // Πλήκτρα συντόμευσης
        area.addEventListener('keydown', (e) => {
            const mod = e.ctrlKey || e.metaKey;
            if (e.key === 'Escape' && box.classList.contains('is-full')) { $('[data-rx="full"]', bar)?.click(); e.preventDefault(); }
            if (!mod) return;
            const k = e.key.toLowerCase();
            if (k === 'k') { e.preventDefault(); $('[data-cmd="createLink"]', bar)?.dispatchEvent(new MouseEvent('mousedown', { bubbles: true })); }
            else if (e.shiftKey && k === 'x') { e.preventDefault(); exec('strikeThrough'); }
            else if (e.altKey && (k === '2' || k === '3')) { e.preventDefault(); exec('formatBlock', `h${k}`); }
            else if (e.shiftKey && k === '8') { e.preventDefault(); exec('insertUnorderedList'); }
        });

        // Εικόνες μέσα στο κείμενο: ανεβαίνουν ως συνημμένα «inline-κλειδί.ext», στο HTML μένει {{inline.κλειδί}}
        const form = box.closest('form');
        const inlineOk = !!form?.matches('[data-tkc]');
        function inlineImages(files) {
            if (!inlineOk) { form?.dispatchEvent(new CustomEvent('tk:add-files', { detail: files })); return; }
            const named = files.map((f) => {
                const key = rnd();
                const ext = (f.type.split('/')[1] || 'png').replace('jpeg', 'jpg');
                return [key, new File([f], `inline-${key}.${ext}`, { type: f.type })];
            });
            form.dispatchEvent(new CustomEvent('tk:add-files', { detail: named.map(([, f]) => f) }));
            insert(named.map(([key, f]) => `<img src="${URL.createObjectURL(f)}" data-inline="${key}" alt="${esc(f.name)}">`).join('') + '<p><br></p>');
            toast(named.length > 1 ? 'Οι εικόνες μπήκαν στο κείμενο και θα ανέβουν ως συνημμένα.' : 'Η εικόνα μπήκε στο κείμενο και θα ανέβει ως συνημμένο.', 'info');
        }
        // πριν από τον απλό χειριστή επικόλλησης του 58-tickets (εκείνος τις κάνει μόνο συνημμένα)
        box.addEventListener('paste', (e) => {
            const files = [...(e.clipboardData?.files || [])].filter((f) => IMG.test(f.type));
            if (!files.length || !area.contains(e.target)) return;
            e.preventDefault();
            e.stopPropagation();
            save();
            inlineImages(files);
        }, true);
        area.addEventListener('dragover', (e) => { if (e.dataTransfer?.types?.includes('Files')) { e.preventDefault(); area.classList.add('is-drop'); } });
        area.addEventListener('dragleave', () => area.classList.remove('is-drop'));
        area.addEventListener('drop', (e) => {
            area.classList.remove('is-drop');
            const all = [...(e.dataTransfer?.files || [])];
            const imgs = all.filter((f) => IMG.test(f.type));
            if (!imgs.length) return; // τα υπόλοιπα αρχεία τα πιάνει η φόρμα ως συνημμένα
            e.preventDefault();
            e.stopPropagation();
            const pos = document.caretRangeFromPoint?.(e.clientX, e.clientY);
            if (pos) range = pos;
            inlineImages(imgs);
            const rest = all.filter((f) => !IMG.test(f.type));
            if (rest.length) form?.dispatchEvent(new CustomEvent('tk:add-files', { detail: rest }));
        });

        // Μετρητής χαρακτήρων και όριο HTML
        const max = +box.dataset.max || 20000;
        const counter = form && $('[data-tkc-count]', form);
        const count = () => {
            if (!counter) return;
            const chars = (area.innerText || '').replace(/\s+/g, ' ').trim().length;
            const words = chars ? (area.innerText.trim().match(/\S+/g) || []).length : 0;
            const size = area.innerHTML.replace(/src="blob:[^"]+"/g, 'src="{{inline.xxxxxxxxxx}}"').length;
            counter.textContent = chars ? `${chars.toLocaleString('el-GR')} χαρακτήρες · ${words.toLocaleString('el-GR')} λέξεις` : '';
            counter.classList.toggle('is-over', size > max);
            if (size > max * 0.9) counter.textContent += size > max ? ' · πολύ μεγάλο κείμενο' : ' · κοντά στο όριο';
            box.dataset.over = size > max ? '1' : '';
        };
        area.addEventListener('input', debounce(count, 150));
        count();
        box.tkCount = count;
    }

    // ================================================================= φόρμα «Νέο ticket»
    function initCreate(form) {
        const editorBox = $('[data-tk-rte]', form);
        const area = $('.tk-rte-area', editorBox);
        const ed = () => editorBox.tkEditor;
        const subject = $('#tk-subject', form);
        const email = $('#tk-req-email', form);
        const reqName = $('#tk-req-name', form);
        const companyBox = $('#company_id', form)?.closest('[data-lookup]');
        const contactBox = $('#contact_id', form)?.closest('[data-lookup]');
        const companyId = () => $('#company_id', form)?.value || '';
        const contactId = () => $('#contact_id', form)?.value || '';
        const val = (name) => form.querySelector(`[name="${name}"]:is(select, input:not([type=radio]))`)?.value ?? '';
        const radio = (name) => form.querySelector(`[name="${name}"]:checked`)?.value || '';
        const members = JSON.parse($('[data-tk-members]')?.textContent || '[]');
        const plain = () => (area.innerText || '').trim();

        // ------------------------------------------------- υποβολή
        let submitting = false;
        form.addEventListener('submit', (e) => {
            if (submitting) { e.preventDefault(); return; }
            if (!subject.value.trim()) {
                e.preventDefault();
                subject.focus();
                subject.classList.add('is-invalid');
                toast('Συμπληρώστε το θέμα.', 'error');
                return;
            }
            if (editorBox.dataset.over === '1') {
                e.preventDefault();
                toast('Το κείμενο είναι πολύ μεγάλο. Μεταφέρετε μέρος του σε συνημμένο.', 'error');
                return;
            }
            // εικόνες μέσα στο κείμενο → {{inline.κλειδί}}
            const clone = area.cloneNode(true);
            $$('img[data-inline]', clone).forEach((img) => {
                const n = document.createElement('img');
                n.setAttribute('src', `{{inline.${img.dataset.inline}}}`);
                n.setAttribute('alt', 'εικόνα');
                img.replaceWith(n);
            });
            const html = clone.innerHTML.trim();
            $('[data-tk-rte-value]', editorBox).value = /^(<br\s*\/?>|<p>\s*(<br>)?\s*<\/p>)?$/i.test(html) ? '' : html;
            submitting = true;
            clearDraft(false);
            const go = e.submitter || $('[data-tkc-go]', form);
            $$('[data-tkc-submit] button', form).forEach((b) => { b.disabled = true; });
            if (go) {
                go.classList.add('is-busy');
                if (go.name) form.insertAdjacentHTML('beforeend', `<input type="hidden" name="${esc(go.name)}" value="${esc(go.value)}">`);
            }
        });
        subject.addEventListener('input', () => subject.classList.remove('is-invalid'));
        form.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); form.requestSubmit($('[data-tkc-go]', form)); }
        });

        // ------------------------------------------------- πρόχειρο στο localStorage
        const KEY = form.dataset.draftKey;
        const stateEl = $('[data-tkc-draft-state]');
        const clearBtn = $('[data-tkc-draft-clear]');
        const FIELDS = ['subject', 'requester_email', 'requester_name', 'cc_emails', 'department_id', 'type_id', 'priority_id', 'category_id', 'due_at', 'tags', 'contract_id'];
        const snapshot = () => {
            const d = { at: Date.now(), body: ed()?.get() || '' };
            FIELDS.forEach((f) => { d[f] = val(f); });
            d.channel = radio('channel');
            d.first_kind = radio('first_kind');
            d.company = companyId() ? [companyId(), $('[data-lookup-input]', companyBox)?.value || ''] : null;
            d.contact = contactId() ? [contactId(), $('[data-lookup-input]', contactBox)?.value || ''] : null;
            d.body = d.body.replace(/<img[^>]*data-inline[^>]*>/g, ''); // οι εικόνες δεν μένουν στο πρόχειρο
            return d;
        };
        const empty = (d) => !d.subject.trim() && !(d.body || '').replace(/<[^>]+>/g, '').trim();
        const saveDraft = debounce(() => {
            if (submitting) return;
            const d = snapshot();
            if (empty(d)) { localStorage.removeItem(KEY); stateEl.textContent = ''; clearBtn.hidden = true; return; }
            try { localStorage.setItem(KEY, JSON.stringify(d)); } catch (err) { return; }
            stateEl.textContent = `Πρόχειρο αποθηκεύτηκε ${new Date().toLocaleTimeString('el-GR', { hour: '2-digit', minute: '2-digit' })}`;
            clearBtn.hidden = false;
        }, 800);
        function clearDraft(reset) {
            localStorage.removeItem(KEY);
            stateEl.textContent = '';
            clearBtn.hidden = true;
            if (reset) location.href = u('/tickets/create');
        }
        clearBtn?.addEventListener('click', async () => {
            if (await (window.confirmDialog ? window.confirmDialog('Να καθαριστεί η φόρμα; Το πρόχειρο θα χαθεί.') : Promise.resolve(confirm('Να καθαριστεί η φόρμα;')))) clearDraft(true);
        });
        form.addEventListener('input', saveDraft);
        form.addEventListener('change', saveDraft);
        const restoreBar = $('[data-tkc-restore]');
        let stored = null;
        try { stored = JSON.parse(localStorage.getItem(KEY) || 'null'); } catch (err) { stored = null; }
        if (stored && !empty(stored) && form.dataset.hasOld !== '1' && Date.now() - stored.at < 14 * 864e5) {
            $('[data-tkc-restore-when]', restoreBar).textContent = new Date(stored.at).toLocaleString('el-GR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });
            $('[data-tkc-restore-subject]', restoreBar).textContent = stored.subject ? `«${stored.subject}»` : '(χωρίς θέμα)';
            restoreBar.hidden = false;
            $('[data-tkc-restore-yes]', restoreBar).addEventListener('click', () => {
                FIELDS.forEach((f) => {
                    const el = form.querySelector(`[name="${f}"]:is(select, input:not([type=radio]))`);
                    if (el && stored[f] !== undefined && stored[f] !== '') { el.value = stored[f]; el.dispatchEvent(new Event('change', { bubbles: true })); }
                });
                ['channel', 'first_kind'].forEach((f) => { const r = form.querySelector(`[name="${f}"][value="${stored[f]}"]`); if (r) { r.checked = true; r.dispatchEvent(new Event('change', { bubbles: true })); } });
                if (stored.company && companyBox?.lookupSet) companyBox.lookupSet({ id: stored.company[0], label: stored.company[1] });
                if (stored.contact && contactBox?.lookupSet) contactBox.lookupSet({ id: stored.contact[0], label: stored.contact[1] });
                if (stored.body) ed()?.set(stored.body);
                tags.load();
                date.load();
                editorBox.tkCount?.();
                restoreBar.hidden = true;
                toast('Έγινε επαναφορά του πρόχειρου.', 'success');
            });
            $('[data-tkc-restore-no]', restoreBar).addEventListener('click', () => { restoreBar.hidden = true; clearDraft(false); });
        } else if (form.dataset.hasOld === '1') {
            localStorage.removeItem(KEY);
        }

        // ------------------------------------------------- ετικέτες
        const tags = (() => {
            const box = $('[data-tkc-tags]', form);
            const chips = $('[data-tkc-tag-chips]', box);
            const q = $('[data-tkc-tag-q]', box);
            const hidden = $('[data-tkc-tag-value]', box);
            let list = [];
            const draw = () => {
                hidden.value = list.join(', ');
                chips.innerHTML = list.map((t, i) => `<span class="tkc-tag">${esc(t)}<button type="button" data-i="${i}" aria-label="Αφαίρεση ετικέτας ${esc(t)}">×</button></span>`).join('');
            };
            const add = (raw) => {
                String(raw).split(',').map((t) => t.trim().replace(/\s+/g, ' ').slice(0, 40)).filter(Boolean).forEach((t) => {
                    if (!list.some((x) => x.toLowerCase() === t.toLowerCase()) && list.length < 15) list.push(t);
                });
                draw();
                saveDraft();
            };
            q.addEventListener('keydown', (e) => {
                if ((e.key === 'Enter' || e.key === ',') && q.value.trim()) { e.preventDefault(); e.stopPropagation(); add(q.value); q.value = ''; }
                else if (e.key === 'Enter') e.preventDefault();
                else if (e.key === 'Backspace' && !q.value && list.length) { list.pop(); draw(); saveDraft(); }
            });
            q.addEventListener('change', () => { if (q.value.trim()) { add(q.value); q.value = ''; } });
            q.addEventListener('blur', () => { if (q.value.trim()) { add(q.value); q.value = ''; } });
            chips.addEventListener('click', (e) => { const b = e.target.closest('button[data-i]'); if (b) { list.splice(+b.dataset.i, 1); draw(); saveDraft(); q.focus(); } });
            const load = () => { list = []; add(hidden.value); };
            load();
            return { add, load, has: (t) => list.some((x) => x.toLowerCase() === t.toLowerCase()) };
        })();

        // ------------------------------------------------- ακόλουθοι
        (() => {
            const box = $('[data-tkc-people]', form);
            const chips = $('[data-tkc-people-chips]', box);
            const q = $('[data-tkc-people-q]', box);
            const listEl = $('.tkc-people-list', box);
            let sel = $$('input[name="follower_ids[]"]', box).map((i) => +i.value).filter((id) => members.some((m) => m.id === id));
            let active = 0;
            const draw = () => {
                $$('input[name="follower_ids[]"]', box).forEach((i) => i.remove());
                box.insertAdjacentHTML('beforeend', sel.map((id) => `<input type="hidden" name="follower_ids[]" value="${id}">`).join(''));
                chips.innerHTML = sel.map((id) => {
                    const m = members.find((x) => x.id === id);
                    return `<span class="tkc-tag">${esc(m?.name || id)}<button type="button" data-id="${id}" aria-label="Αφαίρεση ${esc(m?.name || '')}">×</button></span>`;
                }).join('');
            };
            const close = () => { listEl.hidden = true; q.setAttribute('aria-expanded', 'false'); };
            const open = () => {
                const s = q.value.trim().toLowerCase();
                const found = members.filter((m) => !sel.includes(m.id) && m.name.toLowerCase().includes(s)).slice(0, 8);
                active = 0;
                listEl.innerHTML = found.length ? found.map((m, i) => `<li role="option" data-id="${m.id}" class="${i ? '' : 'active'}" aria-selected="${i ? 'false' : 'true'}">${esc(m.name)}</li>`).join('') : '<li class="muted" aria-disabled="true">Κανένας</li>';
                listEl.hidden = false;
                q.setAttribute('aria-expanded', 'true');
            };
            const pick = (id) => { if (id && !sel.includes(id)) sel.push(id); q.value = ''; draw(); close(); };
            q.addEventListener('focus', open);
            q.addEventListener('input', open);
            q.addEventListener('keydown', (e) => {
                const items = $$('li[data-id]', listEl);
                if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                    e.preventDefault();
                    if (!items.length) return;
                    items[active]?.classList.remove('active');
                    active = (active + (e.key === 'ArrowDown' ? 1 : items.length - 1)) % items.length;
                    items[active].classList.add('active');
                    items[active].scrollIntoView({ block: 'nearest' });
                } else if (e.key === 'Enter') {
                    e.preventDefault();
                    e.stopPropagation();
                    if (items[active]) pick(+items[active].dataset.id);
                } else if (e.key === 'Escape') close();
            });
            listEl.addEventListener('mousedown', (e) => { const li = e.target.closest('li[data-id]'); if (li) { e.preventDefault(); pick(+li.dataset.id); } });
            q.addEventListener('blur', () => setTimeout(close, 120));
            chips.addEventListener('click', (e) => { const b = e.target.closest('button[data-id]'); if (b) { sel = sel.filter((x) => x !== +b.dataset.id); draw(); } });
            draw();
        })();

        // ------------------------------------------------- προθεσμία (ηη/μμ/εεεε ωω:λλ)
        const date = (() => {
            const box = $('[data-tkc-date]', form);
            const text = $('[data-tkc-date-text]', box);
            const native = $('[data-tkc-date-native]', box);
            const hidden = $('[data-tkc-date-value]', box);
            const help = $('[data-tkc-date-help]', form);
            const pad = (n) => String(n).padStart(2, '0');
            const iso = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
            const gr = (d) => `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()} ${pad(d.getHours())}:${pad(d.getMinutes())}`;
            const rel = (d) => {
                const days = Math.round((new Date(d).setHours(0, 0, 0, 0) - new Date().setHours(0, 0, 0, 0)) / 864e5);
                const wd = d.toLocaleDateString('el-GR', { weekday: 'long' });
                return days === 0 ? 'σήμερα' : days === 1 ? 'αύριο' : days > 1 && days < 7 ? `${wd}, σε ${days} ημέρες` : wd;
            };
            const set = (d, fromText = false) => {
                if (!d) {
                    hidden.value = '';
                    if (!fromText) text.value = '';
                    help.textContent = 'Κενό = προθεσμία από το SLA.';
                    help.classList.remove('is-warn');
                    return;
                }
                hidden.value = iso(d);
                if (!fromText) text.value = gr(d);
                native.value = iso(d);
                const past = d < new Date();
                help.textContent = past ? 'Η ημερομηνία έχει περάσει.' : `Λήξη ${rel(d)}.`;
                help.classList.toggle('is-warn', past);
            };
            const parse = (s) => {
                const m = s.trim().match(/^(\d{1,2})[/.-](\d{1,2})(?:[/.-](\d{2,4}))?(?:\s+(\d{1,2})(?::(\d{2}))?)?$/);
                if (!m) return null;
                const y = m[3] ? (m[3].length === 2 ? 2000 + +m[3] : +m[3]) : new Date().getFullYear();
                const d = new Date(y, +m[2] - 1, +m[1], m[4] !== undefined ? +m[4] : 17, m[5] !== undefined ? +m[5] : 0);
                return d.getDate() === +m[1] && d.getMonth() === +m[2] - 1 && +(m[4] ?? 0) < 24 && +(m[5] ?? 0) < 60 ? d : null;
            };
            text.addEventListener('input', () => {
                const s = text.value.trim();
                if (!s) { set(null, true); return; }
                const d = parse(s);
                if (d) set(d, true);
                else { hidden.value = ''; help.textContent = 'Μορφή: ηη/μμ/εεεε ωω:λλ (π.χ. 25/12/2026 14:30).'; help.classList.add('is-warn'); }
            });
            text.addEventListener('blur', () => { const d = parse(text.value); if (d) set(d); });
            $('[data-tkc-date-pick]', box).addEventListener('click', () => {
                try { native.showPicker(); } catch (err) { native.focus(); native.click(); }
            });
            native.addEventListener('change', () => { if (native.value) set(new Date(native.value)); saveDraft(); });
            $$('[data-due]', form).forEach((b) => b.addEventListener('click', () => {
                const now = new Date();
                const d = new Date(now);
                switch (b.dataset.due) {
                    case '4h': d.setHours(d.getHours() + 4, 0, 0, 0); break;
                    case 'eod': d.setHours(17, 0, 0, 0); if (d < now) d.setDate(d.getDate() + 1); break;
                    case 'tomorrow': d.setDate(d.getDate() + 1); d.setHours(10, 0, 0, 0); break;
                    case '3d': d.setDate(d.getDate() + 3); d.setHours(17, 0, 0, 0); break;
                    case 'monday': d.setDate(d.getDate() + (((8 - d.getDay()) % 7) || 7)); d.setHours(10, 0, 0, 0); break;
                    default: set(null); saveDraft(); return;
                }
                set(d);
                saveDraft();
            }));
            const load = () => { set(hidden.value ? new Date(hidden.value) : null); };
            load();
            return { load };
        })();

        // ------------------------------------------------- κανάλι / είδος πρώτου μηνύματος
        const noteHint = $('[data-tkc-note-hint]', form);
        const kindSync = () => {
            const note = radio('first_kind') === 'note';
            noteHint.hidden = !note;
            editorBox.classList.toggle('is-note', note);
            area.dataset.placeholder = note ? 'Εσωτερική σημείωση για την ομάδα· γράψτε @ για να αναφέρετε συνάδελφο…' : area.dataset.placeholderCustomer || area.dataset.placeholder;
        };
        area.dataset.placeholderCustomer = area.dataset.placeholder;
        form.addEventListener('change', (e) => { if (e.target.name === 'first_kind') kindSync(); });
        kindSync();

        // @αναφορές σε εσωτερική σημείωση
        (() => {
            let menu = null;
            const closeMenu = () => { menu?.remove(); menu = null; };
            const onType = (e) => {
                if (radio('first_kind') !== 'note' || ['ArrowDown', 'ArrowUp', 'Enter', 'Escape', 'Tab'].includes(e.key)) return;
                const sel = window.getSelection();
                if (!sel.rangeCount) return;
                const node = sel.anchorNode;
                const before = node?.nodeType === 3 ? node.textContent.slice(0, sel.anchorOffset) : '';
                const m = before.match(/(?:^|\s)@([\p{L}\p{N}._-]{0,30})$/u);
                if (!m) { closeMenu(); return; }
                const found = members.filter((p) => p.name.toLowerCase().includes(m[1].toLowerCase())).slice(0, 8);
                if (!found.length) { closeMenu(); return; }
                const rect = sel.getRangeAt(0).getBoundingClientRect();
                closeMenu();
                menu = document.createElement('div');
                menu.className = 'tk-mention-menu';
                menu.setAttribute('role', 'listbox');
                menu.style.left = `${Math.min(rect.left, window.innerWidth - 220)}px`;
                menu.style.top = `${rect.bottom + 4}px`;
                menu.innerHTML = found.map((p, i) => `<button type="button" role="option" class="${i ? '' : 'active'}" data-name="${esc(p.name)}">${esc(p.name)}</button>`).join('');
                document.body.appendChild(menu);
                menu.choose = (name) => {
                    const r = document.createRange();
                    r.setStart(node, sel.anchorOffset - m[1].length - 1);
                    r.setEnd(node, sel.anchorOffset);
                    r.deleteContents();
                    const tag = document.createElement('span');
                    tag.className = 'tk-mention';
                    tag.textContent = `@${name}`;
                    r.insertNode(tag);
                    const sp = document.createTextNode('\u00a0');
                    tag.after(sp);
                    sel.collapse(sp, 1);
                    closeMenu();
                    ed()?.get();
                };
                menu.addEventListener('mousedown', (ev) => { ev.preventDefault(); const b = ev.target.closest('button'); if (b) menu.choose(b.dataset.name); });
            };
            // input: και για πληκτρολόγια κινητών (IME), που δεν στέλνουν πάντα keyup
            area.addEventListener('keyup', onType);
            area.addEventListener('input', onType);
            area.addEventListener('keydown', (e) => {
                if (!menu) return;
                const items = $$('button', menu);
                const i = items.findIndex((b) => b.classList.contains('active'));
                if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                    e.preventDefault();
                    items[i]?.classList.remove('active');
                    items[(i + (e.key === 'ArrowDown' ? 1 : items.length - 1)) % items.length].classList.add('active');
                } else if (e.key === 'Enter' || e.key === 'Tab') { e.preventDefault(); e.stopPropagation(); menu.choose(items[i].dataset.name); }
                else if (e.key === 'Escape') closeMenu();
            }, true);
            area.addEventListener('blur', () => setTimeout(closeMenu, 150));
        })();

        // ------------------------------------------------- κάρτα πελάτη, ταίριασμα email, διπλότυπα, άρθρα
        const custEl = $('[data-tkc-customer]', form);
        const matchEl = $('[data-tkc-match]', form);
        const suggest = $('[data-tkc-suggest]', form);
        const contractSel = $('[data-tkc-contracts]', form);
        let ctxSeq = 0;
        const loadContext = debounce(async () => {
            const my = ++ctxSeq;
            const p = new URLSearchParams({
                company_id: companyId(), contact_id: contactId(), email: email.value.trim(), subject: subject.value.trim(), text: plain().slice(0, 600),
                department_id: val('department_id'), priority_id: val('priority_id'), type_id: val('type_id'), category_id: val('category_id'), channel: radio('channel'),
            });
            let r;
            try { r = await api(u(`/tickets/create/context?${p}`)); } catch (err) { return; }
            if (my !== ctxSeq) return;
            drawMatch(r.match);
            drawCustomer(r.customer);
            drawSuggest(r.duplicates || [], r.kb || []);
        }, 450);
        function drawMatch(m) {
            if (!m || (contactId() && m.contact && String(m.contact.id) === contactId())) { matchEl.hidden = true; return; }
            const who = m.contact ? `την επαφή <b>${esc(m.contact.name)}</b>${m.company ? ` (${esc(m.company.name)})` : ''}` : `τον πελάτη <b>${esc(m.company.name)}</b>`;
            matchEl.innerHTML = `${'✓'} Το email ανήκει σε ${who}. <button type="button" class="tkc-link" data-tkc-use-match>Σύνδεση</button>`;
            matchEl.hidden = false;
            $('[data-tkc-use-match]', matchEl).addEventListener('click', () => {
                if (m.company && companyBox?.lookupSet && companyId() !== String(m.company.id)) companyBox.lookupSet({ id: m.company.id, label: m.company.name });
                if (m.contact && contactBox?.lookupSet) contactBox.lookupSet({ id: m.contact.id, label: m.contact.name });
                if (m.contact && !reqName.value.trim()) reqName.value = m.contact.name;
                matchEl.hidden = true;
                saveDraft();
            });
        }
        function drawCustomer(c) {
            if (!c) { custEl.hidden = true; custEl.innerHTML = ''; fillContracts([]); return; }
            const contracts = (c.contracts || []).map((k) => {
                const h = k.hours;
                const bar = h ? `<div class="tkc-meter${h.percent >= 100 ? ' is-over' : h.percent >= 80 ? ' is-warn' : ''}" role="img" aria-label="Χρήση ${h.percent}%"><span style="width:${Math.min(100, h.percent)}%"></span></div>
                    <small>${h.left.toLocaleString('el-GR')} από ${h.included.toLocaleString('el-GR')} ώρες διαθέσιμες${h.overage ? ` · υπέρβαση ${h.overage.toLocaleString('el-GR')} ώρες` : ''}</small>` : '<small class="muted">Χωρίς τράπεζα ωρών</small>';
                return `<li><b>${esc(k.name)}</b>${k.ends_on ? ` <small class="muted">· έως ${esc(k.ends_on)}</small>` : ''}${k.sla ? ` <span class="badge">SLA: ${esc(k.sla)}</span>` : ''}${bar}</li>`;
            }).join('');
            const open = (c.open || []).map((t) => `<li><a href="${esc(t.url)}" target="_blank" rel="noopener"><span class="mono">${esc(t.number)}</span> ${esc(t.subject)}</a>
                <small class="muted">${esc(t.status)} · ${esc(t.priority)}${t.breached ? ' · <span class="text-danger">εκτός SLA</span>' : ''}</small></li>`).join('');
            custEl.innerHTML = `
                <div class="tkc-cust-head">
                    <span class="tkc-cust-ico" aria-hidden="true">${esc((c.name || '?').trim().charAt(0).toUpperCase())}</span>
                    <div><b>${c.url ? `<a href="${esc(c.url)}" target="_blank" rel="noopener">${esc(c.name)}</a>` : esc(c.name)}</b>
                    <small class="muted">${[c.phone, c.email, c.city].filter(Boolean).map(esc).join(' · ')}</small></div>
                </div>
                <dl class="tkc-stats">
                    <div><dt>Ανοιχτά</dt><dd class="${c.open_count ? 'is-hot' : ''}">${c.open_count}</dd></div>
                    <div><dt>Τελευταίο έτος</dt><dd>${c.year_count}</dd></div>
                    <div><dt>SLA</dt><dd>${c.sla ? `${esc(c.sla.name)}${c.sla.first ? `<small>1η απάντηση ${esc(c.sla.first)}</small>` : ''}` : '<span class="muted">—</span>'}</dd></div>
                </dl>
                ${contracts ? `<h4>Συμβόλαια</h4><ul class="tkc-contracts">${contracts}</ul>` : ''}
                ${open ? `<h4>Ανοιχτά tickets</h4><ul class="tkc-open">${open}</ul>` : ''}`;
            custEl.hidden = false;
            fillContracts(c.contracts || []);
        }
        function fillContracts(list) {
            if (!contractSel) return;
            const keep = contractSel.value;
            contractSel.innerHTML = '<option value="">Αυτόματα (το ενεργό του πελάτη)</option>' + list.map((k) => `<option value="${k.id}"${String(k.id) === keep ? ' selected' : ''}>${esc(k.name)}${k.hours ? ` · ${k.hours.left} ώρες` : ''}</option>`).join('');
            contractSel.closest('[data-tkc-contract-field]').hidden = !list.length;
        }
        function drawSuggest(dupes, kb) {
            const d = $('[data-tkc-dupes]', suggest);
            const k = $('[data-tkc-kb]', suggest);
            $('ul', d).innerHTML = dupes.map((t) => `<li><a href="${esc(t.url)}" target="_blank" rel="noopener"><span class="mono">${esc(t.number)}</span> ${esc(t.subject)}</a><small class="muted">${esc(t.status)} · ${esc(t.created)}${t.same_customer ? ' · ίδιος πελάτης' : ''}</small></li>`).join('');
            $('ul', k).innerHTML = kb.map((a) => `<li><a href="${esc(a.url)}" target="_blank" rel="noopener">${esc(a.title)}</a>${a.internal ? ' <small class="badge">εσωτερικό</small>' : ''}
                <button type="button" class="tkc-link" data-kb-link="${esc(a.url)}" data-kb-title="${esc(a.title)}">Σύνδεσμος στο κείμενο</button></li>`).join('');
            d.hidden = !dupes.length;
            k.hidden = !kb.length;
            suggest.hidden = !dupes.length && !kb.length;
        }
        suggest.addEventListener('click', (e) => {
            const b = e.target.closest('[data-kb-link]');
            if (!b) return;
            const href = new URL(b.dataset.kbLink, location.href).href;
            (editorBox.tkRich?.insert || ed()?.insert)(`<p>Σχετικό άρθρο: <a href="${esc(href)}">${esc(b.dataset.kbTitle)}</a></p>`);
        });
        form.addEventListener('change', (e) => {
            if (['company_id', 'contact_id', 'requester_email', 'department_id', 'priority_id', 'type_id', 'category_id', 'channel'].includes(e.target.name)) loadContext();
        });
        subject.addEventListener('input', loadContext);
        email.addEventListener('input', loadContext);
        area.addEventListener('input', debounce(loadContext, 900));
        if (companyId() || contactId() || email.value.trim() || subject.value.trim()) loadContext();

        // ------------------------------------------------- νέα επαφή
        const ncForm = $('[data-tkc-contact-form]', form);
        const ncBtn = $('[data-tkc-new-contact]', form);
        if (ncForm && ncBtn) {
            const toggle = (on) => {
                ncForm.hidden = !on;
                ncBtn.setAttribute('aria-expanded', String(on));
                if (on) {
                    const em = $('[data-nc="email"]', ncForm);
                    if (!em.value && email.value) em.value = email.value.trim();
                    const parts = reqName.value.trim().split(/\s+/);
                    const fn = $('[data-nc="first_name"]', ncForm);
                    if (!fn.value && parts[0]) { fn.value = parts[0]; $('[data-nc="last_name"]', ncForm).value = parts.slice(1).join(' '); }
                    fn.focus();
                }
            };
            ncBtn.addEventListener('click', () => toggle(ncForm.hidden));
            $('[data-tkc-nc-cancel]', ncForm).addEventListener('click', () => toggle(false));
            ncForm.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); e.stopPropagation(); $('[data-tkc-nc-save]', ncForm).click(); } });
            $('[data-tkc-nc-save]', ncForm).addEventListener('click', async (e) => {
                const btn = e.currentTarget;
                const body = new URLSearchParams({ company_id: companyId() });
                $$('[data-nc]', ncForm).forEach((i) => body.append(i.dataset.nc, i.value.trim()));
                btn.disabled = true;
                try {
                    const r = await api(u('/tickets/create/contact'), { method: 'POST', body });
                    if (r.company && companyBox?.lookupSet && companyId() !== String(r.company.id)) companyBox.lookupSet({ id: r.company.id, label: r.company.name });
                    contactBox?.lookupSet?.({ id: r.contact.id, label: r.contact.name });
                    if (r.contact.email && !email.value.trim()) email.value = r.contact.email;
                    if (!reqName.value.trim()) reqName.value = r.contact.name;
                    $$('[data-nc]', ncForm).forEach((i) => { i.value = ''; });
                    toggle(false);
                    toast(r.existing ? 'Υπάρχει ήδη επαφή με αυτό το email· επιλέχθηκε αυτή.' : 'Η επαφή δημιουργήθηκε.', r.existing ? 'info' : 'success');
                    loadContext();
                } catch (err) {
                    toast(err.message, 'error');
                } finally { btn.disabled = false; }
            });
        }

        // ------------------------------------------------- email παραλαβής
        const ackCard = $('[data-tkc-ack]', form);
        const ackOn = $('[data-tkc-ack-on]', ackCard);
        const ackInfo = $('[data-tkc-ack-info]', ackCard);
        const ackBtn = $('[data-tkc-ack-preview]', ackCard);
        const dlg = $('[data-tkc-ack-dialog]');
        let ack = null;
        let ackTouched = ackOn.checked;
        ackOn.addEventListener('change', () => { ackTouched = true; });
        const ackBody = () => new URLSearchParams({
            subject: subject.value.trim(), requester_email: email.value.trim(), requester_name: reqName.value.trim(), channel: radio('channel'),
            department_id: val('department_id'), type_id: val('type_id'), priority_id: val('priority_id'), category_id: val('category_id'),
            company_id: companyId(), contact_id: contactId(),
        });
        const loadAck = debounce(async () => {
            try { ack = await api(u('/tickets/create/ack'), { method: 'POST', body: ackBody() }); } catch (err) { ack = null; ackInfo.textContent = err.message; return; }
            ackOn.disabled = !ack.send;
            if (!ack.send) { ackOn.checked = false; }
            else if (!ackTouched) { ackOn.checked = ['email', 'web', 'portal'].includes(radio('channel')); }
            const why = ack.label && ack.label !== ack.template ? ` <span class="muted">(${esc(ack.label)})</span>` : '';
            ackInfo.innerHTML = ack.send ? `Πρότυπο: <b>${esc(ack.template)}</b>${why}` : esc(ack.reason);
            ackBtn.hidden = !ack.send;
        }, 500);
        form.addEventListener('change', (e) => { if (['channel', 'department_id', 'type_id', 'priority_id', 'category_id', 'company_id', 'contact_id'].includes(e.target.name)) loadAck(); });
        email.addEventListener('input', loadAck);
        loadAck();
        ackBtn.addEventListener('click', async () => {
            try { ack = await api(u('/tickets/create/ack'), { method: 'POST', body: ackBody() }); } catch (err) { toast(err.message, 'error'); return; }
            if (!ack.send) { toast(ack.reason, 'info'); return; }
            $('[data-tkc-ack-meta]', dlg).innerHTML = `<div><span class="muted">Προς</span> ${esc(email.value.trim())}</div><div><span class="muted">Θέμα</span> <b>${esc(ack.subject || '')}</b></div><div class="muted small">Πρότυπο: ${esc(ack.template)}${ack.label && ack.label !== ack.template ? ` · ${esc(ack.label)}` : ''}</div>`;
            $('[data-tkc-ack-frame]', dlg).srcdoc = ack.html || '';
            dlg.showModal();
        });
        $('[data-tkc-dialog-close]', dlg)?.addEventListener('click', () => dlg.close());
        dlg?.addEventListener('click', (e) => { if (e.target === dlg) dlg.close(); });

        // ------------------------------------------------- macros
        const macroSel = $('[data-tkc-macro]', form);
        macroSel?.addEventListener('change', async () => {
            const id = macroSel.value;
            if (!id) return;
            macroSel.disabled = true;
            const body = ackBody();
            body.append('macro_id', id);
            try {
                const r = await api(u('/tickets/create/macro'), { method: 'POST', body });
                if (r.html) (editorBox.tkRich?.insert || ed()?.insert)(r.html);
                toast('Μπήκε το κείμενο του macro.', 'success');
            } catch (err) { toast(err.message, 'error'); }
            macroSel.value = '';
            macroSel.disabled = false;
        });

        // ------------------------------------------------- SoftiAI: κείμενο
        const undoBar = (label, undo) => {
            $('.tkc-undo', form)?.remove();
            const bar = document.createElement('div');
            bar.className = 'tkc-undo';
            bar.setAttribute('role', 'status');
            bar.innerHTML = `<span>${esc(label)}</span><button type="button" class="tkc-link">Αναίρεση</button><button type="button" class="tkc-x" aria-label="Κλείσιμο">×</button>`;
            editorBox.after(bar);
            $('.tkc-link', bar).addEventListener('click', () => { undo(); bar.remove(); });
            $('.tkc-x', bar).addEventListener('click', () => bar.remove());
            setTimeout(() => bar.remove(), 20000);
        };
        const aiMenu = $('[data-tkc-ai-menu]', form);
        if (aiMenu) {
            const btn = $('[data-rx="ai"]', aiMenu);
            const pop = $('.tkc-pop', aiMenu);
            const close = () => { pop.hidden = true; btn.setAttribute('aria-expanded', 'false'); };
            btn.addEventListener('click', (e) => { e.stopPropagation(); pop.hidden = !pop.hidden; btn.setAttribute('aria-expanded', String(!pop.hidden)); if (!pop.hidden) $('button', pop)?.focus(); });
            pop.addEventListener('keydown', (e) => {
                const items = $$('button', pop);
                const i = items.indexOf(document.activeElement);
                if (e.key === 'ArrowDown') { e.preventDefault(); items[(i + 1) % items.length].focus(); }
                else if (e.key === 'ArrowUp') { e.preventDefault(); items[(i - 1 + items.length) % items.length].focus(); }
                else if (e.key === 'Escape') { close(); btn.focus(); }
            });
            document.addEventListener('click', (e) => { if (!aiMenu.contains(e.target)) close(); });
            pop.addEventListener('click', async (e) => {
                const b = e.target.closest('button[data-ai]');
                if (!b) return;
                close();
                const text = plain();
                if (!text) { toast('Γράψτε πρώτα κείμενο στην περιγραφή.', 'info'); area.focus(); return; }
                const before = ed().get();
                editorBox.classList.add('is-busy');
                btn.disabled = true;
                try {
                    const r = await api(u('/tickets/create/ai/write'), { method: 'POST', body: new URLSearchParams({ action: b.dataset.ai, text, subject: subject.value.trim(), lang: b.dataset.lang || 'en' }) });
                    // οι εικόνες μέσα στο κείμενο κρατιούνται στο τέλος
                    const imgs = $$('img[data-inline]', area).map((i) => i.outerHTML).join('');
                    ed().set(r.html + imgs);
                    editorBox.tkCount?.();
                    saveDraft();
                    undoBar(`SoftiAI: ${b.textContent.trim()}`, () => { ed().set(before); editorBox.tkCount?.(); saveDraft(); });
                } catch (err) { toast(err.message, 'error'); }
                editorBox.classList.remove('is-busy');
                btn.disabled = false;
            });
        }
        $('[data-tkc-ai-subject]', form)?.addEventListener('click', async (e) => {
            const b = e.currentTarget;
            const text = plain();
            if (!text) { toast('Γράψτε πρώτα την περιγραφή.', 'info'); area.focus(); return; }
            const before = subject.value;
            b.disabled = true;
            try {
                const r = await api(u('/tickets/create/ai/write'), { method: 'POST', body: new URLSearchParams({ action: 'subject', text, subject: '' }) });
                subject.value = r.subject;
                subject.dispatchEvent(new Event('input', { bubbles: true }));
                if (before.trim()) undoBar('SoftiAI: νέο θέμα', () => { subject.value = before; subject.dispatchEvent(new Event('input', { bubbles: true })); });
            } catch (err) { toast(err.message, 'error'); }
            b.disabled = false;
        });

        // ------------------------------------------------- SoftiAI: πρόταση πεδίων
        const triage = $('[data-tkc-triage]', form);
        if (triage) {
            const body = $('[data-tkc-triage-body]', triage);
            const run = $('[data-tkc-triage-run]', triage);
            const SEL = { department_id: 'tk-dept', type_id: 'tk-type', category_id: 'tk-cat', priority_id: 'tk-prio' };
            const NAMES = { department_id: 'Τμήμα', type_id: 'Τύπος', category_id: 'Κατηγορία', priority_id: 'Προτεραιότητα' };
            run.addEventListener('click', async () => {
                if (!subject.value.trim() && !plain()) { toast('Γράψτε πρώτα θέμα ή περιγραφή.', 'info'); subject.focus(); return; }
                run.disabled = true;
                body.innerHTML = '<p class="muted small tkc-loading">Το SoftiAI διαβάζει το αίτημα…</p>';
                let r;
                try { r = await api(u('/tickets/create/ai/triage'), { method: 'POST', body: new URLSearchParams({ subject: subject.value.trim(), text: plain().slice(0, 8000) }) }); }
                catch (err) { body.innerHTML = `<p class="text-danger small">${esc(err.message)}</p>`; run.disabled = false; return; }
                run.disabled = false;
                const rows = [];
                Object.entries(r.fields || {}).forEach(([k, id]) => {
                    const cur = $(`#${SEL[k]}`, form)?.value;
                    rows.push({ key: k, label: NAMES[k], value: r.labels[k], same: String(cur) === String(id), apply: () => { const s = $(`#${SEL[k]}`, form); s.value = id; s.dispatchEvent(new Event('change', { bubbles: true })); } });
                });
                const asg = $('[data-tk-asg]', form);
                if (r.agent && asg?.tkAsg) rows.push({ key: 'agent', label: 'Υπεύθυνος', value: r.agent.name, same: asg.tkAsg.ids().includes(r.agent.id), apply: () => asg.tkAsg.add(r.agent.id, !asg.tkAsg.ids().length) });
                if ((r.tags || []).length) rows.push({ key: 'tags', label: 'Ετικέτες', value: r.tags.join(', '), same: r.tags.every((t) => tags.has(t)), apply: () => tags.add(r.tags.join(',')) });
                if (!rows.length) { body.innerHTML = '<p class="muted small">Δεν υπάρχει πρόταση για αυτό το αίτημα.</p>'; return; }
                body.innerHTML = `<ul class="tkc-ai-list">${rows.map((x, i) => `<li class="${x.same ? 'is-same' : ''}"><span class="muted">${esc(x.label)}</span><b>${esc(x.value)}</b>
                    ${x.same ? '<span class="tkc-ok" title="Ίδιο με τη φόρμα">✓</span>' : `<button type="button" class="btn btn-ghost btn-xs" data-i="${i}">Εφαρμογή</button>`}</li>`).join('')}</ul>
                    ${r.reason ? `<p class="muted small">${esc(r.reason)}</p>` : ''}
                    ${rows.some((x) => !x.same) ? '<button type="button" class="btn btn-primary btn-sm btn-block" data-all>Εφαρμογή όλων</button>' : ''}`;
                const mark = (li) => { li.classList.add('is-same'); li.querySelector('button')?.replaceWith(Object.assign(document.createElement('span'), { className: 'tkc-ok', textContent: '✓' })); };
                body.onclick = (e) => {
                    const b = e.target.closest('button[data-i]');
                    if (b) { rows[+b.dataset.i].apply(); mark(b.closest('li')); saveDraft(); return; }
                    if (e.target.closest('[data-all]')) {
                        // πρώτα το τμήμα: οι κατηγορίες φιλτράρονται ανά τμήμα
                        rows.filter((x) => !x.same).sort((a) => (a.key === 'department_id' ? -1 : 0)).forEach((x) => x.apply());
                        $$('li', body).forEach(mark);
                        e.target.closest('[data-all]').remove();
                        toast('Εφαρμόστηκαν οι προτάσεις του SoftiAI.', 'success');
                        saveDraft();
                    }
                };
            });
        }

        // ------------------------------------------------- σύνοψη στο κουμπί υποβολής
        const summary = $('[data-tkc-summary]', form);
        const txt = (id) => { const s = $(`#${id}`, form); return s?.selectedOptions?.[0]?.value ? s.selectedOptions[0].textContent.trim() : ''; };
        const drawSummary = () => {
            const ch = form.querySelector('[name="channel"]:checked')?.closest('label')?.textContent.trim();
            summary.textContent = [ch, txt('tk-dept'), txt('tk-prio')].filter(Boolean).join(' · ');
        };
        form.addEventListener('change', drawSummary);
        drawSummary();
    }

    const boot = () => {
        $$('[data-tk-rte-rich]').forEach((b) => { if (!b.dataset.richReady && b.tkEditor) { b.dataset.richReady = '1'; initRich(b); } });
        const f = $('form[data-tkc]');
        if (f && !f.dataset.tkcReady) { f.dataset.tkcReady = '1'; initCreate(f); }
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
