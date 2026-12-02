<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

use App\Auth;
use App\Controller\Admin;
use App\Controller\PublicForm;

$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

// Servidor de desenvolupament (php -S): servir directament els fitxers estàtics
if (PHP_SAPI === 'cli-server' && $path !== '/' && is_file(__DIR__ . $path)) {
    return false;
}

try {
    $base = base_path();
    if ($base !== '' && str_starts_with($path, $base)) {
        $path = substr($path, strlen($base));
    }
    $path = '/' . trim($path, '/');
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if (preg_match('#^/f/([a-z0-9-]+)$#', $path, $m)) {
        (new PublicForm())->handle($m[1]);
    } elseif (preg_match('#^/fira/([a-z0-9-]+)$#', $path, $m)) {
        (new PublicForm())->fair($m[1]);
    } elseif ($path === '/login') {
        Auth::login();
    } elseif ($path === '/logout') {
        Auth::logout();
    } elseif ($path === '/') {
        redirect(path('/admin'), 302);
    } elseif ($path === '/admin' || str_starts_with($path, '/admin/')) {
        (new Admin())->dispatch($method, $path);
    } else {
        abort(404, 'Pàgina no trobada.');
    }
} catch (Throwable $e) {
    error_log('[app] ' . $e::class . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
    }
    $detail = App\Env::bool('APP_DEBUG') ? $e->getMessage() : '';
    render('error', ['code' => 500, 'message' => "S'ha produït un error inesperat. $detail"]);
}
