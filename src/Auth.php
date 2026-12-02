<?php
declare(strict_types=1);

namespace App;

/** Sessió del panell de gestió, protegida per l'SSO CAS de la UAB. */
final class Auth
{
    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $secure = str_starts_with(app_url(), 'https://');
        session_name($secure ? '__Host-fuabforms' : 'fuabforms');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => $secure ? '/' : (base_path() ?: '/'),
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        ini_set('session.use_strict_mode', '1');
        session_start();
    }

    public static function user(): ?array
    {
        self::startSession();
        $user = $_SESSION['user'] ?? null;
        if ($user === null) {
            return null;
        }
        $ttl = Env::int('ADMIN_SESSION_HOURS', 8) * 3600;
        if (time() - (int) ($user['login_at'] ?? 0) > $ttl) {
            unset($_SESSION['user']);
            return null;
        }
        return $user;
    }

    /** Exigeix un usuari autenticat i autoritzat; si no n'hi ha, redirigeix al CAS. */
    public static function requireAdmin(): array
    {
        $user = self::user();
        if ($user === null) {
            $_SESSION['after_login'] = $_SERVER['REQUEST_METHOD'] === 'GET'
                ? ($_SERVER['REQUEST_URI'] ?? path('/admin'))
                : path('/admin');
            redirect(path('/login'), 302);
        }
        if (!self::isAllowed($user['username'])) {
            abort(403, "L'usuari «{$user['username']}» s'ha identificat correctament però no té accés al panell de formularis. "
                . "Demana a un administrador que l'afegeixi a ADMIN_USERS.");
        }
        return $user;
    }

    public static function isAllowed(string $username): bool
    {
        $list = array_filter(array_map(
            static fn (string $u): string => strtolower(trim($u)),
            explode(',', Env::get('ADMIN_USERS', ''))
        ));
        return in_array('*', $list, true) || in_array(strtolower($username), $list, true);
    }

    /** /login: redirigeix al CAS o valida el ticket de retorn. */
    public static function login(): never
    {
        self::startSession();
        $service = url('/login');
        $cas = Cas::fromEnv();

        $ticket = $_GET['ticket'] ?? null;
        if (!is_string($ticket) || $ticket === '') {
            redirect($cas->loginUrl($service), 302);
        }

        try {
            $result = $cas->validate($ticket, $service);
        } catch (\Throwable $e) {
            error_log('[auth] ' . $e->getMessage());
            abort(401, "No s'ha pogut validar l'inici de sessió amb l'SSO de la UAB. Torna-ho a provar.");
        }

        session_regenerate_id(true);
        $attrs = $result['attributes'];
        $_SESSION['user'] = [
            'username' => $result['user'],
            'name' => $attrs['cn'][0] ?? $attrs['displayName'][0] ?? $attrs['name'][0] ?? $result['user'],
            'email' => $attrs['mail'][0] ?? $attrs['email'][0] ?? null,
            'login_at' => time(),
        ];
        $_SESSION['csrf'] = bin2hex(random_bytes(32));

        $target = $_SESSION['after_login'] ?? path('/admin');
        unset($_SESSION['after_login']);
        // Només rutes internes, per evitar redireccions obertes
        if (!is_string($target) || !str_starts_with($target, '/') || str_starts_with($target, '//')) {
            $target = path('/admin');
        }
        redirect($target, 302);
    }

    public static function logout(): never
    {
        self::startSession();
        $_SESSION = [];
        session_destroy();
        redirect(Cas::fromEnv()->logoutUrl(url('/')), 302);
    }
}
