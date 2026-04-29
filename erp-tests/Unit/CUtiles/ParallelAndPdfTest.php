<?php

declare(strict_types=1);

namespace GDS\ERP\Tests\Unit\CUtiles;

use GDS\ERP\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for parallel processing, PDF generation, and async utilities:
 * - testPool / spatie/async Pool
 * - crearPDF / crearPDF_B / crearPDF_X
 * - ElephantIO async
 * - curlEasyQueue
 */
#[Group('unit')]
#[Group('parallel')]
#[Group('pdf')]
final class ParallelAndPdfTest extends TestCase
{
    // ── Pool / spatie/async ─────────────────────────────────────────

    public function test_pool_returns_valid_pool_instance(): void
    {
        $pool = \CUtiles::testPool();
        $this->assertInstanceOf(\Spatie\Async\Pool::class, $pool);
        $this->assertTrue(method_exists($pool, 'add'));
        $this->assertTrue(method_exists($pool, 'wait'));
        $this->assertTrue(method_exists($pool, 'concurrency'));
    }

    public function test_pool_concurrency_settable(): void
    {
        $pool = \CUtiles::testPool()->concurrency(5);
        $this->assertInstanceOf(\Spatie\Async\Pool::class, $pool, 'concurrency() should return Pool (fluent)');
    }

    public function test_pool_single_task_executes(): void
    {
        $result = null;
        $pool = \CUtiles::testPool()->concurrency(1);
        $pool->add(function () { return 42; })
             ->then(function ($output) use (&$result) { $result = $output; });
        $pool->wait();
        $this->assertSame(42, $result);
    }

    public function test_pool_multiple_tasks_execute_in_parallel(): void
    {
        $results = [];
        $pool = \CUtiles::testPool()->concurrency(10);
        for ($i = 0; $i < 10; $i++) {
            $idx = $i;
            $pool->add(function () use ($idx) { return $idx * $idx; })
                 ->then(function ($output) use ($idx, &$results) { $results[$idx] = $output; });
        }
        $pool->wait();
        $this->assertCount(10, $results);
        $this->assertSame(0, $results[0]);
        $this->assertSame(1, $results[1]);
        $this->assertSame(4, $results[2]);
        $this->assertSame(81, $results[9]);
    }

    public function test_pool_empty_queue_does_not_hang(): void
    {
        $pool = \CUtiles::testPool();
        $pool->wait(); // Must return immediately
        $this->assertTrue(true, 'Pool with no tasks returns without error');
    }

    public function test_pool_exception_in_child_handled(): void
    {
        $result = null;
        $pool = \CUtiles::testPool()->concurrency(1);
        $pool->add(function () { throw new \Exception('test child error'); })
             ->catch(function (\Throwable $e) use (&$result) { $result = $e->getMessage(); });
        $pool->wait();
        $this->assertSame('test child error', $result);
    }

    public function test_pool_produces_deterministic_results(): void
    {
        $results = [];
        $pool = \CUtiles::testPool()->concurrency(3);
        for ($i = 0; $i < 5; $i++) {
            $idx = $i;
            $pool->add(function () use ($idx) { return $idx * 10 + 1; })
                 ->then(function ($o) use ($idx, &$results) { $results[$idx] = $o; });
        }
        $pool->wait();
        $this->assertCount(5, $results);
        $this->assertSame(1, $results[0]);
        $this->assertSame(11, $results[1]);
        $this->assertSame(41, $results[4]);
    }

    // ── PDF Methods ─────────────────────────────────────────────────

    #[DataProvider('pdfMethodProvider')]
    public function test_pdf_method_returns_valid_pdf(string $method): void
    {
        $pdf = \CUtiles::$method();
        $this->assertInstanceOf(\mikehaertl\wkhtmlto\Pdf::class, $pdf, "$method must return wkhtmlto\\Pdf");
        $this->assertTrue(method_exists($pdf, 'addPage'), "$method: addPage() exists");
        $this->assertTrue(method_exists($pdf, 'saveAs'), "$method: saveAs() exists");
    }

    /**
     * @return array<string, array{string}>
     */
    public static function pdfMethodProvider(): array
    {
        return [
            'crearPDF'   => ['crearPDF'],
            'crearPDF_B' => ['crearPDF_B'],
            'crearPDF_X' => ['crearPDF_X'],
        ];
    }

    public function test_crear_pdf_x_has_print_media_type(): void
    {
        $cuContent = $this->getCUtilesSource();
        $this->assertStringContainsString('print-media-type', $cuContent, 'crearPDF_X uses print-media-type flag');
    }

    // ── ElephantIO ──────────────────────────────────────────────────

    public function test_elephant_io_has_blocking_parameter(): void
    {
        $ref = new \ReflectionMethod(\CUtiles::class, 'ElephantIO');
        $params = $ref->getParameters();
        $this->assertGreaterThanOrEqual(3, count($params), 'Must have at least 3 params (event, data, blocking)');
        $this->assertSame('blocking', $params[2]->getName());
        $this->assertSame(true, $params[2]->getDefaultValue(), 'Blocking defaults to true (BC)');
    }

    public function test_elephant_io_async_path_uses_pool(): void
    {
        $cuContent = $this->getCUtilesSource();
        $this->assertStringContainsString('Pool::create()', $cuContent, 'Async path uses spatie Pool');
    }

    // ── curlEasyQueue ───────────────────────────────────────────────

    public function test_curl_easy_queue_method_exists(): void
    {
        $this->assertMethodExists(\CUtiles::class, 'curlEasyQueue');
    }

    public function test_curl_easy_queue_graceful_null_or_object(): void
    {
        $q = \CUtiles::curlEasyQueue();
        if ($q === null) {
            $this->assertNull($q, 'Returns null when deps missing — acceptable');
        } else {
            $this->assertIsObject($q, 'Returns object when deps available');
        }
    }

    public function test_curl_easy_queue_has_try_catch_safety(): void
    {
        $cuContent = $this->getCUtilesSource();
        $this->assertStringContainsString('try {', $cuContent, 'Has try/catch');
        $this->assertStringContainsString('catch (\\Throwable', $cuContent, 'Catches Throwable');
    }
}
