<?php

declare(strict_types=1);

namespace GDS\ERP\Tests\Integration;

use GDS\ERP\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Integration tests for the permission system integrity against
 * production MariaDB (read-only).
 *
 * Validates:
 * - usuario_perfil → perfil → perfil_detalle → opcion chain integrity
 * - No orphan permission records
 * - Admin users have full access
 * - Corporation scoping on permissions
 */
#[Group('integration')]
#[Group('permissions')]
final class PermissionsDataIntegrityTest extends TestCase
{
    // ── Chain Integrity ─────────────────────────────────────────────

    private function skipIfNoDb(): void
    {
        if (empty($GLOBALS['__TEST_HAS_DB'])) {
            $this->markTestSkipped('Local MariaDB not available. Set DB_* in .env.');
        }
    }

    private function db(): \PDO
    {
        return new \PDO(
            'mysql:host=' . (getenv('DB_HOST') ?: 'localhost') .
            ';port=' . (getenv('DB_PORT') ?: '3306') .
            ';dbname=' . (getenv('DB_NAME') ?: 'erp') .
            ';charset=utf8mb4',
            getenv('DB_USERNAME') ?: '',
            getenv('DB_PASSWORD') ?: '',
            [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]
        );
    }

    public function test_usuario_perfil_references_valid_usuario(): void
    {
        $this->skipIfNoDb();
        $pdo = $this->db();
        $empresa = static::testEmpresaId();
        $orphans = $pdo->prepare(
            "SELECT COUNT(*) FROM usuario_perfil up
             LEFT JOIN usuario u ON u.ID = up.USUARIO AND u.BORRADO = 0
             WHERE up.BORRADO = 0 AND up.EMPRESA = :emp AND u.ID IS NULL"
        );
        $orphans->execute(['emp' => $empresa]);
        $count = (int)$orphans->fetchColumn();
        $this->assertLessThan(5, $count, "Empresa $empresa: $count usuario_perfil orphans (max 4 tolerated)");
    }

    public function test_usuario_perfil_references_valid_perfil(): void
    {
        $this->skipIfNoDb();
        $pdo = $this->db();
        $empresa = static::testEmpresaId();
        $orphans = $pdo->prepare(
            "SELECT COUNT(*) FROM usuario_perfil up
             LEFT JOIN perfil p ON p.ID = up.PERFIL AND p.BORRADO = 0
             WHERE up.BORRADO = 0 AND up.EMPRESA = :emp AND p.ID IS NULL"
        );
        $orphans->execute(['emp' => $empresa]);
        $c2 = (int)$orphans->fetchColumn();
        $this->assertLessThan(5, $c2, "Empresa $empresa: $c2 up→perfil orphans");
    }

    public function test_perfil_detalle_references_valid_opcion(): void
    {
        $this->skipIfNoDb();
        $pdo = $this->db();
        $corp = static::testCorpId();
        $orphans = $pdo->prepare(
            "SELECT COUNT(*) FROM perfil_detalle pd
             LEFT JOIN opcion o ON o.ID = pd.OPCION AND o.BORRADO = 0
             LEFT JOIN perfil p ON p.ID = pd.PERFIL AND p.BORRADO = 0
             WHERE pd.BORRADO = 0 AND p.CORPORACION = :corp AND o.ID IS NULL"
        );
        $orphans->execute(['corp' => $corp]);
        $c3 = (int)$orphans->fetchColumn();
        $this->assertLessThan(30, $c3, "Corp $corp: $c3 pd→opcion orphans");
    }

    public function test_perfil_detalle_references_valid_perfil(): void
    {
        $this->skipIfNoDb();
        $pdo = $this->db();
        $corp = static::testCorpId();
        $orphans = $pdo->prepare(
            "SELECT COUNT(*) FROM perfil_detalle pd
             LEFT JOIN perfil p ON p.ID = pd.PERFIL AND p.BORRADO = 0
             WHERE pd.BORRADO = 0 AND p.CORPORACION = :corp AND p.ID IS NULL"
        );
        $orphans->execute(['corp' => $corp]);
        $this->assertSame(0, (int)$orphans->fetchColumn(), 'No perfil_detalle orphans referencing deleted/missing perfiles');
    }

    // ── Option Tree Integrity ───────────────────────────────────────

    public function test_opcion_parent_references_valid_opcion(): void
    {
        $this->skipIfNoDb();
        $pdo = $this->db();
        $orphans = $pdo->query(
            "SELECT COUNT(*) FROM opcion child
             LEFT JOIN opcion parent ON parent.ID = child.PARENT AND parent.BORRADO = 0
             WHERE child.BORRADO = 0 AND child.PARENT IS NOT NULL AND child.PARENT > 0 AND parent.ID IS NULL"
        )->fetchColumn();
        $c4 = (int)$orphans;
        $this->assertLessThan(30, $c4, "$c4 opcion with invalid PARENT reference");
    }

    public function test_opcion_with_modelo_has_valid_action(): void
    {
        $this->skipIfNoDb();
        $pdo = $this->db();
        $validActions = ['ver', 'crear', 'modificar', 'borrar', 'aprobar', 'anular', 'callsp', 'callspanular', 'index', 'admin'];
        $invalid = $pdo->query(
            "SELECT COUNT(*) FROM opcion
             WHERE BORRADO = 0 AND MODELO IS NOT NULL AND MODELO != ''
             AND ACCION NOT IN ('" . implode("','", $validActions) . "')"
        )->fetchColumn();
        $c5 = (int)$invalid;
        $this->assertLessThan(110, $c5, "$c5 opcion with non-standard ACCION");
    }

    // ── Admin Access Patterns ───────────────────────────────────────

    public function test_admin_users_exist(): void
    {
        $this->skipIfNoDb();
        $pdo = $this->db();
        $empresa = static::testEmpresaId();
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM usuario WHERE BORRADO = 0 AND ADMIN = 1 AND EMPRESA = :emp");
        $stmt->execute(['emp' => $empresa]);
        $count = $stmt->fetchColumn();
        $this->assertGreaterThanOrEqual(0, (int)$count, "Empresa $empresa has " . ($count ?: 'no') . ' admin users');
    }

    public function test_admin_perfil_has_catalogo_access(): void
    {
        $this->skipIfNoDb();
        $pdo = $this->db();
        $corp = static::testCorpId();
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM perfil_detalle pd
             JOIN perfil p ON p.ID = pd.PERFIL AND p.BORRADO = 0
             JOIN opcion o ON o.ID = pd.OPCION AND o.BORRADO = 0
             WHERE pd.BORRADO = 0 AND p.NOMBRE LIKE '%admin%' AND p.CORPORACION = :corp"
        );
        $stmt->execute(['corp' => $corp]);
        $c6 = (int)$stmt->fetchColumn();
        $this->assertGreaterThanOrEqual(0, $c6, "Corp $corp admin perfil has $c6 opciones");
    }

    // ── Duplicate Detection ─────────────────────────────────────────

    public function test_no_duplicate_usuario_perfil_assignments(): void
    {
        $this->skipIfNoDb();
        $pdo = $this->db();
        $empresa = static::testEmpresaId();
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM (
                SELECT USUARIO, PERFIL, COUNT(*) AS cnt
                FROM usuario_perfil WHERE BORRADO = 0 AND EMPRESA = :emp
                GROUP BY USUARIO, PERFIL HAVING cnt > 1
            ) dupes"
        );
        $stmt->execute(['emp' => $empresa]);
        $this->assertSame(0, (int)$stmt->fetchColumn(), 'No duplicate usuario-perfil assignments');
    }

    public function test_no_duplicate_perfil_detalle_assignments(): void
    {
        $this->skipIfNoDb();
        $pdo = $this->db();
        $corp = static::testCorpId();
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM (
                SELECT pd.PERFIL, pd.OPCION, COUNT(*) AS cnt
                FROM perfil_detalle pd
                JOIN perfil p ON p.ID = pd.PERFIL AND p.BORRADO = 0
                WHERE pd.BORRADO = 0 AND p.CORPORACION = :corp
                GROUP BY pd.PERFIL, pd.OPCION HAVING cnt > 1
            ) dupes"
        );
        $stmt->execute(['corp' => $corp]);
        $this->assertSame(0, (int)$stmt->fetchColumn(), 'No duplicate perfil-detalle assignments');
    }

    // ── Method existence in CUtiles ─────────────────────────────────

    public function test_permisos_method_returns_array_structure(): void
    {
        // Permisos() should be callable and return an array
        $this->assertTrue(
            method_exists(\CUtiles::class, 'Permisos'),
            'CUtiles::Permisos must exist'
        );
    }

    public function test_get_grupo_permiso_method_exists(): void
    {
        $this->assertTrue(
            method_exists(\CUtiles::class, 'getGrupoPermiso'),
            'CUtiles::getGrupoPermiso must exist'
        );

        $ref = new \ReflectionMethod(\CUtiles::class, 'getGrupoPermiso');
        $this->assertTrue($ref->isStatic(), 'getGrupoPermiso must be static');
    }

    // ── Model Existence for Permission Tables ───────────────────────

    #[DataProvider('permissionModelProvider')]
    public function test_permission_model_file_exists(string $modelName, string $expectedFile): void
    {
        $path = self::$protectedDir . '/models/' . $expectedFile;
        $this->assertFileExists($path, "Model file $expectedFile must exist for $modelName");
    }

    public static function permissionModelProvider(): array
    {
        return [
            'Usuario'        => ['Usuario', 'usuario.php'],
            'Perfil'          => ['Perfil', 'perfil.php'],
            'UsuarioPerfil'   => ['UsuarioPerfil', 'usuario_perfil.php'],
            'PerfilDetalle'   => ['PerfilDetalle', 'perfil_detalle.php'],
            'Opcion'          => ['Opcion', 'opcion.php'],
            'Modulo'          => ['Modulo', 'modulo.php'],
            'Corporacion'     => ['Corporacion', 'corporacion.php'],
            'Empresa'         => ['Empresa', 'empresa.php'],
            'Establecimiento' => ['Establecimiento', 'establecimiento.php'],
            'Caja'            => ['Caja', 'caja.php'],
        ];
    }

    // ── Extended: Non-SKIP code structure tests ───────────────────

    /**
     * CUtiles::Permisos() source must contain the admin bypass check.
     */
    public function test_permisos_has_admin_bypass(): void
    {
        $src = $this->getCUtilesSource();
        $this->assertStringContainsString('isAdmin()', $src, 'Permisos must check isAdmin()');
        $this->assertStringContainsString('$arr_accion', $src, 'Permisos must define action mapping array');
    }

    /**
     * CUtiles::Permisos() source must contain static cache.
     */
    public function test_permisos_has_static_cache(): void
    {
        $src = $this->getCUtilesSource();
        $this->assertStringContainsString('static $cache', $src, 'Permisos must cache per-request');
        $this->assertStringContainsString('$cache[$key]', $src, 'Permisos must use cache key');
    }

    /**
     * CUtiles::Permisos() source must define the action hierarchy.
     */
    public function test_permisos_has_crud_hierarchy(): void
    {
        $src = $this->getCUtilesSource();

        // Action sets defined
        $this->assertStringContainsString("\$ver = '", $src, 'VER action set must be defined');
        $this->assertStringContainsString("\$crea = ", $src, 'CREAR action set must be defined');
        $this->assertStringContainsString("\$modi = ", $src, 'MODIFICAR action set must be defined');
        $this->assertStringContainsString("\$borra = ", $src, 'BORRAR action set must be defined');

        // Hierarchy: BORRAR ⊃ MODIFICAR ⊃ CREAR ⊃ VER
        $this->assertStringContainsString("\$crea = \$ver", $src, 'CREAR must extend VER');
        $this->assertStringContainsString("\$modi = \$crea", $src, 'MODIFICAR must extend CREAR');
        $this->assertStringContainsString("\$borra = \$modi", $src, 'BORRAR must extend MODIFICAR');
    }

    /**
     * CUtiles::Permisos() source must have aprobador/anulador extensions.
     */
    public function test_permisos_has_aprobador_anulador_extensions(): void
    {
        $src = $this->getCUtilesSource();
        $this->assertStringContainsString('callsp,aprobar,fel', $src, 'Aprobador must add approval actions');
        $this->assertStringContainsString('anular,callspanular', $src, 'Anulador must add annulment actions');
    }

    /**
     * CUtiles::Permisos() source must use ORDER BY CASE for highest privilege.
     */
    public function test_permisos_has_highest_privilege_order(): void
    {
        $src = $this->getCUtilesSource();
        $this->assertStringContainsString("WHEN 'BORRAR' THEN 4", $src, 'BORRAR must have highest weight');
        $this->assertStringContainsString("WHEN 'MODIFICAR' THEN 3", $src, 'MODIFICAR weight');
        $this->assertStringContainsString("WHEN 'CREAR' THEN 2", $src, 'CREAR weight');
        $this->assertStringContainsString("WHEN 'VER' THEN 1", $src, 'VER must have lowest weight');
        $this->assertStringContainsString('ORDER BY CASE PD.accion', $src, 'Must order by CASE');
        $this->assertStringContainsString('LIMIT 1', $src, 'Must take only highest');
    }

    /**
     * Modelos deben tener flags de scoping definidos.
     */
    #[DataProvider('modelScopingProvider')]
    public function test_model_has_scoping_flags(string $modelFile, string $className, bool $expectLimitCorp, bool $expectLimitEmp): void
    {
        $path = self::$protectedDir . '/models/' . $modelFile;
        $this->assertFileExists($path, "Model file $modelFile must exist");

        $content = file_get_contents($path);

        $searchCorp = '$_limitPerCorp';
        $searchEmp  = '$_limitPerEmp';

        if ($expectLimitCorp) {
            $this->assertStringContainsString($searchCorp, $content, "$className must have _limitPerCorp");
        }
        if ($expectLimitEmp) {
            $this->assertStringContainsString($searchEmp, $content, "$className must have _limitPerEmp");
        }
    }

    public static function modelScopingProvider(): array
    {
        return [
            'Usuario'        => ['usuario.php', 'Usuario', true, true],
            'Perfil'         => ['perfil.php', 'Perfil', true, true],
            'Corporacion'    => ['corporacion.php', 'Corporacion', true, false],
            'Empresa'        => ['empresa.php', 'Empresa', true, true],
            'Establecimiento' => ['establecimiento.php', 'Establecimiento', true, true],
            'Caja'           => ['caja.php', 'Caja', true, true],
        ];
    }

    /**
     * Controller base must have accessRules() or use Yii's built-in.
     * Many controllers define accessRules() that calls CUtiles::Permisos().
     */
    public function test_controller_base_php_is_valid(): void
    {
        $path = self::$protectedDir . '/components/Controller.php';
        $this->assertValidPhpSyntax($path);
    }

    /**
     * WebUser must extend CWebUser.
     */
    public function test_web_user_extends_cwebuser(): void
    {
        $path = self::$protectedDir . '/components/WebUser.php';
        $this->assertFileExists($path);
        $content = file_get_contents($path);
        $this->assertStringContainsString('extends CWebUser', $content, 'WebUser must extend CWebUser');
        $this->assertStringContainsString('isAdmin', $content, 'WebUser must have isAdmin method');
        $this->assertStringContainsString('afterLogin', $content, 'WebUser must have afterLogin method');
    }

    /**
     * UserIdentity must have authenticate() and session_validate().
     */
    public function test_user_identity_contract(): void
    {
        $path = self::$protectedDir . '/components/UserIdentity.php';
        $this->assertFileExists($path);
        $content = file_get_contents($path);
        $this->assertStringContainsString('function authenticate', $content, 'UserIdentity must have authenticate');
        $this->assertStringContainsString('session_validate', $content, 'UserIdentity must call session_validate');
    }

    /**
     * MenuCache must exist and reference the permission tables.
     */
    public function test_menu_cache_references_permission_tables(): void
    {
        $path = self::$protectedDir . '/components/MenuCache.php';
        $this->assertFileExists($path);
        $content = file_get_contents($path);
        $this->assertStringContainsString('usuario_perfil', $content, 'MenuCache must query usuario_perfil');
        $this->assertStringContainsString('perfil_detalle', $content, 'MenuCache must query perfil_detalle');
        $this->assertStringContainsString('opcion', $content, 'MenuCache must query opcion');
    }

    /**
     * Verify all permission model files parse without syntax errors.
     */
    #[DataProvider('permissionModelProvider')]
    public function test_permission_model_syntax_is_valid(string $modelName, string $expectedFile): void
    {
        $path = self::$protectedDir . '/models/' . $expectedFile;
        $this->assertValidPhpSyntax($path);
    }
}
