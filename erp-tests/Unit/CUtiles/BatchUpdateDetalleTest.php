<?php

declare(strict_types=1);

namespace GDS\ERP\Tests\Unit\CUtiles;

use GDS\ERP\Tests\TestCase;
use GDS\ERP\Tests\Traits\DatabaseTestTrait;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Comprehensive tests for CUtiles::batchUpdateDetalle().
 *
 * Covers all previously duplicated tests from comprehensive_test.php,
 * deep_test.php, optimization_test.php, final_test.php, mega_test.php,
 * ultra_test.php, and CUtilesOptimizationTest.php in one clean suite.
 *
 */
#[Group('unit')]
#[Group('batch')]
final class BatchUpdateDetalleTest extends TestCase
{
    use DatabaseTestTrait;

    protected function setUp(): void
    {
        parent::setUp();
        self::$testTable = 'erp_test_bd';
        $this->createDb();
        $this->createDetailTestTable();
    }

    protected function tearDown(): void
    {
        $this->cleanPost(array_keys($_POST));
        $this->dropDetailTestTable();
        parent::tearDown();
    }

    // ── Method Signature ────────────────────────────────────────────

    public function test_method_exists(): void
    {
        $this->assertMethodExists(\CUtiles::class, 'batchUpdateDetalle');
    }

    public function test_method_is_public_static(): void
    {
        $ref = new \ReflectionMethod(\CUtiles::class, 'batchUpdateDetalle');
        $this->assertTrue($ref->isPublic(), 'batchUpdateDetalle must be public');
        $this->assertTrue($ref->isStatic(), 'batchUpdateDetalle must be static');
    }

    public function test_has_6_parameters_with_correct_defaults(): void
    {
        $ref = new \ReflectionMethod(\CUtiles::class, 'batchUpdateDetalle');
        $params = $ref->getParameters();

        $this->assertCount(6, $params);
        $this->assertSame('detalleTable', $params[0]->getName());
        $this->assertSame('fkColumn', $params[1]->getName());
        $this->assertSame('masterId', $params[2]->getName());
        $this->assertSame('postPrefix', $params[3]->getName());
        $this->assertSame('field', $params[4]->getName());
        $this->assertSame('CAMPO', $params[4]->getDefaultValue(), 'Default field must be CAMPO');
        $this->assertSame('db', $params[5]->getName());
    }

    // ── Basic Functionality ─────────────────────────────────────────

    public function test_single_row_update_default_field(): void
    {
        $this->resetDetailTestTable();
        $this->seedDetailRows(3, 10);

        $_POST['x_1'] = 'UpdatedValue';
        $updated = \CUtiles::batchUpdateDetalle(static::$testTable, 'FK', 10, 'x_');

        $this->assertSame(1, $updated);
        $this->assertSame('UpdatedValue', $this->getTestValue(1));
        $this->assertNull($this->getTestValue(2), 'Row 2 should be untouched');
        $this->assertNull($this->getTestValue(3), 'Row 3 should be untouched');
    }

    public function test_multi_row_all_matched(): void
    {
        $this->resetDetailTestTable();
        $this->seedDetailRows(5, 20);

        $_POST['x_1'] = 'A';
        $_POST['x_2'] = 'B';
        $_POST['x_3'] = 'C';
        $_POST['x_4'] = 'D';
        $_POST['x_5'] = 'E';

        $updated = \CUtiles::batchUpdateDetalle(static::$testTable, 'FK', 20, 'x_');

        $this->assertSame(5, $updated);
        for ($i = 1; $i <= 5; $i++) {
            $this->assertSame(chr(64 + $i), $this->getTestValue($i));
        }
    }

    public function test_partial_post_only_matching_rows_updated(): void
    {
        $this->resetDetailTestTable();
        $this->seedDetailRows(5, 30);

        $_POST['x_2'] = 'B';
        $_POST['x_4'] = 'D';

        $updated = \CUtiles::batchUpdateDetalle(static::$testTable, 'FK', 30, 'x_');

        $this->assertSame(2, $updated);
        $this->assertNull($this->getTestValue(1), 'Row 1 should still be NULL');
        $this->assertSame('B', $this->getTestValue(2));
        $this->assertNull($this->getTestValue(3));
        $this->assertSame('D', $this->getTestValue(4));
        $this->assertNull($this->getTestValue(5));
    }

    public function test_empty_post_returns_zero(): void
    {
        $this->resetDetailTestTable();
        $this->seedDetailRows(3, 40);

        $updated = \CUtiles::batchUpdateDetalle(static::$testTable, 'FK', 40, 'x_');

        $this->assertSame(0, $updated);
    }

    public function test_non_existent_master_returns_zero(): void
    {
        $updated = \CUtiles::batchUpdateDetalle(static::$testTable, 'FK', 99999, 'x_');
        $this->assertSame(0, $updated);
    }

    public function test_non_matching_prefix_returns_zero(): void
    {
        $this->resetDetailTestTable();
        $this->seedDetailRows(3, 50);

        $_POST['other_1'] = 'ignored';
        $updated = \CUtiles::batchUpdateDetalle(static::$testTable, 'FK', 50, 'x_');

        $this->assertSame(0, $updated);
    }

    // ── Custom Field Name ───────────────────────────────────────────

    public function test_custom_field_column(): void
    {
        $this->resetDetailTestTable();
        $this->db->createCommand("INSERT INTO " . static::$testTable . " (FK, CAMPO, CAMPO2) VALUES (60, NULL, NULL)")->execute();

        $_POST['y_1'] = 'custom_value';
        $updated = \CUtiles::batchUpdateDetalle(static::$testTable, 'FK', 60, 'y_', 'CAMPO2');

        $this->assertSame(1, $updated);
        $this->assertSame('custom_value', $this->getTestValue(1, 'CAMPO2'));
        $this->assertNull($this->getTestValue(1, 'CAMPO'), 'Default field should be untouched');
    }

    // ── SQL Injection Protection ────────────────────────────────────

    public function test_sql_injection_single_quote_and_semicolon(): void
    {
        $this->resetDetailTestTable();
        $this->seedDetailRows(1, 70);

        $injection = "val'; DROP TABLE " . static::$testTable . "--";
        $_POST['x_1'] = $injection;

        $updated = \CUtiles::batchUpdateDetalle(static::$testTable, 'FK', 70, 'x_');

        $this->assertSame(1, $updated, 'Should still update 1 row');
        $this->assertSame($injection, $this->getTestValue(1), 'Special chars must be preserved exactly');
        $this->assertGreaterThan(0, $this->countTestRows(), 'Table must NOT be dropped');
    }

    public function test_sql_injection_double_quote_and_backslash(): void
    {
        $this->resetDetailTestTable();
        $this->seedDetailRows(1, 71);

        $injection = 'a"\\b';
        $_POST['x_1'] = $injection;

        $updated = \CUtiles::batchUpdateDetalle(static::$testTable, 'FK', 71, 'x_');

        $this->assertSame(1, $updated);
        $this->assertSame($injection, $this->getTestValue(1));
    }

    public function test_unicode_characters_preserved(): void
    {
        $this->resetDetailTestTable();
        $this->seedDetailRows(1, 72);

        $unicode = 'Héllø Wörld 日本語 ñ €';
        $_POST['x_1'] = $unicode;

        $updated = \CUtiles::batchUpdateDetalle(static::$testTable, 'FK', 72, 'x_');

        $this->assertSame(1, $updated);
        $this->assertSame($unicode, $this->getTestValue(1));
    }

    // ── Edge Cases ──────────────────────────────────────────────────

    public function test_empty_string_post_skipped(): void
    {
        $this->resetDetailTestTable();
        $this->db->createCommand("INSERT INTO " . static::$testTable . " (FK, CAMPO) VALUES (80, 'existing_value')")->execute();

        $_POST['x_1'] = '';
        $updated = \CUtiles::batchUpdateDetalle(static::$testTable, 'FK', 80, 'x_');

        $this->assertSame(0, $updated, 'Empty string should be ignored');
        $this->assertSame('existing_value', $this->getTestValue(1), 'Existing value must persist');
    }

    public function test_zero_string_treated_as_non_empty(): void
    {
        $this->resetDetailTestTable();
        $this->seedDetailRows(1, 81);

        $_POST['x_1'] = '0';
        $updated = \CUtiles::batchUpdateDetalle(static::$testTable, 'FK', 81, 'x_');

        $this->assertSame(1, $updated, '"0" is a valid non-empty string');
        $this->assertSame('0', $this->getTestValue(1));
    }

    public function test_mixed_empty_and_valid_post(): void
    {
        $this->resetDetailTestTable();
        $this->seedDetailRows(5, 82);

        $_POST['x_1'] = '';
        $_POST['x_2'] = 'valid';
        $_POST['x_3'] = '';
        $_POST['x_4'] = 'valid2';
        $_POST['x_5'] = '';

        $updated = \CUtiles::batchUpdateDetalle(static::$testTable, 'FK', 82, 'x_');

        $this->assertSame(2, $updated, 'Only 2 non-empty values');
        $this->assertNull($this->getTestValue(1));
        $this->assertSame('valid', $this->getTestValue(2));
        $this->assertNull($this->getTestValue(3));
        $this->assertSame('valid2', $this->getTestValue(4));
        $this->assertNull($this->getTestValue(5));
    }

    public function test_numeric_values(): void
    {
        $this->resetDetailTestTable();
        $this->seedDetailRows(1, 83);

        $_POST['x_1'] = '12345';
        $updated = \CUtiles::batchUpdateDetalle(static::$testTable, 'FK', 83, 'x_');

        $this->assertSame(1, $updated);
        $this->assertSame('12345', $this->getTestValue(1));
    }

    public function test_large_batch_50_rows(): void
    {
        $this->resetDetailTestTable();
        $this->seedDetailRows(50, 84);

        for ($i = 1; $i <= 50; $i++) {
            $_POST['x_' . $i] = 'V' . $i;
        }

        $updated = \CUtiles::batchUpdateDetalle(static::$testTable, 'FK', 84, 'x_');

        $this->assertSame(50, $updated);
        $this->assertSame('V1', $this->getTestValue(1));
        $this->assertSame('V25', $this->getTestValue(25));
        $this->assertSame('V50', $this->getTestValue(50));
    }

    public function test_non_matching_prefix_ignored_while_matching_processed(): void
    {
        $this->resetDetailTestTable();
        $this->seedDetailRows(1, 85);

        $_POST['other_1'] = 'shouldBeIgnored';
        $_POST['x_1'] = 'correct';

        $updated = \CUtiles::batchUpdateDetalle(static::$testTable, 'FK', 85, 'x_');

        $this->assertSame(1, $updated);
        $this->assertSame('correct', $this->getTestValue(1));
    }

    // ── Data Provider: SQL Injection Patterns ───────────────────────

    #[DataProvider('sqlInjectionProvider')]
    public function test_various_sql_injection_patterns(string $payload, string $label): void
    {
        $this->resetDetailTestTable();
        $this->seedDetailRows(1, 90);

        $_POST['x_1'] = $payload;
        $updated = \CUtiles::batchUpdateDetalle(static::$testTable, 'FK', 90, 'x_');

        $this->assertSame(1, $updated, "Update should succeed for: $label");
        $this->assertSame($payload, $this->getTestValue(1), "Value must be preserved for: $label");
        $this->assertGreaterThan(0, $this->countTestRows(), "Table integrity: $label");
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function sqlInjectionProvider(): array
    {
        return [
            'single quote'          => ["O'Reilly", "O'Reilly"],
            'double quote'          => ['say "hello"', 'say "hello"'],
            'backslash'             => ['path\to\file', 'path\to\file'],
            'semicolon'             => ['val; DELETE FROM users', 'val; DELETE FROM users'],
            'SQL comment'           => ['val--comment', 'val--comment'],
            'multiline injection'   => ["val'\nOR 1=1\n--", "val'\nOR 1=1\n--"],
            'null byte'             => ["val\0hidden", "val\0hidden"],
            'Unicode escape'        => ['val\u0027', 'val\u0027'],
            'pipe and ampersand'    => ['val | ls & rm', 'val | ls & rm'],
        ];
    }
}
