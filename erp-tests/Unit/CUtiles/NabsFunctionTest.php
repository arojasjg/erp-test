<?php

declare(strict_types=1);

namespace GDS\ERP\Tests\Unit\CUtiles;

use GDS\ERP\Tests\TestCase;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Verifies the nabs() global helper function (null-safe abs wrapper).
 *
 * Bug fixed: DashController called nabs() before CUtiles.php was loaded,
 * causing "Call to undefined function nabs()". The fix ensures CUtiles
 * is imported before the function is called, AND these tests verify
 * the function's correctness.
 *
 */
#[Group('unit')]
#[Group('cutiles')]
#[Group('regression')]
final class NabsFunctionTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        // bootstrap_test.php already loads CUtiles.php via require_once.
        // Verify it was loaded (nabs() must exist).
    }

    // ── nabs() function existence ────────────────────────────────────

    public function test_nabs_function_exists_after_bootstrap(): void
    {
        $this->assertTrue(
            function_exists('nabs'),
            'nabs() must be defined after bootstrap_test.php loads CUtiles.php'
        );
    }

    // ── nabs() value tests ───────────────────────────────────────────

    #[DataProvider('nabsProvider')]
    public function test_nabs_returns_absolute_value($input, float $expected): void
    {
        $result = nabs($input);
        $this->assertSame($expected, $result, "nabs(" . var_export($input, true) . ") should return $expected");
    }

    /**
     * @return array<string, array{mixed, float}>
     */
    public static function nabsProvider(): array
    {
        return [
            'null'            => [null,     0.0],
            'zero'            => [0,        0.0],
            'zero_float'      => [0.0,      0.0],
            'positive_int'    => [42,       42.0],
            'positive_float'  => [42.5,     42.5],
            'negative_int'    => [-99,      99.0],
            'negative_float'  => [-99.75,   99.75],
            'string_number'   => ['-15.3',  15.3], // float cast
            'string_empty'    => ['',       0.0],   // (float)'' == 0.0
            'string_non_num'  => ['abc',    0.0],   // (float)'abc' == 0.0
            'boolean_true'    => [true,     1.0],
            'boolean_false'   => [false,    0.0],
            'very_small_neg'  => [-0.0001,  0.0001],
            'large_number'    => [-999999999, 999999999.0],
        ];
    }

    // ── Type stability ───────────────────────────────────────────────

    public function test_nabs_always_returns_float(): void
    {
        $this->assertIsFloat(nabs(0));
        $this->assertIsFloat(nabs(42));
        $this->assertIsFloat(nabs(-42));
        $this->assertIsFloat(nabs(null));
    }

    // ── Controller-level: verify DashController imports CUtiles ─────

    public function test_dash_controller_ensures_nabs_loadable(): void
    {
        $path = self::$protectedDir . '/controllers/DashController.php';
        $this->assertFileExists($path);

        $content = file_get_contents($path);

        $this->assertStringContainsString(
            'Yii::import(\'system.web.helpers.CUtiles\', true)',
            $content,
            'DashController must import CUtiles before using nabs()'
        );
    }
}
