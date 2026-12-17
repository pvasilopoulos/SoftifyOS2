<?php
declare(strict_types=1);

namespace App\Tickets;

use App\Core\Audit;
use RuntimeException;

/**
 * Macros: έτοιμες απαντήσεις με μεταβλητές και προαιρετικές ενέργειες (κατάσταση, προτεραιότητα, ανάθεση…).
 * Εμβέλεια: global (όλοι), department (μέλη τμήματος), personal (μόνο ο ιδιοκτήτης).
 */
final class Macros
{
    public const SCOPES = ['global' => 'Όλος ο οργανισμός', 'department' => 'Τμήμα', 'personal' => 'Προσωπικό'];

    /** Macros διαθέσιμα σε έναν χρήστη για ένα ticket */
    public static function forTicket(array $t, int $uid): array
    {
        $depts = Tickets::myDepartments($uid);
        $rows = db()->all("SELECT * FROM ticket_macros WHERE tenant_id = ? AND active = 1
            AND (scope = 'global' OR (scope = 'personal' AND owner_id = ?) OR (scope = 'department' AND (department_id = ? OR department_id IN (" . ($depts ? implode(',', array_map('intval', $depts)) : '0') . '))))
            ORDER BY sort, name', [$t['tenant_id'], $uid, (int) $t['department_id']]);
        return $rows;
    }

    public static function find(int $id, array $t, int $uid): ?array
    {
        foreach (self::forTicket($t, $uid) as $m) {
            if ((int) $m['id'] === $id) {
                return $m;
            }
        }
        return null;
    }

    /** Κείμενο macro σε HTML, με τις μεταβλητές του ticket και του συνεργάτη */
    public static function renderBody(string $body, array $t, int $uid): string
    {
        $vars = array_map('strval', Templates::vars($t, $uid));
        $html = '';
        foreach (preg_split("/\n{2,}/", trim(str_replace("\r", '', $body))) ?: [] as $p) {
            if ($p === '') {
                continue;
            }
            $p = e(strtr($p, $vars));
            $p = (string) preg_replace('#(https?://[^\s<]+)#', '<a href="$1">$1</a>', $p);
            $html .= '<p>' . nl2br($p, false) . '</p>';
        }
        return $html;
    }

    /**
     * Εφαρμογή: επιστρέφει [html κειμένου, αλλαγές]. Οι ενέργειες τηρούν τους ελέγχους κλεισίματος (μη system).
     * @throws RuntimeException όταν μια ενέργεια δεν επιτρέπεται (π.χ. κλείσιμο χωρίς αιτία)
     */
    public static function apply(array $m, array $t, int $uid): array
    {
        $html = trim((string) $m['body']) !== '' ? self::renderBody((string) $m['body'], $t, $uid) : '';
        $actions = Rules::cleanActions(json_decode((string) $m['actions'], true) ?: []);
        $changes = [];
        if ($actions) {
            // πρώτα ο έλεγχος κλεισίματος, ώστε να μην εφαρμοστεί τίποτα μισό
            $status = null;
            foreach ($actions as $a) {
                if ($a['a'] === 'status_id') {
                    $status = (int) $a['v'];
                }
            }
            if ($status && ($msg = Tickets::closeBlocker($t, ['status_id' => $status]))) {
                throw new RuntimeException($msg);
            }
            $changes = Rules::run($t, $actions, 'Macro «' . $m['name'] . '»', $uid, false);
        }
        db()->query('UPDATE ticket_macros SET uses = uses + 1 WHERE id = ?', [$m['id']]);
        Tickets::event((int) $t['id'], 'macro', null, null, mb_substr((string) $m['name'], 0, 190), $uid);
        Audit::log('tickets.macro_applied', "Macro «{$m['name']}» στο {$t['number']}", 'ticket', (int) $t['id'], ['macro_id' => (int) $m['id']], $uid);
        return [$html, $changes];
    }
}
