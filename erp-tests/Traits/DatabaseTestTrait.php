<?php

declare(strict_types=1);

namespace GDS\ERP\Tests\Traits;

/**
 * Trait for tests that need SQLite tables for batchUpdateDetalle testing.
 *
 * Provides standard setup/teardown for detail tables.
 */
trait DatabaseTestTrait
{
    /**
     * Default test table name.
     */
    protected static string $testTable = 'erp_test_detail';

    /**
     * Create the standard test table.
     *
     * Table: erp_test_detail (ID PK AUTOINCREMENT, FK INTEGER, CAMPO TEXT, CAMPO2 TEXT)
     */
    protected function createDetailTestTable(): void
    {
        $db = $this->createDb();
        $db->createCommand("DROP TABLE IF EXISTS " . static::$testTable)->execute();
        $db->createCommand("
            CREATE TABLE " . static::$testTable . " (
                ID INTEGER PRIMARY KEY AUTOINCREMENT,
                FK INTEGER NOT NULL DEFAULT 0,
                CAMPO TEXT DEFAULT NULL,
                CAMPO2 TEXT DEFAULT NULL
            )
        ")->execute();
    }

    /**
     * Drop the test table.
     */
    protected function dropDetailTestTable(): void
    {
        if ($this->db === null) {
            return;
        }
        try {
            $this->db->createCommand("DROP TABLE IF EXISTS " . static::$testTable)->execute();
        } catch (\Throwable $e) {
            // Table may not exist — ignore
        }
    }

    /**
     * Insert N rows linked to a master ID.
     *
     * @param int $count Number of rows to insert
     * @param int $fkValue FK value for all rows
     * @return int Number of rows inserted
     */
    protected function seedDetailRows(int $count = 5, int $fkValue = 1): int
    {
        $db = $this->createDb();
        for ($i = 0; $i < $count; $i++) {
            $db->createCommand("INSERT INTO " . static::$testTable . " (FK) VALUES (:fk)")
                ->bindValue(':fk', $fkValue, \PDO::PARAM_INT)
                ->execute();
        }
        return $count;
    }

    /**
     * Reset the test table (DELETE + reset autoincrement).
     */
    protected function resetDetailTestTable(): void
    {
        $db = $this->createDb();
        $db->createCommand("DELETE FROM " . static::$testTable)->execute();
        try {
            $db->createCommand("DELETE FROM sqlite_sequence WHERE name=:tbl")
                ->bindValue(':tbl', static::$testTable, \PDO::PARAM_STR)
                ->execute();
        } catch (\Throwable $e) {
            // sqlite_sequence may not exist — ignore
        }
    }

    /**
     * Get a value from the test table.
     *
     * @param int $id Row ID
     * @param string $field Column name (default: CAMPO)
     * @return mixed|null
     */
    protected function getTestValue(int $id, string $field = 'CAMPO'): mixed
    {
        return $this->db->createCommand("SELECT $field FROM " . static::$testTable . " WHERE ID=:id")
            ->bindValue(':id', $id, \PDO::PARAM_INT)
            ->queryScalar();
    }

    /**
     * Count rows in the test table.
     */
    protected function countTestRows(): int
    {
        return (int) $this->db->createCommand("SELECT COUNT(*) FROM " . static::$testTable)->queryScalar();
    }

    /**
     * Clean the global $_POST array.
     *
     * @param array<int, string> $keys Keys to unset
     */
    protected function cleanPost(array $keys): void
    {
        foreach ($keys as $key) {
            unset($_POST[$key]);
        }
    }
}
