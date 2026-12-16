<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOStatement;
use Throwable;

final class Database
{
    public readonly PDO $pdo;

    public function __construct(array $c)
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $c['host'],
            (int) ($c['port'] ?? 3306),
            $c['name'],
            $c['charset'] ?? 'utf8mb4'
        );
        $this->pdo = new PDO($dsn, $c['user'], $c['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        // Ίδια ζώνη ώρας με την PHP ώστε NOW()/DEFAULT CURRENT_TIMESTAMP να συμφωνούν
        $this->pdo->exec("SET time_zone = '" . date('P') . "'");
    }

    public function query(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(array_values($params));
        return $stmt;
    }

    public function first(string $sql, array $params = []): ?array
    {
        $row = $this->query($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public function all(string $sql, array $params = []): array
    {
        return $this->query($sql, $params)->fetchAll();
    }

    public function value(string $sql, array $params = []): mixed
    {
        $v = $this->query($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    public function insert(string $table, array $data): int
    {
        $cols = array_map(static fn ($c) => "`{$c}`", array_keys($data));
        $sql = sprintf(
            'INSERT INTO `%s` (%s) VALUES (%s)',
            $table,
            implode(', ', $cols),
            implode(', ', array_fill(0, count($data), '?'))
        );
        $this->query($sql, array_values($data));
        $id = (int) $this->pdo->lastInsertId();
        if (Audit::watches($table) && ($id || isset($data['id']))) {
            Audit::captured('insert', $table, [], $data, $id ?: null);
        }
        return $id;
    }

    public function update(string $table, array $data, string $where, array $params = []): int
    {
        // Για την καταγραφή ενεργειών: οι τιμές πριν την αλλαγή
        $before = Audit::watches($table) ? $this->beforeRows($table, $where, $params) : null;
        $set = implode(', ', array_map(static fn ($c) => "`{$c}` = ?", array_keys($data)));
        $n = $this->query("UPDATE `{$table}` SET {$set} WHERE {$where}", [...array_values($data), ...$params])->rowCount();
        if ($before) {
            Audit::captured('update', $table, $before, $data);
        }
        return $n;
    }

    public function delete(string $table, string $where, array $params = []): int
    {
        $before = Audit::watches($table) ? $this->beforeRows($table, $where, $params) : null;
        $n = $this->query("DELETE FROM `{$table}` WHERE {$where}", $params)->rowCount();
        if ($before && $n) {
            Audit::captured('delete', $table, $before);
        }
        return $n;
    }

    private function beforeRows(string $table, string $where, array $params): ?array
    {
        try {
            return $this->all("SELECT * FROM `{$table}` WHERE {$where} LIMIT 301", $params);
        } catch (Throwable) {
            return null;
        }
    }

    /** Placeholders για IN (...) */
    public static function in(array $values): string
    {
        return implode(',', array_fill(0, max(1, count($values)), '?'));
    }

    public function transaction(callable $fn): mixed
    {
        $auditSnapshot = Audit::snapshot();
        $this->pdo->beginTransaction();
        try {
            $result = $fn($this);
            $this->pdo->commit();
            return $result;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            Audit::restore($auditSnapshot); // αλλαγές που αναιρέθηκαν δεν καταγράφονται
            throw $e;
        }
    }
}
