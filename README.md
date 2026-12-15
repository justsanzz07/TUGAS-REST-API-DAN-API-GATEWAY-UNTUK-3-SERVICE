# Proyek Rancangan Kontrak REST API dan API Gateway untuk 3 Service (PHP Native)

## 1. Gambaran Umum Proyek
Proyek ini merupakan implementasi sistem e-commerce sederhana berbasis arsitektur *microservices* menggunakan **PHP Native 8.2+** (tanpa framework), **PDO MySQL 8.0**, **Custom API Gateway**, **JWT (HS256)**, **OpenAPI 3.0 + Swagger UI**, **Prometheus + Grafana**, **Correlation ID Tracing (`X-Trace-ID`)**, dan **Frontend Dashboard Bootstrap 5**.

## 2. Tujuan Proyek
1. Menerapkan dekomposisi domain menjadi tiga service independen dengan batas entitas yang tidak tumpang tindih.
2. Merancang dan mengimplementasikan 15 endpoint REST API (5 endpoint per service) sesuai kontrak OpenAPI 3.0.
3. Mengintegrasikan ketiga service melalui satu API Gateway sebagai *single entry point*.
4. Menerapkan autentikasi berbasis JSON Web Token (JWT) HS256 pada service terproteksi.
5. Menyediakan observability (5 metrik Prometheus, Grafana dashboard, dan *Correlation ID Tracing*).

## 3. Arsitektur Tiga Service
Sistem dipisahkan menjadi tiga service independen yang masing-masing berjalan pada port terpisah dan mengelola database miliknya sendiri:
1. **Service Katalog Produk** (Port `8001`)
2. **Service Pesanan** (Port `8002`)
3. **Service Pembayaran** (Port `8003`)

## 4. Tanggung Jawab Setiap Service
- **API Gateway (Port `8000`)**: Pintu masuk tunggal klien, melakukan routing, meneruskan HTTP method, header (`Authorization`, `Content-Type`, `X-Trace-ID`), dan body, menghasilkan token pengujian (`/api/auth/token`), serta mengekspos `/metrics`, `/health`, dan `/api/observability/*`.
- **Service Katalog Produk**: Mengelola CRUD data produk (`products`) pada database `db_katalog_produk`.
- **Service Pesanan**: Mengelola CRUD pesanan (`orders` dan `order_items`) pada database `db_pesanan`. Saat membuat pesanan, service ini memvalidasi produk dan harga melalui Service Katalog Produk via HTTP cURL.
- **Service Pembayaran**: Mengelola CRUD transaksi pembayaran (`payments`) pada database `db_pembayaran`. Saat membuat pembayaran, service ini memvalidasi pesanan melalui Service Pesanan via HTTP cURL.

## 5. Diagram Arsitektur
```text
Client (Postman / Frontend Bootstrap 5)
                 |
                 v
     +-----------------------+
     |  API Gateway (:8000)  | ---> Prometheus (/metrics) ---> Grafana
     +---+-------+-------+---+
         |       |       |
         v       v       v
  Katalog(:8001) Pesanan(:8002) Pembayaran(:8003)
         ^          |    ^           |
         +----------+    +-----------+
         (HTTP cURL + X-Trace-ID + Authorization)
```

## 6. Pembagian Database
Setiap service hanya mengakses database miliknya sendiri tanpa `JOIN` lintas database:
1. `db_katalog_produk` -> tabel `products` (`database/db_katalog_produk.sql`)
2. `db_pesanan` -> tabel `orders`, `order_items` (`database/db_pesanan.sql`)
3. `db_pembayaran` -> tabel `payments` (`database/db_pembayaran.sql`)

## 7. Daftar 15 Endpoint REST API
### A. Service Katalog Produk (`/api/produk`)
1. `GET /api/produk` (`200 OK`)
2. `GET /api/produk/{id}` (`200 OK` / `404 Not Found`)
3. `POST /api/produk` (`201 Created` / `400` / `422`)
4. `PUT /api/produk/{id}` (`200 OK` / `404` / `422`)
5. `DELETE /api/produk/{id}` (`200 OK` / `404`)

### B. Service Pesanan (`/api/pesanan`)
1. `GET /api/pesanan` (`200 OK`)
2. `GET /api/pesanan/{id}` (`200 OK` / `401` / `404`, **Wajib JWT**)
3. `POST /api/pesanan` (`201 Created` / `400` / `401` / `422`, **Wajib JWT**)
4. `PUT /api/pesanan/{id}/status` (`200 OK` / `401` / `404`, **Wajib JWT**)
5. `DELETE /api/pesanan/{id}` (`200 OK` / `401` / `404`, **Wajib JWT**)

### C. Service Pembayaran (`/api/pembayaran`)
1. `GET /api/pembayaran` (`200 OK`)
2. `GET /api/pembayaran/{id}` (`200 OK` / `404`)
3. `POST /api/pembayaran` (`201 Created` / `400` / `401` / `422`, **Wajib JWT**)
4. `PUT /api/pembayaran/{id}/status` (`200 OK` / `401` / `404`, **Wajib JWT**)
5. `DELETE /api/pembayaran/{id}` (`200 OK` / `401` / `404`, **Wajib JWT**)

## 8. API Gateway
API Gateway (`api-gateway/routes/gateway.php`) menggunakan cURL PHP untuk meneruskan permintaan ke URL service yang dikonfigurasi melalui environment variable (`.env`), mempertahankan status code asli, serta menangani timeout (`504`) dan service tidak tersedia (`503`).

## 9. Mekanisme JWT (HS256)
- Token pengujian dibuat melalui `POST /api/auth/token` menggunakan `firebase/php-jwt` algoritma `HS256` dengan klaim `iss`, `sub`, `iat`, dan `exp`.
- `JwtMiddleware` pada Service Pesanan dan Service Pembayaran memeriksa header `Authorization: Bearer <token>`, memastikan algoritma `HS256`, memverifikasi signature secara kriptografis, serta menolak token yang tidak ada, signature tidak valid, atau kedaluwarsa (`exp < time()`) dengan `401 Unauthorized`.
- Untuk menguji token kedaluwarsa, kirim `"ttl": -120` ke `POST /api/auth/token`.

## 10. OpenAPI 3.0 dan Swagger UI
- Spesifikasi OpenAPI 3.0: `documentation/openapi-katalog.yaml`, `documentation/openapi-pesanan.yaml`, dan `documentation/openapi-pembayaran.yaml`.
- Buka Swagger UI melalui browser di: `http://127.0.0.1:8080/documentation/swagger.html`.

## 11. Lima Metrik Observability
API Gateway mengekspos 5 metrik pada `GET /metrics` dalam format Prometheus:
1. **Total HTTP Requests** (`gateway_http_requests_total`)
2. **Request Per Second / RPS** (`gateway_http_requests_per_second`, jendela 60 detik)
3. **HTTP Error Rate** (`gateway_http_error_rate` & `gateway_http_errors_total`)
4. **Response Time / Latency** (`gateway_http_request_duration_seconds`)
5. **Active Requests** (`gateway_http_active_requests`)

## 12. Correlation ID Tracing
Sistem menggunakan **Correlation ID Tracing** secara manual melalui header `X-Trace-ID` (bukan OpenTelemetry agent penuh). API Gateway membangkitkan `X-Trace-ID` jika belum ada, meneruskannya ke service tujuan dan antar-service (misal: `Client -> API Gateway -> Service Pesanan -> Service Katalog Produk`). Setiap komponen mencatat log JSON terstruktur (`timestamp`, `trace_id`, `service_name`, `method`, `path`, `status_code`, `response_time_ms`) yang dapat ditelusuri melalui `GET /api/observability/traces?trace_id=<id>` dan tab **Observability & Trace** pada dashboard.

## 13. Cara Menjalankan Prometheus dan Grafana
1. Jalankan Prometheus dengan konfigurasi `observability/prometheus.yml`:
   ```bash
   prometheus --config.file=observability/prometheus.yml
   ```
2. Jalankan Grafana, tambahkan data source Prometheus (`http://localhost:9090`), lalu impor `observability/grafana/dashboard-ecommerce.json`.

## 14. Cara Menjalankan Delapan Integration Test
Pastikan MySQL, 3 service, dan API Gateway sedang berjalan, lalu jalankan:
```bash
php tests/integration/run_tests.php
```
Detail ke-8 skenario terdokumentasi di `documentation/integration-test.md`.

## 15. Cara Menjalankan Seluruh Aplikasi
1. Jalankan `composer install` di folder proyek.
2. Salin `.env.example` menjadi `.env` dan sesuaikan `DB_*` serta `JWT_SECRET`.
3. Impor `database/db_katalog_produk.sql`, `database/db_pesanan.sql`, dan `database/db_pembayaran.sql` ke MySQL 8.0.
4. Jalankan 3 service, API Gateway, dan server Frontend di terminal terpisah:
   ```bash
   php -S 127.0.0.1:8001 -t services/katalog-produk services/katalog-produk/index.php
   php -S 127.0.0.1:8002 -t services/pesanan services/pesanan/index.php
   php -S 127.0.0.1:8003 -t services/pembayaran services/pembayaran/index.php
   php -S 127.0.0.1:8000 -t api-gateway api-gateway/index.php
   php -S 127.0.0.1:8080 -t .
   ```
5. Buka Frontend Dashboard di `http://127.0.0.1:8080/frontend/index.php`.

## 16. Penanganan Error Umum
- **`HTTP 401 Token JWT tidak tersedia pada header Authorization`**: Klik tombol **Generate JWT** di pojok kanan atas dashboard (atau kirim header `Authorization: Bearer <token>` di Postman).
- **`HTTP 401 Token JWT telah kedaluwarsa`**: Generate ulang token baru dengan `ttl` positif (misal `3600`).
- **`HTTP 503 Service tidak tersedia`**: Pastikan ketiga service pada port `8001`, `8002`, `8003` sudah berjalan.
- **Koneksi PDO gagal**: Pastikan MySQL 8.0 berjalan dan kredensial pada `.env` sudah benar.
