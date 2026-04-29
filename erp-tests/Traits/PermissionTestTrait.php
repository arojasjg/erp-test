<?php

declare(strict_types=1);

namespace GDS\ERP\Tests\Traits;

/**
 * Trait for tests that need the ERP permission tables in SQLite.
 *
 * Requires the consuming class to extend GDS\ERP\Tests\TestCase
 * which provides createDb() and the $db property.
 *
 * Creates the minimal schema for: corporacion, empresa, establecimiento,
 * caja, usuario, perfil, perfil_detalle, usuario_perfil, opcion, modulo.
 *
 * Also provides seeders for common test scenarios.
 *
 * @property \CDbConnection|null $db
 */
trait PermissionTestTrait
{
    /**
     * Create a SQLite :memory: database connection.
     *
     * Contract: consuming class must provide this method.
     * Implemented by GDS\ERP\Tests\TestCase.
     */
    abstract protected function createDb(): \CDbConnection;
    /**
     * Create all permission-related tables in SQLite :memory:.
     *
     * Must be called AFTER createDb().
     */
    protected function createPermissionTables(): void
    {
        $db = $this->createDb();

        // ── corporacion ──────────────────────────────────────────
        $db->createCommand("DROP TABLE IF EXISTS corporacion")->execute();
        $db->createCommand("
            CREATE TABLE corporacion (
                ID INTEGER PRIMARY KEY AUTOINCREMENT,
                NOMBRE TEXT NOT NULL DEFAULT '',
                ESTADO TEXT NOT NULL DEFAULT 'ACTIVO',
                BORRADO INTEGER NOT NULL DEFAULT 0
            )
        ")->execute();

        // ── empresa ──────────────────────────────────────────────
        $db->createCommand("DROP TABLE IF EXISTS empresa")->execute();
        $db->createCommand("
            CREATE TABLE empresa (
                ID INTEGER PRIMARY KEY AUTOINCREMENT,
                CORPORACION INTEGER NOT NULL DEFAULT 0,
                NOMBRE TEXT NOT NULL DEFAULT '',
                ESTATUS TEXT NOT NULL DEFAULT 'ACTIVO',
                BORRADO INTEGER NOT NULL DEFAULT 0
            )
        ")->execute();

        // ── establecimiento ──────────────────────────────────────
        $db->createCommand("DROP TABLE IF EXISTS establecimiento")->execute();
        $db->createCommand("
            CREATE TABLE establecimiento (
                ID INTEGER PRIMARY KEY AUTOINCREMENT,
                CORPORACION INTEGER NOT NULL DEFAULT 0,
                EMPRESA INTEGER NOT NULL DEFAULT 0,
                NOMBRE_COMERCIAL TEXT NOT NULL DEFAULT '',
                ESTADO TEXT NOT NULL DEFAULT 'ACTIVO',
                BORRADO INTEGER NOT NULL DEFAULT 0
            )
        ")->execute();

        // ── caja ─────────────────────────────────────────────────
        $db->createCommand("DROP TABLE IF EXISTS caja")->execute();
        $db->createCommand("
            CREATE TABLE caja (
                ID INTEGER PRIMARY KEY AUTOINCREMENT,
                CORPORACION INTEGER NOT NULL DEFAULT 0,
                EMPRESA INTEGER NOT NULL DEFAULT 0,
                ESTABLECIMIENTO INTEGER NOT NULL DEFAULT 0,
                NOMBRE TEXT NOT NULL DEFAULT '',
                NUMERO INTEGER NOT NULL DEFAULT 1,
                BORRADO INTEGER NOT NULL DEFAULT 0
            )
        ")->execute();

        // ── modulo ───────────────────────────────────────────────
        $db->createCommand("DROP TABLE IF EXISTS modulo")->execute();
        $db->createCommand("
            CREATE TABLE modulo (
                ID INTEGER PRIMARY KEY AUTOINCREMENT,
                NOMBRE TEXT NOT NULL DEFAULT '',
                ICONO TEXT DEFAULT NULL,
                PRECIO REAL DEFAULT 0,
                BORRADO INTEGER NOT NULL DEFAULT 0
            )
        ")->execute();

        // ── opcion (menu + unidad de permiso) ────────────────────
        $db->createCommand("DROP TABLE IF EXISTS opcion")->execute();
        $db->createCommand("
            CREATE TABLE opcion (
                ID INTEGER PRIMARY KEY AUTOINCREMENT,
                SORT INTEGER NOT NULL DEFAULT 0,
                PARENT INTEGER DEFAULT NULL,
                TITLE TEXT DEFAULT NULL,
                MODELO TEXT DEFAULT NULL,
                ESTATUS TEXT NOT NULL DEFAULT 'A',
                ACCION TEXT DEFAULT 'admin',
                TIPO TEXT NOT NULL DEFAULT 'U',
                MODULO TEXT NOT NULL DEFAULT '1',
                ICONO TEXT DEFAULT NULL,
                PERMISO_INICIAL TEXT DEFAULT 'BORRAR',
                CORPORACION_EXLUSIVO INTEGER DEFAULT NULL,
                BORRADO INTEGER NOT NULL DEFAULT 0
            )
        ")->execute();

        // ── perfil ───────────────────────────────────────────────
        $db->createCommand("DROP TABLE IF EXISTS perfil")->execute();
        $db->createCommand("
            CREATE TABLE perfil (
                ID INTEGER PRIMARY KEY AUTOINCREMENT,
                CORPORACION INTEGER NOT NULL DEFAULT 0,
                EMPRESA INTEGER NOT NULL DEFAULT 0,
                NOMBRE TEXT NOT NULL DEFAULT '',
                DESCRIPCION TEXT NOT NULL DEFAULT '',
                PUEDE_CAMBIAR_EJERCICIO_CONTABLE TEXT NOT NULL DEFAULT '0',
                BORRADO INTEGER NOT NULL DEFAULT 0
            )
        ")->execute();

        // ── perfil_detalle (permisos del perfil) ─────────────────
        $db->createCommand("DROP TABLE IF EXISTS perfil_detalle")->execute();
        $db->createCommand("
            CREATE TABLE perfil_detalle (
                ID INTEGER PRIMARY KEY AUTOINCREMENT,
                OPCION INTEGER NOT NULL DEFAULT 0,
                PERFIL INTEGER NOT NULL DEFAULT 0,
                ACCION TEXT NOT NULL DEFAULT 'VER',
                APLICAR TEXT NOT NULL DEFAULT '1',
                ANULAR TEXT NOT NULL DEFAULT '1',
                IMPRIMIR TEXT NOT NULL DEFAULT '1',
                GRUPO_DE_ESTADO INTEGER DEFAULT NULL,
                BORRADO INTEGER NOT NULL DEFAULT 0
            )
        ")->execute();

        // ── usuario ──────────────────────────────────────────────
        $db->createCommand("DROP TABLE IF EXISTS usuario")->execute();
        $db->createCommand("
            CREATE TABLE usuario (
                ID INTEGER PRIMARY KEY AUTOINCREMENT,
                USUARIO TEXT NOT NULL,
                CLAVE TEXT NOT NULL DEFAULT '',
                CORPORACION INTEGER DEFAULT NULL,
                EMPRESA INTEGER NOT NULL DEFAULT 0,
                ESTABLECIMIENTO INTEGER DEFAULT NULL,
                BODEGA INTEGER DEFAULT NULL,
                CAJA INTEGER DEFAULT NULL,
                CAJA_PREASIGNADA INTEGER DEFAULT NULL,
                CAJA_CHICA INTEGER DEFAULT NULL,
                ADMIN TEXT NOT NULL DEFAULT '0',
                GERENTE TEXT NOT NULL DEFAULT '0',
                APROBADOR TEXT NOT NULL DEFAULT '0',
                ANULADOR TEXT NOT NULL DEFAULT '0',
                ESTATUS TEXT NOT NULL DEFAULT '1',
                NOMBRES TEXT DEFAULT NULL,
                APELLIDOS TEXT DEFAULT NULL,
                PUEDE_CAMBIAR_FECHA TEXT NOT NULL DEFAULT '0',
                PUEDE_CAMBIAR_FECHA_CONTABLE TEXT NOT NULL DEFAULT '0',
                PUEDE_BORRAR_FACTURAS TEXT NOT NULL DEFAULT '1',
                PUEDE_EDITAR_COSTO_PDV TEXT NOT NULL DEFAULT '0',
                PUEDE_EDITAR_DESPUES_DE_FACTURAR TEXT NOT NULL DEFAULT '0',
                VER_COSTO_Y_UTILIDAD TEXT NOT NULL DEFAULT '0',
                VER_TODAS_LAS_VENTAS TEXT NOT NULL DEFAULT '0',
                VER_COSTO_EN_REPORTERIA TEXT NOT NULL DEFAULT '0',
                MOSTRAR_RENTABILIDAD TEXT NOT NULL DEFAULT '0',
                PUEDE_MODIFICAR_PRECIO TEXT NOT NULL DEFAULT '1',
                PUEDE_OPERAR_AL_CREDITO TEXT NOT NULL DEFAULT '1',
                PUEDE_MOFICIAR_CREDITO_CLIENTE TEXT NOT NULL DEFAULT '1',
                PUEDE_BORRAR_CIERRE TEXT NOT NULL DEFAULT '0',
                PUEDE_VER_TODOS_LOS_CIERRES TEXT NOT NULL DEFAULT '0',
                PUEDE_VER_GRAFICA_INICIAL TEXT NOT NULL DEFAULT '1',
                MODULO_INICIAL TEXT DEFAULT NULL,
                VENDEDOR INTEGER DEFAULT NULL,
                BORRADO INTEGER NOT NULL DEFAULT 0
            )
        ")->execute();

        // ── usuario_perfil ───────────────────────────────────────
        $db->createCommand("DROP TABLE IF EXISTS usuario_perfil")->execute();
        $db->createCommand("
            CREATE TABLE usuario_perfil (
                ID INTEGER PRIMARY KEY AUTOINCREMENT,
                CORPORACION INTEGER NOT NULL DEFAULT 0,
                EMPRESA INTEGER NOT NULL DEFAULT 0,
                USUARIO INTEGER NOT NULL DEFAULT 0,
                PERFIL INTEGER NOT NULL DEFAULT 0,
                BORRADO INTEGER NOT NULL DEFAULT 0
            )
        ")->execute();
    }

    /**
     * Drop all permission tables.
     */
    protected function dropPermissionTables(): void
    {
        if ($this->db === null) {
            return;
        }
        $tables = [
            'usuario_perfil', 'perfil_detalle', 'perfil',
            'opcion', 'usuario', 'caja', 'establecimiento',
            'empresa', 'corporacion', 'modulo',
        ];
        foreach ($tables as $table) {
            try {
                $this->db->createCommand("DROP TABLE IF EXISTS $table")->execute();
            } catch (\Throwable $e) {
                // ignore
            }
        }
    }

    // ── Seeders ─────────────────────────────────────────────────────

    /**
     * Seed a full permission scenario:
     *   corp=1 → emp=1 → estab=1 → caja=1
     *   perfil "Vendedor" con permiso VER en opcion "facturacion"
     *   perfil "Admin" con permiso BORRAR en opcion "facturacion"
     *   usuario "vendedor1" (admin=0) con perfil Vendedor
     *   usuario "admin1" (admin=0) con perfil Admin
     *
     * Returns the created entity IDs.
     *
     * @return array{corpId:int, empId:int, estabId:int, cajaId:int, perfilVendedor:int, perfilAdmin:int, userIdVendedor:int, userIdAdmin:int, opcionFacturacion:int}
     */
    protected function seedFullPermissionScenario(): array
    {
        $db = $this->createDb();

        // Corporación
        $db->createCommand("INSERT INTO corporacion (NOMBRE, ESTADO) VALUES ('Demo Corp', 'ACTIVO')")->execute();
        $corpId = (int) $db->getLastInsertID();

        // Empresa
        $db->createCommand("INSERT INTO empresa (CORPORACION, NOMBRE, ESTATUS) VALUES ($corpId, 'Demo Empresa', 'ACTIVO')")->execute();
        $empId = (int) $db->getLastInsertID();

        // Establecimiento
        $db->createCommand("INSERT INTO establecimiento (CORPORACION, EMPRESA, NOMBRE_COMERCIAL, ESTADO) VALUES ($corpId, $empId, 'Sucursal Central', 'ACTIVO')")->execute();
        $estabId = (int) $db->getLastInsertID();

        // Caja
        $db->createCommand("INSERT INTO caja (CORPORACION, EMPRESA, ESTABLECIMIENTO, NOMBRE, NUMERO) VALUES ($corpId, $empId, $estabId, 'Caja 1', 1)")->execute();
        $cajaId = (int) $db->getLastInsertID();

        // Módulo
        $db->createCommand("INSERT INTO modulo (NOMBRE) VALUES ('Ventas')")->execute();
        $modId = (int) $db->getLastInsertID();

        // Opción (unidad de permiso)
        $db->createCommand("INSERT INTO opcion (SORT, TITLE, MODELO, ESTATUS, ACCION, TIPO, MODULO) VALUES (10, 'Facturación', 'facturacion', '1', 'admin', 'U', '$modId')")->execute();
        $opcionId = (int) $db->getLastInsertID();

        // Perfil Vendedor (solo VER)
        $db->createCommand("INSERT INTO perfil (CORPORACION, EMPRESA, NOMBRE, DESCRIPCION) VALUES ($corpId, $empId, 'Vendedor', 'Perfil de ventas básico')")->execute();
        $perfilVendedorId = (int) $db->getLastInsertID();

        // Perfil Admin (BORRAR = full access)
        $db->createCommand("INSERT INTO perfil (CORPORACION, EMPRESA, NOMBRE, DESCRIPCION) VALUES ($corpId, $empId, 'Admin Ventas', 'Administrador de ventas')")->execute();
        $perfilAdminId = (int) $db->getLastInsertID();

        // perfil_detalle: Vendedor → VER en facturacion
        $db->createCommand("INSERT INTO perfil_detalle (OPCION, PERFIL, ACCION) VALUES ($opcionId, $perfilVendedorId, 'VER')")->execute();

        // perfil_detalle: Admin → BORRAR en facturacion
        $db->createCommand("INSERT INTO perfil_detalle (OPCION, PERFIL, ACCION) VALUES ($opcionId, $perfilAdminId, 'BORRAR')")->execute();

        // Usuario vendedor
        $db->createCommand("INSERT INTO usuario (USUARIO, ADMIN, ESTATUS, CORPORACION, EMPRESA, ESTABLECIMIENTO, CAJA, NOMBRES, APELLIDOS) VALUES ('vendedor1', '0', '1', $corpId, $empId, $estabId, $cajaId, 'Juan', 'Vendedor')")->execute();
        $userIdVendedor = (int) $db->getLastInsertID();

        // Usuario admin (no-admin en flag ADMIN, pero con perfil Admin)
        $db->createCommand("INSERT INTO usuario (USUARIO, ADMIN, ESTATUS, CORPORACION, EMPRESA, ESTABLECIMIENTO, CAJA, NOMBRES, APELLIDOS) VALUES ('admin_ventas', '0', '1', $corpId, $empId, $estabId, $cajaId, 'Admin', 'Ventas')")->execute();
        $userIdAdmin = (int) $db->getLastInsertID();

        // usuario_perfil: vendedor → Vendedor
        $db->createCommand("INSERT INTO usuario_perfil (CORPORACION, EMPRESA, USUARIO, PERFIL) VALUES ($corpId, $empId, $userIdVendedor, $perfilVendedorId)")->execute();

        // usuario_perfil: admin_ventas → Admin Ventas
        $db->createCommand("INSERT INTO usuario_perfil (CORPORACION, EMPRESA, USUARIO, PERFIL) VALUES ($corpId, $empId, $userIdAdmin, $perfilAdminId)")->execute();

        return [
            'corpId'           => $corpId,
            'empId'            => $empId,
            'estabId'          => $estabId,
            'cajaId'           => $cajaId,
            'perfilVendedor'   => $perfilVendedorId,
            'perfilAdmin'      => $perfilAdminId,
            'userIdVendedor'   => $userIdVendedor,
            'userIdAdmin'      => $userIdAdmin,
            'opcionFacturacion' => $opcionId,
        ];
    }

    /**
     * Seed multi-company scenario: one user with different profiles
     * in two different companies.
     *
     * @return array{userMulti:int, empA:int, empB:int, perfilVerEmpA:int, perfilBorrarEmpB:int}
     */
    protected function seedMultiEmpresaScenario(): array
    {
        $db = $this->createDb();

        // Corporación compartida
        $db->createCommand("INSERT INTO corporacion (NOMBRE, ESTADO) VALUES ('Multi Corp', 'ACTIVO')")->execute();
        $corpId = (int) $db->getLastInsertID();

        // Empresa A
        $db->createCommand("INSERT INTO empresa (CORPORACION, NOMBRE, ESTATUS) VALUES ($corpId, 'Empresa A', 'ACTIVO')")->execute();
        $empA = (int) $db->getLastInsertID();

        // Empresa B
        $db->createCommand("INSERT INTO empresa (CORPORACION, NOMBRE, ESTATUS) VALUES ($corpId, 'Empresa B', 'ACTIVO')")->execute();
        $empB = (int) $db->getLastInsertID();

        // Establecimiento y caja genéricos
        $db->createCommand("INSERT INTO establecimiento (CORPORACION, EMPRESA, NOMBRE_COMERCIAL, ESTADO) VALUES ($corpId, $empA, 'Central A', 'ACTIVO')")->execute();
        $estabA = (int) $db->getLastInsertID();
        $db->createCommand("INSERT INTO establecimiento (CORPORACION, EMPRESA, NOMBRE_COMERCIAL, ESTADO) VALUES ($corpId, $empB, 'Central B', 'ACTIVO')")->execute();
        $estabB = (int) $db->getLastInsertID();
        $db->createCommand("INSERT INTO caja (CORPORACION, EMPRESA, ESTABLECIMIENTO, NOMBRE, NUMERO) VALUES ($corpId, $empA, $estabA, 'Caja A', 1)")->execute();
        $db->createCommand("INSERT INTO caja (CORPORACION, EMPRESA, ESTABLECIMIENTO, NOMBRE, NUMERO) VALUES ($corpId, $empB, $estabB, 'Caja B', 1)")->execute();

        // Módulo y opción
        $db->createCommand("INSERT INTO modulo (NOMBRE) VALUES ('Contabilidad')")->execute();
        $modId = (int) $db->getLastInsertID();
        $db->createCommand("INSERT INTO opcion (SORT, TITLE, MODELO, ESTATUS, ACCION, TIPO, MODULO) VALUES (10, 'Partidas', 'partida', '1', 'admin', 'U', '$modId')")->execute();
        $opcionId = (int) $db->getLastInsertID();

        // Perfil Empresa A: solo VER
        $db->createCommand("INSERT INTO perfil (CORPORACION, EMPRESA, NOMBRE, DESCRIPCION) VALUES ($corpId, $empA, 'Contador Jr A', 'Solo lectura en A')")->execute();
        $perfilA = (int) $db->getLastInsertID();
        $db->createCommand("INSERT INTO perfil_detalle (OPCION, PERFIL, ACCION) VALUES ($opcionId, $perfilA, 'VER')")->execute();

        // Perfil Empresa B: BORRAR
        $db->createCommand("INSERT INTO perfil (CORPORACION, EMPRESA, NOMBRE, DESCRIPCION) VALUES ($corpId, $empB, 'Contador Sr B', 'Full en B')")->execute();
        $perfilB = (int) $db->getLastInsertID();
        $db->createCommand("INSERT INTO perfil_detalle (OPCION, PERFIL, ACCION) VALUES ($opcionId, $perfilB, 'BORRAR')")->execute();

        // Usuario multi-empresa
        $db->createCommand("INSERT INTO usuario (USUARIO, ADMIN, ESTATUS, CORPORACION, EMPRESA, ESTABLECIMIENTO, NOMBRES, APELLIDOS) VALUES ('contador_multi', '0', '1', $corpId, $empA, $estabA, 'Carlos', 'Contador')")->execute();
        $userMulti = (int) $db->getLastInsertID();

        // Asignación en Empresa A (perfil solo VER)
        $db->createCommand("INSERT INTO usuario_perfil (CORPORACION, EMPRESA, USUARIO, PERFIL) VALUES ($corpId, $empA, $userMulti, $perfilA)")->execute();

        // Asignación en Empresa B (perfil BORRAR)
        $db->createCommand("INSERT INTO usuario_perfil (CORPORACION, EMPRESA, USUARIO, PERFIL) VALUES ($corpId, $empB, $userMulti, $perfilB)")->execute();

        return [
            'userMulti'       => $userMulti,
            'empA'            => $empA,
            'empB'            => $empB,
            'perfilVerEmpA'   => $perfilA,
            'perfilBorrarEmpB' => $perfilB,
        ];
    }

    /**
     * Seed CRUD hierarchy scenario: perfil_detalle with VER, CREAR,
     * MODIFICAR, BORRAR for the same opcion on different profiles.
     *
     * @return array{userIdVer:int, userIdCrear:int, userIdModificar:int, userIdBorrar:int, opcionId:int, empId:int}
     */
    protected function seedCrudHierarchyScenario(): array
    {
        $db = $this->createDb();

        // Corp/Emp
        $db->createCommand("INSERT INTO corporacion (NOMBRE, ESTADO) VALUES ('CRUD Corp', 'ACTIVO')")->execute();
        $corpId = (int) $db->getLastInsertID();
        $db->createCommand("INSERT INTO empresa (CORPORACION, NOMBRE, ESTATUS) VALUES ($corpId, 'CRUD Emp', 'ACTIVO')")->execute();
        $empId = (int) $db->getLastInsertID();
        $db->createCommand("INSERT INTO establecimiento (CORPORACION, EMPRESA, NOMBRE_COMERCIAL, ESTADO) VALUES ($corpId, $empId, 'CRUD Estab', 'ACTIVO')")->execute();
        $estabId = (int) $db->getLastInsertID();
        $db->createCommand("INSERT INTO caja (CORPORACION, EMPRESA, ESTABLECIMIENTO, NOMBRE, NUMERO) VALUES ($corpId, $empId, $estabId, 'Caja CRUD', 1)")->execute();

        // Módulo y opción
        $db->createCommand("INSERT INTO modulo (NOMBRE) VALUES ('Inventario')")->execute();
        $modId = (int) $db->getLastInsertID();
        $db->createCommand("INSERT INTO opcion (SORT, TITLE, MODELO, ESTATUS, ACCION, TIPO, MODULO) VALUES (20, 'Productos', 'producto', '1', 'admin', 'U', '$modId')")->execute();
        $opcionId = (int) $db->getLastInsertID();

        $ids = ['userIdVer' => 0, 'userIdCrear' => 0, 'userIdModificar' => 0, 'userIdBorrar' => 0];
        $acciones = ['VER', 'CREAR', 'MODIFICAR', 'BORRAR'];

        foreach ($acciones as $accion) {
            $nombrePerfil = "Perfil $accion";
            $db->createCommand("INSERT INTO perfil (CORPORACION, EMPRESA, NOMBRE, DESCRIPCION) VALUES ($corpId, $empId, '$nombrePerfil', 'Perfil con permiso $accion')")->execute();
            $perfilId = (int) $db->getLastInsertID();

            $db->createCommand("INSERT INTO perfil_detalle (OPCION, PERFIL, ACCION) VALUES ($opcionId, $perfilId, '$accion')")->execute();

            $username = 'user_' . strtolower($accion);
            $db->createCommand("INSERT INTO usuario (USUARIO, ADMIN, ESTATUS, CORPORACION, EMPRESA, ESTABLECIMIENTO, NOMBRES) VALUES ('$username', '0', '1', $corpId, $empId, $estabId, '$accion User')")->execute();
            $userId = (int) $db->getLastInsertID();

            $db->createCommand("INSERT INTO usuario_perfil (CORPORACION, EMPRESA, USUARIO, PERFIL) VALUES ($corpId, $empId, $userId, $perfilId)")->execute();

            $key = 'userId' . ($accion === 'VER' ? 'Ver' : ($accion === 'CREAR' ? 'Crear' : ($accion === 'MODIFICAR' ? 'Modificar' : 'Borrar')));
            $ids[$key] = $userId;
        }

        return array_merge($ids, ['opcionId' => $opcionId, 'empId' => $empId]);
    }
}
