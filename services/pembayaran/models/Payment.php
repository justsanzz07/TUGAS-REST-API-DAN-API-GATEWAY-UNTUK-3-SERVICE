<?php
/**
 * Model Payment - Mengelola operasi PDO pada tabel payments (db_pembayaran)
 */

class Payment
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function getAll(): array
    {
        $stmt = $this->pdo->query(
            'SELECT id, payment_code, order_id, amount, payment_method, status, paid_at, created_at, updated_at FROM payments ORDER BY id DESC'
        );
        return $stmt->fetchAll();
    }

    public function getById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, payment_code, order_id, amount, payment_method, status, paid_at, created_at, updated_at FROM payments WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function create(array $data): array
    {
        $paymentCode = 'PAY-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $status = $data['status'] ?? 'pending';
        $paidAt = $status === 'success' ? date('Y-m-d H:i:s') : null;

        $stmt = $this->pdo->prepare(
            'INSERT INTO payments (payment_code, order_id, amount, payment_method, status, paid_at) VALUES (:payment_code, :order_id, :amount, :payment_method, :status, :paid_at)'
        );
        $stmt->execute([
            ':payment_code' => $paymentCode,
            ':order_id' => $data['order_id'],
            ':amount' => $data['amount'],
            ':payment_method' => $data['payment_method'],
            ':status' => $status,
            ':paid_at' => $paidAt,
        ]);

        $newId = (int) $this->pdo->lastInsertId();
        return $this->getById($newId);
    }

    public function updateStatus(int $id, string $status): ?array
    {
        $existing = $this->getById($id);
        if (!$existing) {
            return null;
        }

        $paidAt = $status === 'success' ? date('Y-m-d H:i:s') : $existing['paid_at'];

        $stmt = $this->pdo->prepare('UPDATE payments SET status = :status, paid_at = :paid_at WHERE id = :id');
        $stmt->execute([
            ':status' => $status,
            ':paid_at' => $paidAt,
            ':id' => $id,
        ]);

        return $this->getById($id);
    }

    public function delete(int $id): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM payments WHERE id = :id');
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount() > 0;
    }
}
