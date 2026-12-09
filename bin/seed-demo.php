<?php

declare(strict_types=1);

use App\Config\Database;
define('ROOT_PATH', dirname(__DIR__));
define('APP_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'app');
require APP_PATH . DIRECTORY_SEPARATOR . 'core' . DIRECTORY_SEPARATOR . 'Autoloader.php';
require APP_PATH . DIRECTORY_SEPARATOR . 'core' . DIRECTORY_SEPARATOR . 'helpers.php';
$GLOBALS['config'] = require APP_PATH . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Este comando solo se puede ejecutar desde consola.\n");
}
if (strtolower((string) config('environment', 'development')) === 'production') {
    fwrite(STDERR, "No se permite cargar cuentas de demostración en producción.\n");
    exit(1);
}

$defaults = [
    'superadmin' => ['name' => 'Superadministrador CliniBox', 'email' => 'superadmin@clinibox.test', 'role' => 'admin', 'password' => 'CliniboxSuper!2026'],
    'store' => ['name' => 'Administración de Tienda', 'email' => 'tienda@clinibox.test', 'role' => 'admin_tienda', 'password' => 'CliniboxTienda!2026'],
    'doctor' => ['name' => 'Dra. Médica de Demostración', 'email' => 'medico@clinibox.test', 'role' => 'medico', 'password' => 'CliniboxMedico!2026'],
    'patient' => ['name' => 'Paciente de Demostración', 'email' => 'paciente@clinibox.test', 'role' => 'paciente', 'password' => 'CliniboxPaciente!2026'],
];
foreach ($defaults as $key => &$account) {
    $prefix = 'CLINIBOX_DEMO_' . strtoupper($key) . '_';
    $account['email'] = strtolower(trim((string) (getenv($prefix . 'EMAIL') ?: $account['email'])));
    $account['password'] = (string) (getenv($prefix . 'PASSWORD') ?: $account['password']);
    if (!filter_var($account['email'], FILTER_VALIDATE_EMAIL) || strlen($account['email']) > 160 || strlen($account['password']) < 12) {
        fwrite(STDERR, "Correo inválido o contraseña menor de 12 caracteres en {$prefix}.\n");
        exit(1);
    }
}
unset($account);

/** Return an existing same-role account without changing its password or state. */
$ensureAccount = static function (PDO $db, array $account): array {
    $find = $db->prepare('SELECT id, rol, estado FROM usuarios WHERE email = ? LIMIT 1');
    $find->execute([$account['email']]);
    $existing = $find->fetch();
    if ($existing) {
        if ($existing['rol'] !== $account['role']) {
            throw new RuntimeException("El correo {$account['email']} ya pertenece al rol {$existing['rol']}.");
        }
        if ($existing['estado'] !== 'activo') {
            throw new RuntimeException("La cuenta {$account['email']} ya existe pero está inactiva; no se modificó.");
        }
        return ['id' => (int) $existing['id'], 'created' => false, 'email' => $account['email']];
    }

    if (in_array($account['role'], ['admin', 'admin_tienda'], true)) {
        $activeAdmin = $db->prepare('SELECT id, email FROM usuarios WHERE rol = ? AND estado = \'activo\' ORDER BY id LIMIT 1');
        $activeAdmin->execute([$account['role']]);
        $activeAdminRow = $activeAdmin->fetch();
        if ($activeAdminRow) {
            return ['id' => (int) $activeAdminRow['id'], 'created' => false, 'email' => $activeAdminRow['email']];
        }
    }

    $insert = $db->prepare(
        'INSERT INTO usuarios (nombre, email, password, rol, estado) VALUES (?, ?, ?, ?, \'activo\')'
    );
    $insert->execute([
        $account['name'], $account['email'], password_hash($account['password'], PASSWORD_DEFAULT), $account['role'],
    ]);
    return ['id' => (int) $db->lastInsertId(), 'created' => true, 'email' => $account['email']];
};

try {
    $db = Database::connection();
    $admin = $ensureAccount($db, $defaults['superadmin']);
    $store = $ensureAccount($db, $defaults['store']);

    $db->beginTransaction();
    try {
        $doctor = $ensureAccount($db, $defaults['doctor']);
        $doctorProfile = $db->prepare('SELECT id FROM medicos WHERE usuario_id = ?');
        $doctorProfile->execute([$doctor['id']]);
        if (!$doctorProfile->fetchColumn()) {
            $db->prepare(
                'INSERT INTO medicos (usuario_id, especialidad, telefono) VALUES (?, ?, ?)'
            )->execute([$doctor['id'], 'Medicina general', '5550000101']);
        }

        $patient = $ensureAccount($db, $defaults['patient']);
        $patientProfile = $db->prepare('SELECT id FROM pacientes WHERE usuario_id = ?');
        $patientProfile->execute([$patient['id']]);
        if (!$patientProfile->fetchColumn()) {
            $db->prepare('INSERT INTO pacientes (usuario_id) VALUES (?)')->execute([$patient['id']]);
        }
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }

    $products = [
        ['sku' => 'DEMO-VITA-C', 'barcode' => 'DEMO-7500000000101', 'name' => 'Vitamina C 500 mg', 'category' => 'Vitaminas y suplementos', 'price' => '89.00', 'cost' => '60.00', 'margin' => '48.33'],
        ['sku' => 'DEMO-GASA-01', 'barcode' => 'DEMO-7500000000102', 'name' => 'Gasas estériles', 'category' => 'Primeros auxilios', 'price' => '42.00', 'cost' => '28.00', 'margin' => '50.00'],
        ['sku' => 'DEMO-GEL-01', 'barcode' => 'DEMO-7500000000103', 'name' => 'Gel antibacterial 250 ml', 'category' => 'Higiene personal', 'price' => '55.00', 'cost' => '36.00', 'margin' => '52.78'],
    ];
    $createdProducts = 0;
    foreach ($products as $product) {
        $exists = $db->prepare('SELECT id FROM productos WHERE sku = ? OR codigo_barras = ? LIMIT 1');
        $exists->execute([$product['sku'], $product['barcode']]);
        if ($exists->fetchColumn()) continue;

        $db->beginTransaction();
        try {
            $insert = $db->prepare(
                'INSERT INTO productos (sku, codigo_barras, nombre, categoria, costo, margen_porcentaje, precio, stock, stock_minimo, activo)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 20, 5, 1)'
            );
            $insert->execute([
                $product['sku'], $product['barcode'], $product['name'], $product['category'],
                $product['cost'], $product['margin'], $product['price'],
            ]);
            $productId = (int) $db->lastInsertId();
            $db->prepare(
                "INSERT INTO movimientos_inventario (producto_id, usuario_id, tipo, cantidad, motivo)
                 VALUES (?, ?, 'entrada', 20, 'Existencia inicial de demostración')"
            )->execute([$productId, $store['id']]);
            $db->commit();
            $createdProducts++;
        } catch (Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
    }

    $accounts = ['superadmin' => $admin, 'store' => $store, 'doctor' => $doctor, 'patient' => $patient];
    fwrite(STDOUT, "Datos de demostración listos (los registros existentes no se sobrescribieron).\n\n");
    foreach ($accounts as $key => $result) {
        $account = $defaults[$key];
        $status = $result['created'] ? 'creada; contraseña inicial' : 'existente; conserva su contraseña actual';
        fwrite(STDOUT, sprintf("%-12s %s | %s\n", $account['role'], $result['email'], $status));
        if ($result['created']) fwrite(STDOUT, "             contraseña: {$account['password']}\n");
    }
    fwrite(STDOUT, sprintf("\nProductos de demostración agregados a MySQL: %d\n", $createdProducts));
} catch (Throwable $error) {
    fwrite(STDERR, "No se pudieron cargar los datos de demostración: {$error->getMessage()}\n");
    exit(1);
}
