<?php
/**
 * Konfigurasi Routing Service - API Gateway
 * Mendukung path standar (/api/produk, /api/pesanan, /api/pembayaran)
 * serta alias pendek (/produk, /pesanan, /pembayaran).
 */

require_once __DIR__ . '/env.php';

return [
    'katalog' => [
        'name' => 'Service Katalog Produk',
        'base_url' => rtrim(getenv('KATALOG_SERVICE_URL') ?: 'http://127.0.0.1:8001', '/'),
        'prefixes' => ['/api/produk', '/produk'],
        'target_prefix' => '/api/produk',
    ],
    'pesanan' => [
        'name' => 'Service Pesanan',
        'base_url' => rtrim(getenv('PESANAN_SERVICE_URL') ?: 'http://127.0.0.1:8002', '/'),
        'prefixes' => ['/api/pesanan', '/pesanan'],
        'target_prefix' => '/api/pesanan',
    ],
    'pembayaran' => [
        'name' => 'Service Pembayaran',
        'base_url' => rtrim(getenv('PEMBAYARAN_SERVICE_URL') ?: 'http://127.0.0.1:8003', '/'),
        'prefixes' => ['/api/pembayaran', '/pembayaran'],
        'target_prefix' => '/api/pembayaran',
    ],
];
