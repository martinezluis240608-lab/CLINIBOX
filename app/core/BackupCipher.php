<?php

namespace App\Core;

use RuntimeException;

/** Chunked AES-256-GCM format for authenticated, large SQL backups. */
final class BackupCipher
{
    private const MAGIC = "CLINIBOX-AESGCM-1\n";
    private const CHUNK_SIZE = 1048576;

    public static function encryptStream($input, $output, string $key): void
    {
        self::assertKey($key);
        $noncePrefix = random_bytes(8);
        $streamHeader = self::MAGIC . $noncePrefix;
        self::writeAll($output, $streamHeader);
        $counter = 0;

        while (!feof($input)) {
            if ($counter >= 0xFFFFFFFF) {
                throw new RuntimeException('El respaldo excede el límite seguro de bloques.');
            }
            $chunk = fread($input, self::CHUNK_SIZE);
            if ($chunk === false || ($chunk === '' && !feof($input))) {
                throw new RuntimeException('No se pudo leer el flujo del respaldo.');
            }
            if ($chunk === '') {
                break;
            }
            $frameHeader = pack('N', $counter) . "\0" . pack('N', strlen($chunk));
            $tag = '';
            $ciphertext = openssl_encrypt($chunk, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $noncePrefix . pack('N', $counter), $tag, $streamHeader . $frameHeader, 16);
            if ($ciphertext === false || strlen($tag) !== 16) {
                throw new RuntimeException('OpenSSL no pudo autenticar un bloque del respaldo.');
            }
            self::writeAll($output, $frameHeader . $ciphertext . $tag);
            $counter++;
        }

        $finalHeader = pack('N', $counter) . "\1" . pack('N', 0);
        $finalTag = '';
        if (openssl_encrypt('', 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $noncePrefix . pack('N', $counter), $finalTag, $streamHeader . $finalHeader, 16) === false || strlen($finalTag) !== 16) {
            throw new RuntimeException('OpenSSL no pudo finalizar el respaldo autenticado.');
        }
        self::writeAll($output, $finalHeader . $finalTag);
    }

    public static function decryptStream($input, $output, string $key): void
    {
        self::assertKey($key);
        $header = self::readExact($input, strlen(self::MAGIC) + 8);
        $magic = substr($header, 0, strlen(self::MAGIC));
        $noncePrefix = substr($header, strlen(self::MAGIC));
        if ($magic !== self::MAGIC || strlen($noncePrefix) !== 8) {
            throw new RuntimeException('El formato del respaldo no está reconocido.');
        }
        $streamHeader = $magic . $noncePrefix;
        $expectedCounter = 0;
        $sawFinal = false;
        while (!$sawFinal) {
            $frameHeader = self::readExact($input, 9);
            $frame = unpack('Ncounter/Cflags/Nlength', $frameHeader);
            $counter = (int) $frame['counter'];
            $flags = (int) $frame['flags'];
            $length = (int) $frame['length'];
            if ($counter !== $expectedCounter || $length > self::CHUNK_SIZE) {
                throw new RuntimeException('El respaldo tiene bloques fuera de orden o con tamaño inválido.');
            }
            $nonce = $noncePrefix . pack('N', $counter);
            $aad = $streamHeader . $frameHeader;
            if ($flags === 1) {
                if ($length !== 0) {
                    throw new RuntimeException('El bloque final del respaldo es inválido.');
                }
                $tag = self::readExact($input, 16);
                if (openssl_decrypt('', 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $aad) === false) {
                    throw new RuntimeException('El cierre del respaldo no es auténtico.');
                }
                if (fread($input, 1) !== '' || !feof($input)) {
                    throw new RuntimeException('El respaldo contiene datos posteriores al cierre.');
                }
                $sawFinal = true;
                continue;
            }
            if ($flags !== 0 || $length < 1) {
                throw new RuntimeException('El respaldo contiene una marca o tamaño de bloque inválido.');
            }
            $ciphertext = self::readExact($input, $length);
            $tag = self::readExact($input, 16);
            $plain = openssl_decrypt($ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $aad);
            if ($plain === false) {
                throw new RuntimeException('La clave no coincide o el respaldo fue alterado.');
            }
            self::writeAll($output, $plain);
            $expectedCounter++;
        }
    }

    private static function assertKey(string $key): void
    {
        if (strlen($key) !== 32 || !function_exists('openssl_encrypt')) {
            throw new RuntimeException('Se requiere una clave AES de 32 bytes y la extensión OpenSSL.');
        }
    }

    private static function readExact($stream, int $length): string
    {
        $data = '';
        while (strlen($data) < $length) {
            $chunk = fread($stream, $length - strlen($data));
            if ($chunk === false || ($chunk === '' && feof($stream))) {
                throw new RuntimeException('El archivo cifrado está truncado.');
            }
            $data .= $chunk;
        }
        return $data;
    }

    private static function writeAll($stream, string $data): void
    {
        while ($data !== '') {
            $written = fwrite($stream, $data);
            if ($written === false || $written === 0) {
                throw new RuntimeException('No se pudo escribir el flujo del respaldo.');
            }
            $data = substr($data, $written);
        }
    }
}
