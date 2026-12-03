<?php

namespace App\Models;

use DomainException;
use Throwable;

class StoreOperations extends Model
{
    public function clients(): array
    {
        return $this->db->query('SELECT nombre, email, telefono FROM clientes ORDER BY nombre, id')->fetchAll();
    }

    public function addClient(string $name, ?string $email, ?string $phone): void
    {
        $this->db->prepare('INSERT INTO clientes (nombre, email, telefono) VALUES (?, ?, ?)')
            ->execute([$name, $email, $phone]);
    }

    public function purchases(): array
    {
        return $this->db->query(
            'SELECT c.folio, c.fecha_compra, c.total, d.producto_nombre, d.cantidad
             FROM compras c JOIN compra_detalles d ON d.compra_id = c.id
             ORDER BY c.id DESC, d.id LIMIT 100'
        )->fetchAll();
    }

    public function expenses(): array
    {
        return $this->db->query(
            'SELECT categoria, descripcion, importe, fecha_gasto FROM gastos ORDER BY fecha_gasto DESC, id DESC LIMIT 100'
        )->fetchAll();
    }

    public function addExpense(int $user, string $category, string $description, string $amount, string $date): void
    {
        $this->db->prepare('INSERT INTO gastos (usuario_id, categoria, descripcion, importe, fecha_gasto) VALUES (?, ?, ?, ?, ?)')
            ->execute([$user, $category, $description, $amount, $date]);
    }

    public function receivePurchase(int $user, int $productId, int $quantity, int $unitCents): string
    {
        $totalCents = $quantity * $unitCents;
        if ($totalCents > 9999999999) {
            throw new DomainException('El total supera el importe permitido.');
        }
        $unit = sprintf('%d.%02d', intdiv($unitCents, 100), $unitCents % 100);
        $total = sprintf('%d.%02d', intdiv($totalCents, 100), $totalCents % 100);
        $folio = 'C-' . gmdate('Ymd-His') . '-' . strtoupper(bin2hex(random_bytes(6)));
        $this->db->beginTransaction();

        try {
            $product = $this->db->prepare('SELECT nombre, stock FROM productos WHERE id = ? AND activo = 1 FOR UPDATE');
            $product->execute([$productId]);
            $row = $product->fetch();
            if (!$row || (int) $row['stock'] + $quantity > 4294967295) {
                throw new DomainException('Selecciona un producto activo con capacidad para recibir esa cantidad.');
            }
            $this->db->prepare(
                "INSERT INTO compras (usuario_id, folio, estado, subtotal, total) VALUES (?, ?, 'recibida', ?, ?)"
            )->execute([$user, $folio, $total, $total]);
            $purchaseId = $this->db->lastInsertId();
            $this->db->prepare(
                'INSERT INTO compra_detalles (compra_id, producto_id, producto_nombre, cantidad, costo_unitario, total_linea)
                 VALUES (?, ?, ?, ?, ?, ?)'
            )->execute([$purchaseId, $productId, $row['nombre'], $quantity, $unit, $total]);
            $this->db->prepare('UPDATE productos SET stock = stock + ? WHERE id = ?')->execute([$quantity, $productId]);
            $this->db->prepare(
                "INSERT INTO movimientos_inventario (producto_id, usuario_id, tipo, cantidad, motivo) VALUES (?, ?, 'entrada', ?, ?)"
            )->execute([$productId, $user, $quantity, 'Compra ' . $folio]);
            $this->db->commit();
            return $folio;
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    public function report(string $startUtc, string $endUtc, string $startDate, string $endDate): array
    {
        $query = $this->db->prepare(
            "SELECT 'Ventas' AS concepto, COUNT(*) AS registros, COALESCE(SUM(total), 0) AS importe
             FROM ventas WHERE created_at >= ? AND created_at < ?
             UNION ALL
             SELECT 'Compras recibidas', COUNT(*), COALESCE(SUM(total), 0)
             FROM compras WHERE estado = 'recibida' AND fecha_compra >= ? AND fecha_compra < ?
             UNION ALL
             SELECT 'Gastos', COUNT(*), COALESCE(SUM(importe), 0)
             FROM gastos WHERE fecha_gasto BETWEEN ? AND ?"
        );
        $query->execute([$startUtc, $endUtc, $startUtc, $endUtc, $startDate, $endDate]);
        return $query->fetchAll();
    }

    public function restock(): array
    {
        return $this->db->query(
            'SELECT p.nombre, p.sku, p.stock, p.stock_minimo, COALESCE(v.units, 0) AS vendidas,
                    GREATEST(0, GREATEST(p.stock_minimo + 1, COALESCE(v.units, 0)) - CAST(p.stock AS SIGNED)) AS sugeridas
             FROM productos p LEFT JOIN (
                 SELECT d.producto_id, SUM(d.cantidad) AS units
                 FROM venta_detalles d JOIN ventas v ON v.id = d.venta_id
                 WHERE v.created_at >= UTC_TIMESTAMP() - INTERVAL 30 DAY GROUP BY d.producto_id
             ) v ON v.producto_id = p.id
             WHERE p.activo = 1 AND (p.stock <= p.stock_minimo OR p.stock < COALESCE(v.units, 0))
             ORDER BY sugeridas DESC, p.stock, p.nombre'
        )->fetchAll();
    }
}