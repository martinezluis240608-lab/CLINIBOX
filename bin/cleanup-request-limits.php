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

$cutoff = time() - 172800;
$statement = \App\Config\Database::connection()->prepare(
    'DELETE FROM request_limits WHERE window_start < :cutoff'
);
$statement->execute(['cutoff' => $cutoff]);
fwrite(STDOUT, sprintf("Removed %d expired request limit buckets.\n", $statement->rowCount()));
