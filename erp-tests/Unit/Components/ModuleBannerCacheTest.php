<?php

declare(strict_types=1);

namespace GDS\ERP\Tests\Unit\Components;

use GDS\ERP\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Module picker / banner: cache keys and active highlight must follow
 * the current module so two different modules (e.g. two tabs) do not
 * share stale highlighted tiles.
 *
 * Converted from module_banner_cache_test.php (standalone) to PHPUnit.
 */
#[Group('unit')]
#[Group('cache')]
#[Group('modules')]
final class ModuleBannerCacheTest extends TestCase
{
    /** @var array<int, array<string, mixed>> */
    private static array $fixtureMods;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        // Load component under test
        require_once self::$protectedDir . '/components/ErpLayoutModuloCache.php';

        self::$fixtureMods = [
            ['ID' => 5,  'NOMBRE' => 'CLIENTES',      'ICONO' => 'fad fa-users'],
            ['ID' => 22, 'NOMBRE' => 'CONTABILIDAD',   'ICONO' => 'fad fa-calculator'],
            ['ID' => 8,  'NOMBRE' => 'BANCOS',         'ICONO' => 'fad fa-bank'],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();
        \Yii::app()->session->open();
    }

    // ── Cache key: per-module isolation ────────────────────────────

    public function test_session_key_banner_differs_for_different_modules(): void
    {
        $k5 = \ErpLayoutModuloCache::sessionKeyBanner(100, 1, 0, 'es', 5);
        $k22 = \ErpLayoutModuloCache::sessionKeyBanner(100, 1, 0, 'es', 22);

        $this->assertStringContainsString('_m5', $k5, 'Key must encode active module 5');
        $this->assertStringContainsString('_m22', $k22, 'Key must encode active module 22');
        $this->assertNotSame($k5, $k22, 'Keys for different modules must differ');
    }

    public function test_session_key_banner_normalizes_string_module_id_to_int(): void
    {
        $k = \ErpLayoutModuloCache::sessionKeyBanner(1, 0, 1, 'en', '07');

        $this->assertStringContainsString('_m7', $k, 'String "07" must normalize to 7 in key');
        $this->assertStringNotContainsString('_m0', $k, 'Should not be m0');
        $this->assertStringNotContainsString('_m07', $k, 'No literal _m07');
    }

    // ── HTML: exactly one active tile ──────────────────────────────

    #[DataProvider('activeModuleProvider')]
    public function test_exactly_one_active_tile_per_module(int $activeId, string $expectedName): void
    {
        $html = $this->buildModBannerHtml(self::$fixtureMods, $activeId);

        $this->assertSame(1, $this->countActiveClass($html), 'Exactly one erp-mod-active class expected');
        $this->assertTrue($this->activeTileIsModulo($html, $activeId), "Active tile must be modulo $activeId");

        // Verify other modules are NOT active
        foreach (self::$fixtureMods as $mod) {
            if ((int) $mod['ID'] !== $activeId) {
                $this->assertTrue(
                    $this->activeTileIsNotModulo($html, (int) $mod['ID']),
                    "Modulo {$mod['ID']} must NOT be active when active=$activeId"
                );
            }
        }
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function activeModuleProvider(): array
    {
        return [
            'CLIENTES (5)'    => [5,  'CLIENTES'],
            'CONTABILIDAD (22)' => [22, 'CONTABILIDAD'],
            'BANCOS (8)'      => [8,  'BANCOS'],
        ];
    }

    public function test_two_simulated_loads_each_keep_their_highlight(): void
    {
        $html5 = $this->buildModBannerHtml(self::$fixtureMods, 5);
        $html22 = $this->buildModBannerHtml(self::$fixtureMods, 22);

        $this->assertNotSame($html5, $html22, 'HTML for different modules must differ');
        $this->assertSame(1, $this->countActiveClass($html5));
        $this->assertSame(1, $this->countActiveClass($html22));

        $this->assertTrue(
            $this->activeTileIsModulo($html5, 5) && $this->activeTileIsNotModulo($html5, 22),
            'Load A: highlight 5 only'
        );
        $this->assertTrue(
            $this->activeTileIsModulo($html22, 22) && $this->activeTileIsNotModulo($html22, 5),
            'Load B: highlight 22 only'
        );
    }

    // ── Session cache: per-module isolation ────────────────────────

    public function test_set_banner_html_under_two_keys_stores_distinct_highlights(): void
    {
        $usr = 200;
        $emp = 3;
        $admin = 0;
        $lang = 'es';

        $html5 = $this->buildModBannerHtml(self::$fixtureMods, 5);
        $html22 = $this->buildModBannerHtml(self::$fixtureMods, 22);

        $key5 = \ErpLayoutModuloCache::sessionKeyBanner($usr, $emp, $admin, $lang, 5);
        $key22 = \ErpLayoutModuloCache::sessionKeyBanner($usr, $emp, $admin, $lang, 22);

        \ErpLayoutModuloCache::setBannerHtml($key5, $html5);
        \ErpLayoutModuloCache::setBannerHtml($key22, $html22);

        $got5 = \ErpLayoutModuloCache::getBannerHtml($key5);
        $got22 = \ErpLayoutModuloCache::getBannerHtml($key22);

        $this->assertSame($html5, $got5, 'Roundtrip modulo 5');
        $this->assertSame($html22, $got22, 'Roundtrip modulo 22');

        $this->assertSame(1, $this->countActiveClass($got5));
        $this->assertSame(1, $this->countActiveClass($got22));

        $this->assertTrue(
            $this->activeTileIsModulo($got5, 5) && $this->activeTileIsNotModulo($got5, 22),
            'Cache key m5 keeps highlight on 5'
        );
        $this->assertTrue(
            $this->activeTileIsModulo($got22, 22) && $this->activeTileIsNotModulo($got22, 5),
            'Cache key m22 keeps highlight on 22'
        );
    }

    public function test_wrong_key_does_not_return_other_module_cached_html(): void
    {
        $usr = 201;
        $key5 = \ErpLayoutModuloCache::sessionKeyBanner($usr, 0, 1, 'es', 5);
        $key7 = \ErpLayoutModuloCache::sessionKeyBanner($usr, 0, 1, 'es', 7);

        $html5 = $this->buildModBannerHtml(self::$fixtureMods, 5);
        \ErpLayoutModuloCache::setBannerHtml($key5, $html5);

        $miss = \ErpLayoutModuloCache::getBannerHtml($key7);

        $this->assertTrue(
            $miss === null || $miss === '',
            'Cache miss for key7 must return null or empty string'
        );
    }

    // ── Layout contract (regression) ───────────────────────────────

    public function test_main_layout_passes_idmod_to_session_key_banner(): void
    {
        $main = self::$protectedDir . '/views/layouts/main.php';
        $this->assertFileExists($main);

        $c = file_get_contents($main);
        $this->assertStringContainsString(
            'ErpLayoutModuloCache::sessionKeyBanner($usr, $emp_tmp, Yii::app()->user->isAdmin(), Yii::app()->getLanguage(), $idmod)',
            $c,
            'Banner key must include $idmod for per-module highlight'
        );
    }

    // ── Sidebar module list key ────────────────────────────────────

    public function test_session_key_sidebar_mods_does_not_vary_by_module_id(): void
    {
        $a = \ErpLayoutModuloCache::sessionKeySidebarMods(10, 0, 'es');
        $b = \ErpLayoutModuloCache::sessionKeySidebarMods(10, 0, 'es');
        $this->assertSame($a, $b, 'Sidebar keys must be idempotent (shared list)');
    }

    public function test_session_key_sidebar_mods_does_not_include_module_id(): void
    {
        $a = \ErpLayoutModuloCache::sessionKeySidebarMods(10, 0, 'es');
        // Sidebar key has format like "erp_mod_sidebar_rows_10_0_es"
        // Must NOT embed a module-specific suffix like _m5 or _m22
        $this->assertDoesNotMatchRegularExpression(
            '/_m\d+/',
            $a,
            'Sidebar key must NOT embed a module-specific ID like _m5'
        );
    }

    // ── Component class exists ─────────────────────────────────────

    public function test_erp_layout_modulo_cache_class_exists(): void
    {
        $this->assertTrue(
            class_exists('ErpLayoutModuloCache'),
            'ErpLayoutModuloCache component must be available'
        );
    }

    public function test_session_key_methods_are_public_static(): void
    {
        $ref = new \ReflectionMethod(\ErpLayoutModuloCache::class, 'sessionKeyBanner');
        $this->assertTrue($ref->isPublic());
        $this->assertTrue($ref->isStatic());
    }

    // ── Helper Methods (mirror main.php layout logic) ──────────────

    /**
     * Build the module banner HTML chunk, mirroring main.php's logic.
     *
     * @param array<int, array<string, mixed>> $mods
     */
    private function buildModBannerHtml(array $mods, int|string $activeId): string
    {
        $bu = '/erp';
        $html = '';
        $_curModIdBanner = (int) $activeId;

        foreach ($mods as $mod) {
            $isActive = ((int) $mod['ID'] === $_curModIdBanner);
            $itemClass = $isActive ? 'erp-mod-item erp-mod-active' : 'erp-mod-item';

            $html .= "<a href='$bu/?modulo={$mod['ID']}' class='$itemClass' data-nombre='test'>"
                . "<i class='{$mod['ICONO']}'></i>"
                . "<span>{$mod['NOMBRE']}</span>"
                . '</a>';
        }

        return $html;
    }

    private function countActiveClass(string $html): int
    {
        return substr_count($html, 'erp-mod-active');
    }

    private function activeTileIsModulo(string $html, int $moduleId): bool
    {
        return (bool) preg_match(
            "#<a\\s+href='[^']*\\?modulo={$moduleId}'[^>]*class='[^']*erp-mod-active#",
            $html
        );
    }

    private function activeTileIsNotModulo(string $html, int $moduleId): bool
    {
        return !preg_match(
            "#<a\\s+href='[^']*\\?modulo={$moduleId}'[^>]*class='[^']*erp-mod-active#",
            $html
        );
    }
}
