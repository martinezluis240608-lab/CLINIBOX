<?php

namespace App\Config;

use PDO;
use PDOException;

class Database
{
    private static ?PDO $connection = null;

    public static function connection(): PDO
    {
        if (self::$connection instanceof PDO) {
            return self::$connection;
        }

        $config = \config('database');

        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $config['host'],
            $config['port'],
            $config['name'],
            $config['charset']
        );

        try {
            if (strtolower((string) \config('environment', 'development')) === 'production' &&
                (strtolower((string) $config['user']) === 'root' || (string) $config['password'] === '')) {
                throw new PDOException('La configuración de producción requiere un usuario de base de datos dedicado y una contraseña.');
            }

            $connection = new PDO($dsn, $config['user'], $config['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            $connection->exec("SET time_zone = '+00:00'");
            self::$connection = $connection;
        } catch (PDOException $exception) {
            throw new PDOException('No se pudo conectar a la base de datos de CliniBox.', (int) $exception->getCode(), $exception);
        }

        return self::$connection;
    }
}
