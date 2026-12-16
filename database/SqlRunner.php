<?php
declare(strict_types=1);

/**
 * Εκτέλεση αρχείων .sql με PDO, ίδια σε MariaDB και MySQL 8.
 *
 * Τα αρχεία χρησιμοποιούν σύνταξη MariaDB για να ξανατρέχουν χωρίς σφάλμα:
 *   ALTER TABLE t ADD COLUMN IF NOT EXISTS c ...
 *   ALTER TABLE t ADD INDEX IF NOT EXISTS i (...)
 *   CREATE INDEX IF NOT EXISTS i ON t (...)
 * Η MySQL δεν την υποστηρίζει: εκεί ελέγχεται πρώτα το information_schema και η εντολή
 * εκτελείται χωρίς το «IF NOT EXISTS» μόνο όταν η στήλη / το ευρετήριο λείπει.
 */
final class SqlRunner
{
    private bool $mariadb;

    public function __construct(private PDO $pdo)
    {
        $this->mariadb = stripos((string) $pdo->query('SELECT VERSION()')->fetchColumn(), 'mariadb') !== false;
    }

    public function runFile(string $path): int
    {
        $sql = (string) file_get_contents($path);
        $sql = preg_replace('/^\s*--.*$/m', '', $sql);
        $n = 0;
        foreach (preg_split('/;\s*$/m', (string) $sql) as $statement) {
            if (trim($statement) !== '') {
                $this->run(trim($statement));
                $n++;
            }
        }
        return $n;
    }

    public function run(string $statement): void
    {
        if (!$this->mariadb) {
            $statement = $this->portable($statement);
            if ($statement === null) {
                return; // υπάρχει ήδη
            }
        }
        $this->pdo->exec($statement);
    }

    /** MySQL: μετατροπή των «IF NOT EXISTS» της MariaDB (null = δεν χρειάζεται εκτέλεση) */
    private function portable(string $s): ?string
    {
        if (preg_match('/^ALTER\s+TABLE\s+`?(\w+)`?\s+ADD\s+COLUMN\s+IF\s+NOT\s+EXISTS\s+`?(\w+)`?/i', $s, $m)) {
            return $this->hasColumn($m[1], $m[2]) ? null : preg_replace('/ADD\s+COLUMN\s+IF\s+NOT\s+EXISTS/i', 'ADD COLUMN', $s, 1);
        }
        if (preg_match('/^ALTER\s+TABLE\s+`?(\w+)`?\s+ADD\s+(?:INDEX|KEY)\s+IF\s+NOT\s+EXISTS\s+`?(\w+)`?/i', $s, $m)) {
            return $this->hasIndex($m[1], $m[2]) ? null : preg_replace('/ADD\s+(INDEX|KEY)\s+IF\s+NOT\s+EXISTS/i', 'ADD $1', $s, 1);
        }
        if (preg_match('/^CREATE\s+INDEX\s+IF\s+NOT\s+EXISTS\s+`?(\w+)`?\s+ON\s+`?(\w+)`?/i', $s, $m)) {
            return $this->hasIndex($m[2], $m[1]) ? null : preg_replace('/CREATE\s+INDEX\s+IF\s+NOT\s+EXISTS/i', 'CREATE INDEX', $s, 1);
        }
        return $s;
    }

    private function hasColumn(string $table, string $column): bool
    {
        $q = $this->pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
        $q->execute([$table, $column]);
        return (int) $q->fetchColumn() > 0;
    }

    private function hasIndex(string $table, string $index): bool
    {
        $q = $this->pdo->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?');
        $q->execute([$table, $index]);
        return (int) $q->fetchColumn() > 0;
    }
}
