<?php

declare(strict_types=1);

namespace GDS\ERP\Tests\Unit\Controllers;

use GDS\ERP\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Verifies _dcSinPartidaMeta() data integrity:
 * - All column references that collide with `partida` table columns
 *   (DOCUMENTO, CORRELATIVO, RESUMEN) must be prefixed with `t.`
 * - nom.SED must NOT appear (replaced by nom.SUMA_EN_DEBE)
 * - diferencia_iva alias must NOT be used in HAVING (replaced by full expression)
 *
 * Bugs fixed:
 * - nom.SED → nom.SUMA_EN_DEBE (columna no existía en nomenclatura)
 * - DOCUMENTO/CORRELATIVO/RESUMEN sin calificar → ambiguos con partida JOIN
 * - diferencia_iva en HAVING → "reference to group function not supported"
 */
#[Group('unit')]
#[Group('controllers')]
#[Group('regression')]
#[Group('accounting')]
final class DiagnosticoContableMetaTest extends TestCase
{
    private static string $ctrlPath;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$ctrlPath = self::$protectedDir . '/controllers/Diagnostico_contableController.php';
    }

    // ── File exists ──────────────────────────────────────────────────

    public function test_diagnostico_contable_controller_exists(): void
    {
        $this->assertFileExists(self::$ctrlPath);
    }

    // ── Fix 2: nom.SED removed ───────────────────────────────────────

    public function test_nom_sed_replaced_with_nom_suma_en_debe(): void
    {
        $content = file_get_contents(self::$ctrlPath);

        $this->assertStringNotContainsString(
            'nom.SED',
            $content,
            'nom.SED must be replaced by nom.SUMA_EN_DEBE'
        );

        $this->assertStringContainsString(
            'nom.SUMA_EN_DEBE',
            $content,
            'nom.SUMA_EN_DEBE must be present (replacement for nom.SED)'
        );
    }

    // ── Fix 3: DOCUMENTO uses t. prefix in metadata ──────────────────

    #[DataProvider('documentoTablesProvider')]
    public function test_documento_references_use_t_prefix(string $tableKey): void
    {
        $content = file_get_contents(self::$ctrlPath);

        // Scope to _dcSinPartidaMeta() method only
        $sinPartidaBody = $this->extractMethodBody($content, '_dcSinPartidaMeta');
        if ($sinPartidaBody === null) {
            $this->markTestSkipped('Could not extract _dcSinPartidaMeta method body');
        }

        // Extract the meta entry for this table
        $pattern = "/'" . preg_quote($tableKey, '/') . "'\s*=>\s*array\(.*?'doc'\s*=>\s*\"([^\"]+)\"/s";
        if (!preg_match($pattern, $sinPartidaBody, $m)) {
            $this->markTestSkipped("Could not parse meta entry for $tableKey");
        }

        $docExpr = $m[1];

        // DOCUMENTO references must be qualified with t.
        if (preg_match('/\bIFNULL\s*\(\s*DOCUMENTO\s*,/', $docExpr)
            || preg_match('/\bCAST\s*\(\s*IFNULL\s*\(\s*DOCUMENTO\b/', $docExpr)
        ) {
            $this->fail(
                "Table '$tableKey': DOCUMENTO reference without t. prefix in doc expression: $docExpr"
            );
        }

        // Must use t.DOCUMENTO (or not reference DOCUMENTO at all via CAST)
        if (str_contains($docExpr, 'DOCUMENTO') && !str_contains($docExpr, 't.DOCUMENTO') && !str_contains($docExpr, 't.SERIE')) {
            $this->fail(
                "Table '$tableKey': DOCUMENTO in doc expression must use t.DOCUMENTO: $docExpr"
            );
        }

        $this->assertTrue(true, "$tableKey doc expression OK: $docExpr");
    }

    /**
     * @return array<string, array{string}>
     */
    public static function documentoTablesProvider(): array
    {
        return [
            'nota_de_credito_cliente'    => ['nota_de_credito_cliente'],
            'nota_de_credito_proveedor'  => ['nota_de_credito_proveedor'],
            'nota_de_debito_cliente'     => ['nota_de_debito_cliente'],
            'nota_de_debito_proveedor'   => ['nota_de_debito_proveedor'],
            'nota_de_abono_proveedor'    => ['nota_de_abono_proveedor'],
            'ingreso_cuenta_bancaria'    => ['ingreso_cuenta_bancaria'],
            'cuenta_por_cobrar_cobro'    => ['cuenta_por_cobrar_cobro'],
            'cuenta_por_pagar_pago'      => ['cuenta_por_pagar_pago'],
        ];
    }

    // ── Fix 3: CORRELATIVO uses t. prefix in metadata ────────────────

    #[DataProvider('correlativoTablesProvider')]
    public function test_correlativo_references_use_t_prefix(string $tableKey): void
    {
        $content = file_get_contents(self::$ctrlPath);

        // Scope to _dcSinPartidaMeta() method only
        $sinPartidaBody = $this->extractMethodBody($content, '_dcSinPartidaMeta');
        if ($sinPartidaBody === null) {
            $this->markTestSkipped('Could not extract _dcSinPartidaMeta method body');
        }

        $pattern = "/'" . preg_quote($tableKey, '/') . "'\s*=>\s*array\(.*?'doc'\s*=>\s*\"([^\"]+)\"/s";
        if (!preg_match($pattern, $sinPartidaBody, $m)) {
            $this->markTestSkipped("Could not parse meta entry for $tableKey");
        }

        $docExpr = $m[1];

        // CORRELATIVO without t. prefix is an error
        if (preg_match('/\bCORRELATIVO\b/', $docExpr) && !str_contains($docExpr, 't.CORRELATIVO')) {
            $this->fail(
                "Table '$tableKey': CORRELATIVO without t. prefix in doc expression: $docExpr"
            );
        }

        $this->assertTrue(true, "$tableKey doc expression OK: $docExpr");
    }

    /**
     * @return array<string, array{string}>
     */
    public static function correlativoTablesProvider(): array
    {
        return [
            'entrada_de_inventario'      => ['entrada_de_inventario'],
            'ajuste_de_inventario'       => ['ajuste_de_inventario'],
            'traspaso_de_inventario'     => ['traspaso_de_inventario'],
            'entrega_de_inventario'      => ['entrega_de_inventario'],
        ];
    }

    // ── Fix 3: RESUMEN uses t. prefix ────────────────────────────────

    public function test_resumen_reference_uses_t_prefix(): void
    {
        $content = file_get_contents(self::$ctrlPath);

        // Scope to _dcSinPartidaMeta() method only (avoid matching
        // _dcNoPartidaMeta which has same table keys but different structure).
        $sinPartidaBody = $this->extractMethodBody($content, '_dcSinPartidaMeta');
        if ($sinPartidaBody === null) {
            $this->markTestSkipped('Could not extract _dcSinPartidaMeta method body');
        }

        $pattern = "/'egreso_cuenta_bancaria'\s*=>\s*array\(.*?'doc'\s*=>\s*\"([^\"]+)\"/s";
        if (!preg_match($pattern, $sinPartidaBody, $m)) {
            $this->markTestSkipped('Could not parse meta entry for egreso_cuenta_bancaria');
        }

        $docExpr = $m[1];

        $this->assertStringContainsString(
            't.RESUMEN',
            $docExpr,
            "egreso_cuenta_bancaria: RESUMEN must use t. prefix: $docExpr"
        );

        if (preg_match('/\bRESUMEN\b/', $docExpr) && !str_contains($docExpr, 't.RESUMEN')) {
            $this->fail("egreso_cuenta_bancaria: RESUMEN without t. prefix: $docExpr");
        }
    }

    /**
     * Extracts the body of a method from PHP source, handling nested braces.
     *
     * @return string|null Method body (between first { and matching }) or null
     */
    private function extractMethodBody(string $source, string $methodName): ?string
    {
        // Find "function methodName"
        $pos = strpos($source, "function $methodName");
        if ($pos === false) {
            return null;
        }

        // Find opening brace
        $openPos = strpos($source, '{', $pos);
        if ($openPos === false) {
            return null;
        }

        // Brace matching
        $depth = 1;
        $i = $openPos + 1;
        $len = strlen($source);
        while ($i < $len && $depth > 0) {
            $ch = $source[$i];
            if ($ch === '{') {
                $depth++;
            } elseif ($ch === '}') {
                $depth--;
            }
            $i++;
        }

        if ($depth !== 0) {
            return null; // Unbalanced braces
        }

        return substr($source, $openPos + 1, $i - $openPos - 2);
    }

    // ── Fix 4: diferencia_iva not in HAVING ──────────────────────────

    public function test_diferencia_iva_not_used_in_having(): void
    {
        $content = file_get_contents(self::$ctrlPath);

        // Check that HAVING uses the full expression, not the alias
        $this->assertStringNotContainsString(
            "HAVING ABS(diferencia_iva)",
            $content,
            'diferencia_iva alias must NOT appear in HAVING clause — use full expression instead'
        );

        $this->assertStringContainsString(
            'HAVING ABS(ROUND(',
            $content,
            'HAVING must use the full ROUND(...) expression instead of diferencia_iva alias'
        );
    }

    // ── Syntactic validity ───────────────────────────────────────────

    public function test_diagnostico_contable_controller_has_valid_syntax(): void
    {
        $this->assertValidPhpSyntax(self::$ctrlPath);
    }
}
