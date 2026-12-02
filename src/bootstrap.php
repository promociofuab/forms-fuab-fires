<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

if (PHP_VERSION_ID < 80100) {
    http_response_code(500);
    exit('Cal PHP 8.1 o superior.');
}

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = APP_ROOT . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

App\Env::load(APP_ROOT . '/.env');
require APP_ROOT . '/src/helpers.php';

date_default_timezone_set(App\Env::get('APP_TIMEZONE', 'Europe/Madrid'));
error_reporting(E_ALL);
ini_set('display_errors', App\Env::bool('APP_DEBUG') ? '1' : '0');
ini_set('log_errors', '1');
