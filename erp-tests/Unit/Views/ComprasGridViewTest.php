<?php

declare(strict_types=1);

namespace GDS\ERP\Tests\Unit\Views;

use GDS\ERP\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Verifies compras_grid.php fixes:
 * - $current_year must be defined BEFORE the if/else block (not inside else)
 * - $execution_time must be defined BEFORE the if/else block
 * - Variables used in HTML must always be initialized
 *
 * Bug fixed: $current_year was defined only inside the `else` block of
 * `if (!$corp || $corp <= 0)`, causing "Undefined variable $current_year"
 * when $corp was 0/null (no corporacion set).
 */
#[Group('unit')]
#[Group('views')]
#[Group('regression')]
final class ComprasGridViewTest extends TestCase
{
    private static string $viewPath;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$viewPath = self::$protectedDir . '/views/dash/compras_grid.php';
    }

    // ── File exists ──────────────────────────────────────────────────

    public function test_compras_grid_view_exists(): void
    {
        $this->assertFileExists(self::$viewPath);
    }

    // ── Fix 5: $current_year defined before if/else ──────────────────

    public function test_current_year_is_defined_before_conditional(): void
    {
        $content = file_get_contents(self::$viewPath);

        // $current_year = date('Y'); must appear OUTSIDE and BEFORE the else block
        // Pattern: find `$current_year = date('Y')` and verify it's NOT inside `} else {`

        $lines = explode("\n", $content);
        $currentYearLine = -1;
        $ifLine = -1;
        $elseLine = -1;

        foreach ($lines as $i => $line) {
            $lineNum = $i + 1;
            if (str_contains($line, '$current_year = date(\'Y\')')) {
                $currentYearLine = $lineNum;
            }
            if (preg_match('/^\s*if\s*\(\s*!\$corp/', $line)) {
                $ifLine = $lineNum;
            }
            if (preg_match('/^\s*\}\s*else\s*\{/', $line)) {
                $elseLine = $lineNum;
            }
        }

        $this->assertGreaterThan(0, $currentYearLine, '$current_year = date(\'Y\') must exist in the view');

        // $current_year must be defined BEFORE the if block (not inside else)
        if ($ifLine > 0) {
            $this->assertLessThan(
                $ifLine,
                $currentYearLine,
                "\$current_year must be defined BEFORE the `if (!\$corp)` block (line $ifLine), "
                . "but it's at line $currentYearLine"
            );
        }

        // It must NOT be inside the else block
        if ($elseLine > 0) {
            $this->assertLessThan(
                $elseLine,
                $currentYearLine,
                "\$current_year must NOT be inside the else block (line $elseLine)"
            );
        }
    }

    // ── Fix 5: $execution_time defined before conditional ────────────

    public function test_execution_time_is_defined_before_conditional(): void
    {
        $content = file_get_contents(self::$viewPath);

        $lines = explode("\n", $content);
        $execTimeLine = -1;
        $ifLine = -1;

        foreach ($lines as $i => $line) {
            $lineNum = $i + 1;
            if (str_contains($line, '$execution_time = 0')) {
                $execTimeLine = $lineNum;
            }
            if (preg_match('/^\s*if\s*\(\s*!\$corp/', $line)) {
                $ifLine = $lineNum;
            }
        }

        $this->assertGreaterThan(0, $execTimeLine, '$execution_time = 0 must exist');

        if ($ifLine > 0) {
            $this->assertLessThan(
                $ifLine,
                $execTimeLine,
                "\$execution_time must be defined BEFORE the if block"
            );
        }
    }

    // ── All variables used in HTML are defined ───────────────────────

    #[DataProvider('requiredVariablesProvider')]
    public function test_required_variables_are_initialized(string $varName): void
    {
        $content = file_get_contents(self::$viewPath);

        // Extract PHP blocks and find variable assignments
        $varPattern = '/\$' . preg_quote($varName, '/') . '\s*=/';

        $this->assertMatchesRegularExpression(
            $varPattern,
            $content,
            "\$$varName must be assigned a value somewhere in the view"
        );

        // Additionally, verify the variable is initialized BEFORE first use
        $firstUse = $this->findFirstUseLine($content, $varName);
        $firstInit = $this->findFirstAssignLine($content, $varName);

        if ($firstUse > 0 && $firstInit > 0) {
            $this->assertLessThanOrEqual(
                $firstUse,
                $firstInit,
                "\$$varName must be initialized (line $firstInit) before first use (line $firstUse)"
            );
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function requiredVariablesProvider(): array
    {
        return [
            'current_year'       => ['current_year'],
            'compras_raw'        => ['compras_raw'],
            'total_compras_year' => ['total_compras_year'],
            'total_impuestos_year' => ['total_impuestos_year'],
            'execution_time'     => ['execution_time'],
        ];
    }

    // ── Syntax check ─────────────────────────────────────────────────

    public function test_compras_grid_view_has_valid_syntax(): void
    {
        $this->assertValidPhpSyntax(self::$viewPath);
    }

    // ── Helpers ──────────────────────────────────────────────────────

    private function findFirstUseLine(string $content, string $varName): int
    {
        $lines = explode("\n", $content);
        foreach ($lines as $i => $line) {
            // Skip lines that are assignments
            if (preg_match('/\$' . preg_quote($varName, '/') . '\s*=/', $line)) {
                continue;
            }
            // Detect usage of $varName in expressions (not assignments)
            if (preg_match('/\$' . preg_quote($varName, '/') . '[^=]/', $line)) {
                return $i + 1;
            }
        }
        return -1;
    }

    private function findFirstAssignLine(string $content, string $varName): int
    {
        $lines = explode("\n", $content);
        foreach ($lines as $i => $line) {
            if (preg_match('/\$' . preg_quote($varName, '/') . '\s*=/', $line)) {
                return $i + 1;
            }
        }
        return -1;
    }
}
