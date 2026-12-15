<?php
/**
 * Routing & Reverse Proxy - API Gateway
 */

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../middleware/TraceMiddleware.php';
require_once __DIR__ . '/../middleware/MetricsMiddleware.php';

use Firebase\JWT\JWT;

function gatewayJsonResponse(int $statusCode, array $payload, string $traceId): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    $payload['trace_id'] = $traceId;
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function handleTokenGeneration(string $traceId): void
{
    $raw = file_get_contents('php://input');
    $input = ($raw !== false && trim($raw) !== '') ? json_decode($raw, true) : [];
    if (!is_array($input)) {
        $input = [];
    }

    $secret = getenv('JWT_SECRET') ?: '';
    if ($secret === '') {
        gatewayJsonResponse(500, [
            'status' => 'error',
            'message' => 'JWT_SECRET belum dikonfigurasi pada environment',
        ], $traceId);
        return;
    }

    $sub = !empty($input['sub']) ? (string) $input['sub'] : 'mahasiswa-penguji';
    $iss = getenv('JWT_ISSUER') ?: 'ecommerce-api-gateway';
    $ttl = isset($input['ttl']) ? (int) $input['ttl'] : (int) (getenv('JWT_TTL_SECONDS') ?: 3600);
    $now = time();

    $payload = [
        'iss' => $iss,
        'sub' => $sub,
        'iat' => $now,
        'exp' => $now + $ttl,
    ];

    $token = JWT::encode($payload, $secret, 'HS256');

    gatewayJsonResponse(200, [
        'status' => 'success',
        'message' => $ttl < 0 ? 'Token JWT kedaluwarsa berhasil dibuat untuk pengujian' : 'Token JWT berhasil dibuat',
        'data' => [
            'token' => $token,
            'token_type' => 'Bearer',
            'algorithm' => 'HS256',
            'expires_in' => $ttl,
            'claims' => $payload,
        ],
    ], $traceId);
}

function checkServiceHealth(string $url, string $traceId): array
{
    $ch = curl_init($url . '/health');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 2,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_HTTPHEADER => ['X-Trace-ID: ' . $traceId],
    ]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($body === false || $code !== 200) {
        return ['status' => 'down', 'http_code' => $code, 'error' => $err ?: 'Unreachable'];
    }
    return ['status' => 'up', 'http_code' => 200];
}

function forwardToService(array $serviceConfig, string $matchedPrefix, string $path, string $method, string $traceId): array
{
    $suffix = substr($path, strlen($matchedPrefix));
    $targetPath = $serviceConfig['target_prefix'] . $suffix;
    $queryString = $_SERVER['QUERY_STRING'] ?? '';
    $targetUrl = $serviceConfig['base_url'] . $targetPath . ($queryString !== '' ? '?' . $queryString : '');

    $timeout = (int) (getenv('SERVICE_TIMEOUT_SECONDS') ?: 5);
    $body = file_get_contents('php://input');

    $forwardHeaders = [
        'X-Trace-ID: ' . $traceId,
        'Accept: application/json',
    ];

    $incomingHeaders = function_exists('getallheaders') ? getallheaders() : [];
    foreach ($incomingHeaders as $name => $val) {
        $lower = strtolower($name);
        if ($lower === 'authorization') {
            $forwardHeaders[] = 'Authorization: ' . $val;
        } elseif ($lower === 'content-type') {
            $forwardHeaders[] = 'Content-Type: ' . $val;
        }
    }

    if (!empty($_SERVER['HTTP_AUTHORIZATION']) && !array_filter($forwardHeaders, fn($h) => str_starts_with($h, 'Authorization:'))) {
        $forwardHeaders[] = 'Authorization: ' . $_SERVER['HTTP_AUTHORIZATION'];
    }

    $ch = curl_init($targetUrl);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => $timeout,
        CURLOPT_HTTPHEADER => $forwardHeaders,
    ]);

    if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true) && $body !== false && $body !== '') {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }

    $responseBody = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE) ?: 'application/json; charset=utf-8';
    $curlErrno = curl_errno($ch);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($responseBody === false) {
        $status = ($curlErrno === CURLE_OPERATION_TIMEDOUT) ? 504 : 503;
        return [
            'status' => $status,
            'content_type' => 'application/json; charset=utf-8',
            'body' => json_encode([
                'status' => 'error',
                'message' => "{$serviceConfig['name']} tidak tersedia atau timeout",
                'detail' => $curlError,
                'trace_id' => $traceId,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ];
    }

    return [
        'status' => $httpCode ?: 502,
        'content_type' => $contentType,
        'body' => $responseBody,
    ];
}

function dispatchGateway(string $method, string $path, string $traceId): array
{
    $services = require __DIR__ . '/../config/services.php';

    if ($method === 'GET' && ($path === '/' || $path === '')) {
        gatewayJsonResponse(200, [
            'status' => 'success',
            'service' => 'E-Commerce API Gateway (PHP Native)',
            'endpoints' => [
                'katalog_produk' => '/api/produk',
                'pesanan' => '/api/pesanan',
                'pembayaran' => '/api/pembayaran',
                'auth_token' => 'POST /api/auth/token',
                'health' => '/health',
                'metrics' => '/metrics',
            ],
            'ui' => [
                'frontend_dashboard' => 'http://127.0.0.1:8080/frontend/index.php',
                'swagger_ui' => 'http://127.0.0.1:8080/documentation/swagger.html',
            ],
        ], $traceId);
        return ['service' => 'gateway', 'status' => 200];
    }

    if ($method === 'GET' && $path === '/metrics') {
        http_response_code(200);
        header('Content-Type: text/plain; version=0.0.4; charset=utf-8');
        echo MetricsMiddleware::renderPrometheus();
        return ['service' => 'gateway', 'status' => 200];
    }

    if ($method === 'GET' && $path === '/api/observability/summary') {
        gatewayJsonResponse(200, [
            'status' => 'success',
            'data' => MetricsMiddleware::getSummary(),
        ], $traceId);
        return ['service' => 'gateway', 'status' => 200];
    }

    if ($method === 'GET' && $path === '/api/observability/traces') {
        $traceFilter = isset($_GET['trace_id']) ? trim((string) $_GET['trace_id']) : null;
        gatewayJsonResponse(200, [
            'status' => 'success',
            'data' => TraceMiddleware::getRecentLogs(50, $traceFilter),
        ], $traceId);
        return ['service' => 'gateway', 'status' => 200];
    }

    if ($method === 'GET' && $path === '/health') {
        $health = [
            'gateway' => ['status' => 'up', 'http_code' => 200],
            'katalog-produk' => checkServiceHealth($services['katalog']['base_url'], $traceId),
            'pesanan' => checkServiceHealth($services['pesanan']['base_url'], $traceId),
            'pembayaran' => checkServiceHealth($services['pembayaran']['base_url'], $traceId),
        ];
        gatewayJsonResponse(200, [
            'status' => 'success',
            'data' => $health,
        ], $traceId);
        return ['service' => 'gateway', 'status' => 200];
    }

    if ($method === 'POST' && $path === '/api/auth/token') {
        handleTokenGeneration($traceId);
        return ['service' => 'auth', 'status' => http_response_code() ?: 200];
    }

    foreach ($services as $key => $cfg) {
        foreach ($cfg['prefixes'] as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                $res = forwardToService($cfg, $prefix, $path, $method, $traceId);
                http_response_code($res['status']);
                header('Content-Type: ' . $res['content_type']);
                echo $res['body'];
                return ['service' => $key, 'status' => $res['status']];
            }
        }
    }

    gatewayJsonResponse(404, [
        'status' => 'error',
        'message' => "Route '{$path}' tidak ditemukan pada API Gateway",
    ], $traceId);
    return ['service' => 'gateway', 'status' => 404];
}
