<?php
/**
 * TraceMiddleware - Mengelola Correlation ID (X-Trace-ID) & Structured Logging pada Service Katalog Produk
 */

class TraceMiddleware
{
    private static string $logFile = __DIR__ . '/../logs/service.log';

    public static function handle(): string
    {
        $headers = function_exists('getallheaders') ? getallheaders() : [];
        $traceId = null;

        foreach ($headers as $key => $value) {
            if (strtolower($key) === 'x-trace-id' && trim($value) !== '') {
                $traceId = trim($value);
                break;
            }
        }

        if ($traceId === null && !empty($_SERVER['HTTP_X_TRACE_ID'])) {
            $traceId = trim($_SERVER['HTTP_X_TRACE_ID']);
        }

        if ($traceId === null) {
            $traceId = 'tr-' . bin2hex(random_bytes(8));
        }

        header('X-Trace-ID: ' . $traceId);
        return $traceId;
    }

    public static function logRequest(
        string $traceId,
        string $method,
        string $path,
        int $statusCode,
        float $durationMs
    ): void {
        $dir = dirname(self::$logFile);
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        $entry = [
            'timestamp' => date('c'),
            'trace_id' => $traceId,
            'service_name' => 'katalog-produk',
            'method' => $method,
            'path' => $path,
            'status_code' => $statusCode,
            'response_time_ms' => round($durationMs, 2),
        ];

        file_put_contents(
            self::$logFile,
            json_encode($entry, JSON_UNESCAPED_SLASHES) . PHP_EOL,
            FILE_APPEND | LOCK_EX
        );
    }
}
