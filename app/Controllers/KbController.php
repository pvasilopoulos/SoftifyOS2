<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Controllers\Crm\CrmController;
use App\Core\Audit;
use App\Core\Session;
use App\Core\Validator;
use App\Tickets\Kb;
use App\Tickets\Portal;
use App\Tickets\Setup;

/**
 * Γνωσιακή βάση για την ομάδα (/kb): ανάγνωση με tickets.view, συγγραφή / κατηγορίες με tickets.kb.
 * Τα άρθρα εμφανίζονται στο δημόσιο κέντρο υποστήριξης (/help/{org}) ανάλογα με την ορατότητα και την κατάστασή τους.
 */
final class KbController extends CrmController
{
    public function index(): void
    {
        $tid = $this->tid();
        $f = ['q' => mb_substr(trim((string) input('q', '')), 0, 120), 'category' => (int) input('category', 0), 'status' => (string) input('status', '')];
        if ($f['q'] !== '') {
            $rows = Kb::search($tid, $f['q'], 'staff', 100, $f['category'] ?: null);
        } else {
            [$vs, $vp] = Kb::visibleSql('staff', $tid);
            $where = $vs . ($f['category'] ? ' AND a.category_id = ' . $f['category'] : '');
            $rows = db()->all("SELECT a.id, a.title, a.slug, a.excerpt, a.category_id, a.status, a.visibility, a.views, a.updated_at, c.name AS category_name FROM kb_articles a
                LEFT JOIN kb_categories c ON c.id = a.category_id WHERE $where ORDER BY a.pinned DESC, a.updated_at DESC, a.id DESC LIMIT 300", $vp);
        }
        if (isset(Kb::STATUSES[$f['status']])) {
            $rows = array_values(array_filter($rows, static fn ($r) => $r['status'] === $f['status']));
        }
        $ids = array_map('intval', array_column($rows, 'id'));
        $votes = [];
        if ($ids) {
            foreach (db()->all('SELECT id, helpful_yes, helpful_no, pinned FROM kb_articles WHERE id IN (' . implode(',', $ids) . ')') as $r) {
                $votes[(int) $r['id']] = $r;
            }
        }
        $org = db()->first('SELECT slug FROM tenants WHERE id = ?', [$tid]);
        view('tickets/kb/index', ['title' => 'Γνωσιακή βάση', 'rows' => $rows, 'votes' => $votes, 'f' => $f, 'categories' => Kb::categories($tid, 'staff'),
            'canEdit' => can('tickets.kb'), 'helpUrl' => '/help/' . rawurlencode((string) $org['slug']), 'settings' => Setup::all($tid)]);
    }

    public function show(string $id): void
    {
        $a = $this->article($id);
        view('tickets/kb/show', ['title' => $a['title'], 'a' => $a, 'canEdit' => can('tickets.kb'),
            'author' => $a['author_id'] ? db()->value('SELECT name FROM users WHERE id = ?', [$a['author_id']]) : null,
            'editor' => $a['updated_by'] ? db()->value('SELECT name FROM users WHERE id = ?', [$a['updated_by']]) : null,
            'helpUrl' => '/help/' . rawurlencode((string) db()->value('SELECT slug FROM tenants WHERE id = ?', [$this->tid()]))]);
    }

    public function create(): void
    {
        $this->authorize('tickets.kb');
        view('tickets/kb/edit', ['title' => 'Νέο άρθρο', 'a' => null, 'categories' => Kb::categories($this->tid(), 'staff'),
            'preset' => ['category_id' => (int) input('category', 0)]]);
    }

    public function edit(string $id): void
    {
        $this->authorize('tickets.kb');
        $a = $this->article($id);
        view('tickets/kb/edit', ['title' => 'Επεξεργασία άρθρου', 'a' => $a, 'categories' => Kb::categories($this->tid(), 'staff'), 'preset' => []]);
    }

    public function store(): void
    {
        $this->authorize('tickets.kb');
        $d = $this->input();
        $id = Kb::save($d, null, $this->userId(), $this->tid());
        Audit::log('kb.created', 'Νέο άρθρο γνωσιακής βάσης: ' . $d['title'], 'kb_article', $id, ['status' => $d['status'], 'visibility' => $d['visibility']]);
        Session::toast('success', 'Το άρθρο αποθηκεύτηκε.');
        redirect('/kb/' . $id);
    }

    public function update(string $id): void
    {
        $this->authorize('tickets.kb');
        $a = $this->article($id);
        $d = $this->input();
        Kb::save($d, $a, $this->userId(), $this->tid());
        $diff = Audit::diff($a, $d, ['title', 'status', 'visibility', 'category_id']);
        Audit::log('kb.updated', 'Αλλαγή άρθρου γνωσιακής βάσης: ' . $d['title'], 'kb_article', (int) $a['id'], $diff ? ['changes' => $diff] : []);
        Session::toast('success', 'Το άρθρο αποθηκεύτηκε.');
        redirect('/kb/' . $a['id']);
    }

    public function destroy(string $id): void
    {
        $this->authorize('tickets.kb');
        $a = $this->article($id);
        db()->update('kb_articles', ['deleted_at' => now(), 'updated_by' => $this->userId()], 'id = ?', [$a['id']]);
        Audit::log('kb.deleted', 'Διαγραφή άρθρου γνωσιακής βάσης: ' . $a['title'], 'kb_article', (int) $a['id']);
        Session::toast('success', 'Το άρθρο διαγράφηκε.');
        redirect('/kb');
    }

    /** Αναζήτηση για τον συνθέτη απαντήσεων: άρθρα που βλέπει ο πελάτης, με δημόσιο σύνδεσμο */
    public function lookup(): void
    {
        $tid = $this->tid();
        $q = mb_substr(trim((string) input('q', '')), 0, 120);
        $slug = (string) db()->value('SELECT slug FROM tenants WHERE id = ?', [$tid]);
        $out = [];
        foreach (Kb::search($tid, $q, 'portal', 10) as $r) {
            $out[] = ['id' => (int) $r['id'], 'title' => $r['title'], 'excerpt' => $r['excerpt'], 'visibility' => $r['visibility'],
                'url' => Portal::absolute('/help/' . rawurlencode($slug) . '/a/' . rawurlencode((string) $r['slug'])) ?? url('/help/' . rawurlencode($slug) . '/a/' . rawurlencode((string) $r['slug']))];
        }
        json(['items' => $out]);
    }

    // ================================================================== κατηγορίες

    public function saveCategory(): void
    {
        $this->authorize('tickets.kb');
        $tid = $this->tid();
        $d = ['name' => mb_substr(trim((string) input('name', '')), 0, 120), 'description' => mb_substr(trim((string) input('description', '')), 0, 255) ?: null,
            'visibility' => isset(Kb::VISIBILITY[input('visibility', '')]) ? (string) input('visibility') : 'public', 'sort' => (int) input('sort', 0),
            'icon' => preg_match('/^[a-z-]{1,30}$/', (string) input('icon', '')) ? (string) input('icon') : null];
        if ($d['name'] === '') {
            Session::toast('error', 'Συμπληρώστε το όνομα της κατηγορίας.');
            back();
        }
        $id = (int) input('id', 0);
        if ($id && Kb::category($id, $tid)) {
            db()->update('kb_categories', $d, 'id = ? AND tenant_id = ?', [$id, $tid]);
            Audit::log('kb.category', 'Αλλαγή κατηγορίας γνωσιακής βάσης: ' . $d['name'], 'kb_category', $id);
        } else {
            $id = db()->insert('kb_categories', $d + ['tenant_id' => $tid, 'created_at' => now()]);
            Audit::log('kb.category', 'Νέα κατηγορία γνωσιακής βάσης: ' . $d['name'], 'kb_category', $id);
        }
        Session::toast('success', 'Η κατηγορία αποθηκεύτηκε.');
        redirect('/kb?category=' . $id);
    }

    public function deleteCategory(string $id): void
    {
        $this->authorize('tickets.kb');
        $tid = $this->tid();
        $c = Kb::category((int) $id, $tid);
        if (!$c) {
            abort(404);
        }
        db()->update('kb_articles', ['category_id' => null], 'category_id = ? AND tenant_id = ?', [$c['id'], $tid]);
        db()->query('DELETE FROM kb_categories WHERE id = ? AND tenant_id = ?', [$c['id'], $tid]);
        Audit::log('kb.category', 'Διαγραφή κατηγορίας γνωσιακής βάσης: ' . $c['name'], 'kb_category', (int) $c['id']);
        Session::toast('success', 'Η κατηγορία διαγράφηκε· τα άρθρα της έμειναν χωρίς κατηγορία.');
        redirect('/kb');
    }

    // ================================================================== βοηθητικά

    private function article(string $id): array
    {
        $a = Kb::article((int) $id, $this->tid(), 'staff');
        if (!$a) {
            abort(404, 'Το άρθρο δεν βρέθηκε.');
        }
        return $a;
    }

    private function input(): array
    {
        $d = [
            'title' => trim((string) input('title', '')), 'category_id' => (int) input('category_id', 0) ?: null,
            'body_html' => (string) ($_POST['body_html'] ?? ''), 'excerpt' => mb_substr(trim((string) input('excerpt', '')), 0, 300),
            'keywords' => trim((string) input('keywords', '')), 'status' => (string) input('status', 'draft'),
            'visibility' => (string) input('visibility', 'public'), 'pinned' => input('pinned') === '1', 'slug' => trim((string) input('slug', '')),
        ];
        $v = new Validator($d, ['title' => 'required|max:200', 'status' => 'in:draft,published,archived', 'visibility' => 'in:public,portal,internal',
            'keywords' => 'nullable|max:255', 'slug' => 'nullable|max:120']);
        $errors = $v->fails() ? $v->errors() : [];
        if (trim(strip_tags(Kb::cleanHtml($d['body_html']), '<img>')) === '') {
            $errors['body_html'] = 'Γράψτε το κείμενο του άρθρου.';
        }
        if ($errors) {
            Session::flash('_errors', $errors);
            Session::flash('_old', $d);
            Session::toast('error', 'Ελέγξτε τα πεδία.');
            back();
        }
        return $d;
    }
}
