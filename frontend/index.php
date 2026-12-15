<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>E-Commerce Microservices Dashboard (PHP Native + API Gateway)</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" />
  <link href="./css/style.css" rel="stylesheet" />
</head>
<body>
  <nav class="navbar navbar-expand-lg navbar-dark bg-dark shadow-sm">
    <div class="container-fluid px-4">
      <a class="navbar-brand" href="#">E-Commerce API Gateway Dashboard</a>
      <div class="d-flex align-items-center gap-2 flex-wrap">
        <span id="jwtStatusBadge" class="badge bg-secondary">Belum Ada JWT</span>
        <input id="jwtPreviewInput" type="text" class="form-control form-control-sm" style="width:200px;" placeholder="Token JWT..." readonly />
        <button class="btn btn-sm btn-primary" onclick="generateJwt(3600)">Generate JWT</button>
        <button class="btn btn-sm btn-outline-light" onclick="clearJwt()">Hapus JWT</button>
      </div>
    </div>
  </nav>

  <div class="container-fluid px-4 py-4">
    <div id="alertContainer"></div>

    <ul class="nav nav-pills mb-4 gap-2" id="mainTabs" role="tablist">
      <li class="nav-item"><button class="nav-link active" data-bs-toggle="pill" data-bs-target="#tab-dashboard" onclick="loadDashboard()">1. Dashboard Utama</button></li>
      <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tab-produk" onclick="loadProducts()">2. Katalog Produk</button></li>
      <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tab-pesanan" onclick="loadOrders()">3. Pesanan</button></li>
      <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tab-pembayaran" onclick="loadPayments()">4. Pembayaran</button></li>
      <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tab-observability" onclick="loadObservability()">5. Observability & Trace</button></li>
    </ul>

    <div class="tab-content">
      <!-- 1. DASHBOARD UTAMA -->
      <div class="tab-pane fade show active" id="tab-dashboard">
        <div class="row g-3 mb-4">
          <div class="col-md-4">
            <div class="card stat-card p-3">
              <div class="text-muted small">Total Produk (db_katalog_produk)</div>
              <div class="fs-2 fw-bold text-primary" id="dashProductCount">-</div>
            </div>
          </div>
          <div class="col-md-4">
            <div class="card stat-card p-3">
              <div class="text-muted small">Total Pesanan (db_pesanan)</div>
              <div class="fs-2 fw-bold text-success" id="dashOrderCount">-</div>
            </div>
          </div>
          <div class="col-md-4">
            <div class="card stat-card p-3">
              <div class="text-muted small">Total Pembayaran (db_pembayaran)</div>
              <div class="fs-2 fw-bold text-warning" id="dashPaymentCount">-</div>
            </div>
          </div>
        </div>
        <div class="card p-3">
          <h6 class="fw-bold mb-3">Status Kesehatan Service (via API Gateway)</h6>
          <ul class="list-group list-group-flush" id="dashHealthList"></ul>
        </div>
      </div>

      <!-- 2. KATALOG PRODUK -->
      <div class="tab-pane fade" id="tab-produk">
        <div class="card p-3">
          <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="mb-0 fw-bold">Katalog Produk</h5>
            <button class="btn btn-primary btn-sm" onclick="openAddProduct()">+ Tambah Produk</button>
          </div>
          <div class="table-responsive">
            <table class="table table-hover align-middle">
              <thead class="table-light">
                <tr><th>ID</th><th>SKU</th><th>Nama</th><th>Harga</th><th>Stok</th><th class="text-end">Aksi</th></tr>
              </thead>
              <tbody id="productsTableBody"></tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- 3. PESANAN -->
      <div class="tab-pane fade" id="tab-pesanan">
        <div class="card p-3">
          <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="mb-0 fw-bold">Daftar Pesanan (Proteksi JWT)</h5>
            <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#orderModal">+ Buat Pesanan</button>
          </div>
          <div class="table-responsive">
            <table class="table table-hover align-middle">
              <thead class="table-light">
                <tr><th>ID</th><th>Kode</th><th>Pelanggan</th><th>Total</th><th>Status</th><th class="text-end">Aksi</th></tr>
              </thead>
              <tbody id="ordersTableBody"></tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- 4. PEMBAYARAN -->
      <div class="tab-pane fade" id="tab-pembayaran">
        <div class="card p-3">
          <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="mb-0 fw-bold">Transaksi Pembayaran (Proteksi JWT)</h5>
            <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#paymentModal">+ Buat Pembayaran</button>
          </div>
          <div class="table-responsive">
            <table class="table table-hover align-middle">
              <thead class="table-light">
                <tr><th>ID</th><th>Kode</th><th>Order ID</th><th>Nominal</th><th>Metode</th><th>Status</th><th class="text-end">Aksi</th></tr>
              </thead>
              <tbody id="paymentsTableBody"></tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- 5. OBSERVABILITY -->
      <div class="tab-pane fade" id="tab-observability">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <h5 class="mb-0 fw-bold">5 Metrik Observability & Correlation Tracing</h5>
          <div>
            <a href="http://127.0.0.1:8000/metrics" target="_blank" class="btn btn-outline-dark btn-sm me-2">Lihat Raw /metrics</a>
            <button class="btn btn-primary btn-sm" onclick="loadObservability()">Refresh</button>
          </div>
        </div>
        <div class="row g-3 mb-3">
          <div class="col-md-2"><div class="card stat-card p-3"><div class="small text-muted">1. Total Requests</div><div class="fs-4 fw-bold" id="obsTotalReq">0</div></div></div>
          <div class="col-md-2"><div class="card stat-card p-3"><div class="small text-muted">2. RPS (60s)</div><div class="fs-4 fw-bold" id="obsRps">0</div></div></div>
          <div class="col-md-3"><div class="card stat-card p-3"><div class="small text-muted">3. HTTP Error Rate</div><div class="fs-4 fw-bold text-danger" id="obsErrorRate">0%</div></div></div>
          <div class="col-md-3"><div class="card stat-card p-3"><div class="small text-muted">4. Avg Latency</div><div class="fs-4 fw-bold text-primary" id="obsLatency">0 ms</div></div></div>
          <div class="col-md-2"><div class="card stat-card p-3"><div class="small text-muted">5. Active Requests</div><div class="fs-4 fw-bold text-success" id="obsActive">0</div></div></div>
        </div>
        <div class="card p-3 mb-3">
          <div class="small text-muted mb-2">Status Service:</div>
          <div id="obsServiceStatus"></div>
        </div>
        <div class="card p-3">
          <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <h6 class="fw-bold mb-0">Riwayat Request & Correlation Trace ID (X-Trace-ID)</h6>
            <div class="d-flex gap-2">
              <input id="traceFilterInput" type="text" class="form-control form-control-sm" style="width:220px;" placeholder="Filter Trace ID..." />
              <button class="btn btn-sm btn-outline-primary" onclick="loadObservability(document.getElementById('traceFilterInput').value)">Filter</button>
              <button class="btn btn-sm btn-outline-secondary" onclick="filterTrace('')">Reset</button>
            </div>
          </div>
          <div class="table-responsive">
            <table class="table table-sm table-hover align-middle">
              <thead class="table-light">
                <tr><th>Timestamp</th><th>Trace ID</th><th>Method</th><th>Path</th><th>Service</th><th>Status</th><th>Response Time</th></tr>
              </thead>
              <tbody id="obsTracesBody"></tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Modal Produk -->
  <div class="modal fade" id="productModal" tabindex="-1">
    <div class="modal-dialog">
      <form class="modal-content" id="productForm">
        <div class="modal-header"><h5 class="modal-title" id="productModalTitle">Produk</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <input type="hidden" id="prodId" />
          <div class="mb-2"><label class="form-label">SKU</label><input id="prodSku" class="form-control" required /></div>
          <div class="mb-2"><label class="form-label">Nama Produk</label><input id="prodName" class="form-control" required /></div>
          <div class="mb-2"><label class="form-label">Deskripsi</label><textarea id="prodDesc" class="form-control"></textarea></div>
          <div class="mb-2"><label class="form-label">Harga</label><input id="prodPrice" type="number" class="form-control" required /></div>
          <div class="mb-2"><label class="form-label">Stok</label><input id="prodStock" type="number" class="form-control" required /></div>
        </div>
        <div class="modal-footer"><button type="submit" class="btn btn-primary">Simpan</button></div>
      </form>
    </div>
  </div>

  <!-- Modal Buat Pesanan -->
  <div class="modal fade" id="orderModal" tabindex="-1">
    <div class="modal-dialog">
      <form class="modal-content" id="orderForm">
        <div class="modal-header"><h5 class="modal-title">Buat Pesanan Baru</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <div class="mb-2"><label class="form-label">Nama Pelanggan</label><input id="ordCustomerName" class="form-control" required /></div>
          <div class="mb-2"><label class="form-label">Email Pelanggan</label><input id="ordCustomerEmail" type="email" class="form-control" required /></div>
          <div class="mb-2"><label class="form-label">Product ID</label><input id="ordProductId" type="number" class="form-control" value="1" required /></div>
          <div class="mb-2"><label class="form-label">Quantity</label><input id="ordQuantity" type="number" class="form-control" value="1" required /></div>
        </div>
        <div class="modal-footer"><button type="submit" class="btn btn-primary">Buat Pesanan</button></div>
      </form>
    </div>
  </div>

  <!-- Modal Detail Pesanan -->
  <div class="modal fade" id="orderDetailModal" tabindex="-1">
    <div class="modal-dialog">
      <div class="modal-content">
        <div class="modal-header"><h5 class="modal-title">Detail Pesanan</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body" id="orderDetailBody"></div>
      </div>
    </div>
  </div>

  <!-- Modal Buat Pembayaran -->
  <div class="modal fade" id="paymentModal" tabindex="-1">
    <div class="modal-dialog">
      <form class="modal-content" id="paymentForm">
        <div class="modal-header"><h5 class="modal-title">Buat Pembayaran</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <div class="mb-2"><label class="form-label">Order ID</label><input id="payOrderId" type="number" class="form-control" value="1" required /></div>
          <div class="mb-2">
            <label class="form-label">Metode Pembayaran</label>
            <select id="payMethod" class="form-select">
              <option value="bank_transfer">bank_transfer</option>
              <option value="qris">qris</option>
              <option value="e_wallet">e_wallet</option>
              <option value="credit_card">credit_card</option>
            </select>
          </div>
        </div>
        <div class="modal-footer"><button type="submit" class="btn btn-primary">Bayar</button></div>
      </form>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="./js/app.js"></script>
</body>
</html>
