<?php
declare(strict_types=1);

use App\Env;

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** URL absoluta de l'aplicació, sense barra final. */
function app_url(): string
{
    return rtrim(Env::require('APP_URL'), '/');
}

/** Prefix de ruta si l'app no viu a l'arrel del domini (p. ex. /formularis). */
function base_path(): string
{
    return rtrim((string) parse_url(app_url(), PHP_URL_PATH), '/');
}

function url(string $path = '/'): string
{
    return app_url() . '/' . ltrim($path, '/');
}

/** Ruta relativa al domini, per a enllaços interns. */
function path(string $path = '/'): string
{
    return base_path() . '/' . ltrim($path, '/');
}

function redirect(string $to, int $code = 303): never
{
    header('Location: ' . $to, true, $code);
    exit;
}

function json_response(mixed $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** Versió de l'aplicació (fitxer VERSION, versionat semàntic). */
function app_version(): string
{
    static $version = null;
    return $version ??= trim((string) @file_get_contents(APP_ROOT . '/VERSION')) ?: 'dev';
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

/** Renderitza una plantilla de templates/ i, opcionalment, l'embolcalla amb un layout. */
function render(string $template, array $vars = [], ?string $layout = null): void
{
    extract($vars, EXTR_SKIP);
    ob_start();
    require APP_ROOT . '/templates/' . $template . '.php';
    $content = ob_get_clean();
    if ($layout !== null) {
        require APP_ROOT . '/templates/' . $layout . '.php';
    } else {
        echo $content;
    }
}

function flash(?string $type = null, ?string $message = null): array
{
    if ($type !== null) {
        $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
        return [];
    }
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}

function slugify(string $text, string $sep = '-'): string
{
    $text = trim($text);
    if (function_exists('transliterator_transliterate')) {
        $text = (string) transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $text);
    } else {
        $text = strtolower((string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text));
    }
    $text = preg_replace('/[^a-z0-9]+/', $sep, $text) ?? '';
    return trim($text, $sep);
}

function client_ip(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '');
}

function send_security_headers(string $frameAncestors): void
{
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header("Content-Security-Policy: frame-ancestors $frameAncestors; base-uri 'self'; object-src 'none'");
    if ($frameAncestors === "'none'") {
        header('X-Frame-Options: DENY');
    }
}

function abort(int $code, string $message): never
{
    http_response_code($code);
    render('error', ['code' => $code, 'message' => $message]);
    exit;
}
