const GATEWAY_URL = 'http://127.0.0.1:8000';
let jwtToken = localStorage.getItem('ecommerce_jwt') || '';

function formatRupiah(val) {
  return 'Rp ' + Number(val || 0).toLocaleString('id-ID');
}

function showAlert(message, type = 'success') {
  const box = document.getElementById('alertContainer');
  const id = 'alert-' + Date.now();
  box.insertAdjacentHTML('beforeend', `
    <div id="${id}" class="alert alert-${type} alert-dismissible fade show shadow-sm" role="alert">
      ${message}
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  `);
  setTimeout(() => document.getElementById(id)?.remove(), 4500);
}

function updateJwtBadge() {
  const badge = document.getElementById('jwtStatusBadge');
  const preview = document.getElementById('jwtPreviewInput');
  if (jwtToken) {
    badge.className = 'badge bg-success';
    badge.textContent = 'JWT Aktif';
    preview.value = jwtToken;
  } else {
    badge.className = 'badge bg-secondary';
    badge.textContent = 'Belum Ada JWT';
    preview.value = '';
  }
}

async function apiFetch(path, options = {}) {
  const headers = { 'Content-Type': 'application/json', ...(options.headers || {}) };
  if (jwtToken) {
    headers['Authorization'] = `Bearer ${jwtToken}`;
  }
  try {
    const res = await fetch(`${GATEWAY_URL}${path}`, { ...options, headers });
    const text = await res.text();
    let json = null;
    try { json = JSON.parse(text); } catch { json = { message: text }; }
    return { ok: res.ok, status: res.status, data: json };
  } catch (err) {
    return { ok: false, status: 0, data: { message: 'API Gateway tidak dapat dihubungi: ' + err.message } };
  }
}

function formatErrorMessage(res) {
  const msg = res.data?.message || 'Terjadi kesalahan';
  if (res.status === 401) {
    return `[HTTP 401] ${msg} — Silakan klik "Generate JWT" di pojok kanan atas terlebih dahulu.`;
  }
  return `[HTTP ${res.status}] ${msg}`;
}

async function generateJwt(ttl = 3600) {
  const res = await apiFetch('/api/auth/token', {
    method: 'POST',
    body: JSON.stringify({ sub: 'dashboard-admin', ttl }),
  });
  if (res.ok && res.data?.data?.token) {
    jwtToken = res.data.data.token;
    localStorage.setItem('ecommerce_jwt', jwtToken);
    updateJwtBadge();
    showAlert(`JWT berhasil dibuat (TTL: ${ttl}s, Trace: ${res.data.trace_id})`);
  } else {
    showAlert(res.data?.message || 'Gagal membuat JWT', 'danger');
  }
}

function clearJwt() {
  jwtToken = '';
  localStorage.removeItem('ecommerce_jwt');
  updateJwtBadge();
  showAlert('JWT dihapus dari sesi browser', 'warning');
}

// --- DASHBOARD UTAMA ---
async function loadDashboard() {
  const [prodRes, ordRes, payRes, healthRes] = await Promise.all([
    apiFetch('/api/produk'),
    apiFetch('/api/pesanan'),
    apiFetch('/api/pembayaran'),
    apiFetch('/health'),
  ]);

  document.getElementById('dashProductCount').textContent = prodRes.data?.data?.length ?? '-';
  document.getElementById('dashOrderCount').textContent = ordRes.data?.data?.length ?? '-';
  document.getElementById('dashPaymentCount').textContent = payRes.data?.data?.length ?? '-';

  const healthBody = document.getElementById('dashHealthList');
  healthBody.innerHTML = '';
  if (!healthRes.ok) {
    healthBody.innerHTML = `
      <li class="list-group-item d-flex justify-content-between align-items-center">
        <span class="fw-medium">API Gateway</span>
        <span class="badge bg-danger">OFFLINE</span>
      </li>`;
    return;
  }
  const services = healthRes.data?.data || {};
  Object.entries(services).forEach(([name, info]) => {
    const up = info.status === 'up';
    healthBody.innerHTML += `
      <li class="list-group-item d-flex justify-content-between align-items-center">
        <span class="fw-medium text-capitalize">${name}</span>
        <span class="badge ${up ? 'bg-success' : 'bg-danger'}">${up ? 'ONLINE (200)' : 'OFFLINE'}</span>
      </li>
    `;
  });
}

// --- KATALOG PRODUK ---
async function loadProducts() {
  const res = await apiFetch('/api/produk');
  const tbody = document.getElementById('productsTableBody');
  tbody.innerHTML = '';
  (res.data?.data || []).forEach(p => {
    tbody.innerHTML += `
      <tr>
        <td>${p.id}</td>
        <td><code>${p.sku}</code></td>
        <td>${p.name}</td>
        <td>${formatRupiah(p.price)}</td>
        <td>${p.stock}</td>
        <td class="text-end">
          <button class="btn btn-sm btn-outline-primary me-1" onclick='openEditProduct(${JSON.stringify(p)})'>Edit</button>
          <button class="btn btn-sm btn-outline-danger" onclick="deleteProduct(${p.id})">Hapus</button>
        </td>
      </tr>
    `;
  });
}

function openAddProduct() {
  document.getElementById('productForm').reset();
  document.getElementById('prodId').value = '';
  document.getElementById('productModalTitle').textContent = 'Tambah Produk';
  new bootstrap.Modal(document.getElementById('productModal')).show();
}

function openEditProduct(p) {
  document.getElementById('prodId').value = p.id;
  document.getElementById('prodSku').value = p.sku;
  document.getElementById('prodName').value = p.name;
  document.getElementById('prodDesc').value = p.description || '';
  document.getElementById('prodPrice').value = p.price;
  document.getElementById('prodStock').value = p.stock;
  document.getElementById('productModalTitle').textContent = 'Edit Produk #' + p.id;
  new bootstrap.Modal(document.getElementById('productModal')).show();
}

async function saveProduct(e) {
  e.preventDefault();
  const id = document.getElementById('prodId').value;
  const payload = {
    sku: document.getElementById('prodSku').value,
    name: document.getElementById('prodName').value,
    description: document.getElementById('prodDesc').value,
    price: Number(document.getElementById('prodPrice').value),
    stock: Number(document.getElementById('prodStock').value),
  };

  const res = id
    ? await apiFetch(`/api/produk/${id}`, { method: 'PUT', body: JSON.stringify(payload) })
    : await apiFetch('/api/produk', { method: 'POST', body: JSON.stringify(payload) });

  if (res.ok) {
    bootstrap.Modal.getInstance(document.getElementById('productModal')).hide();
    showAlert(res.data.message);
    loadProducts();
    loadDashboard();
  } else {
    showAlert(res.data?.message || 'Gagal menyimpan produk', 'danger');
  }
}

async function deleteProduct(id) {
  if (!confirm(`Hapus produk ID ${id}?`)) return;
  const res = await apiFetch(`/api/produk/${id}`, { method: 'DELETE' });
  if (res.ok) {
    showAlert(res.data.message);
    loadProducts();
    loadDashboard();
  } else {
    showAlert(res.data?.message || 'Gagal menghapus produk', 'danger');
  }
}

// --- PESANAN ---
async function loadOrders() {
  const res = await apiFetch('/api/pesanan');
  const tbody = document.getElementById('ordersTableBody');
  tbody.innerHTML = '';
  (res.data?.data || []).forEach(o => {
    tbody.innerHTML += `
      <tr>
        <td>${o.id}</td>
        <td><code>${o.order_code}</code></td>
        <td>${o.customer_name}<br><small class="text-muted">${o.customer_email}</small></td>
        <td>${formatRupiah(o.total_amount)}</td>
        <td><span class="badge bg-info text-dark badge-status">${o.status}</span></td>
        <td class="text-end">
          <button class="btn btn-sm btn-outline-secondary me-1" onclick="viewOrderDetail(${o.id})">Detail</button>
          <button class="btn btn-sm btn-outline-primary me-1" onclick="updateOrderStatus(${o.id})">Status</button>
          <button class="btn btn-sm btn-outline-danger" onclick="deleteOrder(${o.id})">Hapus</button>
        </td>
      </tr>
    `;
  });
}

async function viewOrderDetail(id) {
  const res = await apiFetch(`/api/pesanan/${id}`);
  if (!res.ok) {
    showAlert(formatErrorMessage(res), 'danger');
    return;
  }
  const o = res.data.data;
  const itemsHtml = (o.items || []).map(i =>
    `<li>${i.product_name} — ${i.quantity} x ${formatRupiah(i.unit_price)} = <strong>${formatRupiah(i.subtotal)}</strong></li>`
  ).join('');
  document.getElementById('orderDetailBody').innerHTML = `
    <p><strong>Kode:</strong> ${o.order_code} | <strong>Status:</strong> ${o.status}</p>
    <p><strong>Pelanggan:</strong> ${o.customer_name} (${o.customer_email})</p>
    <p><strong>Total:</strong> ${formatRupiah(o.total_amount)}</p>
    <hr><h6>Item Pesanan:</h6><ul>${itemsHtml}</ul>
    <small class="text-muted">Trace ID: ${res.data.trace_id}</small>
  `;
  new bootstrap.Modal(document.getElementById('orderDetailModal')).show();
}

async function createOrder(e) {
  e.preventDefault();
  const payload = {
    customer_name: document.getElementById('ordCustomerName').value,
    customer_email: document.getElementById('ordCustomerEmail').value,
    items: [{
      product_id: Number(document.getElementById('ordProductId').value),
      quantity: Number(document.getElementById('ordQuantity').value),
    }],
  };
  const res = await apiFetch('/api/pesanan', { method: 'POST', body: JSON.stringify(payload) });
  if (res.ok) {
    bootstrap.Modal.getInstance(document.getElementById('orderModal')).hide();
    e.target.reset();
    showAlert(`${res.data.message} (Trace: ${res.data.trace_id})`);
    loadOrders();
    loadDashboard();
  } else {
    showAlert(`[HTTP ${res.status}] ${res.data?.message}`, 'danger');
  }
}

async function updateOrderStatus(id) {
  const status = prompt('Masukkan status baru (pending, paid, processing, shipped, completed, cancelled):', 'processing');
  if (!status) return;
  const res = await apiFetch(`/api/pesanan/${id}/status`, { method: 'PUT', body: JSON.stringify({ status }) });
  if (res.ok) {
    showAlert(res.data.message);
    loadOrders();
  } else {
    showAlert(`[HTTP ${res.status}] ${res.data?.message}`, 'danger');
  }
}

async function deleteOrder(id) {
  if (!confirm(`Hapus pesanan ID ${id}?`)) return;
  const res = await apiFetch(`/api/pesanan/${id}`, { method: 'DELETE' });
  if (res.ok) {
    showAlert(res.data.message);
    loadOrders();
    loadDashboard();
  } else {
    showAlert(`[HTTP ${res.status}] ${res.data?.message}`, 'danger');
  }
}

// --- PEMBAYARAN ---
async function loadPayments() {
  const res = await apiFetch('/api/pembayaran');
  const tbody = document.getElementById('paymentsTableBody');
  tbody.innerHTML = '';
  (res.data?.data || []).forEach(p => {
    tbody.innerHTML += `
      <tr>
        <td>${p.id}</td>
        <td><code>${p.payment_code}</code></td>
        <td>Order #${p.order_id}</td>
        <td>${formatRupiah(p.amount)}</td>
        <td>${p.payment_method}</td>
        <td><span class="badge bg-warning text-dark badge-status">${p.status}</span></td>
        <td class="text-end">
          <button class="btn btn-sm btn-outline-primary me-1" onclick="updatePaymentStatus(${p.id})">Status</button>
          <button class="btn btn-sm btn-outline-danger" onclick="deletePayment(${p.id})">Hapus</button>
        </td>
      </tr>
    `;
  });
}

async function createPayment(e) {
  e.preventDefault();
  const payload = {
    order_id: Number(document.getElementById('payOrderId').value),
    payment_method: document.getElementById('payMethod').value,
  };
  const res = await apiFetch('/api/pembayaran', { method: 'POST', body: JSON.stringify(payload) });
  if (res.ok) {
    bootstrap.Modal.getInstance(document.getElementById('paymentModal')).hide();
    e.target.reset();
    showAlert(`${res.data.message} (Trace: ${res.data.trace_id})`);
    loadPayments();
    loadDashboard();
  } else {
    showAlert(`[HTTP ${res.status}] ${res.data?.message}`, 'danger');
  }
}

async function updatePaymentStatus(id) {
  const status = prompt('Masukkan status pembayaran (pending, success, failed, refunded):', 'success');
  if (!status) return;
  const res = await apiFetch(`/api/pembayaran/${id}/status`, { method: 'PUT', body: JSON.stringify({ status }) });
  if (res.ok) {
    showAlert(res.data.message);
    loadPayments();
  } else {
    showAlert(`[HTTP ${res.status}] ${res.data?.message}`, 'danger');
  }
}

async function deletePayment(id) {
  if (!confirm(`Hapus pembayaran ID ${id}?`)) return;
  const res = await apiFetch(`/api/pembayaran/${id}`, { method: 'DELETE' });
  if (res.ok) {
    showAlert(res.data.message);
    loadPayments();
    loadDashboard();
  } else {
    showAlert(`[HTTP ${res.status}] ${res.data?.message}`, 'danger');
  }
}

// --- OBSERVABILITY ---
async function loadObservability(traceFilter = '') {
  const traceQuery = traceFilter ? `?trace_id=${encodeURIComponent(traceFilter)}` : '';
  const [sumRes, traceRes, healthRes] = await Promise.all([
    apiFetch('/api/observability/summary'),
    apiFetch('/api/observability/traces' + traceQuery),
    apiFetch('/health'),
  ]);

  const m = sumRes.data?.data || {};
  document.getElementById('obsTotalReq').textContent = m.total_requests ?? 0;
  document.getElementById('obsRps').textContent = m.rps ?? 0;
  document.getElementById('obsErrorRate').textContent = (m.error_rate_percent ?? 0) + '%';
  document.getElementById('obsLatency').textContent = (m.avg_latency_ms ?? 0) + ' ms';
  document.getElementById('obsActive').textContent = m.active_requests ?? 0;

  const healthRow = document.getElementById('obsServiceStatus');
  healthRow.innerHTML = '';
  if (!healthRes.ok) {
    healthRow.innerHTML = '<span class="badge bg-danger p-2">gateway: DOWN</span>';
  } else {
    Object.entries(healthRes.data?.data || {}).forEach(([name, info]) => {
      const up = info.status === 'up';
      healthRow.innerHTML += `
        <span class="badge ${up ? 'bg-success' : 'bg-danger'} me-2 p-2">
          ${name}: ${up ? 'UP' : 'DOWN'}
        </span>
      `;
    });
  }

  const tbody = document.getElementById('obsTracesBody');
  tbody.innerHTML = '';
  (traceRes.data?.data || []).forEach(log => {
    const statusBadge = log.status_code >= 400 ? 'bg-danger' : 'bg-success';
    const svc = log.service_name || log.target_service || '-';
    tbody.innerHTML += `
      <tr>
        <td><small>${log.timestamp}</small></td>
        <td class="trace-id-cell"><a href="#" onclick="filterTrace('${log.trace_id}'); return false;">${log.trace_id}</a></td>
        <td><span class="badge bg-dark">${log.method}</span></td>
        <td><code>${log.path}</code></td>
        <td><span class="badge bg-secondary">${svc}</span></td>
        <td><span class="badge ${statusBadge}">${log.status_code}</span></td>
        <td>${log.response_time_ms} ms</td>
      </tr>
    `;
  });
}

function filterTrace(traceId) {
  const input = document.getElementById('traceFilterInput');
  if (input) input.value = traceId;
  loadObservability(traceId);
}

document.addEventListener('DOMContentLoaded', () => {
  updateJwtBadge();
  loadDashboard();
  loadProducts();
  loadOrders();
  loadPayments();
  loadObservability();

  document.getElementById('productForm').addEventListener('submit', saveProduct);
  document.getElementById('orderForm').addEventListener('submit', createOrder);
  document.getElementById('paymentForm').addEventListener('submit', createPayment);
});
