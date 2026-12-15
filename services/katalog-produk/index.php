<?php
/**
 * Entry Point - Service Katalog Produk (Port 8001)
 */

declare(strict_types=1);

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Trace-ID');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/middleware/TraceMiddleware.php';
require_once __DIR__ . '/routes/api.php';

$startTime = microtime(true);
$traceId = TraceMiddleware::handle();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

register_shutdown_function(function () use ($traceId, $method, $uriPath, $startTime): void {
    if ($uriPath === '/health') {
        return;
    }
    $status = http_response_code() ?: 200;
    $durationMs = (microtime(true) - $startTime) * 1000.0;
    TraceMiddleware::logRequest($traceId, $method, $uriPath, $status, $durationMs);
});

try {
    $pdo = getDbConnection();
    dispatchKatalogRoutes($method, $uriPath, $pdo, $traceId);
} catch (Throwable $e) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'status' => 'error',
        'message' => 'Terjadi kesalahan internal pada Service Katalog Produk',
        'detail' => $e->getMessage(),
        'trace_id' => $traceId,
    ]);
}
