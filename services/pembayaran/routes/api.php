<?php
/**
 * Routing - Service Pembayaran (dengan proteksi JWT pada endpoint terproteksi)
 */

require_once __DIR__ . '/../controllers/PaymentController.php';
require_once __DIR__ . '/../middleware/JwtMiddleware.php';

function dispatchPembayaranRoutes(string $method, string $path, PDO $pdo, string $traceId): void
{
    if ($method === 'GET' && $path === '/health') {
        http_response_code(200);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status' => 'healthy',
            'service' => 'pembayaran',
            'trace_id' => $traceId,
        ]);
        return;
    }

    $controller = new PaymentController($pdo, $traceId);

    if ($path === '/api/pembayaran' || $path === '/api/pembayaran/') {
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

    if (preg_match('#^/api/pembayaran/(\d+)/status$#', $path, $matches) && $method === 'PUT') {
        JwtMiddleware::verify($traceId);
        $controller->updateStatus((int) $matches[1]);
        return;
    }

    if (preg_match('#^/api/pembayaran/(\d+)$#', $path, $matches)) {
        $id = (int) $matches[1];
        if ($method === 'GET') {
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
        'message' => 'Endpoint tidak ditemukan pada Service Pembayaran',
        'trace_id' => $traceId,
    ]);
}
