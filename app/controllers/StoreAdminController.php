<?php

namespace App\Controllers;

use App\Models\Pharmacy;
use App\Models\Product;
use App\Models\StoreOperations;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

class StoreAdminController extends AdminController
{
    public function sales(): void
    {
        $this->requireRole(['admin_tienda']);
        $store = new Pharmacy();
        $this->page('ventas', 'Ventas', [], [
            'products' => $this->productOptions($store->products(), true),
            'rows' => $this->saleRows($store->sales(80, null, 'admin_tienda')),
        ]);
    }

    public function saveSale(): void
    {
        $this->write('ventas', function (int $user): string {
            $barcodes = $_POST['producto'] ?? null;
            $quantities = $_POST['cantidad'] ?? null;
            $payment = $_POST['metodo_pago'] ?? '';
            if (!is_array($barcodes) || !is_array($quantities) || count($barcodes) > 30 ||
                !in_array($payment, ['efectivo', 'tarjeta', 'transferencia'], true)) {
                throw new DomainException('Revisa los productos, cantidades y forma de pago.');
            }
            $items = [];
            foreach ($barcodes as $index => $code) {
                $quantity = $this->integer($quantities[$index] ?? null, 999);
                if (!is_string($code) || !preg_match('/^[A-Za-z0-9-]{6,32}$/D', $code)) {
                    throw new DomainException('Selecciona un producto de la lista.');
                }
                $items[] = ['barcode' => $code, 'quantity' => $quantity];
            }
            $result = (new Pharmacy())->createSale(['items' => $items, 'payment_method' => $payment], $user, 'admin_tienda');
            if ($result['status'] !== 201) {
                throw new DomainException($result['data']['error']);
            }
            return 'Venta registrada. Folio ' . $result['data']['sale']['id'] . '.';
        });
    }

    public function clients(): void
    {
        $this->requireRole(['admin_tienda']);
        $rows = (new StoreOperations())->clients();
        $this->page('clientes', 'Clientes', [], ['rows' => $this->rows($rows, 3)]);
    }

    public function messages(): void
    {
        $this->requireRole(['admin_tienda']);
        $rows = array_map(function (array $message): array {
            $kind = [
                'queja' => 'Queja', 'duda' => 'Duda', 'sugerencia' => 'Sugerencia',
                'producto' => 'Pregunta de producto',
            ][$message['category']] ?? 'Mensaje';
            return [
                $kind, $this->localDate($message['created_at']), $message['name'] . ' · ' . $message['email'],
                $message['subject'] ?: ($message['product_name'] ?? 'Consulta'), $message['question'],
            ];
        }, (new Pharmacy())->questions(null, true));
        $this->page('buzon', 'Buzón', [], ['rows' => $this->rows($rows, 5)]);
    }

    public function saveClient(): void
    {
        $this->write('clientes', function (): string {
            $email = $this->field('email', 160, false);
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new DomainException('Escribe un correo válido.');
            }
            (new StoreOperations())->addClient(
                $this->field('nombre', 160),
                $email !== '' ? $email : null,
                $this->field('telefono', 40, false) ?: null
            );
            return 'Cliente registrado.';
        });
    }

    public function purchasing(): void
    {
        $this->requireRole(['admin_tienda']);
        $store = new StoreOperations();
        $purchases = array_map(fn(array $row): array => [
            $row['folio'], $this->localDate($row['fecha_compra']), $row['producto_nombre'],
            $row['cantidad'], $this->money($row['total']),
        ], $store->purchases());
        $expenses = array_map(fn(array $row): array => [
            $row['fecha_gasto'], $row['categoria'], $row['descripcion'], $this->money($row['importe']),
        ], $store->expenses());
        $products = array_map(static fn(array $row): array => [
            'id' => $row['id'], 'name' => $row['nombre'], 'stock' => $row['stock'],
        ], array_filter((new Product())->allWithStock(), static fn(array $row): bool => (int) $row['activo'] === 1));
        $this->page('compras-gastos', 'Compras y Gastos', ['today' => $this->today()->format('Y-m-d')], [
            'products' => $this->productOptions($products, false),
            'purchases' => $this->rows($purchases, 5),
            'expenses' => $this->rows($expenses, 4),
        ]);
    }

    public function savePurchase(): void
    {
        $this->write('compras-gastos', function (int $user): string {
            $amount = $this->amount('costo');
            [$whole, $fraction] = explode('.', $amount);
            $folio = (new StoreOperations())->receivePurchase(
                $user, $this->integer($_POST['producto'] ?? null), $this->integer($_POST['cantidad'] ?? null, 999999),
                (int) $whole * 100 + (int) $fraction
            );
            return 'Compra recibida e inventario actualizado. Folio ' . $folio . '.';
        });
    }

    public function saveExpense(): void
    {
        $this->write('compras-gastos', function (int $user): string {
            $date = $this->date($_POST['fecha'] ?? null);
            (new StoreOperations())->addExpense(
                $user, $this->field('categoria', 100), $this->field('descripcion', 255), $this->amount('importe'), $date->format('Y-m-d')
            );
            return 'Gasto registrado.';
        });
    }

    public function reports(): void
    {
        $this->requireRole(['admin_tienda']);
        $today = $this->today();
        $error = '';
        try {
            $from = $this->date($_GET['desde'] ?? $today->modify('first day of this month')->format('Y-m-d'));
            $to = $this->date($_GET['hasta'] ?? $today->format('Y-m-d'));
            if ($from > $to) {
                throw new DomainException('La fecha inicial debe ser anterior o igual a la fecha final.');
            }
        } catch (DomainException $exception) {
            $from = $today->modify('first day of this month');
            $to = $today;
            $error = $exception->getMessage();
        }
        $utc = new DateTimeZone('UTC');
        $start = $from->format('Y-m-d');
        $end = $to->format('Y-m-d');
        $rows = (new StoreOperations())->report(
            $from->setTimezone($utc)->format('Y-m-d H:i:s'),
            $to->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s'),
            $start, $end
        );
        $this->page('reportes', 'Reportes', ['from' => $start, 'to' => $end, 'validation' => $error], [
            'rows' => $this->rows(array_map(fn(array $row): array => [
                $row['concepto'], $row['registros'], $this->money($row['importe']),
            ], $rows), 3),
        ]);
    }

    public function invoices(): void
    {
        $this->requireRole(['admin_tienda']);
        $this->page('facturacion', 'Facturación', [], ['rows' => $this->saleRows((new Pharmacy())->sales(80, null, 'admin_tienda'))]);
    }

    public function receipt(): void
    {
        $this->requireRole(['admin_tienda']);
        $folio = $_GET['folio'] ?? null;
        $sale = is_string($folio) && preg_match('/^[A-Za-z0-9-]{1,40}$/D', $folio)
            ? ((new Pharmacy())->sales(1, $folio, 'admin_tienda')[0] ?? null) : null;
        if (!$sale) {
            http_response_code(404);
            $this->view('errors/404');
            return;
        }
        $this->adminView('comprobante', 'Comprobante interno', 'Comprobante interno', 'facturacion', [
            'folio' => $sale['id'], 'date' => $this->localDate($sale['created_at']),
            'cashier' => $sale['cashier'], 'payment' => $sale['payment_method'],
            'total' => $this->money($sale['total']),
        ], ['rows' => $this->rows(array_map(fn(array $line): array => [
            $line['name'], $line['quantity'], $this->money($line['price']), $this->money($line['total']),
        ], $sale['items']), 4)]);
    }

    public function restock(): void
    {
        $this->requireRole(['admin_tienda']);
        $this->page('empleados-ia', 'Empleados IA', [], [
            'rows' => $this->rows((new StoreOperations())->restock(), 6),
        ]);
    }

    private function write(string $page, callable $operation): void
    {
        $this->requireRole(['admin_tienda']);
        $this->verifyCsrfToken();
        try {
            \set_flash('success', $operation((int) \auth_user()['id']));
            unset($_SESSION['csrf_token']);
        } catch (DomainException $exception) {
            \set_flash('error', $exception->getMessage());
        }
        $this->redirect('/admin/' . $page);
    }

    private function page(string $view, string $title, array $data, array $fragments): void
    {
        $success = \flash('success') ?? '';
        $error = \flash('error') ?? '';
        $this->adminView($view, $title, $title, str_replace('-', '', $view), $data + [
            'csrfToken' => $this->csrfToken(),
        ], $fragments + ['feedback' => $this->renderHtml('administador_tienda/tienda-mensajes', [
            'success' => $success, 'error' => $error,
            'successHidden' => $success === '' ? 'hidden' : '', 'errorHidden' => $error === '' ? 'hidden' : '',
        ])]);
    }

    private function rows(array $rows, int $columns): string
    {
        $html = '';
        foreach ($rows as $row) {
            $cells = '';
            foreach ($row as $value) {
                $cells .= $this->renderHtml('administador_tienda/tienda-celda', ['value' => $value ?? '—']);
            }
            $html .= $this->renderHtml('administador_tienda/tienda-fila', [], ['cells' => $cells]);
        }
        return $html ?: $this->emptyRow($columns);
    }

    private function emptyRow(int $columns): string
    {
        return $this->renderHtml('administador_tienda/tienda-vacio', ['columns' => $columns]);
    }

    private function saleRows(array $sales): string
    {
        $html = '';
        foreach ($sales as $sale) {
            $html .= $this->renderHtml('administador_tienda/tienda-venta-fila', [
                'folio' => $sale['id'], 'date' => $this->localDate($sale['created_at']),
                'cashier' => $sale['cashier'], 'payment' => $sale['payment_method'],
                'total' => $this->money($sale['total']), 'receipt' => rawurlencode($sale['id']),
            ]);
        }
        return $html ?: $this->emptyRow(6);
    }

    private function productOptions(array $products, bool $sale): string
    {
        $options = '';
        foreach ($products as $product) {
            if ($sale && (!$product['barcode'] || $product['stock'] < 1)) {
                continue;
            }
            $options .= $this->renderHtml('administador_tienda/tienda-opcion', [
                'value' => $sale ? $product['barcode'] : $product['id'],
                'label' => $product['name'] . ' (' . $product['stock'] . ' disponibles)' .
                    ($sale ? ' · ' . $this->money($product['price']) : ''),
            ]);
        }
        return $options;
    }

    private function field(string $name, int $max, bool $required = true): string
    {
        $input = $_POST[$name] ?? '';
        $value = is_string($input) ? trim($input) : '';
        if (($required && $value === '') || mb_strlen($value) > $max) {
            throw new DomainException('Revisa los campos del formulario.');
        }
        return $value;
    }

    private function integer($value, int $max = PHP_INT_MAX): int
    {
        $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $max]]);
        if ($number === false) {
            throw new DomainException('Selecciona un producto y una cantidad válida.');
        }
        return $number;
    }

    private function amount(string $field): string
    {
        $value = $this->field($field, 11);
        if (!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $value) || (float) $value <= 0) {
            throw new DomainException('Escribe un importe positivo con hasta dos decimales.');
        }
        $parts = explode('.', $value, 2);
        return $parts[0] . '.' . str_pad($parts[1] ?? '', 2, '0');
    }

    private function today(): DateTimeImmutable
    {
        return new DateTimeImmutable('today', new DateTimeZone('America/Mexico_City'));
    }

    private function date($value): DateTimeImmutable
    {
        $date = is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)
            ? DateTimeImmutable::createFromFormat('!Y-m-d', $value, $this->today()->getTimezone()) : false;
        if (!$date || $date->format('Y-m-d') !== $value || $value < '1000-01-01') {
            throw new DomainException('Escribe una fecha válida.');
        }
        return $date;
    }

    private function localDate(string $value): string
    {
        return (new DateTimeImmutable($value, new DateTimeZone('UTC')))
            ->setTimezone($this->today()->getTimezone())->format('d/m/Y H:i');
    }

    private function money($value): string
    {
        return '$' . number_format((float) $value, 2) . ' MXN';
    }
}
