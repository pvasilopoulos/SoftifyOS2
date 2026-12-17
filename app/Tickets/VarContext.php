<?php
declare(strict_types=1);

namespace App\Tickets;

use App\Core\Branding;
use App\Core\Tenant;

/**
 * Τιμές μεταβλητών για ένα ticket. Διαβάζει κάθε οντότητα μία φορά και μόνο όταν χρειαστεί.
 */
final class VarContext
{
    private array $rows = [];
    private int $tid;

    /** Παλιά ονόματα μεταβλητών → νέα */
    private const ALIAS = ['survey.link' => 'csat.link', 'sla.due' => 'ticket.resolution_due'];

    /**
     * @param array $opts tid, agent_id, message (γραμμή ticket_messages ή [body_html, user_id, created_at, subject]),
     *                    vars (επιπλέον τιμές path => τιμή, π.χ. csat.link, portal.link, reply.body), types (path => τύπος)
     */
    public function __construct(private ?array $t, private array $opts = [])
    {
        $this->tid = (int) ($opts['tid'] ?? $t['tenant_id'] ?? Tenant::id());
    }

    public function tid(): int
    {
        return $this->tid;
    }

    public static function alias(string $p): string
    {
        return self::ALIAS[$p] ?? $p;
    }

    public function has(string $path): bool
    {
        return array_key_exists(self::alias($path), $this->opts['vars'] ?? []);
    }

    public function typeOf(string $path): string
    {
        return $this->opts['types'][self::alias($path)] ?? 'text';
    }

    public function with(array $vars, array $types = []): self
    {
        $c = clone $this;
        $c->opts['vars'] = $vars + ($this->opts['vars'] ?? []);
        $c->opts['types'] = $types + ($this->opts['types'] ?? []);
        return $c;
    }

    public function get(string $path): ?string
    {
        $path = self::alias($path);
        if (array_key_exists($path, $this->opts['vars'] ?? [])) {
            $v = $this->opts['vars'][$path];
            return $v === null ? null : (string) $v;
        }
        try {
            return $this->resolve($path);
        } catch (\Throwable $e) {
            Tickets::log($e);
            return null;
        }
    }

    private function resolve(string $path): ?string
    {
        [$grp, $rest] = explode('.', $path, 2) + [1 => ''];
        $t = $this->t;
        switch ($grp) {
            case 'ticket':
                if (!$t) {
                    return null;
                }
                if (str_starts_with($rest, 'field.')) {
                    $key = substr($rest, 6);
                    foreach (Fields::defs($this->tid, false) as $f) {
                        if ($f['key'] === $key) {
                            $vals = $this->row('fields', fn () => !empty($t['id']) ? Fields::values((int) $t['id']) : []);
                            return Fields::display($f, $vals[$key] ?? null);
                        }
                    }
                    return null;
                }
                return match ($rest) {
                    'status' => Lists::name('statuses', $t['status_id'], ''), 'priority' => Lists::name('priorities', $t['priority_id'], ''),
                    'type' => Lists::name('types', $t['type_id'], ''), 'category' => Lists::name('categories', $t['category_id'], ''),
                    'department' => Lists::name('departments', $t['department_id'], ''), 'resolution' => Lists::name('resolutions', $t['resolution_id'] ?? null, ''),
                    'channel' => ['email' => 'Email', 'portal' => 'Πύλη', 'form' => 'Φόρμα', 'phone' => 'Τηλέφωνο', 'web' => 'Εφαρμογή'][$t['channel'] ?? ''] ?? (string) ($t['channel'] ?? ''),
                    'cc' => (string) ($t['cc_emails'] ?? ''),
                    'tags' => (string) ($t['tags'] ?? ''),
                    'csat_score' => isset($t['csat_score']) && $t['csat_score'] !== null ? (string) $t['csat_score'] : '',
                    'assignees' => !empty($t['id']) ? Assignees::names((int) $t['id']) : '',
                    'primary_assignee' => !empty($t['assignee_id']) ? (string) db()->value('SELECT name FROM users WHERE id = ?', [(int) $t['assignee_id']]) : '',
                    'sla_status' => !empty($t['sla_breached']) ? 'Εκπρόθεσμο' : (!empty($t['resolution_due']) ? 'Εντός χρόνου' : ''),
                    'time_spent' => (int) ($t['time_spent_min'] ?? 0) ? Contracts::hm((int) $t['time_spent_min']) : '',
                    'link' => !empty($t['id']) ? (Portal::absolute(Tickets::url($t)) ?? '') : '',
                    'portal_link' => $this->portalLink(),
                    default => array_key_exists($rest, $t) && !preg_match('/(_id|^id)$/', $rest) && !in_array($rest, ['tenant_id', 'confidential', 'deleted_at'], true) ? (string) $t[$rest] : null,
                };
            case 'customer':
                $c = $this->entity('contact');
                $name = trim((string) ($t['requester_name'] ?? '')) ?: trim((string) ($c['first_name'] ?? '') . ' ' . (string) ($c['last_name'] ?? ''));
                return match ($rest) {
                    'name' => $name !== '' ? $name : 'σας',
                    'first_name' => (string) (($c['first_name'] ?? '') ?: (explode(' ', $name)[0] ?? '')),
                    'email' => (string) (($t['requester_email'] ?? '') ?: ($c['email'] ?? '')),
                    default => null,
                };
            case 'contact': case 'company': case 'branch': case 'asset': case 'contract':
                $row = $this->entity($grp);
                if (!$row) {
                    return null;
                }
                if ($grp === 'contact' && $rest === 'name') {
                    return trim($row['first_name'] . ' ' . $row['last_name']);
                }
                if (str_starts_with($rest, 'custom.')) {
                    return $this->crmCustom($grp, (int) $row['id'], substr($rest, 7));
                }
                if ($grp === 'contract' && in_array($rest, ['hours_used', 'hours_left', 'hours_overage', 'usage_percent'], true)) {
                    $u = $this->row('contract_usage', fn () => Contracts::usage($row));
                    return match ($rest) {
                        'hours_used' => Contracts::hm((int) $u['used']), 'hours_left' => Contracts::hm((int) $u['left']),
                        'hours_overage' => Contracts::hm((int) $u['overage']), 'usage_percent' => $u['percent'] . '%',
                    };
                }
                $cols = Vars::columns(Vars::table($grp));
                if (!isset($cols[$rest]) || !array_key_exists($rest, $row)) {
                    return null;
                }
                $v = $row[$rest];
                if ($v !== null && in_array($rest, ['active', 'is_headquarters', 'registry_active'], true)) {
                    return (int) $v ? 'Ναι' : 'Όχι';
                }
                return $v === null ? null : (string) $v;
            case 'agent': case 'assignee':
                $uid = $grp === 'assignee' ? ($t['assignee_id'] ?? null) : ($this->opts['agent_id'] ?? $this->opts['message']['user_id'] ?? $t['assignee_id'] ?? null);
                if (!$uid) {
                    return null;
                }
                $u = $this->row('user' . $uid, fn () => db()->first('SELECT id, name, email, phone, job_title FROM users WHERE id = ?', [$uid]));
                if ($rest === 'signature') {
                    $sig = (string) (db()->value('SELECT signature FROM ticket_agents WHERE tenant_id = ? AND user_id = ?', [$this->tid, $uid]) ?? '');
                    return trim($sig) !== '' ? $this->sigHtml($sig) : '';
                }
                return in_array($rest, ['name', 'email', 'phone', 'job_title'], true) ? (string) ($u[$rest] ?? '') : null;
            case 'mailbox':
                $box = $this->row('mailbox', fn () => $t ? Mailboxes::forTicket($t) : null);
                return match ($rest) {
                    'address' => (string) ($box['address'] ?? ''), 'name' => (string) ($box['name'] ?? ''),
                    'signature' => trim((string) ($box['signature'] ?? '')) !== '' ? $this->sigHtml((string) $box['signature']) : '',
                    default => null,
                };
            case 'reply':
                $m = $this->opts['message'] ?? null;
                return match ($rest) {
                    'body' => (string) ($m['body_html'] ?? ''),
                    'signature' => $this->signature(),
                    'author' => !empty($m['user_id']) ? (string) db()->value('SELECT name FROM users WHERE id = ?', [$m['user_id']]) : '',
                    'date' => (string) ($m['created_at'] ?? now()),
                    'subject' => (string) ($m['subject'] ?? ($t ? Outbound::subject($t) : '')),
                    default => null,
                };
            case 'csat':
                return $rest === 'link' ? '' : null;
            case 'portal':
                $ten = $this->row('tenant', fn () => db()->first('SELECT id, name, slug, color FROM tenants WHERE id = ?', [$this->tid]));
                return match ($rest) {
                    'link' => $this->portalLink(),
                    'home' => $ten ? (Portal::absolute(Portal::base($ten)) ?? '') : '',
                    default => null,
                };
            case 'org':
                $ten = $this->row('tenant', fn () => db()->first('SELECT id, name, slug, color FROM tenants WHERE id = ?', [$this->tid]));
                $s = fn (string $k) => (string) (db()->value('SELECT value FROM tenant_settings WHERE tenant_id = ? AND `key` = ?', [$this->tid, $k]) ?? '');
                return match ($rest) {
                    'name' => (string) ($ten['name'] ?? ''), 'legal_name' => $s('company_name') ?: (string) ($ten['name'] ?? ''),
                    'logo' => self::absoluteUrl(Branding::logoUrl($this->tid)), 'color' => Branding::color($this->tid),
                    'email' => $s('company_email'), 'phone' => $s('company_phone'), 'address' => $s('company_address'), 'website' => $s('company_website'),
                    'vat' => $s('company_vat'), 'tax_office' => $s('company_tax_office'),
                    default => null,
                };
            case 'system':
                return match ($rest) {
                    'today' => date('Y-m-d'), 'now' => now(), 'year' => date('Y'), 'app_url' => rtrim((string) setting('app_url', ''), '/'),
                    default => null,
                };
        }
        return null;
    }

    /** Απόλυτο URL εικόνας για email (σχετικό → με το app_url) */
    public static function absoluteUrl(?string $u): string
    {
        if (!$u) {
            return '';
        }
        if (preg_match('#^https?://#i', $u)) {
            return $u;
        }
        $base = \App\Core\App::$basePath;
        $path = $base !== '' && str_starts_with($u, $base) ? substr($u, strlen($base)) : $u;
        return Portal::absolute($path) ?? '';
    }

    private function portalLink(): string
    {
        $t = $this->t;
        $ten = $this->row('tenant', fn () => db()->first('SELECT id, name, slug, color FROM tenants WHERE id = ?', [$this->tid]));
        if (!$ten || Setup::get('portal_enabled', $this->tid) !== '1') {
            return '';
        }
        return Portal::absolute(Portal::base($ten) . (!empty($t['number']) && empty($t['_sample']) ? '/tickets/' . rawurlencode((string) $t['number']) : '')) ?? '';
    }

    /** Υπογραφή του μηνύματος: συνεργάτη → mailbox → τμήματος (απλό κείμενο, με μεταβλητές) */
    public function signature(): string
    {
        $t = $this->t;
        $uid = $this->opts['message']['user_id'] ?? null;
        $sig = $uid ? (string) (db()->value('SELECT signature FROM ticket_agents WHERE tenant_id = ? AND user_id = ?', [$this->tid, $uid]) ?? '') : '';
        if (trim(strip_tags($sig)) === '' && $t) {
            $sig = Mailboxes::signature(Mailboxes::forTicket($t));
        }
        if (trim(strip_tags($sig)) === '' && !empty($t['department_id'])) {
            $sig = (string) (Lists::one('departments', $t['department_id'])['signature'] ?? '');
        }
        return trim($sig) !== '' ? $this->sigHtml($sig) : '';
    }

    /** Υπογραφή (απλό κείμενο) → HTML με τις μεταβλητές της, escaped */
    private function sigHtml(string $sig): string
    {
        $text = Vars::render(strip_tags($sig), $this->with(['reply.signature' => '', 'agent.signature' => '', 'mailbox.signature' => '']), false);
        return nl2br(e(trim($text)), false);
    }

    private function entity(string $grp): ?array
    {
        $t = $this->t;
        return $this->row('e_' . $grp, function () use ($grp, $t) {
            if (!$t) {
                return null;
            }
            $tid = $this->tid;
            return match ($grp) {
                'contact' => !empty($t['contact_id']) ? db()->first('SELECT * FROM crm_contacts WHERE id = ? AND tenant_id = ?', [$t['contact_id'], $tid]) : null,
                'company' => !empty($t['company_id']) ? db()->first('SELECT * FROM crm_companies WHERE id = ? AND tenant_id = ?', [$t['company_id'], $tid]) : null,
                'branch' => !empty($t['company_id']) ? db()->first('SELECT * FROM crm_branches WHERE company_id = ? AND tenant_id = ? AND deleted_at IS NULL ORDER BY is_headquarters DESC, id LIMIT 1', [$t['company_id'], $tid]) : null,
                'asset' => !empty($t['asset_id']) ? db()->first('SELECT * FROM ticket_assets WHERE id = ? AND tenant_id = ?', [$t['asset_id'], $tid]) : null,
                'contract' => !empty($t['contract_id']) ? db()->first('SELECT * FROM ticket_contracts WHERE id = ? AND tenant_id = ?', [$t['contract_id'], $tid]) : null,
                default => null,
            };
        });
    }

    private function crmCustom(string $entity, int $id, string $key): ?string
    {
        $vals = $this->row('cf_' . $entity, fn () => array_column(db()->all(
            'SELECT f.field_key, f.type, v.value FROM crm_custom_fields f JOIN crm_custom_values v ON v.field_id = f.id AND v.entity_id = ? WHERE f.tenant_id = ? AND f.entity = ?',
            [$id, $this->tid, $entity]), null, 'field_key'));
        $r = $vals[$key] ?? null;
        if (!$r || $r['value'] === null) {
            return null;
        }
        return match ($r['type']) {
            'checkbox' => $r['value'] === '1' ? 'Ναι' : 'Όχι',
            'multiselect' => implode(', ', is_array($a = json_decode((string) $r['value'], true)) ? array_map('strval', $a) : [(string) $r['value']]),
            default => (string) $r['value'],
        };
    }

    private function row(string $key, callable $load): mixed
    {
        if (!array_key_exists($key, $this->rows)) {
            $this->rows[$key] = $load();
        }
        return $this->rows[$key];
    }
}
