<?php
/**
 * Entry Point - API Gateway (Port 8000)
 * Satu-satunya pintu masuk permintaan klien.
 */

declare(strict_types=1);

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Trace-ID');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/config/env.php';
require_once __DIR__ . '/middleware/TraceMiddleware.php';
require_once __DIR__ . '/middleware/MetricsMiddleware.php';
require_once __DIR__ . '/routes/gateway.php';

$traceId = TraceMiddleware::getOrCreateTraceId();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

$start = microtime(true);
MetricsMiddleware::beginRequest();

try {
    $result = dispatchGateway($method, $uriPath, $traceId);
    $durationSec = microtime(true) - $start;

    if ($uriPath !== '/metrics') {
        MetricsMiddleware::endRequest($method, $result['service'], (int) $result['status'], $durationSec);
        TraceMiddleware::writeStructuredLog($traceId, $method, $uriPath, $result['service'], (int) $result['status'], $durationSec * 1000.0);
    } else {
        MetricsMiddleware::endRequest($method, 'metrics', 200, $durationSec);
    }
} catch (Throwable $e) {
    $durationSec = microtime(true) - $start;
    MetricsMiddleware::endRequest($method, 'gateway', 500, $durationSec);
    TraceMiddleware::writeStructuredLog($traceId, $method, $uriPath, 'gateway', 500, $durationSec * 1000.0);

    gatewayJsonResponse(500, [
        'status' => 'error',
        'message' => 'Terjadi kesalahan internal pada API Gateway',
        'detail' => $e->getMessage(),
    ], $traceId);
}
