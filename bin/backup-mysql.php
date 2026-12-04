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

function failBackup(string $message): void
{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

if (!function_exists('openssl_encrypt')) {
    failBackup('La extensión OpenSSL de PHP es necesaria para cifrar los respaldos.');
}
$backupDirectory = getenv('CLINIBOX_BACKUP_DIR') ?: '';
$encodedKey = getenv('CLINIBOX_BACKUP_KEY') ?: '';
$key = base64_decode($encodedKey, true);
if ($backupDirectory === '' || $key === false || strlen($key) !== 32) {
    failBackup('Configura CLINIBOX_BACKUP_DIR y CLINIBOX_BACKUP_KEY (base64 de 32 bytes) en el entorno CLI.');
}

if (!is_dir($backupDirectory) && !mkdir($backupDirectory, 0700, true) && !is_dir($backupDirectory)) {
    failBackup('No se pudo crear el directorio de respaldos configurado.');
}
$backupDirectory = realpath($backupDirectory) ?: failBackup('No se pudo resolver el directorio de respaldos.');
$projectRoot = realpath(ROOT_PATH) ?: ROOT_PATH;
$rootPrefix = rtrim(str_replace('\\', '/', strtolower($projectRoot)), '/') . '/';
$backupPathNormalized = rtrim(str_replace('\\', '/', strtolower($backupDirectory)), '/') . '/';
if (str_starts_with($backupPathNormalized, $rootPrefix)) {
    failBackup('El directorio de respaldos debe estar fuera del proyecto y del DocumentRoot.');
}

$database = \config('database');
$dumpBinary = getenv('CLINIBOX_MYSQLDUMP') ?: 'mysqldump';
$timestamp = gmdate('Ymd\THis\Z');
$dumpPath = tempnam(sys_get_temp_dir(), 'clinibox-dump-');
$optionPath = tempnam(sys_get_temp_dir(), 'clinibox-mysql-');
$encryptedTemp = $backupDirectory . DIRECTORY_SEPARATOR . '.clinibox-' . bin2hex(random_bytes(8)) . '.tmp';
if ($dumpPath === false || $optionPath === false) {
    if ($dumpPath !== false) {
        @unlink($dumpPath);
    }
    if ($optionPath !== false) {
        @unlink($optionPath);
    }
    failBackup('No se pudieron preparar los archivos temporales del respaldo.');
}

$optionValue = static function (string $value): string {
    return '"' . str_replace(["\\", '"', "\r", "\n"], ["\\\\", '\\"', '\\r', '\\n'], $value) . '"';
};
$optionFile = "[client]\n"
    . 'user=' . $optionValue((string) $database['user']) . "\n"
    . 'password=' . $optionValue((string) $database['password']) . "\n"
    . 'host=' . $optionValue((string) $database['host']) . "\n"
    . 'port=' . $optionValue((string) $database['port']) . "\n";
if (file_put_contents($optionPath, $optionFile, LOCK_EX) === false) {
    @unlink($optionPath);
    @unlink($dumpPath);
    failBackup('No se pudo escribir la configuración temporal de mysqldump.');
}
if (DIRECTORY_SEPARATOR !== '\\') {
    chmod($optionPath, 0600);
    chmod($dumpPath, 0600);
}

$failure = null;
try {
    $command = [
        $dumpBinary,
        '--defaults-extra-file=' . $optionPath,
        '--single-transaction', '--quick', '--routines', '--triggers', '--events', '--hex-blob',
        (string) $database['name'],
    ];
    $nullDevice = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
    $process = proc_open($command, [0 => ['file', $nullDevice, 'r'], 1 => ['file', $dumpPath, 'w'], 2 => ['pipe', 'w']], $pipes, ROOT_PATH);
    if (!is_resource($process)) {
        throw new RuntimeException('No se pudo iniciar mysqldump. Revisa CLINIBOX_MYSQLDUMP y la instalación de MySQL.');
    }
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);
    if ($exitCode !== 0 || !is_file($dumpPath) || filesize($dumpPath) === 0) {
        throw new RuntimeException('mysqldump falló. ' . trim((string) $stderr));
    }

    $input = fopen($dumpPath, 'rb');
    $output = fopen($encryptedTemp, 'xb');
    if ($input === false || $output === false) {
        throw new RuntimeException('No se pudieron abrir los archivos para cifrar el respaldo.');
    }
    if (DIRECTORY_SEPARATOR !== '\\') {
        chmod($encryptedTemp, 0600);
    }
    \App\Core\BackupCipher::encryptStream($input, $output, $key);
    fclose($input);
    fclose($output);

    $finalPath = $backupDirectory . DIRECTORY_SEPARATOR . 'clinibox-' . $timestamp . '.sql.cbx';
    if (!rename($encryptedTemp, $finalPath)) {
        throw new RuntimeException('No se pudo guardar el respaldo cifrado final.');
    }
    fwrite(STDOUT, 'Respaldo cifrado guardado: ' . $finalPath . PHP_EOL);
    fwrite(STDOUT, 'SHA-256: ' . hash_file('sha256', $finalPath) . PHP_EOL);
} catch (Throwable $error) {
    error_log('CliniBox backup: ' . $error->getMessage());
    $failure = 'Falló el respaldo; no se generó un archivo utilizable. Revisa los registros del servidor.';
} finally {
    @unlink($optionPath);
    @unlink($dumpPath);
    @unlink($encryptedTemp);
    if (isset($input) && is_resource($input)) {
        fclose($input);
    }
    if (isset($output) && is_resource($output)) {
        fclose($output);
    }
}
if ($failure !== null) {
    failBackup($failure);
}
