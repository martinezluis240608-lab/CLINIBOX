<?php

namespace App\Models;

use DomainException;
use Throwable;

class Product extends Model
{
    protected string $table = 'productos';

    public const DEFAULT_CATEGORIES = [
        'Medicamentos', 'Higiene personal', 'Cuidado de la piel', 'Vitaminas y suplementos',
        'Primeros auxilios', 'Equipos médicos', 'Accesorios',
    ];

    public function categories(): array
    {
        $registered = $this->db->query(
            "SELECT DISTINCT TRIM(categoria) AS categoria FROM productos WHERE TRIM(categoria) <> ''"
        )->fetchAll(\PDO::FETCH_COLUMN);
        $categories = [];
        foreach ([...$registered, ...self::DEFAULT_CATEGORIES] as $category) {
            $key = mb_strtolower(trim((string) $category), 'UTF-8');
            if ($key !== '' && !isset($categories[$key])) {
                $categories[$key] = trim((string) $category);
            }
        }
        $categories = array_values($categories);
        sort($categories, SORT_NATURAL | SORT_FLAG_CASE);

        return $categories;
    }

    public function summary(): array
    {
        $statement = $this->db->query(
            'SELECT COUNT(*) AS product_count,
                    COALESCE(SUM(stock), 0) AS stock_units,
                    COALESCE(SUM(stock <= stock_minimo), 0) AS low_stock_count
             FROM productos WHERE activo = 1'
        );

        return $statement->fetch();
    }

    public function allWithStock(string $search = ''): array
    {
        $statement = $this->db->prepare(
            'SELECT id, sku, codigo_barras, nombre, categoria, descripcion, costo, margen_porcentaje,
                    precio, stock, stock_minimo, activo, imagen_url
             FROM productos
             WHERE (:search = "" OR nombre LIKE :name_pattern OR sku LIKE :sku_pattern OR categoria LIKE :category_pattern)
             ORDER BY nombre'
        );
        $statement->execute([
            'search' => $search,
            'name_pattern' => '%' . $search . '%',
            'sku_pattern' => '%' . $search . '%',
            'category_pattern' => '%' . $search . '%',
        ]);

        return $statement->fetchAll();
    }

    public function lowStock(int $limit = 8): array
    {
        $statement = $this->db->prepare(
            'SELECT id, sku, nombre, stock, stock_minimo FROM productos
             WHERE activo = 1 AND stock <= stock_minimo ORDER BY stock ASC, nombre ASC LIMIT :limit'
        );
        $statement->bindValue('limit', $limit, \PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll();
    }

    public function movements(int $limit = 50): array
    {
        $statement = $this->db->prepare(
            'SELECT m.tipo, m.cantidad, m.motivo, m.created_at, p.nombre AS producto,
                    COALESCE(u.nombre, \'Pedido en línea\') AS usuario
             FROM movimientos_inventario m
             INNER JOIN productos p ON p.id = m.producto_id
             LEFT JOIN usuarios u ON u.id = m.usuario_id
             ORDER BY m.id DESC LIMIT :limit'
        );
        $statement->bindValue('limit', $limit, \PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll();
    }

    public function save(array $product, int $stock, int $userId): void
    {
        $this->db->beginTransaction();
        try {
            $lock = $this->db->prepare('SELECT stock FROM productos WHERE id = :id FOR UPDATE');
            $lock->execute(['id' => $product['id']]);
            $currentStock = $lock->fetchColumn();
            if ($currentStock === false) {
                throw new DomainException('El producto que intentas editar ya no existe.');
            }
            $statement = $this->db->prepare(
                'UPDATE productos SET sku = :sku, codigo_barras = :barcode, nombre = :nombre,
                    categoria = :categoria, descripcion = :descripcion, costo = :cost,
                    margen_porcentaje = :margin, precio = :precio, stock = :stock, imagen_url = :imagen_url,
                    stock_minimo = :stock_minimo, activo = :activo WHERE id = :id'
            );
            $statement->execute([
                'id' => $product['id'], 'sku' => $product['sku'], 'barcode' => $product['codigo_barras'],
                'nombre' => $product['nombre'], 'categoria' => $product['categoria'],
                'descripcion' => $product['descripcion'], 'cost' => $product['costo'],
                'margin' => $product['margen_porcentaje'], 'precio' => $product['precio'], 'imagen_url' => $product['imagen_url'] ?? null,
                'stock' => $stock, 'stock_minimo' => $product['stock_minimo'], 'activo' => $product['activo'],
            ]);
            $delta = $stock - (int) $currentStock;
            if ($delta !== 0) {
                $this->recordMovement((int) $product['id'], $delta, 'ajuste', 'Ajuste desde administrador de tienda', $userId);
            }
            $this->db->commit();
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $exception;
        }
    }

    public function createWithStock(array $product, int $initialStock, int $userId): void
    {
        $this->db->beginTransaction();

        try {
            $statement = $this->db->prepare(
                'INSERT INTO productos (sku, codigo_barras, nombre, categoria, descripcion, costo, margen_porcentaje,
                    precio, stock, stock_minimo, activo, imagen_url)
                 VALUES (:sku, :barcode, :nombre, :categoria, :descripcion, :cost, :margin, :precio, :stock, :stock_minimo, :activo, :imagen_url)'
            );
            $statement->execute([
                'sku' => $product['sku'], 'barcode' => $product['codigo_barras'],
                'nombre' => $product['nombre'],
                'categoria' => $product['categoria'],
                'descripcion' => $product['descripcion'],
                'cost' => $product['costo'], 'margin' => $product['margen_porcentaje'],
                'precio' => $product['precio'], 'imagen_url' => $product['imagen_url'] ?? null,
                'stock' => $initialStock,
                'stock_minimo' => $product['stock_minimo'],
                'activo' => $product['activo'],
            ]);

            $productId = (int) $this->db->lastInsertId();
            $generated = [];
            if (empty($product['sku'])) $generated['sku'] = 'CLB-' . str_pad((string) $productId, 6, '0', STR_PAD_LEFT);
            if (empty($product['codigo_barras'])) $generated['codigo_barras'] = $this->generateBarcode($productId);
            if ($generated) {
                $setCodes = $this->db->prepare('UPDATE productos SET sku = COALESCE(:sku, sku), codigo_barras = COALESCE(:barcode, codigo_barras) WHERE id = :id');
                $setCodes->execute(['sku' => $generated['sku'] ?? null, 'barcode' => $generated['codigo_barras'] ?? null, 'id' => $productId]);
            }

            if ($initialStock > 0) {
                $this->recordMovement($productId, $initialStock, 'entrada', 'Stock inicial', $userId);
            }

            $this->db->commit();
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $exception;
        }
    }

    public function adjustStock(int $productId, int $quantity, string $type, string $reason, int $userId): void
    {
        $this->db->beginTransaction();

        try {
            $statement = $this->db->prepare('SELECT stock FROM productos WHERE id = :id FOR UPDATE');
            $statement->execute(['id' => $productId]);
            $currentStock = $statement->fetchColumn();

            if ($currentStock === false) {
                throw new DomainException('El producto seleccionado ya no existe.');
            }

            $delta = $type === 'salida' ? -$quantity : $quantity;
            $newStock = $type === 'ajuste' ? $quantity : (int) $currentStock + $delta;

            if ($type === 'ajuste') {
                $delta = $newStock - (int) $currentStock;
            }

            if ($newStock < 0) {
                throw new DomainException('La salida no puede ser mayor que el stock disponible.');
            }

            $update = $this->db->prepare('UPDATE productos SET stock = :stock WHERE id = :id');
            $update->execute(['stock' => $newStock, 'id' => $productId]);
            $this->recordMovement($productId, $delta, $type, $reason, $userId);
            $this->db->commit();
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $exception;
        }
    }

    private function recordMovement(int $productId, int $quantity, string $type, string $reason, int $userId): void
    {
        $statement = $this->db->prepare(
            'INSERT INTO movimientos_inventario (producto_id, usuario_id, tipo, cantidad, motivo)
             VALUES (:producto_id, :usuario_id, :tipo, :cantidad, :motivo)'
        );
        $statement->execute([
            'producto_id' => $productId,
            'usuario_id' => $userId,
            'tipo' => $type,
            'cantidad' => $quantity,
            'motivo' => $reason,
        ]);
    }

    private function generateBarcode(int $id): string
    {
        for ($candidate = $id; $candidate < $id + 1000; $candidate++) {
            $base = '200' . str_pad((string) $candidate, 9, '0', STR_PAD_LEFT);
            $sum = 0;
            for ($index = 0; $index < 12; $index++) {
                $sum += (int) $base[$index] * ($index % 2 === 0 ? 1 : 3);
            }
            $barcode = $base . ((10 - $sum % 10) % 10);
            $statement = $this->db->prepare('SELECT 1 FROM productos WHERE codigo_barras = :barcode LIMIT 1');
            $statement->execute(['barcode' => $barcode]);
            if ($statement->fetchColumn() === false) {
                return $barcode;
            }
        }

        throw new DomainException('No se pudo generar un código de barras único para el producto.');
    }
}
