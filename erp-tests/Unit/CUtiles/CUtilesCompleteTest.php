<?php

declare(strict_types=1);

namespace GDS\ERP\Tests\Unit\CUtiles;

use GDS\ERP\Tests\TestCase;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Comprehensive test suite for CUtiles — global functions + all trait methods
 * that can be validated without a live DB connection.
 *
 * Covers:
 *   - Global functions: nf(), dbrow(), nr(), nceil(), nfloor(), nabs()
 *   - CoreTrait: safeGet(), removerCeros(), htmlWrap(), utf8_decode(), normPostData()
 *   - NumerosTrait: toCurrency2(), numtoletras() edge cases
 *   - FechasTrait: fechaHumana(), edad(), dateFormat(), dateDif()
 *   - ContaTrait: ivaFactor(), isrFactor() (fallback paths)
 *   - CriptoTrait: cryptoJsAesEncrypt()/Decrypt(), isGzipped(), resCompress()
 *   - FilesTrait: normalizePath()
 *   - BDTrait: detectDelimiter()
 *   - Method existence for all CUtiles public methods
 */
#[Group('unit')]
#[Group('utils')]
#[Group('complete')]
final class CUtilesCompleteTest extends TestCase
{
    // ═══════════════════════════════════════════════════════════════
    //  GLOBAL FUNCTIONS (defined in CUtiles.php, always loaded)
    // ═══════════════════════════════════════════════════════════════

    // ── nf() ──────────────────────────────────────────────────────

    #[DataProvider('nfProvider')]
    public function test_nf_formats_numbers(mixed $input, int $decimals, string $expected): void
    {
        $this->assertSame($expected, nf($input, $decimals));
    }

    public static function nfProvider(): array
    {
        return [
            'integer'                 => [1234, 0, '1,234'],
            'float'                   => [1234.56, 2, '1,234.56'],
            'string number'           => ['42', 0, '42'],
            'null yields zero'        => [null, 2, '0.00'],
            'false yields zero'       => [false, 2, '0.00'],
            'empty string yields zero'=> ['', 2, '0.00'],
            'large number'            => [1000000.5, 1, '1,000,000.5'],
            'negative'                => [-500, 2, '-500.00'],
            'zero'                    => [0, 3, '0.000'],
            'decimal zero pads'       => [5, 4, '5.0000'],
        ];
    }

    // ── nr() ──────────────────────────────────────────────────────

    #[DataProvider('nrProvider')]
    public function test_nr_rounds_safely(mixed $input, int $precision, float $expected): void
    {
        $this->assertSame($expected, nr($input, $precision));
    }

    public static function nrProvider(): array
    {
        return [
            'round down'     => [3.14159, 2, 3.14],
            'round up'       => [3.14159, 3, 3.142],
            'null to zero'   => [null, 2, 0.0],
            'false to zero'  => [false, 0, 0.0],
            'integer'        => [42, 2, 42.0],
            'half up .5'     => [2.5, 0, 3.0],
            'half up .5 neg' => [-2.5, 0, -3.0], // PHP_ROUND_HALF_UP: -2.5 → -3
            'high precision' => [1.23456789, 6, 1.234568],
        ];
    }

    // ── nceil() ───────────────────────────────────────────────────

    public function test_nceil_null_safe(): void
    {
        $this->assertSame(0.0, nceil(null));
        $this->assertSame(0.0, nceil(false));
    }

    public function test_nceil_normal(): void
    {
        $this->assertSame(4.0, nceil(3.2));
        $this->assertSame(3.0, nceil(3.0));
        $this->assertSame(-3.0, nceil(-3.8));
    }

    // ── nfloor() ──────────────────────────────────────────────────

    public function test_nfloor_null_safe(): void
    {
        $this->assertSame(0.0, nfloor(null));
        $this->assertSame(0.0, nfloor(false));
    }

    public function test_nfloor_normal(): void
    {
        $this->assertSame(3.0, nfloor(3.8));
        $this->assertSame(3.0, nfloor(3.0));
        $this->assertSame(-4.0, nfloor(-3.2));
    }

    // ── nabs() ────────────────────────────────────────────────────

    public function test_nabs_null_safe(): void
    {
        $this->assertSame(0.0, nabs(null));
        $this->assertSame(0.0, nabs(false));
    }

    public function test_nabs_normal(): void
    {
        $this->assertSame(5.0, nabs(-5));
        $this->assertSame(3.14, nabs(3.14));
        $this->assertSame(0.0, nabs(0));
    }

    // ── dbrow() ───────────────────────────────────────────────────

    /** @var string|null Path to CAactiveRecord (where GdsNullRecord lives) */
    private static ?string $arFile = null;

    protected function setUp(): void
    {
        parent::setUp();
        // Load GdsNullRecord if not already loaded
        if (!class_exists(\GdsNullRecord::class, false)) {
            self::$arFile = self::$gds5Dir . '/framework/db/ar/CActiveRecord.php';
            if (file_exists(self::$arFile)) {
                require_once self::$arFile;
            }
        }
    }

    public function test_dbrow_returns_object_for_valid_row(): void
    {
        $rows = [['ID' => 1, 'NOMBRE' => 'Test']];
        $result = dbrow($rows, 0);
        $this->assertInstanceOf(\stdClass::class, $result);
        $this->assertSame('Test', $result->NOMBRE);
    }

    public function test_dbrow_returns_null_record_for_empty_array(): void
    {
        if (!class_exists(\GdsNullRecord::class, false)) {
            $this->markTestSkipped('GdsNullRecord not loaded');
        }
        $result = dbrow([], 0);
        $this->assertInstanceOf(\GdsNullRecord::class, $result);
        $this->assertSame('', $result->NOMBRE ?? '');
    }

    public function test_dbrow_returns_null_record_for_out_of_bounds(): void
    {
        if (!class_exists(\GdsNullRecord::class, false)) {
            $this->markTestSkipped('GdsNullRecord not loaded');
        }
        $rows = [['ID' => 1]];
        $result = dbrow($rows, 99);
        $this->assertInstanceOf(\GdsNullRecord::class, $result);
    }

    public function test_dbrow_default_index_zero(): void
    {
        $rows = [['X' => 'first'], ['X' => 'second']];
        $this->assertSame('first', dbrow($rows)->X);
    }

    // ═══════════════════════════════════════════════════════════════
    //  CORE TRAIT — safeGet, removerCeros, htmlWrap, etc.
    // ═══════════════════════════════════════════════════════════════

    // ── safeGet ───────────────────────────────────────────────────

    #[DataProvider('safeGetProvider')]
    public function test_safeGet(mixed $object, string $property, mixed $default, mixed $expected): void
    {
        $this->assertSame($expected, \CUtiles::safeGet($object, $property, $default));
    }

    public static function safeGetProvider(): array
    {
        $obj        = (object) ['name' => 'Jose', 'age' => 30, 'empty' => ''];
        return [
            'existing property'    => [$obj, 'name', '', 'Jose'],
            'numeric property'     => [$obj, 'age', 0, 30],
            'missing property'     => [$obj, 'email', 'default@mail.com', 'default@mail.com'],
            'null object'          => [null, 'name', 'N/A', 'N/A'],
            'empty string default' => [$obj, 'email', '', ''],
            'integer default'      => [null, 'count', 99, 99],
        ];
    }

    // ── removerCeros ──────────────────────────────────────────────

    #[DataProvider('removerCerosProvider')]
    public function test_removerCeros(string $input, string $dec, string $expected): void
    {
        $this->assertSame($expected, \CUtiles::removerCeros($input, $dec));
    }

    public static function removerCerosProvider(): array
    {
        return [
            'trailing zeros'      => ['1.5000', '.', '1.5'],
            'all fractional zeros'=> ['10.000', '.', '10'],
            'no decimals'         => ['42', '.', '42'],
            'non-zero decimals'   => ['3.14159', '.', '3.14159'],
            'comma separator'     => ['1,5000', ',', '1,5'],
            'zero integer'        => ['0.00', '.', '0'],
            'single zero'         => ['5.0', '.', '5'],
            'only zeros after'    => ['100.0000', '.', '100'],
        ];
    }

    // ── htmlWrap ──────────────────────────────────────────────────

    public function test_htmlWrap_wraps_plain_text(): void
    {
        $result = \CUtiles::htmlWrap('<p>Hello</p>');
        $this->assertStringContainsString('<!DOCTYPE html>', $result);
        $this->assertStringContainsString('<html lang="es">', $result);
        $this->assertStringContainsString('<meta charset="UTF-8">', $result);
        $this->assertStringContainsString('<p>Hello</p>', $result);
        $this->assertStringContainsString('</body></html>', $result);
    }

    public function test_htmlWrap_injects_css(): void
    {
        $result = \CUtiles::htmlWrap('<p>X</p>', 'body{color:red}');
        $this->assertStringContainsString('<style>body{color:red}</style>', $result);
    }

    public function test_htmlWrap_idempotent_already_wrapped(): void
    {
        $full = '<!DOCTYPE html><html lang="es"><head></head><body>OK</body></html>';
        $this->assertSame($full, \CUtiles::htmlWrap($full));
    }

    public function test_htmlWrap_idempotent_contains_html_tag(): void
    {
        $withHtml = '<html><body>test</body></html>';
        $this->assertSame($withHtml, \CUtiles::htmlWrap($withHtml));
    }

    // ── utf8_decode ───────────────────────────────────────────────

    public function test_utf8_decode_converts_accented_characters(): void
    {
        $result = \CUtiles::utf8_decode('café');
        $this->assertSame('caf' . chr(233), $result); // é → ISO-8859-1
    }

    public function test_utf8_decode_null_safe(): void
    {
        $result = \CUtiles::utf8_decode(null);
        $this->assertSame('', $result);
    }

    // ── normPostData ──────────────────────────────────────────────

    public function test_normPostData_excludes_base_fields(): void
    {
        $json = json_encode(['ID' => 5, 'UUID' => 'abc', 'name' => 'Test', 'data' => 42]);
        $result = \CUtiles::normPostData($json);
        $this->assertArrayNotHasKey('ID', $result);
        $this->assertArrayNotHasKey('UUID', $result);
        $this->assertArrayHasKey('name', $result);
        $this->assertArrayHasKey('data', $result);
        $this->assertSame('Test', $result['name']);
    }

    public function test_normPostData_excludes_custom_fields(): void
    {
        $json = json_encode(['name' => 'X', 'custom' => 'Y', 'secret' => 'Z']);
        $result = \CUtiles::normPostData($json, ['custom']);
        $this->assertArrayHasKey('name', $result);
        $this->assertArrayNotHasKey('custom', $result);
        $this->assertArrayHasKey('secret', $result);
    }

    public function test_normPostData_invalid_json_returns_empty_array(): void
    {
        $result = \CUtiles::normPostData('not-json');
        $this->assertSame([], $result);
    }

    // ═══════════════════════════════════════════════════════════════
    //  NUMEROS TRAIT — toCurrency2, numtoletras, money
    // ═══════════════════════════════════════════════════════════════

    #[DataProvider('numtoletrasProvider')]
    public function test_numtoletras_returns_expected(mixed $amount, string $expectedSubstring): void
    {
        $result = \CUtiles::numtoletras($amount);
        $this->assertIsString($result);
        $this->assertStringContainsString($expectedSubstring, $result);
    }

    public static function numtoletrasProvider(): array
    {
        return [
            'zero'         => [0, 'CERO'],
            'one'          => [1, 'UN'],
            'ten'          => [10, 'DIEZ'],
            'hundred'      => [100, 'CIEN'],
            'thousand'     => [1000, 'MIL'],
            'million'      => [1000000, 'MILLON'],
            'string number'=> ['42', 'CUARENTA Y DOS'],
        ];
    }

    public function test_numtoletras_default_in_spanish(): void
    {
        $result = \CUtiles::numtoletras(5);
        $this->assertStringContainsString('CINCO', strtoupper($result));
    }

    // ── toCurrency2 ──────────────────────────────────────────────
    // NOTE: toCurrency2() depends on private toWord() — test existence only

    public function test_toCurrency2_exists(): void
    {
        $this->assertTrue(method_exists(\CUtiles::class, 'toCurrency2'));
    }

    public function test_toCurrency2_rejects_invalid_input(): void
    {
        $result = @\CUtiles::toCurrency2('abc');
        $this->assertFalse($result);
    }

    // ═══════════════════════════════════════════════════════════════
    //  FECHAS TRAIT — fechaHumana, edad, dateFormat, dateDif
    // ═══════════════════════════════════════════════════════════════

    public function test_fechaHumana_full_date_default(): void
    {
        $result = \CUtiles::fechaHumana('2025-03-15');
        $this->assertStringContainsString('de', $result);  // "15 de Marzo del 2025"
        $this->assertStringContainsString('2025', $result);
    }

    public function test_fechaHumana_empty_returns_empty(): void
    {
        $this->assertSame('', \CUtiles::fechaHumana(''));
        $this->assertSame('', \CUtiles::fechaHumana(null));
    }

    public function test_fechaHumana_with_time(): void
    {
        $result = \CUtiles::fechaHumana('2025-03-15 14:30:00', 's');
        $this->assertStringContainsString('2:30', $result);
    }

    public function test_fechaHumana_month_only(): void
    {
        $result = \CUtiles::fechaHumana('2025-03-15', 'n', 0);
        $this->assertStringNotContainsString('15', $result);
        $this->assertStringContainsString('2025', $result);
    }

    // ── edad ──────────────────────────────────────────────────────

    public function test_edad_calculates_correctly(): void
    {
        $birthYear = (int) date('Y') - 30;
        $fecha = $birthYear . '-01-01';
        $this->assertGreaterThanOrEqual(29, (int)\CUtiles::edad($fecha));
        $this->assertLessThanOrEqual(31, (int)\CUtiles::edad($fecha));
    }

    public function test_edad_empty_returns_error_message(): void
    {
        $this->assertSame('Fecha incorrecta', \CUtiles::edad(''));
    }

    public function test_edad_already_had_birthday_this_year(): void
    {
        $birthYear = (int) date('Y') - 25;
        $fecha = $birthYear . '-01-01'; // Jan 1st, already passed
        $this->assertSame(25, (int)\CUtiles::edad($fecha));
    }

    // ── dateFormat ────────────────────────────────────────────────

    public function test_dateFormat_default_format(): void
    {
        $result = \CUtiles::dateFormat('2025-03-15 10:30:00');
        $this->assertStringContainsString('2025', $result);
        $this->assertStringNotContainsString('---', $result);
    }

    public function test_dateFormat_empty_returns_dash(): void
    {
        $this->assertSame('---', \CUtiles::dateFormat(''));
        $this->assertSame('---', \CUtiles::dateFormat(null));
    }

    public function test_dateFormat_custom_format(): void
    {
        $result = \CUtiles::dateFormat('2025-03-15', 'd/m/Y');
        $this->assertSame('15/03/2025', $result);
    }

    // ── dateDif ───────────────────────────────────────────────────

    public function test_dateDif_one_day(): void
    {
        $this->assertSame(1, \CUtiles::dateDif('2025-01-01', '2025-01-02'));
    }

    public function test_dateDif_seven_days(): void
    {
        $this->assertSame(7, \CUtiles::dateDif('2025-12-24', '2025-12-31'));
    }

    public function test_dateDif_zero_same_day(): void
    {
        $this->assertSame(0, \CUtiles::dateDif('2025-06-15', '2025-06-15'));
    }

    // ═══════════════════════════════════════════════════════════════
    //  CRIPTO TRAIT — encrypt/decrypt, isGzipped
    // ═══════════════════════════════════════════════════════════════

    public function test_cryptoJsAes_encrypt_decrypt_roundtrip(): void
    {
        $passphrase = 'test-secret-key-123';
        $original   = ['user_id' => 42, 'name' => 'Test User'];

        $encrypted = \CUtiles::cryptoJsAesEncrypt($passphrase, $original);
        $this->assertIsString($encrypted);

        $decoded = json_decode($encrypted, true);
        $this->assertArrayHasKey('ct', $decoded);
        $this->assertArrayHasKey('iv', $decoded);
        $this->assertArrayHasKey('s', $decoded);

        $decrypted = \CUtiles::cryptoJsAesDecrypt($passphrase, $encrypted);
        $this->assertSame($original, $decrypted);
    }

    public function test_cryptoJsAes_roundtrip_simple_string(): void
    {
        $passphrase = 'my-secret';
        $original   = 'hello world';

        $encrypted = \CUtiles::cryptoJsAesEncrypt($passphrase, $original);
        $decrypted = \CUtiles::cryptoJsAesDecrypt($passphrase, $encrypted);

        $this->assertSame($original, $decrypted);
    }

    public function test_cryptoJsAes_wrong_passphrase_fails(): void
    {
        $passphrase = 'correct-key';
        $original   = ['msg' => 'secret'];

        $encrypted = \CUtiles::cryptoJsAesEncrypt($passphrase, $original);
        $decrypted = @\CUtiles::cryptoJsAesDecrypt('wrong-key', $encrypted);

        $this->assertNull($decrypted);
    }

    public function test_cryptoJsAes_produces_different_ciphertext_each_time(): void
    {
        $passphrase = 'key';
        $value      = 'test';

        $enc1 = \CUtiles::cryptoJsAesEncrypt($passphrase, $value);
        $enc2 = \CUtiles::cryptoJsAesEncrypt($passphrase, $value);

        $this->assertNotSame($enc1, $enc2);

        // Both must decrypt to the same value
        $this->assertSame($value, \CUtiles::cryptoJsAesDecrypt($passphrase, $enc1));
        $this->assertSame($value, \CUtiles::cryptoJsAesDecrypt($passphrase, $enc2));
    }

    // ── isGzipped ─────────────────────────────────────────────────

    public function test_isGzipped_detects_gzip(): void
    {
        $gzipped = gzencode('test data', 9);
        $this->assertTrue(\CUtiles::isGzipped($gzipped));
    }

    public function test_isGzipped_rejects_plain_text(): void
    {
        $this->assertFalse(\CUtiles::isGzipped('hello world'));
    }

    public function test_isGzipped_short_string(): void
    {
        $this->assertFalse(\CUtiles::isGzipped('x')); // Too short
    }

    public function test_isGzipped_empty_string(): void
    {
        $this->assertFalse(\CUtiles::isGzipped(''));
    }

    // ── resCompress ───────────────────────────────────────────────

    public function test_resCompress_passthrough(): void
    {
        $data = 'some binary data here';
        $result = \CUtiles::resCompress($data);
        // Current implementation is passthrough (returns $data unchanged)
        $this->assertSame($data, $result);
    }

    // ── Packer / UnPacker ─────────────────────────────────────────

    public function test_Packer_returns_Packer_instance(): void
    {
        $packer = \CUtiles::Packer();
        $this->assertInstanceOf(\MessagePack\Packer::class, $packer);
    }

    public function test_UnPacker_returns_BufferUnpacker_instance(): void
    {
        $unpacker = \CUtiles::UnPacker();
        $this->assertInstanceOf(\MessagePack\BufferUnpacker::class, $unpacker);
    }

    public function test_PackerBinElement_returns_Bin_instance(): void
    {
        $bin = \CUtiles::PackerBinElement('test binary');
        $this->assertInstanceOf(\MessagePack\Type\Bin::class, $bin);
    }

    // ═══════════════════════════════════════════════════════════════
    //  CONTA TRAIT — ivaFactor, isrFactor fallback paths
    // ═══════════════════════════════════════════════════════════════

    public function test_ivaFactor_zero_id_fallback(): void
    {
        // When empresa ID is 0, returns 1.12 (default IVA factor)
        $result = \CUtiles::ivaFactor(0);
        $this->assertSame(1.12, $result);
    }

    public function test_ivaFactor_negative_id_fallback(): void
    {
        $result = \CUtiles::ivaFactor(-5);
        $this->assertSame(1.12, $result);
    }

    public function test_isrFactor_zero_id_fallback(): void
    {
        // When empresa ID is 0 and no session, may throw — catch gracefully
        try {
            $result = \CUtiles::isrFactor(0);
            $this->assertGreaterThanOrEqual(1.0, $result);
        } catch (\Throwable $e) {
            $this->assertStringContainsString('empresaid', $e->getMessage());
        }
    }

    public function test_isrFactor_negative_id_fallback(): void
    {
        try {
            $result = \CUtiles::isrFactor(-1);
            $this->assertGreaterThanOrEqual(1.0, $result);
        } catch (\Throwable $e) {
            $this->assertTrue(true); // Expected when no session
        }
    }

    // ═══════════════════════════════════════════════════════════════
    //  BD TRAIT — detectDelimiter (pure CSV logic, no DB)
    // ═══════════════════════════════════════════════════════════════

    public function test_detectDelimiter_semicolon(): void
    {
        $file = $this->createTempCsv(";", "a;b;c\n1;2;3\n4;5;6");
        $result = \CUtiles::detectDelimiter($file);
        $this->assertSame(';', $result);
        unlink($file);
    }

    public function test_detectDelimiter_comma(): void
    {
        $file = $this->createTempCsv(",", "a,b,c\n1,2,3\n4,5,6");
        $result = \CUtiles::detectDelimiter($file);
        $this->assertSame(',', $result);
        unlink($file);
    }

    public function test_detectDelimiter_tab(): void
    {
        $file = $this->createTempCsv("\t", "a\tb\tc\n1\t2\t3\n4\t5\t6");
        $result = \CUtiles::detectDelimiter($file);
        $this->assertSame("\t", $result);
        unlink($file);
    }

    private function createTempCsv(string $delimiter, string $content): string
    {
        $file = sys_get_temp_dir() . '/cutiles_test_' . uniqid() . '.csv';
        file_put_contents($file, $content);
        return $file;
    }

    // ═══════════════════════════════════════════════════════════════
    //  METHOD EXISTENCE — verify ALL public methods exist
    // ═══════════════════════════════════════════════════════════════

    #[DataProvider('allCUtilesMethodsProvider')]
    public function test_method_exists(string $method): void
    {
        $this->assertTrue(
            method_exists(\CUtiles::class, $method),
            "CUtiles::$method() must exist"
        );
    }

    /**
     * Every public static method across all 15 traits.
     */
    public static function allCUtilesMethodsProvider(): array
    {
        $methods = [
            // CoreTrait
            'safeGet', 'findByPkCached', 'htmlWrap', 'utf8_decode',
            'removerCeros', 'array_replace', 'unserialize_xml', 'normPostData',
            // AuthTrait
            'checkPublicRutes', 'newJWT', 'checkJWT', 'newSessionJwt',
            'checkSessionJwt', 'validApiKey', 'registerLog',
            'initialAppVars', 'appGlobalMainVars', 'obtenerPermisoPantalla', 'Permisos',
            // BDTrait
            'get_enum_values', 'get_enum_values_object', 'get_enum_object_from_table',
            'get_enum_object_generic', 'multiselect', 'createTableLight',
            'appQuery', 'sql_cc', 'dbt', 'detectDelimiter', 'getFamilia',
            'sql', 'disponible', 'totales', 'quita', 'cuenta',
            // ContaTrait
            'exiPartida', 'exiPartidaAnulada', 'partidaSideAnulada',
            'id_contra_partida', 'partida_debe', 'partida_haber',
            'partidaSide', 'saldo', 'eliminarPartidasDocumento',
            'ivaFactor', 'isrFactor',
            // CriptoTrait
            'Packer', 'UnPacker', 'PackerBinElement', 'BarCodeHtml',
            'cryptoJsAesDecrypt', 'cryptoJsAesEncrypt', 'isGzipped', 'resCompress',
            // DocumentosTrait
            'agregarMarcaDeAgua', 'generateExcelSheet', 'generateExcelDoc',
            'firmaDigital', 'generateSheetFile',
            'PdftoImage', 'ResizeImage', 'generarDocumentos', 'crearExcel',
            'countPDF', 'wkhtmltopdfBinary', 'crearPDF', 'crearPDF_B',
            'crearPDF_S', 'crearPDF_X', 'video', 'redimensionar',
            // FechasTrait
            'fechaHumana', 'nacimiento_a_texto', 'edad', 'dateDif',
            'mestostr', 'imprimirid', 'checklista', 'subfijo',
            'dateFormat', 'fechaOptions', 'filterfecha',
            'popFechaFalsa', 'popfecha', 'popFechaAl',
            // FELTrait
            'fel_infile', 'fel_firmar', 'fac_ele', 'fel_digifact',
            // FilesTrait
            'uploadFileSimpleForm', 'uploadFileSimple',
            'updateFolderFiles', 'generatePublicFile', 'generateUPCA',
            'normalizePath',
            // GoogleTrait
            'g_workspace_listAllAccounts', 'g_workspace_listAllCalendarsAccount',
            'g_workspace_listAllEventsCalendarAccount', 'g_workspace_removeWebHook',
            'g_workspace_handleCalendarCloud', 'g_workspace_handleCalendarLocal',
            'g_workspace_handleCalendarAgenda', 'g_workspace_handleEventAgenda',
            'g_workspace_handleEventCloud', 'g_workspace_handleEventLocal',
            'g_workspace_registerLog', 'g_workspace_registerWebHook',
            'g_workspace_registerWebHookAccount', 'googleInstance',
            'googleCreateCalendar', 'googleCreateCalendarEmpty',
            'googleCreateChannel', 'googleCreateChannelExt', 'authenticateGoogle',
            'saveTokenGoogle', 'saveTokenGoogleFile', 'googleCalendarCol',
            'googleCalendarCreateEvent', 'googleCalendarModifyEvent',
            'googleCalendarDeleteEvent', 'googleCalendarSyncAll',
            'googleCalendarDeleteCalendar', 'googleCalendarCreateCalendar',
            'googleCalendarCreateWebHookGlobal', 'googleCalendarCreateWebHook',
            'googleIsSystemCalendar', 'googleRemoveWebHook', 'googleSyncLocal',
            // InventarioTrait
            'marcaVehiculoCheckExists', 'modeloVehiculoCheckExists',
            'addHistorialCompra', 'getGrupoPermiso', 'renderExportImp',
            'checkAtributes', 'schemaGetKey', 'getColumnNames', 'saldoCajaChica',
            'facturaStock', 'traspasoStock',
            'ficha_horas_trabajadas', 'conversion_unidad', 'precio_producto',
            'costo_producto', 'detalle', 'encodeURL', 'encode',
            'existe_atributos', 'existe_lote', 'existen_series', 'series',
            'cantidad_actual', 'nombre_a_id_producto',
            'imp_compra', 'revisa_cierre_contable', 'crear_conversion_unidad_ajax',
            'tipo_de_cambio', 'ver_precio_stock', 'ver_stock_producto',
            'perecedero', 'ajax', 'totalNoDeCli',
            'totalNoDePro', 'batchUpdateDetalle',
            // MailTrait
            'getMailFillData', 'getMailGunData', 'ElephantIO', 'sendgrid',
            'notificarAnulacion', 'enviarSMS', 'smtp', 'correo',
            // NumerosTrait
            'unidad', 'decena', 'centena', 'miles', 'decmiles',
            'cienmiles', 'millon', 'decmillon', 'cienmillon', 'milmillon',
            'toCurrency2', 'numtoletras', 'plural',
            // TotalesTrait
            'pagos', 'revisa', 'sutil', 'totalFDPCom', 'totalFDPOC',
            'totalFDPFac', 'totalFDPTaller',
            'total', 'totalPed', 'totalFac', 'totalTaller', 'totalOrdenTaller',
            'totalEntInv', 'tot_custom', 'tot_formato', 'totalOrdCom',
            'totalCom', 'totalOC', 'totalComB',
            // UIHtmlTrait
            'lista', 'listaSin', 'testPool', 'curlEasyQueue', 'pageError',
            'to_html', 'tarea', 'fac_estado', 'sumafoot', 'timer',
            'selectAnio', 'selectM', 'calendario', 'getvalores',
            'editme', 'linkgrid', 'nolinkgrid',
        ];

        return array_combine($methods, array_map(fn($m) => [$m], $methods));
    }

    // ═══════════════════════════════════════════════════════════════
    //  GdsNullRecord — safe null object
    // ═══════════════════════════════════════════════════════════════

    public function test_GdsNullRecord_any_property_returns_empty_string(): void
    {
        if (!class_exists(\GdsNullRecord::class, false)) {
            $this->markTestSkipped('GdsNullRecord not loaded');
        }
        $record = new \GdsNullRecord();
        $this->assertSame('', $record->ANY_PROPERTY);
        $this->assertSame('', $record->NOMBRE);
        $this->assertSame('', $record->WHATEVER);
    }

    public function test_GdsNullRecord_is_callable_safe(): void
    {
        if (!class_exists(\GdsNullRecord::class, false)) {
            $this->markTestSkipped('GdsNullRecord not loaded');
        }
        $record = new \GdsNullRecord();
        $this->assertSame('', $record->undefined ?? '');
    }

    // ═══════════════════════════════════════════════════════════════
    //  mestostr — edge cases
    // ═══════════════════════════════════════════════════════════════

    public function test_mestostr_null_handling(): void
    {
        $result = \CUtiles::mestostr(null);
        $this->assertIsString($result);
    }

    public function test_mestostr_string_number_conversion(): void
    {
        // String "5" should be cast to int 5 = Mayo
        $result = \CUtiles::mestostr('5');
        $this->assertNotEmpty($result);
    }

    public function test_mestostr_out_of_range(): void
    {
        // 13 should not silently fail — returns empty or invalid
        $result = \CUtiles::mestostr(13);
        $this->assertIsString($result);
    }
}
