<?php
/**
 * Model Order - Mengelola operasi PDO pada tabel orders dan order_items (db_pesanan)
 */

class Order
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function getAll(): array
    {
        $stmt = $this->pdo->query(
            'SELECT id, order_code, customer_name, customer_email, total_amount, status, created_at, updated_at FROM orders ORDER BY id DESC'
        );
        return $stmt->fetchAll();
    }

    public function getById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, order_code, customer_name, customer_email, total_amount, status, created_at, updated_at FROM orders WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $order = $stmt->fetch();

        if (!$order) {
            return null;
        }

        $itemStmt = $this->pdo->prepare(
            'SELECT id, order_id, product_id, product_name, unit_price, quantity, subtotal, created_at, updated_at FROM order_items WHERE order_id = :order_id ORDER BY id ASC'
        );
        $itemStmt->execute([':order_id' => $id]);
        $order['items'] = $itemStmt->fetchAll();

        return $order;
    }

    public function create(array $orderData, array $items): array
    {
        $this->pdo->beginTransaction();
        try {
            $orderCode = 'ORD-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
            $stmt = $this->pdo->prepare(
                'INSERT INTO orders (order_code, customer_name, customer_email, total_amount, status) VALUES (:order_code, :customer_name, :customer_email, :total_amount, :status)'
            );
            $stmt->execute([
                ':order_code' => $orderCode,
                ':customer_name' => $orderData['customer_name'],
                ':customer_email' => $orderData['customer_email'],
                ':total_amount' => $orderData['total_amount'],
                ':status' => 'pending',
            ]);

            $orderId = (int) $this->pdo->lastInsertId();

            $itemStmt = $this->pdo->prepare(
                'INSERT INTO order_items (order_id, product_id, product_name, unit_price, quantity, subtotal) VALUES (:order_id, :product_id, :product_name, :unit_price, :quantity, :subtotal)'
            );

            foreach ($items as $item) {
                $itemStmt->execute([
                    ':order_id' => $orderId,
                    ':product_id' => $item['product_id'],
                    ':product_name' => $item['product_name'],
                    ':unit_price' => $item['unit_price'],
                    ':quantity' => $item['quantity'],
                    ':subtotal' => $item['subtotal'],
                ]);
            }

            $this->pdo->commit();
            return $this->getById($orderId);
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function updateStatus(int $id, string $status): ?array
    {
        $existing = $this->getById($id);
        if (!$existing) {
            return null;
        }

        $stmt = $this->pdo->prepare('UPDATE orders SET status = :status WHERE id = :id');
        $stmt->execute([
            ':status' => $status,
            ':id' => $id,
        ]);

        return $this->getById($id);
    }

    public function delete(int $id): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM orders WHERE id = :id');
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount() > 0;
    }
}
