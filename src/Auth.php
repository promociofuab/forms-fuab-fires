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
        $dev = self::devUser();
        return in_array('*', $list, true) || in_array(strtolower($username), $list, true)
            || ($dev !== null && strtolower($username) === strtolower($dev));
    }

    /**
     * Usuari simulat per provar el panell en local sense l'SSO (AUTH_DEV_USER).
     * Només s'accepta amb el servidor de desenvolupament de PHP (php -S) i peticions des del mateix equip:
     * en un servidor real (Apache, nginx + PHP-FPM) s'ignora i cal l'SSO.
     */
    public static function devUser(): ?string
    {
        $user = trim(Env::get('AUTH_DEV_USER', ''));
        if ($user === '') {
            return null;
        }
        $local = PHP_SAPI === 'cli-server' && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
        if (!$local) {
            error_log('[auth] AUTH_DEV_USER ignorat: només funciona amb php -S i des de localhost.');
            return null;
        }
        return $user;
    }

    /** /login: redirigeix al CAS o valida el ticket de retorn. */
    public static function login(): never
    {
        self::startSession();
        $dev = self::devUser();
        if ($dev !== null) {
            $result = ['user' => $dev, 'attributes' => ['mail' => [$dev]], 'simulated' => true];
        } else {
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
        }

        session_regenerate_id(true);
        $attrs = $result['attributes'];
        $_SESSION['user'] = [
            'username' => $result['user'],
            'name' => $attrs['cn'][0] ?? $attrs['displayName'][0] ?? $attrs['name'][0] ?? $result['user'],
            'email' => $attrs['mail'][0] ?? $attrs['email'][0] ?? null,
            'login_at' => time(),
            'simulated' => !empty($result['simulated']),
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
        $simulated = !empty($_SESSION['user']['simulated']);
        $_SESSION = [];
        session_destroy();
        if ($simulated) { // sense SSO no cal tancar la sessió del CAS
            abort(200, "Has sortit del panell (sessió simulada). Torna a /admin per entrar de nou.");
        }
        redirect(Cas::fromEnv()->logoutUrl(url('/')), 302);
    }
}
