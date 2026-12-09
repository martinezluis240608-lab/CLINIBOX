<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('ROOT_PATH', dirname(__DIR__));
define('APP_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'app');
require APP_PATH . DIRECTORY_SEPARATOR . 'core' . DIRECTORY_SEPARATOR . 'Autoloader.php';
require APP_PATH . DIRECTORY_SEPARATOR . 'core' . DIRECTORY_SEPARATOR . 'helpers.php';
$GLOBALS['config'] = require APP_PATH . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php';

if (strtolower((string) config('environment', 'development')) === 'production') {
    fwrite(STDERR, "Este comando solo funciona en desarrollo; en producción usa la configuración inicial protegida.\n");
    exit(1);
}

$definitions = [
    [
        'label' => 'Administración general',
        'email_env' => 'CLINIBOX_TEAM_ADMIN_EMAIL',
        'password_env' => 'CLINIBOX_TEAM_ADMIN_PASSWORD',
        'name' => 'Administración general',
        'role' => 'admin',
    ],
    [
        'label' => 'Punto de venta',
        'email_env' => 'CLINIBOX_TEAM_POS_EMAIL',
        'password_env' => 'CLINIBOX_TEAM_POS_PASSWORD',
        'name' => 'Punto de venta CliniBox',
        'role' => 'farmacia',
    ],
];

$accounts = [];
foreach ($definitions as $definition) {
    $email = strtolower(trim((string) getenv($definition['email_env'])));
    $password = (string) getenv($definition['password_env']);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 160 || strlen($password) < 12) {
        fwrite(STDERR, "Configura los cuatro valores CLINIBOX_TEAM_* en el entorno antes de continuar. Las claves deben tener al menos 12 caracteres.\n");
        exit(1);
    }
    $accounts[] = $definition + ['email' => $email, 'password' => $password];
}

try {
    $db = \App\Config\Database::connection();
    $db->beginTransaction();
    $find = $db->prepare('SELECT id, password, rol, estado FROM usuarios WHERE email = :email LIMIT 1 FOR UPDATE');
    $insert = $db->prepare(
        'INSERT INTO usuarios (nombre, email, password, rol, estado)
         VALUES (:name, :email, :password, :role, \'activo\')'
    );

    foreach ($accounts as $account) {
        $find->execute(['email' => $account['email']]);
        $existing = $find->fetch();
        if ($existing) {
            $matches = $existing['rol'] === $account['role'] && $existing['estado'] === 'activo'
                && password_verify($account['password'], (string) $existing['password']);
            if (!$matches) {
                throw new RuntimeException('Una cuenta con el correo configurado ya existe con otro rol, estado o clave. No se cambió ninguna cuenta.');
            }
            fwrite(STDOUT, $account['label'] . ": la cuenta ya existe y coincide.\n");
            continue;
        }

        $insert->execute([
            'name' => $account['name'],
            'email' => $account['email'],
            'password' => password_hash($account['password'], PASSWORD_DEFAULT),
            'role' => $account['role'],
        ]);
        fwrite(STDOUT, $account['label'] . ": cuenta creada.\n");
    }

    $db->commit();
    fwrite(STDOUT, "Listo. Las claves se guardaron con password_hash y no se imprimieron.\n");
} catch (Throwable $error) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    fwrite(STDERR, 'No se completó la preparación de cuentas: ' . $error->getMessage() . "\n");
    exit(1);
}
