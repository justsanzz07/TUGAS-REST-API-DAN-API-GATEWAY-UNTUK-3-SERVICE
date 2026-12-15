<?php
/**
 * ProductController - Menangani logika HTTP & validasi Service Katalog Produk
 */

require_once __DIR__ . '/../models/Product.php';

class ProductController
{
    private Product $productModel;
    private string $traceId;

    public function __construct(PDO $pdo, string $traceId)
    {
        $this->productModel = new Product($pdo);
        $this->traceId = $traceId;
    }

    private function jsonResponse(int $statusCode, array $payload): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        $payload['trace_id'] = $this->traceId;
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function getJsonInput(): ?array
    {
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            return null;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }

    // 1. GET /api/produk
    public function index(): void
    {
        $products = $this->productModel->getAll();
        $this->jsonResponse(200, [
            'status' => 'success',
            'message' => 'Daftar produk berhasil diambil',
            'data' => $products,
        ]);
    }

    // 2. GET /api/produk/{id}
    public function show(int $id): void
    {
        $product = $this->productModel->getById($id);
        if (!$product) {
            $this->jsonResponse(404, [
                'status' => 'error',
                'message' => "Produk dengan ID {$id} tidak ditemukan",
            ]);
            return;
        }

        $this->jsonResponse(200, [
            'status' => 'success',
            'message' => 'Detail produk berhasil diambil',
            'data' => $product,
        ]);
    }

    // 3. POST /api/produk
    public function store(): void
    {
        $input = $this->getJsonInput();
        if ($input === null) {
            $this->jsonResponse(400, [
                'status' => 'error',
                'message' => 'Request body harus berupa JSON yang valid',
            ]);
            return;
        }

        $errors = [];
        if (empty($input['sku']) || !is_string($input['sku'])) {
            $errors['sku'] = 'SKU wajib diisi';
        }
        if (empty($input['name']) || !is_string($input['name'])) {
            $errors['name'] = 'Nama produk wajib diisi';
        }
        if (!isset($input['price']) || !is_numeric($input['price']) || (float) $input['price'] < 0) {
            $errors['price'] = 'Harga harus berupa angka >= 0';
        }
        if (!isset($input['stock']) || !is_numeric($input['stock']) || (int) $input['stock'] < 0) {
            $errors['stock'] = 'Stok harus berupa bilangan bulat >= 0';
        }

        if (!empty($errors)) {
            $this->jsonResponse(422, [
                'status' => 'error',
                'message' => 'Validasi gagal',
                'errors' => $errors,
            ]);
            return;
        }

        $sku = trim($input['sku']);
        if ($this->productModel->findBySku($sku)) {
            $this->jsonResponse(422, [
                'status' => 'error',
                'message' => "SKU '{$sku}' sudah terdaftar",
            ]);
            return;
        }

        $created = $this->productModel->create([
            'sku' => $sku,
            'name' => trim($input['name']),
            'description' => isset($input['description']) ? trim((string) $input['description']) : null,
            'price' => (float) $input['price'],
            'stock' => (int) $input['stock'],
        ]);

        $this->jsonResponse(201, [
            'status' => 'success',
            'message' => 'Produk berhasil ditambahkan',
            'data' => $created,
        ]);
    }

    // 4. PUT /api/produk/{id}
    public function update(int $id): void
    {
        $existing = $this->productModel->getById($id);
        if (!$existing) {
            $this->jsonResponse(404, [
                'status' => 'error',
                'message' => "Produk dengan ID {$id} tidak ditemukan",
            ]);
            return;
        }

        $input = $this->getJsonInput();
        if ($input === null) {
            $this->jsonResponse(400, [
                'status' => 'error',
                'message' => 'Request body harus berupa JSON yang valid',
            ]);
            return;
        }

        $errors = [];
        if (isset($input['price']) && (!is_numeric($input['price']) || (float) $input['price'] < 0)) {
            $errors['price'] = 'Harga harus berupa angka >= 0';
        }
        if (isset($input['stock']) && (!is_numeric($input['stock']) || (int) $input['stock'] < 0)) {
            $errors['stock'] = 'Stok harus berupa bilangan bulat >= 0';
        }
        if (isset($input['sku'])) {
            $dup = $this->productModel->findBySku(trim((string) $input['sku']));
            if ($dup && (int) $dup['id'] !== $id) {
                $errors['sku'] = 'SKU sudah digunakan produk lain';
            }
        }

        if (!empty($errors)) {
            $this->jsonResponse(422, [
                'status' => 'error',
                'message' => 'Validasi gagal',
                'errors' => $errors,
            ]);
            return;
        }

        $updated = $this->productModel->update($id, [
            'sku' => isset($input['sku']) ? trim((string) $input['sku']) : $existing['sku'],
            'name' => isset($input['name']) ? trim((string) $input['name']) : $existing['name'],
            'description' => array_key_exists('description', $input) ? $input['description'] : $existing['description'],
            'price' => isset($input['price']) ? (float) $input['price'] : (float) $existing['price'],
            'stock' => isset($input['stock']) ? (int) $input['stock'] : (int) $existing['stock'],
        ]);

        $this->jsonResponse(200, [
            'status' => 'success',
            'message' => 'Produk berhasil diperbarui',
            'data' => $updated,
        ]);
    }

    // 5. DELETE /api/produk/{id}
    public function destroy(int $id): void
    {
        $existing = $this->productModel->getById($id);
        if (!$existing) {
            $this->jsonResponse(404, [
                'status' => 'error',
                'message' => "Produk dengan ID {$id} tidak ditemukan",
            ]);
            return;
        }

        $this->productModel->delete($id);
        $this->jsonResponse(200, [
            'status' => 'success',
            'message' => "Produk dengan ID {$id} berhasil dihapus",
        ]);
    }
}
