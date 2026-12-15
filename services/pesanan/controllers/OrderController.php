<?php
/**
 * OrderController - Menangani logika HTTP & komunikasi ke Service Katalog Produk
 */

require_once __DIR__ . '/../models/Order.php';

class OrderController
{
    private Order $orderModel;
    private string $traceId;

    private const ALLOWED_STATUSES = [
        'pending',
        'paid',
        'processing',
        'shipped',
        'completed',
        'cancelled',
    ];

    public function __construct(PDO $pdo, string $traceId)
    {
        $this->orderModel = new Order($pdo);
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

    /**
     * Mengambil detail produk dari Service Katalog Produk menggunakan cURL dan meneruskan X-Trace-ID
     */
    private function fetchProductFromKatalog(int $productId): array
    {
        $baseUrl = rtrim(getenv('KATALOG_SERVICE_URL') ?: 'http://127.0.0.1:8001', '/');
        $timeout = (int) (getenv('SERVICE_TIMEOUT_SECONDS') ?: 5);
        $url = "{$baseUrl}/api/produk/{$productId}";

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'X-Trace-ID: ' . $this->traceId,
            ],
        ]);

        $responseBody = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($responseBody === false) {
            return ['ok' => false, 'status' => 503, 'error' => 'Service Katalog Produk tidak tersedia: ' . $curlErr];
        }

        $decoded = json_decode($responseBody, true);
        if ($httpCode !== 200 || !isset($decoded['data'])) {
            return [
                'ok' => false,
                'status' => $httpCode === 404 ? 422 : 502,
                'error' => $decoded['message'] ?? "Produk ID {$productId} tidak valid",
            ];
        }

        return ['ok' => true, 'data' => $decoded['data']];
    }

    // 1. GET /api/pesanan
    public function index(): void
    {
        $orders = $this->orderModel->getAll();
        $this->jsonResponse(200, [
            'status' => 'success',
            'message' => 'Daftar pesanan berhasil diambil',
            'data' => $orders,
        ]);
    }

    // 2. GET /api/pesanan/{id}
    public function show(int $id): void
    {
        $order = $this->orderModel->getById($id);
        if (!$order) {
            $this->jsonResponse(404, [
                'status' => 'error',
                'message' => "Pesanan dengan ID {$id} tidak ditemukan",
            ]);
            return;
        }

        $this->jsonResponse(200, [
            'status' => 'success',
            'message' => 'Detail pesanan berhasil diambil',
            'data' => $order,
        ]);
    }

    // 3. POST /api/pesanan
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
        if (empty($input['customer_name']) || !is_string($input['customer_name'])) {
            $errors['customer_name'] = 'Nama pelanggan wajib diisi';
        }
        if (empty($input['customer_email']) || !filter_var($input['customer_email'], FILTER_VALIDATE_EMAIL)) {
            $errors['customer_email'] = 'Email pelanggan tidak valid';
        }
        if (empty($input['items']) || !is_array($input['items'])) {
            $errors['items'] = 'Minimal harus ada 1 item produk';
        }

        if (!empty($errors)) {
            $this->jsonResponse(422, [
                'status' => 'error',
                'message' => 'Validasi gagal',
                'errors' => $errors,
            ]);
            return;
        }

        $validatedItems = [];
        $totalAmount = 0.0;

        foreach ($input['items'] as $idx => $item) {
            $productId = isset($item['product_id']) ? (int) $item['product_id'] : 0;
            $quantity = isset($item['quantity']) ? (int) $item['quantity'] : 0;

            if ($productId <= 0 || $quantity <= 0) {
                $this->jsonResponse(422, [
                    'status' => 'error',
                    'message' => "Item indeks ke-{$idx} harus memiliki product_id > 0 dan quantity > 0",
                ]);
                return;
            }

            $catalogCheck = $this->fetchProductFromKatalog($productId);
            if (!$catalogCheck['ok']) {
                $this->jsonResponse($catalogCheck['status'], [
                    'status' => 'error',
                    'message' => $catalogCheck['error'],
                ]);
                return;
            }

            $product = $catalogCheck['data'];
            if ((int) $product['stock'] < $quantity) {
                $this->jsonResponse(422, [
                    'status' => 'error',
                    'message' => "Stok produk '{$product['name']}' tidak mencukupi (tersedia: {$product['stock']})",
                ]);
                return;
            }

            $unitPrice = (float) $product['price'];
            $subtotal = $unitPrice * $quantity;
            $totalAmount += $subtotal;

            $validatedItems[] = [
                'product_id' => $productId,
                'product_name' => $product['name'],
                'unit_price' => $unitPrice,
                'quantity' => $quantity,
                'subtotal' => $subtotal,
            ];
        }

        $created = $this->orderModel->create([
            'customer_name' => trim($input['customer_name']),
            'customer_email' => trim($input['customer_email']),
            'total_amount' => $totalAmount,
        ], $validatedItems);

        $this->jsonResponse(201, [
            'status' => 'success',
            'message' => 'Pesanan berhasil dibuat',
            'data' => $created,
        ]);
    }

    // 4. PUT /api/pesanan/{id}/status
    public function updateStatus(int $id): void
    {
        $existing = $this->orderModel->getById($id);
        if (!$existing) {
            $this->jsonResponse(404, [
                'status' => 'error',
                'message' => "Pesanan dengan ID {$id} tidak ditemukan",
            ]);
            return;
        }

        $input = $this->getJsonInput();
        if ($input === null || empty($input['status'])) {
            $this->jsonResponse(400, [
                'status' => 'error',
                'message' => 'Field status wajib diisi dalam format JSON',
            ]);
            return;
        }

        $status = trim((string) $input['status']);
        if (!in_array($status, self::ALLOWED_STATUSES, true)) {
            $this->jsonResponse(422, [
                'status' => 'error',
                'message' => 'Status pesanan tidak valid. Pilihan: ' . implode(', ', self::ALLOWED_STATUSES),
            ]);
            return;
        }

        $updated = $this->orderModel->updateStatus($id, $status);
        $this->jsonResponse(200, [
            'status' => 'success',
            'message' => 'Status pesanan berhasil diperbarui',
            'data' => $updated,
        ]);
    }

    // 5. DELETE /api/pesanan/{id}
    public function destroy(int $id): void
    {
        $existing = $this->orderModel->getById($id);
        if (!$existing) {
            $this->jsonResponse(404, [
                'status' => 'error',
                'message' => "Pesanan dengan ID {$id} tidak ditemukan",
            ]);
            return;
        }

        $this->orderModel->delete($id);
        $this->jsonResponse(200, [
            'status' => 'success',
            'message' => "Pesanan dengan ID {$id} berhasil dihapus",
        ]);
    }
}
