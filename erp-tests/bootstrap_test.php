<?php
/**
 * Minimal Yii bootstrap for testing — no database.
 * Loads the framework and helper classes without requiring PDO.
 */
// ── Fix: ensure ERP Composer autoloader is active before CUtiles.php loads
// the old Excel vendor autoloader (which maps PHPUnit\Framework\TestSuite
// to an incompatible ForwardCompatibility stub from PHPUnit 5.x).
require_once __DIR__ . '/../erp/vendor/autoload.php';

// Pre-load critical PHPUnit 11 classes so the old autoloader won't intercept them.
// Excel vendor autoloader maps PHPUnit\Framework\{TestSuite,TestCase} to incompatible
// ForwardCompatibility stubs from PHPUnit 5.x.
class_exists(\PHPUnit\Framework\TestSuite::class, true);
class_exists(\PHPUnit\Framework\TestCase::class, true);

$__erpBase  = dirname(__DIR__) . '/erp/protected';
$__gds5Dir  = dirname(__DIR__) . '/GDS5';
$__yiit     = $__gds5Dir . '/framework/yiit.php';

if (!file_exists($__yiit)) {
    die("yiit.php not found at: $__yiit\n");
}

require_once $__yiit;

// Yii path alias for GDS5
Yii::setPathOfAlias('GDS5', $__gds5Dir);

// Minimal config — NO database component to avoid PDO requirement
$config = [
    'basePath' => $__erpBase,
    'name'     => 'ERP Test',
    'components' => [
        'cache' => [
            'class' => 'CFileCache',
        ],
        'session' => [
            'class'       => 'CHttpSession',
            'autoStart'   => false,
            'sessionName' => 'ERP_TEST',
            'cookieMode'  => 'none',
        ],
        'user' => [
            'class'           => 'CWebUser',
            'allowAutoLogin'  => false,
        ],
        'urlManager' => [
            'urlFormat'      => 'path',
            'showScriptName' => false,
        ],
    ],
    'import' => [
        'application.models.*',
        'application.components.*',
    ],
];

// Silence: define root() and bu() for CUtiles compatibility
if (!function_exists('root')) {
    function root() { return sys_get_temp_dir(); }
}
if (!function_exists('bu')) {
    function bu() { return '/test'; }
}

$app = Yii::createWebApplication($config);

// Load CUtiles helper explicitly (GDS5 namespace, not in application.models)
require_once $__gds5Dir . '/framework/web/helpers/CUtiles.php';

// ── Database from .env (real MariaDB via localhost for integration tests) ──
$__envFile = dirname(__DIR__) . '/erp/.env';
if (file_exists($__envFile)) {
    foreach (file($__envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $__line) {
        $__line = trim($__line);
        if ($__line === '' || $__line[0] === '#') continue;
        if (str_contains($__line, '=')) {
            list($__k, $__v) = explode('=', $__line, 2);
            putenv(trim($__k) . '=' . trim($__v));
        }
    }
}
$__dbHost = getenv('DB_HOST') ?: 'localhost';
$__dbPort = getenv('DB_PORT') ?: '3306';
$__dbName = getenv('DB_NAME') ?: 'erp';
$__dbUser = getenv('DB_USERNAME') ?: '';
$__dbPass = getenv('DB_PASSWORD') ?: '';

if ($__dbUser !== '' && $__dbName !== '') {
    try {
        $__dsn = "mysql:host=$__dbHost;port=$__dbPort;dbname=$__dbName;charset=utf8mb4";
        $__testDb = new \CDbConnection($__dsn, $__dbUser, $__dbPass);
        $__testDb->setActive(true);
        Yii::app()->setComponent('db', $__testDb);
        $GLOBALS['__TEST_HAS_DB'] = true;
    } catch (\Exception $__e) {
        $GLOBALS['__TEST_HAS_DB'] = false;
    }
} else {
    $GLOBALS['__TEST_HAS_DB'] = false;
}

// ── Test defaults: Empresa Demo (ID=45, CORPORACION=38) ──────
$GLOBALS['__TEST_EMPRESA_ID']     = 45;
$GLOBALS['__TEST_EMPRESA_NOMBRE'] = 'Empresa Demo';
$GLOBALS['__TEST_CORP_ID']        = 38;

// ── Test autoloader: map PHPUnit+TestCase namespace → files ──────
spl_autoload_register(function (string $class) use ($__erpBase) {
    // GDS\ERP\Tests\* → protected/tests/<rest>.php
    $prefix = 'GDS\\ERP\\Tests\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = substr($class, strlen($prefix)); // e.g. "TestCase" or "Traits\DatabaseTestTrait"
    $file = __DIR__ . '/' . str_replace('\\', '/', $relative) . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});

// Unset local vars but keep key globals
// (TestCase needs these for setUpBeforeClass)
$GLOBALS['__ERP_BASE'] = $__erpBase;
$GLOBALS['__GDS5_DIR'] = $__gds5Dir;
unset($__yiit, $config, $app);
