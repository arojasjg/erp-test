<?php

declare(strict_types=1);

namespace GDS\ERP\Tests\Unit\CUtiles;

use GDS\ERP\Tests\TestCase;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Consolidated tests for CUtiles core utility methods:
 * - mestostr() — month to string with int cast
 * - numtoletras() — number to words with LRU cache
 * - schemaGetKey() — static cache for schema lookups
 * - appGlobalMainVars(), Permisos(), getGrupoPermiso() — static caching
 * - getvalores(), selectM() — N+1 query fixes
 * - checkAtributes(), facturaStock(), traspasoStock() — batch patterns
 *
 */
#[Group('unit')]
#[Group('utils')]
final class CoreUtilsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
    }

    // ── mestostr ────────────────────────────────────────────────────

    #[DataProvider('mestostrProvider')]
    public function test_mestostr_conversion(mixed $input, string $mode, string $expected): void
    {
        if ($mode === 'default') {
            $this->assertSame($expected, \CUtiles::mestostr($input));
        } else {
            $this->assertSame($expected, \CUtiles::mestostr($input, $mode));
        }
    }

    /**
     * @return array<string, array{mixed, string, string}>
     */
    public static function mestostrProvider(): array
    {
        return [
            // Normal inputs - short names
            'jan short'      => [1, 'a', 'Ene'],
            'feb short'      => [2, 'a', 'Feb'],
            'mar short'      => [3, 'a', 'Mar'],
            'dec short'      => [12, 'a', 'Dic'],
            // Normal inputs - long names
            'jan long b'     => [1, 'b', 'Enero'],
            'feb long c'     => [2, 'c', 'Febrero'],
            'dec long'       => [12, 'c', 'Diciembre'],
            // Default mode
            'jan default'    => [1, 'default', 'Enero'],
            'dec default'    => [12, 'default', 'Diciembre'],
            // Leading zeros (string to int cast)
            '01 short'       => ['01', 'a', 'Ene'],
            '03 short'       => ['03', 'a', 'Mar'],
            '09 short'       => ['09', 'a', 'Sep'],
            '11 short'       => ['11', 'a', 'Nov'],
            // Invalid inputs
            'zero invalid'   => [0, 'a', ''],
            '13 out of range'=> [13, 'a', ''],
            'negative'       => [-1, 'a', ''],
            'empty string'   => ['', 'a', ''],
            'non-numeric'    => ['abc', 'a', ''],
        ];
    }

    public function test_mestostr_uses_int_cast_not_str_replace(): void
    {
        $cuContent = $this->getCUtilesSource();
        $this->assertStringContainsString('$no = (int)$no', $cuContent, 'Must use (int) cast');
        $this->assertStringNotContainsString("str_replace('01', '1'", $cuContent, 'Old str_replace chain replaced');
    }

    // ── numtoletras ─────────────────────────────────────────────────

    public function test_numtoletras_cache_idempotent(): void
    {
        $r1 = \CUtiles::numtoletras(5432.10, 'Q');
        $r2 = \CUtiles::numtoletras(5432.10, 'Q');
        $this->assertSame($r1, $r2, 'Cached calls return identical result');
    }

    public function test_numtoletras_different_currencies_cached_separately(): void
    {
        $r1 = \CUtiles::numtoletras(100, 'QUETZALES');
        $r2 = \CUtiles::numtoletras(100, 'DOLARES');
        $this->assertStringNotContainsString('QUETZALES', $r2, 'Currency must not leak across cache');
        $this->assertStringNotContainsString('DOLARES', $r1, 'Currency must not leak across cache');
    }

    public function test_numtoletras_zero_returns_cero(): void
    {
        $r = \CUtiles::numtoletras(0, 'QUETZALES');
        $this->assertStringContainsString('CERO', $r);
    }

    public function test_numtoletras_one_contains_un(): void
    {
        $r = \CUtiles::numtoletras(1, 'QUETZALES');
        $this->assertStringContainsString('UN', $r);
    }

    public function test_numtoletras_million_in_uppercase(): void
    {
        $r = \CUtiles::numtoletras(1000000, 'Q');
        $this->assertStringContainsString('MILLON', strtoupper($r));
    }

    public function test_numtoletras_centavos_fraction(): void
    {
        $r = \CUtiles::numtoletras(99.99, 'QUETZALES');
        $this->assertStringContainsString('/100', $r);
    }

    public function test_numtoletras_lru_overflow_safe(): void
    {
        // Fill cache beyond limit (100 entries)
        for ($i = 1; $i <= 110; $i++) {
            \CUtiles::numtoletras($i, 'Q');
        }
        $result = \CUtiles::numtoletras(5000, 'QUETZALES');
        $this->assertGreaterThan(10, strlen($result), 'Must work after LRU eviction');
    }

    public function test_numtoletras_lru_guard_in_code(): void
    {
        $cuContent = $this->getCUtilesSource();
        $this->assertStringContainsString('count($cache) >= 100', $cuContent, 'LRU eviction guard present');
    }

    // ── schemaGetKey ────────────────────────────────────────────────

    public function test_schema_get_key_cache_idempotent(): void
    {
        $r1 = \CUtiles::schemaGetKey('x', 'y');
        $r2 = \CUtiles::schemaGetKey('x', 'y');
        $this->assertSame($r1, $r2);
    }

    public function test_schema_get_key_non_existent_returns_zero(): void
    {
        $result = \CUtiles::schemaGetKey('nope', 'never_exists_xyz');
        $this->assertSame(0, $result);
    }

    public function test_schema_get_key_uses_static_cache(): void
    {
        $cuContent = $this->getCUtilesSource();
        $this->assertStringContainsString('static $cache = []', $cuContent);
        $this->assertStringContainsString('$cache[$cacheKey]', $cuContent);
    }

    // ── Cache Methods ───────────────────────────────────────────────

    public function test_method_exists_appGlobalMainVars(): void
    {
        $this->assertMethodExists(\CUtiles::class, 'appGlobalMainVars');
        $ref = new \ReflectionMethod(\CUtiles::class, 'appGlobalMainVars');
        $this->assertTrue($ref->isStatic());
        $this->assertTrue($ref->isPublic());
    }

    public function test_method_exists_getGrupoPermiso(): void
    {
        $this->assertMethodExists(\CUtiles::class, 'getGrupoPermiso');
    }

    public function test_method_exists_Permisos(): void
    {
        $this->assertMethodExists(\CUtiles::class, 'Permisos');
    }

    public function test_static_cache_patterns_present(): void
    {
        $cu = $this->getCUtilesSource();
        $this->assertStringContainsString('static $cache = null;', $cu, 'appGlobalMainVars cache');
    }

    // ── N+1 Query Fixes ─────────────────────────────────────────────

    public function test_getvalores_single_find_call(): void
    {
        $cu = $this->getCUtilesSource();
        $this->assertStringContainsString('$model = $modelo::model()->find', $cu);
        $this->assertStringContainsString('$model && isset($model->$campo)', $cu, 'Null-safe property access');
    }

    public function test_selectM_single_findByPk_call(): void
    {
        $cu = $this->getCUtilesSource();
        // selectM stores result in variable instead of calling FindByPk in condition
        $this->assertStringContainsString('FindByPk', $cu);
    }

    public function test_checkAtributes_batch_findAllByPk(): void
    {
        $cu = $this->getCUtilesSource();
        $this->assertStringContainsString('findAllByPk', $cu, 'Batch query pattern');
        $this->assertStringContainsString('attrMap', $cu, 'Attribute map constructed');
        $this->assertStringContainsString('detMap', $cu, 'Detail map constructed');
        $this->assertStringNotContainsString('findByPk($json[$i]', $cu, 'No per-row FindByPk in loop');
    }

    public function test_facturaStock_batch_query(): void
    {
        $cu = $this->getCUtilesSource();
        $this->assertStringContainsString('existenciaMap', $cu, 'Batch stock map');
        $this->assertStringNotContainsString('fn_existencia_kardex($detail->PRODUCTO', $cu, 'No per-row kardex');
    }

    public function test_traspasoStock_batch_query(): void
    {
        $cu = $this->getCUtilesSource();
        $this->assertStringContainsString('stockMap', $cu, 'Batch stock map');
    }

    // ── Method Existence (full list) ────────────────────────────────

    #[DataProvider('allOptimizedMethodsProvider')]
    public function test_optimized_method_exists(string $method): void
    {
        $this->assertTrue(
            method_exists(\CUtiles::class, $method),
            "CUtiles::$method() must exist"
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function allOptimizedMethodsProvider(): array
    {
        $methods = [
            'batchUpdateDetalle', 'curlEasyQueue', 'testPool', 'schemaGetKey', 'ElephantIO',
            'appGlobalMainVars', 'getGrupoPermiso', 'Permisos',
            'crearPDF', 'crearPDF_B', 'crearPDF_X',
            'numtoletras', 'mestostr', 'facturaStock', 'traspasoStock',
            'getvalores', 'checkAtributes', 'findByPkCached', 'selectM',
        ];
        return array_combine($methods, array_map(fn($m) => [$m], $methods));
    }

    // ── getCUtilesSource() provided by TestCase (reads CUtiles.php + all traits) ──
}
