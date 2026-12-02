<?php
declare(strict_types=1);

namespace App;

/** Client HTTP mínim basat en cURL, amb verificació TLS sempre activa. */
final class Http
{
    public static function get(string $url, int $timeout = 15): string
    {
        return self::request($url, null, [], $timeout);
    }

    public static function postJson(string $url, array $payload, int $timeout = 30): string
    {
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        return self::request($url, $body, ['Content-Type: application/json', 'Accept: application/json'], $timeout);
    }

    private static function request(string $url, ?string $body, array $headers, int $timeout): string
    {
        if (!function_exists('curl_init')) {
            throw new \RuntimeException("L'extensió cURL de PHP no està disponible.");
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_USERAGENT => 'fuab-forms/1.0',
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            throw new \RuntimeException("Error de connexió amb $url: $error");
        }
        if ($status >= 400) {
            throw new \RuntimeException("Resposta HTTP $status de " . (string) parse_url($url, PHP_URL_HOST));
        }
        return (string) $response;
    }
}
