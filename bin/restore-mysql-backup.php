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

$fail = static function (string $message): void {
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
};
if (count($argv) !== 3) {
    $fail('Uso: php bin/restore-mysql-backup.php <archivo.sql.cbx> <clinibox_restore_nombre>');
}
if (strtolower((string) \config('environment')) === 'production') {
    $fail('La restauración de verificación está deshabilitada cuando CLINIBOX_ENV=production.');
}
if (!function_exists('openssl_decrypt')) {
    $fail('La extensión OpenSSL de PHP es necesaria para restaurar respaldos.');
}

$backupPath = realpath($argv[1]);
$targetDatabase = $argv[2];
if ($backupPath === false || !is_file($backupPath) || !str_ends_with(strtolower($backupPath), '.sql.cbx')) {
    $fail('Indica un respaldo .sql.cbx existente.');
}
if (!preg_match('/^clinibox_(?:restore|test)_[a-z0-9_]{1,48}$/i', $targetDatabase)) {
    $fail('La base destino debe llamarse clinibox_restore_* o clinibox_test_*; este comando no acepta otros nombres.');
}
if (strcasecmp((string) \config('database.name'), $targetDatabase) !== 0) {
    $fail('CLINIBOX_DB_NAME debe apuntar a la base destino aislada para evitar restaurar en otra base.');
}

fwrite(STDOUT, "Este comando importará el respaldo en la base vacía {$targetDatabase}.\nEscribe exactamente RESTORE INTO {$targetDatabase}: ");
$confirmation = trim((string) fgets(STDIN));
if ($confirmation !== 'RESTORE INTO ' . $targetDatabase) {
    $fail('Confirmación incorrecta; no se importó ningún dato.');
}

try {
    $tables = \App\Config\Database::connection()->query('SHOW TABLES')->fetchAll(\PDO::FETCH_NUM);
    if ($tables !== []) {
        $fail('La base destino no está vacía; crea una base aislada nueva y vuelve a intentarlo.');
    }
} catch (Throwable $error) {
    $fail('No se pudo comprobar la base destino vacía. Revisa sus credenciales y disponibilidad.');
}

$key = base64_decode(getenv('CLINIBOX_BACKUP_KEY') ?: '', true);
if ($key === false || strlen($key) !== 32) {
    $fail('CLINIBOX_BACKUP_KEY debe ser la clave base64 de 32 bytes usada para crear el respaldo.');
}
$tempSql = tempnam(sys_get_temp_dir(), 'clinibox-restore-');
$tempOptions = tempnam(sys_get_temp_dir(), 'clinibox-restore-mysql-');
if ($tempSql === false || $tempOptions === false) {
    if ($tempSql !== false) {
        @unlink($tempSql);
    }
    if ($tempOptions !== false) {
        @unlink($tempOptions);
    }
    $fail('No se pudieron preparar archivos temporales seguros.');
}
if (DIRECTORY_SEPARATOR !== '\\') {
    chmod($tempSql, 0600);
    chmod($tempOptions, 0600);
}
$sql = fopen($tempSql, 'wb');
$input = fopen($backupPath, 'rb');

$failure = null;
try {
    if ($sql === false || $input === false) {
        throw new RuntimeException('No se pudieron abrir el respaldo o el temporal.');
    }
    \App\Core\BackupCipher::decryptStream($input, $sql, $key);
    fclose($sql);
    $sql = false;
    fclose($input);
    $input = false;

    $database = \config('database');
    $escapeOption = static function (string $value): string {
        return '"' . str_replace(["\\", '"', "\r", "\n"], ["\\\\", '\\"', '\\r', '\\n'], $value) . '"';
    };
    $optionFile = "[client]\n"
        . 'user=' . $escapeOption((string) $database['user']) . "\n"
        . 'password=' . $escapeOption((string) $database['password']) . "\n"
        . 'host=' . $escapeOption((string) $database['host']) . "\n"
        . 'port=' . $escapeOption((string) $database['port']) . "\n";
    if (file_put_contents($tempOptions, $optionFile, LOCK_EX) === false) {
        throw new RuntimeException('No se pudo escribir la configuración temporal del cliente MySQL.');
    }
    $mysql = getenv('CLINIBOX_MYSQL') ?: 'mysql';
    $nullDevice = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
    $process = proc_open([$mysql, '--defaults-extra-file=' . $tempOptions, $targetDatabase], [0 => ['file', $tempSql, 'r'], 1 => ['file', $nullDevice, 'w'], 2 => ['pipe', 'w']], $pipes, ROOT_PATH);
    if (!is_resource($process)) {
        throw new RuntimeException('No se pudo iniciar el cliente MySQL.');
    }
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0) {
        throw new RuntimeException('MySQL rechazó la restauración. ' . trim((string) $stderr));
    }
} catch (Throwable $error) {
    error_log('CliniBox restore check: ' . $error->getMessage());
    $failure = 'La restauración de verificación falló. La base destino puede contener una importación parcial; elimínala solo tras confirmar que es la base aislada y crea otra vacía para reintentar.';
} finally {
    if (is_resource($sql)) {
        fclose($sql);
    }
    if (is_resource($input)) {
        fclose($input);
    }
    @unlink($tempSql);
    @unlink($tempOptions);
}

if ($failure !== null) {
    $fail($failure);
}
fwrite(STDOUT, 'Restauración completada en la base aislada ' . $targetDatabase . PHP_EOL);
