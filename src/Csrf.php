<?php
declare(strict_types=1);

namespace App;

/**
 * CSRF del panell (basat en sessió) i testimoni signat dels formularis públics
 * (sense sessió, perquè funcioni dins d'iframes d'altres dominis).
 */
final class Csrf
{
    private const FORM_MIN_SECONDS = 3;
    private const FORM_MAX_SECONDS = 172800; // 48 h

    /** Els enviaments fets sense connexió poden arribar dies després que es carregués el formulari. */
    public const SYNC_MAX_SECONDS = 2592000; // 30 dies

    public static function token(): string
    {
        Auth::startSession();
        return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . e(self::token()) . '">';
    }

    public static function check(): void
    {
        $sent = $_POST['_csrf'] ?? '';
        if (!is_string($sent) || !hash_equals(self::token(), $sent)) {
            abort(419, 'La sessió ha caducat. Torna enrere i recarrega la pàgina.');
        }
    }

    public static function formToken(int $formId): string
    {
        $ts = time();
        return $ts . '.' . self::sign("form:$formId:$ts");
    }

    /** Valida el testimoni d'un formulari públic: signatura, caducitat i temps mínim (antibots). */
    public static function checkFormToken(int $formId, mixed $token, int $maxAge = self::FORM_MAX_SECONDS): bool
    {
        if (!is_string($token) || !preg_match('/^(\d+)\.([a-f0-9]{64})$/', $token, $m)) {
            return false;
        }
        $ts = (int) $m[1];
        $age = time() - $ts;
        if ($age < self::FORM_MIN_SECONDS || $age > $maxAge) {
            return false;
        }
        return hash_equals(self::sign("form:$formId:$ts"), $m[2]);
    }

    public static function sign(string $data): string
    {
        return hash_hmac('sha256', $data, Env::require('APP_SECRET'));
    }
}
