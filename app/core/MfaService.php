<?php

namespace App\Core;

use App\Config\Database;
use PDO;
use RuntimeException;

/** TOTP enrollment and recovery-code operations for privileged roles. */
final class MfaService
{
    private const PERIOD = 30;
    private const DIGITS = 6;

    public static function requiredFor(string $role): bool
    {
        if (!in_array($role, ['admin', 'admin_tienda', 'medico', 'farmacia'], true)) {
            return false;
        }

        if (strtolower((string) \config('environment', 'development')) === 'production') {
            return true;
        }
        $setting = getenv('CLINIBOX_MFA_REQUIRED');
        return $setting !== false && filter_var($setting, FILTER_VALIDATE_BOOLEAN);
    }

    public static function generateSecret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    public static function assertConfigured(): void
    {
        self::encryptionKey();
    }

    public static function isEnrolled(int $userId): bool
    {
        $statement = Database::connection()->prepare('SELECT mfa_secret_enc FROM usuarios WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $userId]);
        return (string) ($statement->fetchColumn() ?: '') !== '';
    }

    public static function provisioningUri(string $email, string $secret): string
    {
        $issuer = (string) \config('name', 'CliniBox');
        $label = rawurlencode($issuer . ':' . $email);
        return 'otpauth://totp/' . $label . '?' . http_build_query([
            'secret' => $secret,
            'issuer' => $issuer,
            'algorithm' => 'SHA1',
            'digits' => self::DIGITS,
            'period' => self::PERIOD,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public static function encryptSecret(string $secret): string
    {
        if (!function_exists('openssl_encrypt')) {
            throw new RuntimeException('La extensión OpenSSL de PHP es necesaria para configurar MFA.');
        }
        $nonce = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt($secret, 'aes-256-gcm', self::encryptionKey(), OPENSSL_RAW_DATA, $nonce, $tag, 'clinibox-mfa-v1', 16);
        if ($ciphertext === false || strlen($tag) !== 16) {
            throw new RuntimeException('No se pudo cifrar el secreto MFA.');
        }
        return 'v1:' . base64_encode($nonce . $tag . $ciphertext);
    }

    public static function decryptSecret(string $encoded): string
    {
        if (!function_exists('openssl_decrypt') || !str_starts_with($encoded, 'v1:')) {
            throw new RuntimeException('El secreto MFA no se puede descifrar con esta configuración.');
        }
        $payload = base64_decode(substr($encoded, 3), true);
        if ($payload === false || strlen($payload) <= 28) {
            throw new RuntimeException('El secreto MFA almacenado está dañado.');
        }
        $nonce = substr($payload, 0, 12);
        $tag = substr($payload, 12, 16);
        $plain = openssl_decrypt(substr($payload, 28), 'aes-256-gcm', self::encryptionKey(), OPENSSL_RAW_DATA, $nonce, $tag, 'clinibox-mfa-v1');
        if ($plain === false) {
            throw new RuntimeException('No se pudo abrir el secreto MFA; revisa la clave de cifrado configurada.');
        }
        return $plain;
    }

    /** Returns the matching time counter, allowing callers to reject reused codes. */
    public static function matchingCounter(string $secret, string $code, ?int $time = null): ?int
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';
        if (!preg_match('/^\d{6}$/', $code)) {
            return null;
        }
        $counter = intdiv($time ?? time(), self::PERIOD);
        for ($offset = -1; $offset <= 1; $offset++) {
            $candidate = $counter + $offset;
            if ($candidate >= 0 && hash_equals(self::codeForCounter($secret, $candidate), $code)) {
                return $candidate;
            }
        }
        return null;
    }

    public static function storeEnrollment(int $userId, string $secret, int $counter): array
    {
        $db = Database::connection();
        $codes = [];
        for ($i = 0; $i < 10; $i++) {
            $codes[] = strtoupper(bin2hex(random_bytes(8)));
        }

        $db->beginTransaction();
        try {
            $update = $db->prepare('UPDATE usuarios SET mfa_secret_enc = :secret, mfa_last_counter = :counter WHERE id = :id');
            $update->execute(['secret' => self::encryptSecret($secret), 'counter' => $counter, 'id' => $userId]);
            if ($update->rowCount() !== 1) {
                throw new RuntimeException('No se pudo guardar la configuración MFA de la cuenta.');
            }
            $delete = $db->prepare('DELETE FROM mfa_recovery_codes WHERE usuario_id = :id');
            $delete->execute(['id' => $userId]);
            $insert = $db->prepare('INSERT INTO mfa_recovery_codes (usuario_id, codigo_hash) VALUES (:id, :hash)');
            foreach ($codes as $code) {
                $insert->execute(['id' => $userId, 'hash' => password_hash($code, PASSWORD_DEFAULT)]);
            }
            $db->commit();
            return $codes;
        } catch (\Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
    }

    public static function consumeTotp(int $userId, string $code): bool
    {
        $db = Database::connection();
        $statement = $db->prepare('SELECT mfa_secret_enc, mfa_last_counter FROM usuarios WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $userId]);
        $row = $statement->fetch();
        if (!$row || empty($row['mfa_secret_enc'])) {
            return false;
        }
        $counter = self::matchingCounter(self::decryptSecret((string) $row['mfa_secret_enc']), $code);
        if ($counter === null || ($row['mfa_last_counter'] !== null && $counter <= (int) $row['mfa_last_counter'])) {
            return false;
        }
        $update = $db->prepare('UPDATE usuarios SET mfa_last_counter = :counter WHERE id = :id AND (mfa_last_counter IS NULL OR mfa_last_counter < :previous)');
        $update->execute(['counter' => $counter, 'previous' => $counter, 'id' => $userId]);
        return $update->rowCount() === 1;
    }

    public static function consumeRecoveryCode(int $userId, string $code): bool
    {
        $db = Database::connection();
        $db->beginTransaction();
        try {
            $statement = $db->prepare('SELECT id, codigo_hash FROM mfa_recovery_codes WHERE usuario_id = :id AND usado_en IS NULL FOR UPDATE');
            $statement->execute(['id' => $userId]);
            foreach ($statement->fetchAll() as $row) {
                if (password_verify(strtoupper(trim($code)), (string) $row['codigo_hash'])) {
                    $consume = $db->prepare('UPDATE mfa_recovery_codes SET usado_en = UTC_TIMESTAMP() WHERE id = :id AND usado_en IS NULL');
                    $consume->execute(['id' => $row['id']]);
                    $db->commit();
                    return $consume->rowCount() === 1;
                }
            }
            $db->commit();
            return false;
        } catch (\Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
    }

    private static function encryptionKey(): string
    {
        $encoded = getenv('CLINIBOX_MFA_ENCRYPTION_KEY') ?: '';
        $key = base64_decode($encoded, true);
        if ($key === false || strlen($key) !== 32) {
            throw new RuntimeException('CLINIBOX_MFA_ENCRYPTION_KEY debe contener una clave base64 de 32 bytes.');
        }
        return $key;
    }

    private static function codeForCounter(string $secret, int $counter): string
    {
        $key = self::base32Decode($secret);
        $high = intdiv($counter, 0x100000000);
        $low = $counter % 0x100000000;
        $hash = hash_hmac('sha1', pack('N2', $high, $low), $key, true);
        $offset = ord($hash[19]) & 0x0f;
        $binary = ((ord($hash[$offset]) & 0x7f) << 24)
            | ((ord($hash[$offset + 1]) & 0xff) << 16)
            | ((ord($hash[$offset + 2]) & 0xff) << 8)
            | (ord($hash[$offset + 3]) & 0xff);
        return str_pad((string) ($binary % 1000000), self::DIGITS, '0', STR_PAD_LEFT);
    }

    private static function base32Encode(string $bytes): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $buffer = 0;
        $bits = 0;
        $result = '';
        foreach (unpack('C*', $bytes) as $byte) {
            $buffer = ($buffer << 8) | $byte;
            $bits += 8;
            while ($bits >= 5) {
                $bits -= 5;
                $result .= $alphabet[($buffer >> $bits) & 31];
            }
            $buffer &= (1 << $bits) - 1;
        }
        if ($bits > 0) {
            $result .= $alphabet[($buffer << (5 - $bits)) & 31];
        }
        return $result;
    }

    private static function base32Decode(string $text): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $buffer = 0;
        $bits = 0;
        $result = '';
        foreach (str_split(strtoupper(rtrim($text, '='))) as $character) {
            $value = strpos($alphabet, $character);
            if ($value === false) {
                throw new RuntimeException('El secreto MFA no tiene formato Base32 válido.');
            }
            $buffer = ($buffer << 5) | $value;
            $bits += 5;
            if ($bits >= 8) {
                $bits -= 8;
                $result .= chr(($buffer >> $bits) & 255);
                $buffer &= (1 << $bits) - 1;
            }
        }
        return $result;
    }
}
