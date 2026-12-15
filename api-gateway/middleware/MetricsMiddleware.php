<?php
/**
 * MetricsMiddleware - Mengumpulkan 5 Metrik Observability untuk Prometheus & Dashboard
 *
 * 1. Total HTTP Requests (gateway_http_requests_total)
 * 2. Request Per Second / RPS (gateway_http_requests_per_second)
 * 3. HTTP Error Rate (gateway_http_error_rate & gateway_http_errors_total)
 * 4. Response Time / Latency (gateway_http_request_duration_seconds)
 * 5. Active Requests (gateway_http_active_requests)
 */

class MetricsMiddleware
{
    private static string $stateFile = __DIR__ . '/../logs/metrics_state.json';
    private const BUCKETS = ['0.05', '0.1', '0.25', '0.5', '1.0', '2.5'];

    private static function withLockedState(callable $callback)
    {
        $dir = dirname(self::$stateFile);
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        $fp = fopen(self::$stateFile, 'c+');
        if (!$fp) {
            return null;
        }

        flock($fp, LOCK_EX);
        $raw = stream_get_contents($fp);
        $state = $raw ? json_decode($raw, true) : null;

        if (!is_array($state)) {
            $state = [
                'total_requests' => 0,
                'total_errors' => 0,
                'active_requests' => 0,
                'by_label' => [],
                'duration_sum' => 0.0,
                'duration_count' => 0,
                'buckets' => ['0.05' => 0, '0.1' => 0, '0.25' => 0, '0.5' => 0, '1.0' => 0, '2.5' => 0, '+Inf' => 0],
                'recent_timestamps' => [],
            ];
        }

        $result = $callback($state);

        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($state));
        fflush($fp);
        flock($fp, LOCK_UN);
        fclose($fp);

        return $result;
    }

    public static function beginRequest(): void
    {
        self::withLockedState(function (array &$state): void {
            $state['active_requests'] = max(0, (int) $state['active_requests']) + 1;
        });
    }

    public static function endRequest(string $method, string $service, int $statusCode, float $durationSeconds): void
    {
        $now = microtime(true);
        self::withLockedState(function (array &$state) use ($method, $service, $statusCode, $durationSeconds, $now): void {
            $state['active_requests'] = max(0, (int) $state['active_requests'] - 1);
            $state['total_requests']++;

            if ($statusCode >= 400) {
                $state['total_errors']++;
            }

            $labelKey = "{$method}|{$service}|{$statusCode}";
            $state['by_label'][$labelKey] = ($state['by_label'][$labelKey] ?? 0) + 1;

            $state['duration_sum'] += $durationSeconds;
            $state['duration_count']++;

            foreach (self::BUCKETS as $b) {
                if ($durationSeconds <= (float) $b) {
                    $state['buckets'][$b] = ($state['buckets'][$b] ?? 0) + 1;
                }
            }
            $state['buckets']['+Inf'] = ($state['buckets']['+Inf'] ?? 0) + 1;

            // Simpan timestamp dalam jendela 60 detik terakhir untuk hitung RPS
            $state['recent_timestamps'][] = $now;
            $cutoff = $now - 60.0;
            $state['recent_timestamps'] = array_values(array_filter(
                $state['recent_timestamps'],
                fn($ts) => $ts >= $cutoff
            ));
        });
    }

    public static function getSummary(): array
    {
        $now = microtime(true);
        return self::withLockedState(function (array &$state) use ($now): array {
            $cutoff = $now - 60.0;
            $state['recent_timestamps'] = array_values(array_filter(
                $state['recent_timestamps'],
                fn($ts) => $ts >= $cutoff
            ));

            $total = (int) $state['total_requests'];
            $errors = (int) $state['total_errors'];
            $rps = count($state['recent_timestamps']) / 60.0;
            $errorRate = $total > 0 ? ($errors / $total) : 0.0;
            $avgLatencyMs = $state['duration_count'] > 0
                ? (($state['duration_sum'] / $state['duration_count']) * 1000.0)
                : 0.0;

            return [
                'total_requests' => $total,
                'total_errors' => $errors,
                'rps' => round($rps, 4),
                'error_rate' => round($errorRate, 4),
                'error_rate_percent' => round($errorRate * 100, 2),
                'avg_latency_ms' => round($avgLatencyMs, 2),
                'active_requests' => (int) $state['active_requests'],
                'duration_sum' => $state['duration_sum'],
                'duration_count' => $state['duration_count'],
                'buckets' => $state['buckets'],
                'by_label' => $state['by_label'],
            ];
        }) ?? [];
    }

    public static function renderPrometheus(): string
    {
        $s = self::getSummary();
        $lines = [];

        $lines[] = '# HELP gateway_http_requests_total Total HTTP requests handled by API Gateway';
        $lines[] = '# TYPE gateway_http_requests_total counter';
        foreach ($s['by_label'] ?? [] as $labelKey => $count) {
            [$method, $service, $status] = explode('|', $labelKey);
            $lines[] = "gateway_http_requests_total{method=\"{$method}\",service=\"{$service}\",status=\"{$status}\"} {$count}";
        }
        if (empty($s['by_label'])) {
            $lines[] = 'gateway_http_requests_total{method="GET",service="gateway",status="200"} 0';
        }

        $lines[] = '# HELP gateway_http_requests_per_second Current request per second over 60s window';
        $lines[] = '# TYPE gateway_http_requests_per_second gauge';
        $lines[] = 'gateway_http_requests_per_second ' . ($s['rps'] ?? 0);

        $lines[] = '# HELP gateway_http_errors_total Total HTTP 4xx/5xx error responses';
        $lines[] = '# TYPE gateway_http_errors_total counter';
        $lines[] = 'gateway_http_errors_total ' . ($s['total_errors'] ?? 0);

        $lines[] = '# HELP gateway_http_error_rate Ratio of HTTP error responses to total requests';
        $lines[] = '# TYPE gateway_http_error_rate gauge';
        $lines[] = 'gateway_http_error_rate ' . ($s['error_rate'] ?? 0);

        $lines[] = '# HELP gateway_http_request_duration_seconds HTTP request latency histogram in seconds';
        $lines[] = '# TYPE gateway_http_request_duration_seconds histogram';
        foreach ($s['buckets'] ?? [] as $le => $val) {
            $lines[] = "gateway_http_request_duration_seconds_bucket{le=\"{$le}\"} {$val}";
        }
        $lines[] = 'gateway_http_request_duration_seconds_sum ' . round((float) ($s['duration_sum'] ?? 0), 6);
        $lines[] = 'gateway_http_request_duration_seconds_count ' . ($s['duration_count'] ?? 0);

        $lines[] = '# HELP gateway_http_active_requests Currently active HTTP requests';
        $lines[] = '# TYPE gateway_http_active_requests gauge';
        $lines[] = 'gateway_http_active_requests ' . ($s['active_requests'] ?? 0);

        return implode("\n", $lines) . "\n";
    }
}
