<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Controllers\Crm\CrmController;
use App\Core\Audit;
use App\Core\Session;
use App\Tickets\Hours;
use App\Tickets\Lists;
use App\Tickets\Macros;
use App\Tickets\Rules;
use App\Tickets\Setup;
use App\Tickets\Sla;

/**
 * Ρυθμίσεις tickets, φάση 3: ωράρια & πολιτικές SLA (με κλιμακώσεις), κανόνες δρομολόγησης, macros.
 * Μοιράζεται το μενού και τις κεφαλίδες του TicketSettingsController.
 */
final class TicketAutomationController extends CrmController
{
    public const TIMEZONES = ['Europe/Athens' => 'Ελλάδα (Europe/Athens)', 'Asia/Nicosia' => 'Κύπρος (Asia/Nicosia)', 'Europe/London' => 'Λονδίνο', 'Europe/Berlin' => 'Κεντρική Ευρώπη', 'UTC' => 'UTC'];

    private function guard(): void
    {
        $this->authorize('tickets.settings');
        Setup::ensure($this->tid());
    }

    // ================================================================== διάρκειες «2h 30m»

    /** «90», «1h 30m», «2ω», «1d 4h» → λεπτά (null αν δεν διαβάζεται) */
    public static function parseDuration(string $s): ?int
    {
        $s = mb_strtolower(trim($s));
        if ($s === '' || $s === '0') {
            return 0;
        }
        if (ctype_digit($s)) {
            return min((int) $s, 525600);
        }
        if (!preg_match_all('/(\d+)\s*(d|η|μ|h|ω|m|λ)/u', $s, $mm, PREG_SET_ORDER)) {
            return null;
        }
        $min = 0;
        foreach ($mm as [, $n, $u]) {
            $min += (int) $n * match ($u) { 'd', 'η', 'μ' => 1440, 'h', 'ω' => 60, default => 1 };
        }
        return min($min, 525600);
    }

    public static function formatDuration(int $min): string
    {
        if ($min <= 0) {
            return '';
        }
        $d = intdiv($min, 1440);
        $h = intdiv($min % 1440, 60);
        $m = $min % 60;
        return trim(($d ? "{$d}d " : '') . ($h ? "{$h}h " : '') . ($m ? "{$m}m" : ''));
    }

    // ================================================================== ωράρια & SLA

    public function hours(): void
    {
        $this->guard();
        $tid = $this->tid();
        $hours = db()->all('SELECT * FROM ticket_hours WHERE tenant_id = ? ORDER BY is_default DESC, name', [$tid]);
        $policies = db()->all('SELECT * FROM ticket_sla_policies WHERE tenant_id = ? ORDER BY sort, id', [$tid]);
        $usage = [];
        foreach (db()->all("SELECT sla_policy_id, COUNT(*) n, SUM(sla_breached > 0) b FROM tickets WHERE tenant_id = ? AND deleted_at IS NULL AND status_category IN ('new','open','pending') AND sla_policy_id IS NOT NULL GROUP BY sla_policy_id", [$tid]) as $r) {
            $usage[(int) $r['sla_policy_id']] = [(int) $r['n'], (int) $r['b']];
        }
        view('tickets/settings/hours', ['section' => 'hours', 'title' => 'Ωράρια & SLA', 'hours' => $hours, 'policies' => $policies, 'usage' => $usage, 'schema' => Rules::schema($tid)]);
    }

    public function saveHours(string $id = '0'): void
    {
        $this->guard();
        $tid = $this->tid();
        $h = (int) $id ? (db()->first('SELECT * FROM ticket_hours WHERE id = ? AND tenant_id = ?', [(int) $id, $tid]) ?? abort(404)) : null;
        $data = $this->validate(['name' => 'required|max:120', 'timezone' => 'required|in:' . implode(',', array_keys(self::TIMEZONES)), 'holidays' => 'nullable|max:5000']);
        $schedule = [];
        foreach (Hours::DAYS as $d => $_) {
            foreach ((array) (input('day')[$d] ?? []) as $w) {
                $from = (string) ($w['from'] ?? '');
                $to = (string) ($w['to'] ?? '');
                if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $from) || !preg_match('/^(([01]\d|2[0-3]):[0-5]\d|24:00)$/', $to) || ($to !== '24:00' && $to <= $from)) {
                    continue;
                }
                $schedule[(string) $d][] = [$from, $to];
            }
        }
        if (!$schedule) {
            $this->failWith('day', 'Ορίστε τουλάχιστον ένα διάστημα εργασίας.');
        }
        $holidays = [];
        foreach (preg_split('/[\r\n,]+/', (string) ($data['holidays'] ?? '')) ?: [] as $line) {
            $tok = trim(explode(' ', trim($line))[0] ?? '');
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $tok) && checkdate((int) substr($tok, 5, 2), (int) substr($tok, 8, 2), (int) substr($tok, 0, 4))) {
                $holidays[] = $tok;
            } elseif (preg_match('/^\d{2}-\d{2}$/', $tok) && checkdate((int) substr($tok, 0, 2), (int) substr($tok, 3, 2), 2024)) {
                $holidays[] = $tok;
            }
        }
        $row = [
            'name' => $data['name'], 'timezone' => $data['timezone'], 'schedule' => json_encode($schedule),
            'holidays' => json_encode(array_values(array_unique($holidays))), 'greek_holidays' => input('greek_holidays') === '1' ? 1 : 0,
            'is_default' => input('is_default') === '1' ? 1 : 0,
        ];
        if ($row['is_default']) {
            db()->query('UPDATE ticket_hours SET is_default = 0 WHERE tenant_id = ?', [$tid]);
        }
        if ($h) {
            db()->update('ticket_hours', $row, 'id = ?', [$h['id']]);
        } else {
            db()->insert('ticket_hours', $row + ['tenant_id' => $tid, 'created_at' => now()]);
        }
        Hours::flush();
        Audit::log('tickets.hours_saved', "Ωράριο «{$row['name']}»");
        Session::toast('success', 'Το ωράριο αποθηκεύτηκε.');
        redirect('/settings/tickets/hours');
    }

    public function deleteHours(string $id): void
    {
        $this->guard();
        $tid = $this->tid();
        $h = db()->first('SELECT * FROM ticket_hours WHERE id = ? AND tenant_id = ?', [(int) $id, $tid]) ?? abort(404);
        db()->query('UPDATE ticket_departments SET hours_id = NULL WHERE tenant_id = ? AND hours_id = ?', [$tid, $h['id']]);
        db()->query('UPDATE ticket_sla_policies SET hours_id = NULL WHERE tenant_id = ? AND hours_id = ?', [$tid, $h['id']]);
        db()->query('DELETE FROM ticket_hours WHERE id = ?', [$h['id']]);
        Hours::flush();
        Audit::log('tickets.hours_deleted', "Διαγραφή ωραρίου «{$h['name']}»");
        Session::toast('success', 'Το ωράριο διαγράφηκε. Τμήματα και πολιτικές που το χρησιμοποιούσαν παίρνουν το προεπιλεγμένο.');
        redirect('/settings/tickets/hours');
    }

    public function saveSla(string $id = '0'): void
    {
        $this->guard();
        $tid = $this->tid();
        $p = (int) $id ? (db()->first('SELECT * FROM ticket_sla_policies WHERE id = ? AND tenant_id = ?', [(int) $id, $tid]) ?? abort(404)) : null;
        $data = $this->validate(['name' => 'required|max:120', 'description' => 'nullable|max:500', 'hours_id' => 'nullable|integer']);
        $targets = [];
        foreach ((array) input('targets', []) as $prio => $vals) {
            $prio = (string) $prio;
            if ($prio !== '*' && !Lists::one('priorities', (int) $prio)) {
                continue;
            }
            $row = [];
            foreach (array_keys(Sla::TARGETS) as $k) {
                $min = self::parseDuration((string) ($vals[$k] ?? ''));
                if ($min === null) {
                    $this->failWith('targets', 'Μη έγκυρη διάρκεια «' . (string) $vals[$k] . '». Γράψτε π.χ. 30m, 4h, 1d 4h ή σκέτα λεπτά.');
                }
                if ($min) {
                    $row[$k] = $min;
                }
            }
            if ($row) {
                $targets[$prio] = $row;
            }
        }
        if (!$targets) {
            $this->failWith('targets', 'Ορίστε τουλάχιστον έναν στόχο χρόνου.');
        }
        $escalations = [];
        foreach ((array) (json_decode((string) input('escalations', '[]'), true) ?: []) as $esc) {
            $k = (string) ($esc['target'] ?? '');
            $min = self::parseDuration((string) ($esc['after'] ?? '0'));
            if (!isset(Sla::TARGETS[$k]) || $min === null) {
                continue;
            }
            $actions = Rules::cleanActions($esc['actions'] ?? []);
            if (!$actions) {
                continue;
            }
            $escalations[] = ['target' => $k, 'minutes' => ($esc['when'] ?? 'after') === 'before' ? -$min : $min, 'actions' => $actions];
            if (count($escalations) >= 10) {
                break;
            }
        }
        $row = [
            'name' => $data['name'], 'description' => $data['description'] ?: null,
            'conditions' => json_encode(Rules::cleanConditions((string) input('conditions', '[]')), JSON_UNESCAPED_UNICODE),
            'targets' => json_encode($targets), 'business_hours' => input('business_hours') === '1' ? 1 : 0,
            'hours_id' => !empty($data['hours_id']) && Hours::find((int) $data['hours_id'], $tid) ? (int) $data['hours_id'] : null,
            'escalations' => json_encode($escalations, JSON_UNESCAPED_UNICODE), 'active' => input('active') === '1' ? 1 : 0, 'updated_at' => now(),
        ];
        if ($p) {
            db()->update('ticket_sla_policies', $row, 'id = ?', [$p['id']]);
        } else {
            db()->insert('ticket_sla_policies', $row + ['tenant_id' => $tid, 'sort' => (int) db()->value('SELECT COALESCE(MAX(sort), 0) + 1 FROM ticket_sla_policies WHERE tenant_id = ?', [$tid]), 'created_at' => now()]);
        }
        Audit::log($p ? 'tickets.sla_updated' : 'tickets.sla_created', ($p ? 'Αλλαγή' : 'Νέα') . " πολιτική SLA «{$row['name']}»");
        Session::toast('success', 'Η πολιτική SLA αποθηκεύτηκε. Ισχύει για νέα tickets και όσα αλλάζουν προτεραιότητα ή τμήμα.');
        redirect('/settings/tickets/hours#sla');
    }

    public function deleteSla(string $id): void
    {
        $this->guard();
        $tid = $this->tid();
        $p = db()->first('SELECT * FROM ticket_sla_policies WHERE id = ? AND tenant_id = ?', [(int) $id, $tid]) ?? abort(404);
        $used = (int) db()->value('SELECT COUNT(*) FROM tickets WHERE sla_policy_id = ? AND deleted_at IS NULL', [$p['id']]);
        if ($used) {
            db()->update('ticket_sla_policies', ['active' => 0, 'updated_at' => now()], 'id = ?', [$p['id']]);
            Session::toast('info', "Η πολιτική χρησιμοποιείται σε {$used} tickets: απενεργοποιήθηκε αντί να διαγραφεί.");
        } else {
            db()->query('DELETE FROM ticket_sla_policies WHERE id = ?', [$p['id']]);
            Session::toast('success', 'Η πολιτική διαγράφηκε.');
        }
        Audit::log('tickets.sla_deleted', "Διαγραφή πολιτικής SLA «{$p['name']}»");
        redirect('/settings/tickets/hours#sla');
    }

    public function sortSla(): void
    {
        $this->guard();
        $this->sortRows('ticket_sla_policies');
    }

    private function sortRows(string $table): void
    {
        $i = 0;
        foreach (array_map('intval', (array) input('ids', [])) as $rid) {
            db()->query("UPDATE {$table} SET sort = ? WHERE id = ? AND tenant_id = ?", [++$i, $rid, $this->tid()]);
        }
        json(['ok' => true]);
    }

    // ================================================================== κανόνες

    public function rules(): void
    {
        $this->guard();
        $tid = $this->tid();
        $rules = db()->all('SELECT * FROM ticket_rules WHERE tenant_id = ? ORDER BY event, sort, id', [$tid]);
        view('tickets/settings/rules', ['section' => 'rules', 'title' => 'Κανόνες δρομολόγησης', 'rules' => $rules, 'schema' => Rules::schema($tid)]);
    }

    public function saveRule(string $id = '0'): void
    {
        $this->guard();
        $tid = $this->tid();
        $r = (int) $id ? (db()->first('SELECT * FROM ticket_rules WHERE id = ? AND tenant_id = ?', [(int) $id, $tid]) ?? abort(404)) : null;
        $data = $this->validate(['name' => 'required|max:120', 'event' => 'required|in:' . implode(',', array_keys(Rules::EVENTS))]);
        $conds = Rules::cleanConditions((string) input('conditions', '[]'));
        $actions = Rules::cleanActions((string) input('actions', '[]'));
        if (!$actions) {
            $this->failWith('actions', 'Προσθέστε τουλάχιστον μία ενέργεια.');
        }
        if ($data['event'] === 'updated' && !$conds) {
            $this->failWith('conditions', 'Οι κανόνες «Αλλαγή ticket» χρειάζονται τουλάχιστον μία συνθήκη (π.χ. «Άλλαξε το πεδίο»), ώστε να μην τρέχουν σε κάθε αλλαγή.');
        }
        $row = [
            'name' => $data['name'], 'event' => $data['event'], 'match_all' => input('match_all', '1') === '1' ? 1 : 0,
            'conditions' => json_encode($conds, JSON_UNESCAPED_UNICODE), 'actions' => json_encode($actions, JSON_UNESCAPED_UNICODE),
            'stop' => input('stop') === '1' ? 1 : 0, 'active' => input('active') === '1' ? 1 : 0, 'updated_at' => now(),
        ];
        if ($r) {
            db()->update('ticket_rules', $row, 'id = ?', [$r['id']]);
        } else {
            db()->insert('ticket_rules', $row + ['tenant_id' => $tid, 'sort' => (int) db()->value('SELECT COALESCE(MAX(sort), 0) + 1 FROM ticket_rules WHERE tenant_id = ?', [$tid]), 'created_at' => now()]);
        }
        Audit::log($r ? 'tickets.rule_updated' : 'tickets.rule_created', ($r ? 'Αλλαγή' : 'Νέος') . " κανόνας «{$row['name']}»");
        Session::toast('success', 'Ο κανόνας αποθηκεύτηκε.');
        redirect('/settings/tickets/rules');
    }

    public function deleteRule(string $id): void
    {
        $this->guard();
        $r = db()->first('SELECT * FROM ticket_rules WHERE id = ? AND tenant_id = ?', [(int) $id, $this->tid()]) ?? abort(404);
        db()->query('DELETE FROM ticket_rules WHERE id = ?', [$r['id']]);
        Audit::log('tickets.rule_deleted', "Διαγραφή κανόνα «{$r['name']}»");
        Session::toast('success', 'Ο κανόνας διαγράφηκε.');
        redirect('/settings/tickets/rules');
    }

    public function sortRules(): void
    {
        $this->guard();
        $this->sortRows('ticket_rules');
    }

    // ================================================================== macros

    public function macros(): void
    {
        $this->guard();
        $tid = $this->tid();
        $macros = db()->all('SELECT m.*, u.name AS owner_name FROM ticket_macros m LEFT JOIN users u ON u.id = m.owner_id WHERE m.tenant_id = ? ORDER BY m.sort, m.name', [$tid]);
        view('tickets/settings/macros', ['section' => 'macros', 'title' => 'Macros', 'macros' => $macros, 'schema' => Rules::schema($tid)]);
    }

    public function saveMacro(string $id = '0'): void
    {
        $this->guard();
        $tid = $this->tid();
        $m = (int) $id ? (db()->first('SELECT * FROM ticket_macros WHERE id = ? AND tenant_id = ?', [(int) $id, $tid]) ?? abort(404)) : null;
        $data = $this->validate([
            'name' => 'required|max:120', 'scope' => 'required|in:' . implode(',', array_keys(Macros::SCOPES)),
            'department_id' => 'nullable|integer', 'owner_id' => 'nullable|integer', 'body' => 'nullable|max:20000',
        ]);
        $actions = Rules::cleanActions((string) input('actions', '[]'));
        if (trim((string) ($data['body'] ?? '')) === '' && !$actions) {
            $this->failWith('body', 'Γράψτε κείμενο ή προσθέστε ενέργειες.');
        }
        $dept = $data['scope'] === 'department' && !empty($data['department_id']) && Lists::one('departments', (int) $data['department_id']) ? (int) $data['department_id'] : null;
        if ($data['scope'] === 'department' && !$dept) {
            $this->failWith('department_id', 'Επιλέξτε τμήμα.');
        }
        $owner = null;
        if ($data['scope'] === 'personal') {
            $owner = in_array((int) ($data['owner_id'] ?? 0), array_map('intval', array_column(tenant_members(), 'id')), true) ? (int) $data['owner_id'] : $this->userId();
        }
        $row = [
            'name' => $data['name'], 'scope' => $data['scope'], 'department_id' => $dept, 'owner_id' => $owner,
            'body' => trim((string) ($data['body'] ?? '')) ?: null, 'actions' => json_encode($actions, JSON_UNESCAPED_UNICODE),
            'active' => input('active') === '1' ? 1 : 0, 'updated_at' => now(),
        ];
        if ($m) {
            db()->update('ticket_macros', $row, 'id = ?', [$m['id']]);
        } else {
            db()->insert('ticket_macros', $row + ['tenant_id' => $tid, 'sort' => (int) db()->value('SELECT COALESCE(MAX(sort), 0) + 1 FROM ticket_macros WHERE tenant_id = ?', [$tid]), 'created_at' => now()]);
        }
        Audit::log($m ? 'tickets.macro_updated' : 'tickets.macro_created', ($m ? 'Αλλαγή' : 'Νέο') . " macro «{$row['name']}»");
        $bad = \App\Tickets\Vars::unknown((string) ($data['body'] ?? ''), $tid);
        Session::toast($bad ? 'error' : 'success', 'Το macro αποθηκεύτηκε.' . ($bad ? ' Άγνωστες μεταβλητές (θα μείνουν κενές): {{' . implode('}}, {{', $bad) . '}}' : ''));
        redirect('/settings/tickets/macros');
    }

    public function deleteMacro(string $id): void
    {
        $this->guard();
        $m = db()->first('SELECT * FROM ticket_macros WHERE id = ? AND tenant_id = ?', [(int) $id, $this->tid()]) ?? abort(404);
        db()->query('DELETE FROM ticket_macros WHERE id = ?', [$m['id']]);
        Audit::log('tickets.macro_deleted', "Διαγραφή macro «{$m['name']}»");
        Session::toast('success', 'Το macro διαγράφηκε.');
        redirect('/settings/tickets/macros');
    }

    public function sortMacros(): void
    {
        $this->guard();
        $this->sortRows('ticket_macros');
    }

    private function failWith(string $field, string $message): never
    {
        Session::flash('_errors', [$field => $message]);
        Session::flash('_old', $_POST);
        Session::toast('error', strip_tags($message));
        back();
        exit;
    }
}
