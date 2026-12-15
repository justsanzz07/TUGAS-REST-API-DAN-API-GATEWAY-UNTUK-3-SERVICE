<?php
/**
 * TraceMiddleware - Mengelola Correlation ID (X-Trace-ID) & Structured JSON Logging
 * serta agregasi log lintas service untuk Correlation Tracing.
 */

class TraceMiddleware
{
    private static string $logFile = __DIR__ . '/../logs/gateway.log';

    public static function getOrCreateTraceId(): string
    {
        $headers = function_exists('getallheaders') ? getallheaders() : [];
        foreach ($headers as $key => $value) {
            if (strtolower($key) === 'x-trace-id' && trim($value) !== '') {
                $traceId = trim($value);
                header('X-Trace-ID: ' . $traceId);
                return $traceId;
            }
        }

        if (!empty($_SERVER['HTTP_X_TRACE_ID'])) {
            $traceId = trim($_SERVER['HTTP_X_TRACE_ID']);
            header('X-Trace-ID: ' . $traceId);
            return $traceId;
        }

        $traceId = 'tr-' . bin2hex(random_bytes(8));
        header('X-Trace-ID: ' . $traceId);
        return $traceId;
    }

    public static function writeStructuredLog(
        string $traceId,
        string $method,
        string $path,
        string $targetService,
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
            'service_name' => 'api-gateway',
            'method' => $method,
            'path' => $path,
            'target_service' => $targetService,
            'status_code' => $statusCode,
            'response_time_ms' => round($durationMs, 2),
        ];

        file_put_contents(
            self::$logFile,
            json_encode($entry, JSON_UNESCAPED_SLASHES) . PHP_EOL,
            FILE_APPEND | LOCK_EX
        );
    }

    private static function readLogFile(string $filePath, int $tailLines = 100): array
    {
        if (!file_exists($filePath)) {
            return [];
        }

        $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!$lines) {
            return [];
        }

        $slice = array_slice($lines, -$tailLines);
        $entries = [];
        foreach ($slice as $line) {
            $decoded = json_decode($line, true);
            if (is_array($decoded)) {
                if (!isset($decoded['service_name'])) {
                    $decoded['service_name'] = 'api-gateway';
                }
                $entries[] = $decoded;
            }
        }
        return $entries;
    }

    public static function getRecentLogs(int $limit = 50, ?string $traceIdFilter = null): array
    {
        $logFiles = [
            self::$logFile,
            __DIR__ . '/../../services/katalog-produk/logs/service.log',
            __DIR__ . '/../../services/pesanan/logs/service.log',
            __DIR__ . '/../../services/pembayaran/logs/service.log',
        ];

        $all = [];
        foreach ($logFiles as $file) {
            foreach (self::readLogFile($file, 150) as $entry) {
                if ($traceIdFilter !== null && $traceIdFilter !== '') {
                    if (($entry['trace_id'] ?? '') !== $traceIdFilter) {
                        continue;
                    }
                }
                $all[] = $entry;
            }
        }

        usort($all, function (array $a, array $b): int {
            return strcmp((string) ($b['timestamp'] ?? ''), (string) ($a['timestamp'] ?? ''));
        });

        return array_slice($all, 0, $limit);
    }
}
