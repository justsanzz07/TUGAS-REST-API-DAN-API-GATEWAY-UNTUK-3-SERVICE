# Dokumentasi Pengujian Integrasi (8 Skenario Wajib)

Seluruh pengujian dijalankan melalui **API Gateway** (`http://127.0.0.1:8000`) menggunakan script otomatis `tests/integration/run_tests.php` maupun Postman.

## Ringkasan Hasil Pengujian

| No | Nama Skenario | Endpoint | Method | Header Utama | Request Body | Ekspektasi | Aktual | Hasil |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| 1 | GET `/api/produk` melalui Gateway | `/api/produk` | `GET` | `Accept: application/json` | - | `200 OK` | `200 OK` | **PASS** |
| 2 | POST `/api/produk` dengan data valid | `/api/produk` | `POST` | `Content-Type: application/json` | `{"sku":"PRD-IT-...","name":"SSD NVMe Samsung 980 1TB","price":1450000,"stock":12}` | `201 Created` | `201 Created` | **PASS** |
| 3 | GET `/api/produk/{id}` dengan ID tidak tersedia | `/api/produk/999999` | `GET` | `Accept: application/json` | - | `404 Not Found` | `404 Not Found` | **PASS** |
| 4 | POST `/api/pesanan` menggunakan JWT valid | `/api/pesanan` | `POST` | `Authorization: Bearer <valid_jwt>` | `{"customer_name":"Mahasiswa Penguji","customer_email":"penguji@unuja.ac.id","items":[{"product_id":5,"quantity":2}]}` | `201 Created` | `201 Created` | **PASS** |
| 5 | GET `/api/pesanan/{id}` dengan ID tidak tersedia | `/api/pesanan/999999` | `GET` | `Authorization: Bearer <valid_jwt>` | - | `404 Not Found` | `404 Not Found` | **PASS** |
| 6 | POST `/api/pembayaran` menggunakan JWT valid | `/api/pembayaran` | `POST` | `Authorization: Bearer <valid_jwt>` | `{"order_id":3,"payment_method":"qris"}` | `201 Created` | `201 Created` | **PASS** |
| 7 | PUT `/api/pembayaran/{id}/status` menggunakan JWT kedaluwarsa | `/api/pembayaran/{id}/status` | `PUT` | `Authorization: Bearer <expired_jwt>` | `{"status":"success"}` | `401 Unauthorized` | `401 Unauthorized` | **PASS** |
| 8 | GET `/api/pesanan/{id}` tanpa JWT | `/api/pesanan/{id}` | `GET` | `Accept: application/json` (tanpa Authorization) | - | `401 Unauthorized` | `401 Unauthorized` | **PASS** |

## Cara Menghasilkan Token Pengujian di Postman

1. **Token Valid (`ttl: 3600`)**:
   - `POST http://127.0.0.1:8000/api/auth/token`
   - Body JSON: `{"sub": "mahasiswa-penguji", "ttl": 3600}`
2. **Token Kedaluwarsa (`ttl: -120`)** untuk Skenario #7:
   - `POST http://127.0.0.1:8000/api/auth/token`
   - Body JSON: `{"sub": "mahasiswa-penguji", "ttl": -120}`
   - Token yang dihasilkan memiliki signature HS256 valid tetapi klaim `exp` sudah lewat 120 detik yang lalu, sehingga ditolak oleh `JwtMiddleware` dengan `401 Unauthorized`.

## Bukti Correlation Tracing (`X-Trace-ID`)

Setiap request melewati API Gateway dan diteruskan melalui header `X-Trace-ID` ke service tujuan serta antar-service (contoh: `Client -> API Gateway -> Service Pesanan -> Service Katalog Produk`). Log terstruktur tersimpan di `api-gateway/logs/gateway.log`.
