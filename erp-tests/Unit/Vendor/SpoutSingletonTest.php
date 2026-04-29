<?php

declare(strict_types=1);

namespace GDS\ERP\Tests\Unit\Vendor;

use GDS\ERP\Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Verifies Box\Spout Singleton trait complies with PHP 8.x magic method
 * visibility requirements.
 *
 * Bug fixed: PHP 8.x requires magic methods like __wakeup() and __clone()
 * to have public visibility. The original Singleton trait declared them
 * as private, causing PHP Warning.
 *
 * Fix: __wakeup() and __clone() are now public and throw \BadMethodCallException
 * to maintain singleton protection.
 */
#[Group('unit')]
#[Group('vendor')]
#[Group('php8')]
#[Group('regression')]
final class SpoutSingletonTest extends TestCase
{
    private static string $singletonPath;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$singletonPath = self::$gds5Dir
            . '/framework/web/helpers/vendor/Excel/src/Spout/Common/Singleton.php';
    }

    // ── File exists ──────────────────────────────────────────────────

    public function test_singleton_file_exists(): void
    {
        $this->assertFileExists(self::$singletonPath, 'Singleton.php must exist');
    }

    // ── Fix 6: __wakeup() is public ──────────────────────────────────

    public function test_wakeup_is_public(): void
    {
        $content = file_get_contents(self::$singletonPath);

        // Must NOT contain private __wakeup
        $this->assertStringNotContainsString(
            'private function __wakeup',
            $content,
            '__wakeup() must NOT be private (PHP 8.x requirement)'
        );

        $this->assertStringNotContainsString(
            'protected function __wakeup',
            $content,
            '__wakeup() must NOT be protected'
        );

        // Must contain public __wakeup
        $this->assertStringContainsString(
            'public function __wakeup',
            $content,
            '__wakeup() must be public (PHP 8.x requirement)'
        );
    }

    // ── Fix 6: __clone() is public ──────────────────────────────────

    public function test_clone_is_public(): void
    {
        $content = file_get_contents(self::$singletonPath);

        $this->assertStringNotContainsString(
            'private function __clone',
            $content,
            '__clone() must NOT be private'
        );

        $this->assertStringNotContainsString(
            'protected function __clone',
            $content,
            '__clone() must NOT be protected'
        );

        $this->assertStringContainsString(
            'public function __clone',
            $content,
            '__clone() must be public'
        );
    }

    // ── Fix 6: Both methods throw exceptions to protect singleton ────

    public function test_wakeup_throws_exception(): void
    {
        $content = file_get_contents(self::$singletonPath);

        $this->assertStringContainsString(
            'throw new',
            $content,
            '__wakeup() must throw an exception to prevent unserialization'
        );

        $this->assertStringContainsString(
            'Cannot unserialize',
            $content,
            '__wakeup() must explain why unserialization is blocked'
        );
    }

    public function test_clone_throws_exception(): void
    {
        $content = file_get_contents(self::$singletonPath);

        $this->assertStringContainsString(
            'Cannot clone',
            $content,
            '__clone() must explain why cloning is blocked'
        );
    }

    // ── File syntax ──────────────────────────────────────────────────

    public function test_singleton_file_has_valid_syntax(): void
    {
        $this->assertValidPhpSyntax(self::$singletonPath);
    }

    // ── Runtime verification (trait loaded) ──────────────────────────

    public function test_singleton_trait_can_be_loaded(): void
    {
        // The trait file should parse without errors and define the Singleton trait
        require_once self::$singletonPath;

        $this->assertTrue(
            trait_exists('Box\\Spout\\Common\\Singleton'),
            'Box\\Spout\\Common\\Singleton trait must be loadable'
        );
    }
}
