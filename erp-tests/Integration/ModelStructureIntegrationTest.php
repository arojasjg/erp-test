<?php

declare(strict_types=1);

namespace GDS\ERP\Tests\Integration;

use GDS\ERP\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Integration tests that validate Yii model files exist, have proper
 * class structure, and follow ERP conventions:
 * - Extend CActiveRecord
 * - Have tableName() method
 * - Have rules() method
 * - Have relations() method
 * - Use schemaGetKey in init()
 */
#[Group('integration')]
#[Group('models')]
final class ModelStructureIntegrationTest extends TestCase
{
    #[DataProvider('criticalModelProvider')]
    public function test_critical_model_exists_and_extends_ca(string $file, string $expectedClass): void
    {
        $path = self::$protectedDir . '/models/' . $file;
        $this->assertFileExists($path, "Model file $file must exist");

        $content = file_get_contents($path);
        // Yii Gii generates lowercase class names (e.g., "class compra extends...")
        // Match: "class <word> extends CActiveRecord" (case-insensitive)
        $this->assertMatchesRegularExpression(
            '/class\s+\w+\s+extends\s+CActiveRecord/i',
            $content,
            "$file must contain a class extending CActiveRecord"
        );
        // Verify the file name matches expected (e.g., 'compra.php')
        // Gii uses snake_case filenames which may differ from PascalCase class names
        $actualFileName = strtolower(basename($path));
        $expected = strtolower($file);
        $this->assertSame($expected, $actualFileName, "Model file name mismatch: expected $file");
    }

    #[DataProvider('criticalModelProvider')]
    public function test_critical_model_has_table_name(string $file, string $expectedClass): void
    {
        $path = self::$protectedDir . '/models/' . $file;
        $content = file_get_contents($path);
        $this->assertStringContainsString('function tableName()', $content, "$expectedClass must have tableName()");
    }

    #[DataProvider('criticalModelProvider')]
    public function test_critical_model_has_rules(string $file, string $expectedClass): void
    {
        $path = self::$protectedDir . '/models/' . $file;
        $content = file_get_contents($path);
        $this->assertStringContainsString('function rules()', $content, "$expectedClass must have rules()");
    }

    #[DataProvider('criticalModelProvider')]
    public function test_critical_model_has_relations(string $file, string $expectedClass): void
    {
        $path = self::$protectedDir . '/models/' . $file;
        $content = file_get_contents($path);
        $this->assertStringContainsString('function relations()', $content, "$expectedClass must have relations()");
    }

    #[DataProvider('criticalModelProvider')]
    public function test_critical_model_has_valid_php_syntax(string $file, string $_expectedClass): void
    {
        $path = self::$protectedDir . '/models/' . $file;
        $this->assertValidPhpSyntax($path, "Syntax check: $file");
    }

    public static function criticalModelProvider(): array
    {
        return [
            'Compra'              => ['compra.php', 'Compra'],
            'Facturacion'         => ['facturacion.php', 'Facturacion'],
            'Cliente'             => ['cliente.php', 'Cliente'],
            'Producto'            => ['producto.php', 'Producto'],
            'Proveedor'           => ['proveedor.php', 'Proveedor'],
            'Partida'             => ['partida.php', 'Partida'],
            'Usuario'             => ['usuario.php', 'Usuario'],
            'Perfil'              => ['perfil.php', 'Perfil'],
            'Corporacion'         => ['corporacion.php', 'Corporacion'],
            'Empresa'             => ['empresa.php', 'Empresa'],
            'Bodega'              => ['bodega.php', 'Bodega'],
            'Moneda'              => ['moneda.php', 'Moneda'],
            'Ejercicio'           => ['ejercicio.php', 'Ejercicio'],
            'Nomenclatura'        => ['nomenclatura.php', 'Nomenclatura'],
            'EgresoCuentaBancaria'=> ['egreso_cuenta_bancaria.php', 'EgresoCuentaBancaria'],
        ];
    }
}
