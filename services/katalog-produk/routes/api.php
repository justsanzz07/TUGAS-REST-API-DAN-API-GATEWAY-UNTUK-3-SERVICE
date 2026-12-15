<?php
/**
 * Routing - Service Katalog Produk
 */

require_once __DIR__ . '/../controllers/ProductController.php';

function dispatchKatalogRoutes(string $method, string $path, PDO $pdo, string $traceId): void
{
    if ($method === 'GET' && $path === '/health') {
        http_response_code(200);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status' => 'healthy',
            'service' => 'katalog-produk',
            'trace_id' => $traceId,
        ]);
        return;
    }

    $controller = new ProductController($pdo, $traceId);

    if ($path === '/api/produk' || $path === '/api/produk/') {
        if ($method === 'GET') {
            $controller->index();
            return;
        }
        if ($method === 'POST') {
            $controller->store();
            return;
        }
    }

    if (preg_match('#^/api/produk/(\d+)$#', $path, $matches)) {
        $id = (int) $matches[1];
        if ($method === 'GET') {
            $controller->show($id);
            return;
        }
        if ($method === 'PUT') {
            $controller->update($id);
            return;
        }
        if ($method === 'DELETE') {
            $controller->destroy($id);
            return;
        }
    }

    http_response_code(404);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'status' => 'error',
        'message' => 'Endpoint tidak ditemukan pada Service Katalog Produk',
        'trace_id' => $traceId,
    ]);
}
