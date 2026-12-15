<?php
/**
 * Integration Test Runner - 8 Skenario Wajib via API Gateway
 * Jalankan: php tests/integration/run_tests.php
 */

declare(strict_types=1);

$gatewayUrl = 'http://127.0.0.1:8000';

function httpRequest(string $method, string $url, ?array $body = null, ?string $token = null, ?string $traceId = null): array
{
    $ch = curl_init($url);
    $headers = [
        'Accept: application/json',
        'Content-Type: application/json',
    ];
    if ($token !== null) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    if ($traceId !== null) {
        $headers[] = 'X-Trace-ID: ' . $traceId;
    }

    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_HTTPHEADER => $headers,
    ]);

    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }

    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    return [
        'status' => $status,
        'raw' => $raw ?: '',
        'body' => $raw ? (json_decode($raw, true) ?? $raw) : null,
        'error' => $err,
    ];
}

function decodeJwtPayload(string $token): ?array
{
    $parts = explode('.', $token);
    if (count($parts) !== 3) {
        return null;
    }
    $decoded = base64_decode(strtr($parts[1], '-_', '+/'), true);
    return $decoded ? json_decode($decoded, true) : null;
}

echo "=== MENJALANKAN 8 INTEGRATION TEST VIA API GATEWAY ({$gatewayUrl}) ===\n\n";

// 1. Siapkan JWT Valid & JWT Kedaluwarsa dari API Gateway
$validTokenRes = httpRequest('POST', "{$gatewayUrl}/api/auth/token", ['sub' => 'integration-tester', 'ttl' => 3600]);
$validToken = $validTokenRes['body']['data']['token'] ?? '';
$validClaims = $validToken !== '' ? decodeJwtPayload($validToken) : null;

$expiredTokenRes = httpRequest('POST', "{$gatewayUrl}/api/auth/token", ['sub' => 'integration-tester', 'ttl' => -120]);
$expiredToken = $expiredTokenRes['body']['data']['token'] ?? '';
$expiredClaims = $expiredToken !== '' ? decodeJwtPayload($expiredToken) : null;

if ($validToken === '' || !$validClaims || ($validClaims['exp'] ?? 0) <= time()) {
    fwrite(STDERR, "Gagal menyiapkan token JWT valid dari Gateway: " . $validTokenRes['raw'] . "\n");
    exit(1);
}
if ($expiredToken === '' || !$expiredClaims || ($expiredClaims['exp'] ?? PHP_INT_MAX) >= time()) {
    fwrite(STDERR, "Gagal menyiapkan token JWT kedaluwarsa dari Gateway: " . $expiredTokenRes['raw'] . "\n");
    exit(1);
}

$results = [];
$passed = 0;
$failed = 0;

function recordResult(array &$results, int &$passed, int &$failed, int $no, string $name, string $method, string $endpoint, int $expected, array $res): bool
{
    $actual = (int) $res['status'];
    $ok = ($actual === $expected);
    if ($ok) {
        $passed++;
    } else {
        $failed++;
    }

    $label = $ok ? 'PASS' : 'FAIL';
    $traceId = is_array($res['body']) ? ($res['body']['trace_id'] ?? '-') : '-';
    echo "[{$label}] #{$no} {$name} | {$method} {$endpoint} | Expected: {$expected}, Actual: {$actual} | Trace: {$traceId}\n";
    if (!$ok) {
        $reason = $res['error'] !== '' ? $res['error'] : $res['raw'];
        echo "       -> Penyebab/Response: {$reason}\n";
    }

    $results[] = [
        'no' => $no,
        'name' => $name,
        'method' => $method,
        'endpoint' => $endpoint,
        'expected' => $expected,
        'actual' => $actual,
        'ok' => $ok,
        'trace_id' => $traceId,
    ];

    return $ok;
}

// Skenario 1: GET /api/produk melalui Gateway -> 200 OK
$r1 = httpRequest('GET', "{$gatewayUrl}/api/produk");
recordResult($results, $passed, $failed, 1, 'GET /api/produk melalui Gateway', 'GET', '/api/produk', 200, $r1);

// Skenario 2: POST /api/produk dengan data valid -> 201 Created
$uniqueSuffix = time() . '-' . random_int(100, 999);
$sku = 'PRD-IT-' . $uniqueSuffix;
$r2 = httpRequest('POST', "{$gatewayUrl}/api/produk", [
    'sku' => $sku,
    'name' => 'SSD NVMe Samsung 980 1TB (' . $uniqueSuffix . ')',
    'description' => 'Produk uji integration test',
    'price' => 1450000,
    'stock' => 12,
]);
$ok2 = recordResult($results, $passed, $failed, 2, 'POST /api/produk dengan data valid', 'POST', '/api/produk', 201, $r2);
$createdProductId = ($ok2 && isset($r2['body']['data']['id'])) ? (int) $r2['body']['data']['id'] : null;

// Skenario 3: GET /api/produk/{id} dengan ID tidak tersedia -> 404 Not Found
$r3 = httpRequest('GET', "{$gatewayUrl}/api/produk/999999");
recordResult($results, $passed, $failed, 3, 'GET /api/produk/999999 (ID tidak ada)', 'GET', '/api/produk/999999', 404, $r3);

// Skenario 4: POST /api/pesanan menggunakan JWT valid -> 201 Created
$createdOrderId = null;
if ($createdProductId === null) {
    $r4 = ['status' => 0, 'raw' => 'Tidak dapat membuat pesanan karena POST /api/produk gagal mengembalikan product_id', 'body' => null, 'error' => 'Prasyarat product_id tidak tersedia'];
    recordResult($results, $passed, $failed, 4, 'POST /api/pesanan dengan JWT valid', 'POST', '/api/pesanan', 201, $r4);
} else {
    $r4 = httpRequest('POST', "{$gatewayUrl}/api/pesanan", [
        'customer_name' => 'Mahasiswa Penguji',
        'customer_email' => 'penguji@unuja.ac.id',
        'items' => [
            ['product_id' => $createdProductId, 'quantity' => 2],
        ],
    ], $validToken, 'tr-demo-end2end-' . $uniqueSuffix);
    $ok4 = recordResult($results, $passed, $failed, 4, 'POST /api/pesanan dengan JWT valid', 'POST', '/api/pesanan', 201, $r4);
    $createdOrderId = ($ok4 && isset($r4['body']['data']['id'])) ? (int) $r4['body']['data']['id'] : null;
}

// Skenario 5: GET /api/pesanan/{id} dengan ID tidak tersedia (JWT valid) -> 404 Not Found
$r5 = httpRequest('GET', "{$gatewayUrl}/api/pesanan/999999", null, $validToken);
recordResult($results, $passed, $failed, 5, 'GET /api/pesanan/999999 dengan JWT valid', 'GET', '/api/pesanan/999999', 404, $r5);

// Skenario 6: POST /api/pembayaran menggunakan JWT valid -> 201 Created
$createdPaymentId = null;
if ($createdOrderId === null) {
    $r6 = ['status' => 0, 'raw' => 'Tidak dapat membuat pembayaran karena POST /api/pesanan gagal mengembalikan order_id', 'body' => null, 'error' => 'Prasyarat order_id tidak tersedia'];
    recordResult($results, $passed, $failed, 6, 'POST /api/pembayaran dengan JWT valid', 'POST', '/api/pembayaran', 201, $r6);
} else {
    $r6 = httpRequest('POST', "{$gatewayUrl}/api/pembayaran", [
        'order_id' => $createdOrderId,
        'payment_method' => 'qris',
    ], $validToken, 'tr-demo-pay-' . $uniqueSuffix);
    $ok6 = recordResult($results, $passed, $failed, 6, 'POST /api/pembayaran dengan JWT valid', 'POST', '/api/pembayaran', 201, $r6);
    $createdPaymentId = ($ok6 && isset($r6['body']['data']['id'])) ? (int) $r6['body']['data']['id'] : null;
}

// Skenario 7: PUT /api/pembayaran/{id}/status menggunakan JWT kedaluwarsa -> 401 Unauthorized
if ($createdPaymentId === null) {
    $r7 = ['status' => 0, 'raw' => 'Tidak dapat menguji PUT /api/pembayaran/{id}/status karena payment_id tidak tersedia', 'body' => null, 'error' => 'Prasyarat payment_id tidak tersedia'];
    recordResult($results, $passed, $failed, 7, 'PUT /api/pembayaran/{id}/status dengan JWT kedaluwarsa', 'PUT', '/api/pembayaran/{id}/status', 401, $r7);
} else {
    $r7 = httpRequest('PUT', "{$gatewayUrl}/api/pembayaran/{$createdPaymentId}/status", [
        'status' => 'success',
    ], $expiredToken);
    recordResult($results, $passed, $failed, 7, 'PUT /api/pembayaran/{id}/status dengan JWT kedaluwarsa', 'PUT', "/api/pembayaran/{$createdPaymentId}/status", 401, $r7);
}

// Skenario 8: GET /api/pesanan/{id} tanpa JWT -> 401 Unauthorized
if ($createdOrderId === null) {
    $r8 = ['status' => 0, 'raw' => 'Tidak dapat menguji GET /api/pesanan/{id} tanpa JWT karena order_id tidak tersedia', 'body' => null, 'error' => 'Prasyarat order_id tidak tersedia'];
    recordResult($results, $passed, $failed, 8, 'GET /api/pesanan/{id} tanpa JWT', 'GET', '/api/pesanan/{id}', 401, $r8);
} else {
    $r8 = httpRequest('GET', "{$gatewayUrl}/api/pesanan/{$createdOrderId}");
    recordResult($results, $passed, $failed, 8, 'GET /api/pesanan/{id} tanpa JWT', 'GET', "/api/pesanan/{$createdOrderId}", 401, $r8);
}

// Cleanup aman (kegagalan cleanup dilaporkan tanpa mengubah hasil pengujian)
$cleanupWarnings = [];
if ($createdPaymentId !== null) {
    $cPay = httpRequest('DELETE', "{$gatewayUrl}/api/pembayaran/{$createdPaymentId}", null, $validToken);
    if ($cPay['status'] !== 200) {
        $cleanupWarnings[] = "Gagal cleanup pembayaran ID {$createdPaymentId} (HTTP {$cPay['status']})";
    }
}
if ($createdOrderId !== null) {
    $cOrd = httpRequest('DELETE', "{$gatewayUrl}/api/pesanan/{$createdOrderId}", null, $validToken);
    if ($cOrd['status'] !== 200) {
        $cleanupWarnings[] = "Gagal cleanup pesanan ID {$createdOrderId} (HTTP {$cOrd['status']})";
    }
}
if ($createdProductId !== null) {
    $cProd = httpRequest('DELETE', "{$gatewayUrl}/api/produk/{$createdProductId}");
    if ($cProd['status'] !== 200) {
        $cleanupWarnings[] = "Gagal cleanup produk ID {$createdProductId} (HTTP {$cProd['status']})";
    }
}

echo "\n=== RINGKASAN INTEGRATION TEST ===\n";
echo "Total Pengujian : " . count($results) . "\n";
echo "Total PASS      : {$passed}\n";
echo "Total FAIL      : {$failed}\n";
if (!empty($cleanupWarnings)) {
    echo "Cleanup Warning : " . implode('; ', $cleanupWarnings) . "\n";
} else {
    echo "Cleanup         : Bersih (semua data uji berhasil dihapus)\n";
}

exit($failed === 0 && $passed === 8 ? 0 : 1);
