<?php
declare(strict_types=1);

namespace App\Controllers\Crm;

use App\Core\Controller;
use App\Core\Session;
use App\Core\Tenant;
use App\Core\Validator;
use App\Crm\CustomFields;
use App\Crm\Scope;

/**
 * Βάση για όλους τους controllers του CRM.
 *  - Κάθε query ΠΡΕΠΕΙ να φιλτράρει με tenant_id = $this->tid()
 *  - Η ορατότητα (own/team/all) εφαρμόζεται με $this->scope('alias.owner_id')
 */
abstract class CrmController extends Controller
{
    protected function tid(): int
    {
        return (int) (Tenant::id() ?? abort(409, 'Δεν έχει επιλεγεί οργανισμός.'));
    }

    /** @return array{0: string, 1: array} */
    protected function scope(string $column, ?string $alt = null): array
    {
        return Scope::sql($column, $alt);
    }

    /**
     * Εύρεση εγγραφής του τρέχοντος οργανισμού με έλεγχο ορατότητας. 404 αν δεν βρεθεί / δεν επιτρέπεται.
     */
    protected function findScoped(string $table, int $id, ?string $ownerCol = 'owner_id', bool $softDelete = true, ?string $altCol = null): array
    {
        $row = db()->first(
            "SELECT * FROM `{$table}` WHERE id = ? AND tenant_id = ?" . ($softDelete ? ' AND deleted_at IS NULL' : ''),
            [$id, $this->tid()]
        );
        if (!$row || ($ownerCol && !Scope::canSee($row[$ownerCol] ?? null, $altCol ? ($row[$altCol] ?? null) : null))) {
            abort(404, 'Η εγγραφή δεν βρέθηκε ή δεν έχετε πρόσβαση.');
        }
        return $row;
    }

    /** Επικύρωση πεδίων + custom fields μαζί. Τα custom fields επιστρέφονται στο κλειδί '_cf'. */
    protected function validateWithFields(array $rules, string $entity): array
    {
        $v = new Validator($_POST, $rules);
        $v->fails();
        $cfInput = is_array($_POST['cf'] ?? null) ? $_POST['cf'] : [];
        $errors = $v->errors() + CustomFields::validate($entity, $cfInput);
        if ($errors) {
            if (is_ajax()) {
                json(['errors' => $errors], 422);
            }
            Session::flash('_errors', $errors);
            Session::flash('_old', array_diff_key($_POST, ['_token' => 1]));
            Session::toast('error', 'Ελέγξτε τα πεδία της φόρμας.');
            back();
        }
        return $v->validated() + ['_cf' => $cfInput];
    }

    /** Έλεγχος ότι ένας χρήστης είναι μέλος του οργανισμού (για owner/assigned) */
    protected function memberOrNull(mixed $userId): ?int
    {
        $id = (int) $userId;
        return $id > 0 && Tenant::isMember($id, $this->tid()) ? $id : null;
    }

    /** Έλεγχος ότι μια συσχετισμένη εγγραφή ανήκει στον οργανισμό */
    protected function relatedOrNull(string $table, mixed $id): ?int
    {
        $id = (int) $id;
        return $id > 0 && db()->value("SELECT 1 FROM `{$table}` WHERE id = ? AND tenant_id = ?", [$id, $this->tid()]) ? $id : null;
    }

    protected function nullIfEmpty(array $data): array
    {
        return array_map(static fn ($v) => is_string($v) && trim($v) === '' ? null : $v, $data);
    }

    /** Υποκατάστημα μόνο αν ανήκει στον πελάτη της εγγραφής (αλλιώς null) */
    protected function branchOf(?int $companyId, mixed $branchId): ?int
    {
        $branchId = (int) $branchId;
        if (!$companyId || !$branchId) {
            return null;
        }
        $ok = db()->value(
            'SELECT 1 FROM crm_branches WHERE id = ? AND tenant_id = ? AND company_id = ? AND deleted_at IS NULL',
            [$branchId, $this->tid(), $companyId]
        );
        return $ok ? $branchId : null;
    }

    /** Υποκαταστήματα πελάτη για τη λίστα της φόρμας */
    protected function companyBranches(int $companyId): array
    {
        return db()->all(
            'SELECT id, name, trade_name, city, is_headquarters, active FROM crm_branches
             WHERE tenant_id = ? AND company_id = ? AND deleted_at IS NULL ORDER BY is_headquarters DESC, name',
            [$this->tid(), $companyId]
        );
    }
}
