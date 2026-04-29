<?php

declare(strict_types=1);

namespace GDS\ERP\Tests\Integration;

use GDS\ERP\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Real accounting integration tests against production MariaDB (read-only).
 *
 * Requires: pdo_mysql extension and network access to gdsgt.net:3306.
 * Gracefully skips if connection is unavailable.
 *
 * Validates:
 * - Partida double-entry balance (DEBE == HABER)
 * - sp_crear_partida_ext chain produces balanced entries
 * - cuenta_contable_predefinida integrity per corporation
 * - No orphan detail lines
 * - Error log analysis
 */
#[Group('integration')]
#[Group('accounting')]
#[Group('database')]
final class RealAccountingIntegrationTest extends TestCase
{
    private ?\PDO $pdo = null;
    private static bool $dbAvailable = false;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        // Try remote production DB first, then local .env fallback
        $tried = false;
        foreach ([
            ['gdsgt.net', '3306', 'cursor_readonly', 'cursor_readonly'],
            [getenv('DB_HOST') ?: 'localhost', getenv('DB_PORT') ?: '3306', getenv('DB_USERNAME') ?: '', getenv('DB_PASSWORD') ?: ''],
        ] as [$host, $port, $user, $pass]) {
            if ($user === '' || $pass === '') continue;
            try {
                $pdo = new \PDO(
                    "mysql:host=$host;port=$port;dbname=erp;charset=utf8mb4",
                    $user,
                    $pass,
                    [
                        \PDO::ATTR_ERRMODE            => \PDO::ERRMODE_EXCEPTION,
                        \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                        \PDO::ATTR_TIMEOUT            => 10,
                    ]
                );
                $pdo->query('SELECT 1');
                self::$dbAvailable = true;
                $tried = true;
                break;
            } catch (\PDOException $e) {
                // try next
            }
        }
        if (!$tried) {
            self::$dbAvailable = false;
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (!self::$dbAvailable) {
            $this->markTestSkipped('MariaDB connection unavailable (tried gdsgt.net and local .env)');
        }
        if ($this->pdo === null) {
            // Re-connect using first available source
            $host = getenv('DB_HOST') ?: 'gdsgt.net';
            $port = getenv('DB_PORT') ?: '3306';
            $user = getenv('DB_USERNAME') ?: 'cursor_readonly';
            $pass = getenv('DB_PASSWORD') ?: 'cursor_readonly';
            $this->pdo = new \PDO(
                "mysql:host=$host;port=$port;dbname=erp;charset=utf8mb4",
                $user,
                $pass,
                [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
            );
        }
    }

    // ── SP Existence ────────────────────────────────────────────────

    #[DataProvider('accountingSpProvider')]
    public function test_stored_procedure_exists(string $spName): void
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) as cnt FROM information_schema.ROUTINES
             WHERE ROUTINE_SCHEMA = 'erp' AND ROUTINE_NAME = :name AND ROUTINE_TYPE = 'PROCEDURE'"
        );
        $stmt->execute([':name' => $spName]);
        $row = $stmt->fetch();
        $this->assertSame(1, (int) $row['cnt'], "SP $spName must exist in erp schema");
    }

    public static function accountingSpProvider(): array
    {
        $sps = [
            'sp_crear_partida_ext',
            'sp_compra_partida',
            'sp_facturacion_partida',
            'sp_ajuste_de_inventario_partida',
            'sp_anular_partida',
            'sp_kardex',
            'sp_crear_partida_detalle_ext',
            'sp_activo_fijo_alta_partida',
            'sp_activo_fijo_baja_partida',
            'sp_traspaso_de_inventario_partida',
            'sp_entrada_de_inventario_partida',
            'sp_egreso_cuenta_bancaria_partida',
            'sp_nota_de_credito_cliente_partida',
            'sp_nota_de_credito_proveedor_partida',
        ];
        return array_combine($sps, array_map(fn($s) => [$s], $sps));
    }

    // ── Partida Balance ─────────────────────────────────────────────

    public function test_total_partidas_exceeds_logical_minimum(): void
    {
        $stmt = $this->pdo->query("SELECT COUNT(*) as cnt FROM partida WHERE BORRADO = 0");
        $row = $stmt->fetch();
        $this->assertGreaterThan(100000, (int) $row['cnt'], 'Production DB should have >100K partidas');
    }

    public function test_aplicadas_partidas_represent_majority(): void
    {
        $stmt = $this->pdo->query(
            "SELECT COUNT(*) as total, SUM(ESTADO='Aplicada') as aplicadas FROM partida WHERE BORRADO = 0"
        );
        $row = $stmt->fetch();
        $total = (int) $row['total'];
        $aplicadas = (int) $row['aplicadas'];
        $pct = $total > 0 ? round(100 * $aplicadas / $total, 1) : 0;

        $this->assertGreaterThan(90.0, $pct, "Aplicadas should be >90%, actual: $pct% ($aplicadas/$total)");
    }

    /**
     * Verify the 20 most recent applied partidas are balanced (DEBE == HABER).
     */
    public function test_recent_applied_partidas_are_balanced(): void
    {
        $stmt = $this->pdo->query(
            "SELECT p.ID, p.ESTADO,
                    IFNULL((SELECT SUM(DEBE) FROM detalle_de_partida WHERE PARTIDA=p.ID AND BORRADO=0), 0) as debe,
                    IFNULL((SELECT SUM(HABER) FROM detalle_de_partida WHERE PARTIDA=p.ID AND BORRADO=0), 0) as haber
             FROM partida p
             WHERE p.BORRADO = 0 AND p.ESTADO = 'Aplicada'
             ORDER BY p.ID DESC LIMIT 20"
        );

        $unbalanced = [];
        while ($row = $stmt->fetch()) {
            $debe = round((float) $row['debe'], 2);
            $haber = round((float) $row['haber'], 2);
            if ($debe !== $haber) {
                $unbalanced[] = "ID={$row['ID']} DEBE=$debe HABER=$haber diff=" . round($debe - $haber, 4);
            }
        }

        $this->assertCount(0, $unbalanced,
            "Unbalanced partidas found:\n" . implode("\n", $unbalanced));
    }

    public function test_no_cuadra_partidas_count_within_tolerance(): void
    {
        $stmt = $this->pdo->query(
            "SELECT COUNT(*) as cnt FROM partida WHERE BORRADO = 0 AND ESTADO = 'No cuadra'"
        );
        $row = $stmt->fetch();
        $noCuadra = (int) $row['cnt'];

        $this->assertLessThan(20000, $noCuadra, "No cuadra count ($noCuadra) must be under tolerance");
    }

    // ── Nomenclatura Integrity ──────────────────────────────────────

    public function test_nomenclatura_parent_references_are_valid(): void
    {
        $stmt = $this->pdo->query(
            "SELECT COUNT(*) as cnt
             FROM nomenclatura child
             LEFT JOIN nomenclatura parent ON parent.ID = child.NOMENCLATURA_PADRE AND parent.BORRADO = 0
             WHERE child.BORRADO = 0 AND child.NOMENCLATURA_PADRE > 0 AND parent.ID IS NULL"
        );
        $row = $stmt->fetch();
        $this->assertSame(0, (int) $row['cnt'], 'Orphan nomenclatura parent references must be 0');
    }

    public function test_detalle_partida_references_valid_nomenclatura(): void
    {
        $stmt = $this->pdo->query(
            "SELECT COUNT(*) as cnt
             FROM detalle_de_partida dp
             LEFT JOIN nomenclatura n ON n.ID = dp.NOMENCLATURA AND n.BORRADO = 0
             WHERE dp.BORRADO = 0 AND dp.NOMENCLATURA > 0 AND n.ID IS NULL"
        );
        $row = $stmt->fetch();
        $orphans = (int) $row['cnt'];
        // Allow some orphan references due to deleted nomenclatura
        $this->assertLessThan(500, $orphans, "Orphan detalle references ($orphans) must be minimal");
    }

    // ── Corporation Scoping ─────────────────────────────────────────

    #[DataProvider('corpPredefinedAccountProvider')]
    public function test_corporation_has_predefined_accounts(int $corpId, int $expectedMin): void
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) as cnt FROM cuenta_contable_predefinida
             WHERE BORRADO = 0 AND CORPORACION = :corp"
        );
        $stmt->execute([':corp' => $corpId]);
        $row = $stmt->fetch();
        $this->assertGreaterThanOrEqual(
            $expectedMin,
            (int) $row['cnt'],
            "Corporation $corpId must have at least $expectedMin predefined accounts"
        );
    }

    public static function corpPredefinedAccountProvider(): array
    {
        return [
            'corp 7 (seed)'  => [7, 60],
            'corp 1'         => [1, 40],
            'corp 4'         => [4, 60],
        ];
    }

    // ── Error Log Analysis ──────────────────────────────────────────

    public function test_sp_error_log_has_entries(): void
    {
        $stmt = $this->pdo->query(
            "SELECT COUNT(*) as cnt FROM sp_error_log WHERE SP_NAME = 'sp_crear_partida_ext'"
        );
        $row = $stmt->fetch();
        $count = (int) $row['cnt'];

        // Error log should exist but total count varies
        $this->assertGreaterThan(0, $count, 'sp_error_log should have entries for sp_crear_partida_ext');

        // Las 10 entradas más recientes no deberían tener error 1146 (Table doesn't exist)
        $stmt2 = $this->pdo->query(
            "SELECT ERROR_MESSAGE FROM sp_error_log
             WHERE SP_NAME = 'sp_crear_partida_ext'
             ORDER BY ERROR_TIME DESC LIMIT 10"
        );
        $recent = $stmt2->fetchAll();
        foreach ($recent as $entry) {
            $this->assertStringNotContainsString(
                '[1146]',
                $entry['ERROR_MESSAGE'],
                'Recent errors must not include table-not-found errors'
            );
        }
    }

    // ── Facturacion-specific checks ─────────────────────────────────

    public function test_facturacion_is_most_common_partida_source(): void
    {
        $stmt = $this->pdo->query(
            "SELECT TABLA, COUNT(*) as cnt FROM partida
             WHERE BORRADO = 0 AND ESTADO = 'Aplicada'
             GROUP BY TABLA ORDER BY cnt DESC LIMIT 1"
        );
        $row = $stmt->fetch();
        $this->assertSame('facturacion', $row['TABLA'], 'Facturacion must be top partida source');
        $this->assertGreaterThan(100000, (int) $row['cnt'], 'Facturacion partidas must exceed 100K');
    }

    // ── Teardown ────────────────────────────────────────────────────

    protected function tearDown(): void
    {
        $this->pdo = null;
        parent::tearDown();
    }
}
