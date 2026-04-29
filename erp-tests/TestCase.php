<?php

declare(strict_types=1);

namespace GDS\ERP\Tests;

use PHPUnit\Framework\TestCase as PHPUnitTestCase;

/**
 * Base TestCase for all ERP tests.
 *
 * Bootstraps Yii application with SQLite in-memory database
 * and loads CUtiles helper for all test classes.
 *
 * Usage:
 *   class MyTest extends TestCase { ... }
 */
abstract class TestCase extends PHPUnitTestCase
{
    /**
     * Absolute path to ERP protected/ directory.
     */
    protected static string $protectedDir;

    /**
     * Absolute path to GDS5 framework directory.
     */
    protected static string $gds5Dir;

    /**
     * DB connection instance.
     * Subclasses should call createDb() to initialize.
     */
    protected ?\CDbConnection $db = null;

    /**
     * Initialise Yii application once per class.
     *
     * bootstrap_test.php already ran (phpunit bootstrap), so we just
     * read paths from globals it set.
     */
    public static function setUpBeforeClass(): void
    {
        // bootstrap_test.php sets these globals
        self::$protectedDir = $GLOBALS['__ERP_BASE'] ?? dirname(__DIR__, 1);
        self::$gds5Dir      = $GLOBALS['__GDS5_DIR'] ?? (dirname(dirname(self::$protectedDir)) . '/GDS5');
    }

    /**
     * Default test empresa: ID 45, "Empresa Demo", CORPORACION 38.
     * Override with setUpBeforeClass if different context needed.
     */
    protected static function testEmpresaId(): int
    {
        return (int) ($GLOBALS['__TEST_EMPRESA_ID'] ?? 45);
    }

    protected static function testEmpresaNombre(): string
    {
        return $GLOBALS['__TEST_EMPRESA_NOMBRE'] ?? 'Empresa Demo';
    }

    protected static function testCorpId(): int
    {
        return (int) ($GLOBALS['__TEST_CORP_ID'] ?? 38);
    }

    /**
     * Override in subclasses that need a real DB connection.
     * Creates a fresh SQLite in-memory database.
     */
    protected function createDb(): \CDbConnection
    {
        if ($this->db !== null) {
            return $this->db;
        }

        $this->db = new \CDbConnection('sqlite::memory:');
        $this->db->setActive(true);
        \Yii::app()->setComponent('db', $this->db);

        return $this->db;
    }

    /**
     * Clean up database component after each test.
     */
    protected function tearDown(): void
    {
        $this->db = null;
        parent::tearDown();
    }

    // ── Custom Assertions ───────────────────────────────────────────

    /**
     * Assert $haystack contains $needle.
     */
    protected function assertStringContains(string $needle, string $haystack, string $message = ''): void
    {
        $this->assertStringContainsString($needle, $haystack, $message);
    }

    /**
     * Assert $haystack does NOT contain $needle.
     */
    protected function assertStringNotContains(string $needle, string $haystack, string $message = ''): void
    {
        $this->assertStringNotContainsString($needle, $haystack, $message);
    }

    /**
     * Assert value is >= $min (shortcut for built-in).
     */
    protected function assertGte($min, $actual, string $message = ''): void
    {
        $this->assertGreaterThanOrEqual($min, $actual, $message);
    }

    /**
     * Assert method exists on class/object.
     */
    protected function assertMethodExists(object|string $class, string $method, string $message = ''): void
    {
        $this->assertTrue(
            method_exists($class, $method),
            $message ?: "Method $method should exist on " . (is_object($class) ? get_class($class) : $class)
        );
    }

    /**
     * Assert file parses without PHP syntax errors.
     */
    protected function assertValidPhpSyntax(string $filePath, string $message = ''): void
    {
        $filePath = realpath($filePath) ?: $filePath;
        $output = [];
        $code = 0;
        exec(PHP_BINARY . ' -l ' . escapeshellarg($filePath) . ' 2>&1', $output, $code);
        $this->assertSame(
            0,
            $code,
            $message ?: "PHP syntax error in " . basename($filePath) . ': ' . implode("\n", $output)
        );
    }

    /**
     * Assert a file content matches all given patterns.
     *
     * @param string $filePath Path to the file to check
     * @param array<string, bool> $patterns key=needle, value=true→must contain, false→must NOT contain
     */
    protected function assertFilePatterns(string $filePath, array $patterns, string $message = ''): void
    {
        $content = file_get_contents($filePath);
        foreach ($patterns as $needle => $mustContain) {
            if ($mustContain) {
                $this->assertStringContainsString(
                    $needle,
                    $content,
                    $message ?: basename($filePath) . " must contain '$needle'"
                );
            } else {
                $this->assertStringNotContainsString(
                    $needle,
                    $content,
                    $message ?: basename($filePath) . " must NOT contain '$needle'"
                );
            }
        }
    }

    /**
     * Cached concatenated source of CUtiles.php + all extracted trait files.
     *
     * After the CUtiles split (monolithic → class skeleton + 15 traits),
     * content-string assertions need to search across all files, not just
     * the main CUtiles.php skeleton.
     */
    private static string $cuSourceAll = '';

    protected function getCUtilesSource(): string
    {
        if (self::$cuSourceAll === '') {
            $baseDir = self::$gds5Dir . '/framework/web/helpers/';
            self::$cuSourceAll = file_get_contents($baseDir . 'CUtiles.php');
            $traitDir = $baseDir . 'CUtilesIncludes/traits/';
            $files = glob($traitDir . '*.php');
            if ($files !== false) {
                foreach ($files as $file) {
                    self::$cuSourceAll .= "\n" . file_get_contents($file);
                }
            }
        }
        return self::$cuSourceAll;
    }
}
