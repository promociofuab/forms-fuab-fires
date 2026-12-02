<?php
declare(strict_types=1);

namespace App;

/**
 * Client CAS (protocol 3.0) per a l'SSO de la UAB (https://sso.uab.cat/cas).
 * Equivalent al flux de phpCAS: redirecció a /login i validació del ticket a /p3/serviceValidate.
 */
final class Cas
{
    private const NS = 'http://www.yale.edu/tp/cas';

    public function __construct(private readonly string $baseUrl)
    {
    }

    public static function fromEnv(): self
    {
        return new self(rtrim(Env::get('CAS_BASE_URL', 'https://sso.uab.cat/cas'), '/'));
    }

    public function loginUrl(string $service): string
    {
        return $this->baseUrl . '/login?service=' . rawurlencode($service);
    }

    public function logoutUrl(string $service): string
    {
        return $this->baseUrl . '/logout?service=' . rawurlencode($service);
    }

    /**
     * Valida un service ticket contra el servidor CAS.
     *
     * @return array{user: string, attributes: array<string, list<string>>}
     */
    public function validate(string $ticket, string $service): array
    {
        $url = $this->baseUrl . '/p3/serviceValidate?service=' . rawurlencode($service)
            . '&ticket=' . rawurlencode($ticket);
        $xml = Http::get($url);

        $doc = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $doc->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS);
        libxml_use_internal_errors($previous);
        if (!$loaded) {
            throw new \RuntimeException('Resposta del CAS no vàlida.');
        }

        $success = $doc->getElementsByTagNameNS(self::NS, 'authenticationSuccess')->item(0);
        if ($success === null) {
            $failure = $doc->getElementsByTagNameNS(self::NS, 'authenticationFailure')->item(0);
            $code = $failure instanceof \DOMElement ? $failure->getAttribute('code') : 'UNKNOWN';
            $msg = $failure ? trim($failure->textContent) : '';
            throw new \RuntimeException("El CAS ha rebutjat el ticket ($code) $msg");
        }

        $userNode = $doc->getElementsByTagNameNS(self::NS, 'user')->item(0);
        $user = $userNode ? trim($userNode->textContent) : '';
        if ($user === '') {
            throw new \RuntimeException('El CAS no ha retornat cap usuari.');
        }

        $attributes = [];
        $attrNode = $doc->getElementsByTagNameNS(self::NS, 'attributes')->item(0);
        if ($attrNode !== null) {
            foreach ($attrNode->childNodes as $child) {
                if ($child instanceof \DOMElement) {
                    $attributes[$child->localName][] = trim($child->textContent);
                }
            }
        }

        return ['user' => $user, 'attributes' => $attributes];
    }
}
