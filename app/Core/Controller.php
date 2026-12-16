<?php
declare(strict_types=1);

namespace App\Core;

abstract class Controller
{
    /** Επικύρωση· σε αποτυχία επιστρέφει πίσω με errors/old input (ή JSON 422) */
    protected function validate(array $rules, ?array $data = null): array
    {
        $data ??= $_POST;
        $v = new Validator($data, $rules);
        if ($v->fails()) {
            if (is_ajax()) {
                json(['errors' => $v->errors()], 422);
            }
            Session::flash('_errors', $v->errors());
            Session::flash('_old', array_diff_key($data, array_flip(['password', 'password_confirmation', 'current_password', '_token'])));
            Session::toast('error', 'Ελέγξτε τα πεδία της φόρμας.');
            back();
        }
        return $v->validated();
    }

    protected function authorize(string $permission): void
    {
        if (!can($permission)) {
            abort(403);
        }
    }

    protected function user(): array
    {
        return Auth::user() ?? abort(401);
    }

    protected function userId(): int
    {
        return (int) $this->user()['id'];
    }

    /**
     * @param string $from  "FROM ... WHERE ..." (χωρίς ORDER/LIMIT)
     */
    protected function paginate(string $from, array $params, string $select, string $order, int $perPage = 15): array
    {
        $perPage = max(5, min(100, $perPage));
        $total = (int) db()->value("SELECT COUNT(*) {$from}", $params);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($pages, (int) input('page', 1)));
        $offset = ($page - 1) * $perPage;
        $items = db()->all("SELECT {$select} {$from} ORDER BY {$order} LIMIT {$perPage} OFFSET {$offset}", $params);

        return compact('items', 'total', 'page', 'pages', 'perPage');
    }

    protected function csv(string $filename, array $header, iterable $rows): never
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // BOM για σωστά ελληνικά στο Excel
        fputcsv($out, $header, ';');
        foreach ($rows as $row) {
            // Προστασία από CSV/formula injection
            $row = array_map(static fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v, $row);
            fputcsv($out, $row, ';');
        }
        fclose($out);
        exit;
    }
}
