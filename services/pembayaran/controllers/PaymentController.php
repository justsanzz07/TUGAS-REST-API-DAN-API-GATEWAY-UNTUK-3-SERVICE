<?php
/**
 * PaymentController - Menangani logika HTTP & komunikasi ke Service Pesanan
 */

require_once __DIR__ . '/../models/Payment.php';

class PaymentController
{
    private Payment $paymentModel;
    private string $traceId;

    private const ALLOWED_METHODS = ['bank_transfer', 'e_wallet', 'credit_card', 'qris'];
    private const ALLOWED_STATUSES = ['pending', 'success', 'failed', 'refunded'];

    public function __construct(PDO $pdo, string $traceId)
    {
        $this->paymentModel = new Payment($pdo);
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

    private function getAuthorizationHeader(): ?string
    {
        $headers = function_exists('getallheaders') ? getallheaders() : [];
        foreach ($headers as $key => $value) {
            if (strtolower($key) === 'authorization') {
                return $value;
            }
        }
        return $_SERVER['HTTP_AUTHORIZATION'] ?? null;
    }

    /**
     * Memvalidasi keberadaan pesanan melalui Service Pesanan via HTTP cURL
     */
    private function fetchOrderFromPesanan(int $orderId): array
    {
        $baseUrl = rtrim(getenv('PESANAN_SERVICE_URL') ?: 'http://127.0.0.1:8002', '/');
        $timeout = (int) (getenv('SERVICE_TIMEOUT_SECONDS') ?: 5);
        $url = "{$baseUrl}/api/pesanan/{$orderId}";

        $reqHeaders = [
            'Accept: application/json',
            'X-Trace-ID: ' . $this->traceId,
        ];
        $authHeader = $this->getAuthorizationHeader();
        if ($authHeader !== null) {
            $reqHeaders[] = 'Authorization: ' . $authHeader;
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => $reqHeaders,
        ]);

        $responseBody = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($responseBody === false) {
            return ['ok' => false, 'status' => 503, 'error' => 'Service Pesanan tidak tersedia: ' . $curlErr];
        }

        $decoded = json_decode($responseBody, true);
        if ($httpCode !== 200 || !isset($decoded['data'])) {
            return [
                'ok' => false,
                'status' => $httpCode === 404 ? 422 : ($httpCode ?: 502),
                'error' => $decoded['message'] ?? "Pesanan ID {$orderId} tidak valid",
            ];
        }

        return ['ok' => true, 'data' => $decoded['data']];
    }

    // 1. GET /api/pembayaran
    public function index(): void
    {
        $payments = $this->paymentModel->getAll();
        $this->jsonResponse(200, [
            'status' => 'success',
            'message' => 'Daftar transaksi pembayaran berhasil diambil',
            'data' => $payments,
        ]);
    }

    // 2. GET /api/pembayaran/{id}
    public function show(int $id): void
    {
        $payment = $this->paymentModel->getById($id);
        if (!$payment) {
            $this->jsonResponse(404, [
                'status' => 'error',
                'message' => "Pembayaran dengan ID {$id} tidak ditemukan",
            ]);
            return;
        }

        $this->jsonResponse(200, [
            'status' => 'success',
            'message' => 'Detail pembayaran berhasil diambil',
            'data' => $payment,
        ]);
    }

    // 3. POST /api/pembayaran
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
        $orderId = isset($input['order_id']) ? (int) $input['order_id'] : 0;
        $method = isset($input['payment_method']) ? trim((string) $input['payment_method']) : '';

        if ($orderId <= 0) {
            $errors['order_id'] = 'order_id wajib diisi dan > 0';
        }
        if (!in_array($method, self::ALLOWED_METHODS, true)) {
            $errors['payment_method'] = 'Metode pembayaran tidak valid. Pilihan: ' . implode(', ', self::ALLOWED_METHODS);
        }

        if (!empty($errors)) {
            $this->jsonResponse(422, [
                'status' => 'error',
                'message' => 'Validasi gagal',
                'errors' => $errors,
            ]);
            return;
        }

        $orderCheck = $this->fetchOrderFromPesanan($orderId);
        if (!$orderCheck['ok']) {
            $this->jsonResponse($orderCheck['status'], [
                'status' => 'error',
                'message' => $orderCheck['error'],
            ]);
            return;
        }

        $order = $orderCheck['data'];
        $orderTotal = (float) $order['total_amount'];
        $amount = isset($input['amount']) ? (float) $input['amount'] : $orderTotal;

        if ($amount <= 0) {
            $this->jsonResponse(422, [
                'status' => 'error',
                'message' => 'Nominal pembayaran harus lebih dari 0',
            ]);
            return;
        }

        $created = $this->paymentModel->create([
            'order_id' => $orderId,
            'amount' => $amount,
            'payment_method' => $method,
            'status' => 'pending',
        ]);

        $this->jsonResponse(201, [
            'status' => 'success',
            'message' => 'Transaksi pembayaran berhasil dibuat',
            'data' => $created,
        ]);
    }

    // 4. PUT /api/pembayaran/{id}/status
    public function updateStatus(int $id): void
    {
        $existing = $this->paymentModel->getById($id);
        if (!$existing) {
            $this->jsonResponse(404, [
                'status' => 'error',
                'message' => "Pembayaran dengan ID {$id} tidak ditemukan",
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
                'message' => 'Status pembayaran tidak valid. Pilihan: ' . implode(', ', self::ALLOWED_STATUSES),
            ]);
            return;
        }

        $updated = $this->paymentModel->updateStatus($id, $status);
        $this->jsonResponse(200, [
            'status' => 'success',
            'message' => 'Status pembayaran berhasil diperbarui',
            'data' => $updated,
        ]);
    }

    // 5. DELETE /api/pembayaran/{id}
    public function destroy(int $id): void
    {
        $existing = $this->paymentModel->getById($id);
        if (!$existing) {
            $this->jsonResponse(404, [
                'status' => 'error',
                'message' => "Pembayaran dengan ID {$id} tidak ditemukan",
            ]);
            return;
        }

        $this->paymentModel->delete($id);
        $this->jsonResponse(200, [
            'status' => 'success',
            'message' => "Pembayaran dengan ID {$id} berhasil dihapus",
        ]);
    }
}
