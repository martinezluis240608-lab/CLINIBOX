<?php

declare(strict_types=1);

define('ROOT_PATH', dirname(__DIR__));
define('APP_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'app');
require APP_PATH . DIRECTORY_SEPARATOR . 'core' . DIRECTORY_SEPARATOR . 'Autoloader.php';
require APP_PATH . DIRECTORY_SEPARATOR . 'core' . DIRECTORY_SEPARATOR . 'helpers.php';

$GLOBALS['config'] = ['name' => 'CliniBox', 'environment' => 'development'];
$checks = 0;
$assert = static function (bool $condition, string $message) use (&$checks): void {
    $checks++;
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'; // RFC 6238 SHA-1 test secret.
$assert(\App\Core\MfaService::matchingCounter($secret, '287082', 59) === 1, 'TOTP matches RFC 6238 at Unix time 59.');
$assert(\App\Core\MfaService::matchingCounter($secret, '123456', 59) === null, 'Invalid TOTP is rejected.');

putenv('CLINIBOX_MFA_ENCRYPTION_KEY=' . base64_encode(str_repeat("\xA5", 32)));
$ciphertext = \App\Core\MfaService::encryptSecret($secret);
$assert($ciphertext !== $secret, 'MFA secret is encrypted at rest.');
$assert(\App\Core\MfaService::decryptSecret($ciphertext) === $secret, 'Encrypted MFA secret round-trips.');

$backupKey = random_bytes(32);
$backupPlain = str_repeat("CliniBox\0backup-block\n", 70000);
$plainStream = fopen('php://temp', 'w+b');
$encryptedStream = fopen('php://temp', 'w+b');
$restoredStream = fopen('php://temp', 'w+b');
fwrite($plainStream, $backupPlain);
rewind($plainStream);
\App\Core\BackupCipher::encryptStream($plainStream, $encryptedStream, $backupKey);
rewind($encryptedStream);
\App\Core\BackupCipher::decryptStream($encryptedStream, $restoredStream, $backupKey);
rewind($restoredStream);
$assert(hash('sha256', stream_get_contents($restoredStream)) === hash('sha256', $backupPlain), 'Chunked backup encryption round-trips across block boundaries.');
rewind($encryptedStream);
$encryptedBytes = stream_get_contents($encryptedStream);
$tamperOffset = strlen("CLINIBOX-AESGCM-1\n") + 8 + 9;
$encryptedBytes[$tamperOffset] = chr(ord($encryptedBytes[$tamperOffset]) ^ 1);
$tamperedStream = fopen('php://temp', 'w+b');
$tamperOutput = fopen('php://temp', 'w+b');
fwrite($tamperedStream, $encryptedBytes);
rewind($tamperedStream);
$tamperRejected = false;
try {
    \App\Core\BackupCipher::decryptStream($tamperedStream, $tamperOutput, $backupKey);
} catch (RuntimeException $error) {
    $tamperRejected = true;
}
$assert($tamperRejected, 'Backup block tampering is rejected.');

$_SERVER['SCRIPT_NAME'] = '/index.php';
putenv('CLINIBOX_BASE_PATH=/clinic');
$assert(app_base_path() === '/clinic' && url('/login') === '/clinic/login', 'Configured deployment base path is honored.');
$assert(rewrite_legacy_public_paths('/CLINIBOX/public/login /CLINIBOX/index.html') === '/clinic/login /clinic/index.html', 'Legacy view links are rewritten to the configured deployment path.');
$invalidBasePathRejected = false;
putenv('CLINIBOX_BASE_PATH=/clinic/../admin');
try {
    app_base_path();
} catch (RuntimeException $error) {
    $invalidBasePathRejected = true;
}
$assert($invalidBasePathRejected, 'Traversal segments in the configured base path are rejected.');
putenv('CLINIBOX_BASE_PATH=');
$assert(app_base_path() === '' && url('/login') === '/login', 'Root deployment base path is honored.');
$assert(rewrite_legacy_public_paths('/CLINIBOX/public/login /CLINIBOX/index.html') === '/login /index.html', 'Legacy view links work at the domain root.');
putenv('CLINIBOX_BASE_PATH');

$GLOBALS['config']['environment'] = 'production';
$assert(\App\Core\MfaService::requiredFor('admin'), 'MFA is mandatory for production administrators.');
$assert(\App\Core\MfaService::requiredFor('medico'), 'MFA is mandatory for production clinicians.');
$assert(!\App\Core\MfaService::requiredFor('paciente'), 'Patient login does not require staff MFA.');

fwrite(STDOUT, sprintf("OK: %d checks passed.\n", $checks));
