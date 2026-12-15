<?php
/**
 * Model Product - Mengelola operasi PDO pada tabel products (db_katalog_produk)
 */

class Product
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function getAll(): array
    {
        $stmt = $this->pdo->query(
            'SELECT id, sku, name, description, price, stock, created_at, updated_at FROM products ORDER BY id ASC'
        );
        return $stmt->fetchAll();
    }

    public function getById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, sku, name, description, price, stock, created_at, updated_at FROM products WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findBySku(string $sku): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, sku FROM products WHERE sku = :sku LIMIT 1');
        $stmt->execute([':sku' => $sku]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function create(array $data): array
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO products (sku, name, description, price, stock) VALUES (:sku, :name, :description, :price, :stock)'
        );
        $stmt->execute([
            ':sku' => $data['sku'],
            ':name' => $data['name'],
            ':description' => $data['description'] ?? null,
            ':price' => $data['price'],
            ':stock' => $data['stock'],
        ]);

        $newId = (int) $this->pdo->lastInsertId();
        return $this->getById($newId);
    }

    public function update(int $id, array $data): ?array
    {
        $existing = $this->getById($id);
        if (!$existing) {
            return null;
        }

        $stmt = $this->pdo->prepare(
            'UPDATE products SET sku = :sku, name = :name, description = :description, price = :price, stock = :stock WHERE id = :id'
        );
        $stmt->execute([
            ':sku' => $data['sku'] ?? $existing['sku'],
            ':name' => $data['name'] ?? $existing['name'],
            ':description' => array_key_exists('description', $data) ? $data['description'] : $existing['description'],
            ':price' => $data['price'] ?? $existing['price'],
            ':stock' => $data['stock'] ?? $existing['stock'],
            ':id' => $id,
        ]);

        return $this->getById($id);
    }

    public function delete(int $id): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM products WHERE id = :id');
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount() > 0;
    }
}
