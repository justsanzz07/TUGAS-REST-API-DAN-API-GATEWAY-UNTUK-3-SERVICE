<?php
/**
 * Routing - Service Pesanan (dengan proteksi JWT pada endpoint terproteksi)
 */

require_once __DIR__ . '/../controllers/OrderController.php';
require_once __DIR__ . '/../middleware/JwtMiddleware.php';

function dispatchPesananRoutes(string $method, string $path, PDO $pdo, string $traceId): void
{
    if ($method === 'GET' && $path === '/health') {
        http_response_code(200);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status' => 'healthy',
            'service' => 'pesanan',
            'trace_id' => $traceId,
        ]);
        return;
    }

    $controller = new OrderController($pdo, $traceId);

    if ($path === '/api/pesanan' || $path === '/api/pesanan/') {
        if ($method === 'GET') {
            $controller->index();
            return;
        }
        if ($method === 'POST') {
            JwtMiddleware::verify($traceId);
            $controller->store();
            return;
        }
    }

    if (preg_match('#^/api/pesanan/(\d+)/status$#', $path, $matches) && $method === 'PUT') {
        JwtMiddleware::verify($traceId);
        $controller->updateStatus((int) $matches[1]);
        return;
    }

    if (preg_match('#^/api/pesanan/(\d+)$#', $path, $matches)) {
        $id = (int) $matches[1];
        if ($method === 'GET') {
            JwtMiddleware::verify($traceId);
            $controller->show($id);
            return;
        }
        if ($method === 'DELETE') {
            JwtMiddleware::verify($traceId);
            $controller->destroy($id);
            return;
        }
    }

    http_response_code(404);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'status' => 'error',
        'message' => 'Endpoint tidak ditemukan pada Service Pesanan',
        'trace_id' => $traceId,
    ]);
}
