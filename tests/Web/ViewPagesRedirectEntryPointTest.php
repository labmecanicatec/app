<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Runs Web/view_resources.php and Web/view_schedules.php in a separate PHP
 * process: each one sends the browser to check.php, and does nothing else.
 * The CLI keeps no header, so the test reads the status code only.
 */
class ViewPagesRedirectEntryPointTest extends TestCase
{
    private const FOUND = 302;

    #[DataProvider('entryPoints')]
    public function testRedirectsToTheCheckPage(string $entryPoint): void
    {
        $code = 'include ' . var_export($entryPoint, true) . '; echo http_response_code();';

        $process = proc_open(
            command: [PHP_BINARY, '-d', 'display_errors=1', '-d', 'error_reporting=E_ALL', '-r', $code],
            descriptor_spec: [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            pipes: $pipes,
            cwd: __DIR__ . '/../../Web',
        );
        $this->assertIsResource($process, 'Failed to start PHP subprocess');

        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        $this->assertSame(0, proc_close($process), "Entry point exited non-zero. Output:\n" . $output);
        $this->assertSame((string) self::FOUND, $output);
    }

    public function testNamesTheCheckPage(): void
    {
        foreach (self::entryPoints() as [$entryPoint]) {
            $source = (string) file_get_contents(__DIR__ . '/../../Web/' . $entryPoint);
            $this->assertStringContainsString("'Location: ' . Pages::CHECK", $source, $entryPoint);
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function entryPoints(): array
    {
        return [
            'resources' => ['view_resources.php'],
            'schedules' => ['view_schedules.php'],
        ];
    }
}
