<?php

declare(strict_types=1);

namespace GDS\ERP\Tests\Unit\Controllers;

use GDS\ERP\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Structural verification of all controller conversions and parallel
 * processing optimizations.
 *
 * Validates:
 * - 700+ controllers use batchUpdateDetalle
 * - No old SQL injection patterns remain
 * - Parallel processing in Egreso, Import controllers, Generar_reportes
 * - Session lock release in import controllers
 * - Views with parallel JS
 * - Framework optimizations (CDbCommand, CDbCache)
 */
#[Group('unit')]
#[Group('controllers')]
#[Group('structural')]
final class ControllerStructureTest extends TestCase
{
    private static string $ctrlDir;
    private static string $viewDir;
    private static string $gds5DbDir;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$ctrlDir = self::$protectedDir . '/controllers/';
        self::$viewDir = self::$protectedDir . '/views/';
        self::$gds5DbDir = self::$gds5Dir . '/framework/db/';
    }

    // ── Controller Counts ───────────────────────────────────────────

    public function test_total_active_controllers_exceeds_700(): void
    {
        $all = glob(self::$ctrlDir . '*.php');
        $active = array_filter($all, function ($f) {
            $name = basename($f);
            return !str_contains($name, 'BK') && !str_contains($name, 'copia') && !str_contains($name, 'Copyr');
        });
        $this->assertGreaterThanOrEqual(700, count($active), 'ERP must have at least 700 active controllers');
    }

    public function test_controllers_with_batch_update_detalle_exceeds_670(): void
    {
        $converted = 0;
        foreach (glob(self::$ctrlDir . '*Controller.php') as $f) {
            $b = basename($f);
            if (str_contains($b, 'BK') || str_contains($b, 'copia') || str_contains($b, 'Copyr')) continue;
            $c = file_get_contents($f);
            if (str_contains($c, 'batchUpdateDetalle')) $converted++;
        }
        $this->assertGreaterThanOrEqual(670, $converted, "Expected >=670, got $converted");
    }

    public function test_old_sql_injection_patterns_almost_eliminated(): void
    {
        $old = [];
        foreach (glob(self::$ctrlDir . '*Controller.php') as $f) {
            $b = basename($f);
            if (str_contains($b, 'BK') || str_contains($b, 'copia') || str_contains($b, 'Copyr')) continue;
            $c = file_get_contents($f);
            if (preg_match("/UPDATE\s+\S+\s+SET\s+CAMPO\s*=\s*'/", $c)) $old[] = $b;
        }
        $this->assertLessThanOrEqual(5, count($old), 'Old SQL injection patterns nearly eliminated');
    }

    // ── Specific Controller Checks ──────────────────────────────────

    #[DataProvider('batchConvertedControllerProvider')]
    public function test_controller_uses_batch_update_detalle_correctly(string $controller, string $table, string $fk, string $prefix): void
    {
        $path = self::$ctrlDir . $controller;
        $this->assertFileExists($path, "$controller must exist");
        $c = file_get_contents($path);

        $this->assertStringContainsString('batchUpdateDetalle', $c, "$controller must call batchUpdateDetalle");
        $this->assertStringNotContainsString(
            "UPDATE $table SET CAMPO = '",
            $c,
            "$controller must NOT have old SQL injection"
        );
    }

    /**
     * @return array<string, array{string, string, string, string}>
     */
    public static function batchConvertedControllerProvider(): array
    {
        return [
            'Compra'               => ['CompraController.php', 'detalle_de_compra', 'COMPRA', 'compra_'],
            'Facturacion'          => ['FacturacionController.php', 'detalle_de_facturacion', 'FACTURACION', 'facturacion_'],
            'Cliente'              => ['ClienteController.php', 'detalle_de_cliente', 'CLIENTE', 'cliente_'],
            'Partida'              => ['PartidaController.php', 'detalle_de_partida', 'PARTIDA', 'partida_'],
            'AjusteInventario'     => ['Ajuste_de_inventarioController.php', 'detalle_de_ajuste_de_inventario', 'AJUSTE_DE_INVENTARIO', 'ajuste_de_inventario_'],
            'EntradaInventario'    => ['Entrada_de_inventarioController.php', 'detalle_de_entrada_de_inventario', 'ENTRADA_DE_INVENTARIO', 'entrada_de_inventario_'],
            'LibroCompra'          => ['Libro_de_compraController.php', 'detalle_libro_de_compra', 'LIBRO_DE_COMPRA', 'libro_de_compra_'],
            'TraspasoInventario'   => ['Traspaso_de_inventarioController.php', 'detalle_de_traspaso_de_inventario', 'TRASPASO_DE_INVENTARIO', 'traspaso_de_inventario_'],
            'TomaInventario'       => ['Toma_de_inventarioController.php', 'detalle_de_toma_de_inventario', 'TOMA_DE_INVENTARIO', 'toma_de_inventario_'],
            'Establecimiento'      => ['EstablecimientoController.php', 'detalle_establecimiento', 'ESTABLECIMIENTO', 'establecimiento_'],
        ];
    }

    // ── Parallel Processing Controllers ─────────────────────────────

    public function test_egreso_controller_uses_pool_parallel(): void
    {
        $c = file_get_contents(self::$ctrlDir . 'Egreso_cuenta_bancariaController.php');
        $this->assertStringContainsString('testPool()', $c, 'Egreso: must use testPool');
        $this->assertStringContainsString('->concurrency(', $c, 'Egreso: must set concurrency');
        $this->assertStringContainsString('->add(', $c, 'Egreso: must use Pool->add()');
        $this->assertStringContainsString('->wait()', $c, 'Egreso: must wait for completion');
        $this->assertStringContainsString('new PDO', $c, 'Egreso: child processes need new PDO');
    }

    public function test_import_controllers_release_session_lock(): void
    {
        foreach (['ImportarCompraXmlController', 'ImportarVentaXmlController'] as $ctrl) {
            $path = self::$ctrlDir . $ctrl . '.php';
            $c = file_get_contents($path);
            $this->assertStringContainsString('session_write_close()', $c, "$ctrl: must release session lock");
            $this->assertStringContainsString('session_status()', $c, "$ctrl: must check session status");
        }
    }

    public function test_generar_reportes_has_async_endpoints(): void
    {
        $c = file_get_contents(self::$ctrlDir . 'Generar_reportes_contablesController.php');
        $this->assertStringContainsString('function actionGenerarAsync', $c, 'Must have actionGenerarAsync');
        $this->assertStringContainsString('function actionStatus', $c, 'Must have actionStatus');
        $this->assertStringContainsString('GuzzleHttp', $c, 'Must use Guzzle for parallel HTTP');
        $this->assertStringContainsString('fire_and_forget', $c, 'Must support fire-and-forget mode');
        $this->assertStringContainsString('CurlMultiHandler', $c, 'Must use CurlMultiHandler');
    }

    // ── Views with Parallel JS ──────────────────────────────────────

    public function test_importar_compra_xml_view_parallel(): void
    {
        $c = file_get_contents(self::$viewDir . 'importar_compra_xml/index.php');
        $this->assertStringContainsString('procesarDocumentosParalelo', $c);
        $this->assertStringNotContainsString('procesarDocumentoSecuencial', $c, 'Sequential JS must be removed');
        $this->assertStringContainsString('en paralelo', $c);
    }

    public function test_importar_venta_xml_view_parallel(): void
    {
        $c = file_get_contents(self::$viewDir . 'importar_venta_xml/index.php');
        $this->assertStringContainsString('procesarDocumentosParalelo', $c);
        $this->assertStringNotContainsString('procesarDocumentoSecuencial', $c);
        $this->assertStringContainsString('en paralelo', $c);
    }

    public function test_generar_reportes_view_parallel_iframes(): void
    {
        $c = file_get_contents(self::$viewDir . 'generar_reportes_contables/index.php');
        $this->assertStringContainsString('onUnoCompletado', $c);
        $this->assertStringContainsString('reportes en paralelo', $c);
    }

    // ── Framework Optimizations ─────────────────────────────────────

    public function test_cdb_command_uses_json_encode_not_serialize(): void
    {
        $c = file_get_contents(self::$gds5DbDir . 'CDbCommand.php');
        $this->assertStringContainsString('json_encode(array_merge', $c, 'Must use json_encode for cache key');
        $this->assertStringNotContainsString('serialize(array_merge', $c, 'Must NOT use serialize');
    }

    public function test_cdb_cache_parameterized_queries(): void
    {
        $c = file_get_contents(self::$gds5Dir . '/framework/caching/CDbCache.php');
        $this->assertStringContainsString('id=:key', $c, 'SELECT must use :key');
        $this->assertStringContainsString('VALUES (:key,:expire,:value)', $c, 'INSERT must use binds');
        $this->assertStringNotContainsString("id='\$key'", $c, 'Must NOT interpolate $key');
    }

    // ── nabs() Import Pattern ──────────────────────────────────────

    public function test_dash_controller_imports_cutiles_for_nabs(): void
    {
        $c = file_get_contents(self::$ctrlDir . 'DashController.php');
        $this->assertStringContainsString(
            "Yii::import('system.web.helpers.CUtiles', true)",
            $c,
            'DashController must import CUtiles before calling nabs()'
        );
    }

    // ── Syntax Check Sample ─────────────────────────────────────────

    #[DataProvider('criticalControllerProvider')]
    public function test_critical_controller_has_valid_syntax(string $controller): void
    {
        $path = self::$ctrlDir . $controller;
        $this->assertValidPhpSyntax($path, "Syntax check: $controller");
    }

    /**
     * @return array<string, array{string}>
     */
    public static function criticalControllerProvider(): array
    {
        $ctrls = [
            'CompraController.php',
            'FacturacionController.php',
            'ClienteController.php',
            'PartidaController.php',
            'Egreso_cuenta_bancariaController.php',
            'ImportarCompraXmlController.php',
            'ImportarVentaXmlController.php',
            'Generar_reportes_contablesController.php',
            'Libro_de_ventaController.php',
            'Balance_generalController.php',
            'DashController.php',
            'Diagnostico_contableController.php',
        ];
        return array_combine(array_map(fn($c) => basename($c, '.php'), $ctrls), array_map(fn($c) => [$c], $ctrls));
    }
}
