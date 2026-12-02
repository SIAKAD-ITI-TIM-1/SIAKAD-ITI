<?php

namespace Tests\Feature;

use App\Services\RequestLogService;
use Illuminate\Http\Request;
use Mockery\MockInterface;
use Monolog\Formatter\JsonFormatter;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * T-90 — one structured line per request, and a 5xx answer is written at error level so
 * it can be found without reading every line.
 *
 * The second test writes to a temporary file through the real service, because the part
 * worth proving is the output: one JSON line, the path without its query string, and no
 * identifier anywhere in it.
 */
class LRequestLogTest extends TestCase
{
    public function test_the_middleware_reports_every_request_once(): void
    {
        $this->mock(RequestLogService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('record')
                ->once()
                ->withArgs(fn (Request $request, Response $response, float $ms) => $request->path() === 'up'
                    && $response->getStatusCode() === 200
                    && $ms >= 0);
        });

        $this->get('/up')->assertOk();
    }

    public function test_the_line_is_json_and_drops_the_query_string(): void
    {
        $path = storage_path('logs/requests-test-'.uniqid('', true).'.log');

        config(['logging.channels.requests' => [
            'driver' => 'single',
            'path' => $path,
            'level' => 'debug',
            'formatter' => JsonFormatter::class,
        ]]);

        $service = new RequestLogService;
        $request = Request::create('/api/v1/audit-logs?studentId=1153000001', 'GET');

        $service->record($request, new Response('', 200), 8.4);
        $service->record($request, new Response('', 500), 12.3);

        $lines = file($path);
        $this->assertCount(2, $lines);

        $ok = json_decode($lines[0], true);
        $this->assertSame('request', $ok['message']);
        $this->assertSame('INFO', $ok['level_name']);
        $this->assertSame('/api/v1/audit-logs', $ok['context']['path']);
        $this->assertSame('GET', $ok['context']['method']);
        $this->assertSame(200, $ok['context']['status']);

        $failure = json_decode($lines[1], true);
        $this->assertSame('ERROR', $failure['level_name']);
        $this->assertSame(500, $failure['context']['status']);
        $this->assertArrayHasKey('durationMs', $failure['context']);

        // The query string carries filters that can name a student, so it never reaches
        // the line. Same for headers, which hold the bearer token.
        foreach ($lines as $line) {
            $this->assertStringNotContainsString('1153000001', $line);
            $this->assertStringNotContainsString('studentId', $line);
        }

        unlink($path);
    }
}
