<?php
declare(strict_types=1);

namespace App;

/** Client JSON-RPC per a Odoo 15–18 (autenticació amb usuari + clau API). */
final class OdooClient
{
    private ?int $uid = null;

    public function __construct(
        public readonly string $env,
        public readonly string $url,
        public readonly string $db,
        public readonly string $login,
        private readonly string $apiKey,
    ) {
    }

    /** Entorn actiu segons ODOO_ENV: "pre" (per defecte) o "pro". */
    public static function envName(): string
    {
        return strtolower(Env::get('ODOO_ENV', 'pre')) === 'pro' ? 'pro' : 'pre';
    }

    public static function fromEnv(): self
    {
        $env = self::envName();
        $sfx = $env === 'pro' ? '' : '_PRE';
        return new self(
            $env,
            rtrim(Env::require('ODOO_URL' . $sfx), '/'),
            Env::require('ODOO_DB' . $sfx),
            Env::get('ODOO_LOGIN' . $sfx) ?? Env::require('ODOO_LOGIN'),
            Env::require('ODOO_API_KEY' . $sfx),
        );
    }

    public function version(): array
    {
        return (array) $this->call('common', 'version', []);
    }

    public function uid(): int
    {
        if ($this->uid !== null) {
            return $this->uid;
        }
        $uid = $this->call('common', 'authenticate', [$this->db, $this->login, $this->apiKey, new \stdClass()]);
        if (!is_int($uid) || $uid <= 0) {
            throw new OdooException("Odoo ha rebutjat l'autenticació de {$this->login} (revisa la base de dades i la clau API).");
        }
        return $this->uid = $uid;
    }

    public function executeKw(string $model, string $method, array $args = [], array $kwargs = []): mixed
    {
        return $this->call('object', 'execute_kw', [
            $this->db, $this->uid(), $this->apiKey, $model, $method, $args,
            $kwargs === [] ? new \stdClass() : $kwargs,
        ]);
    }

    public function searchRead(string $model, array $domain = [], array $fields = ['id', 'name'], int $limit = 0, string $order = 'name'): array
    {
        return (array) $this->executeKw($model, 'search_read', [$domain], [
            'fields' => $fields, 'limit' => $limit, 'order' => $order,
        ]);
    }

    public function create(string $model, array $vals): int
    {
        $id = $this->executeKw($model, 'create', [$vals]);
        if (is_array($id)) { // Odoo 17+ pot retornar una llista si rep una llista
            $id = $id[0] ?? null;
        }
        if (!is_int($id)) {
            throw new OdooException("Odoo no ha retornat l'identificador del registre creat.");
        }
        return $id;
    }

    public function write(string $model, array $ids, array $vals): bool
    {
        return (bool) $this->executeKw($model, 'write', [$ids, $vals]);
    }

    public function fieldsGet(string $model): array
    {
        return (array) $this->executeKw($model, 'fields_get', [], ['attributes' => ['string', 'type', 'readonly', 'required']]);
    }

    private function call(string $service, string $method, array $args): mixed
    {
        $raw = Http::postJson($this->url . '/jsonrpc', [
            'jsonrpc' => '2.0',
            'method' => 'call',
            'params' => ['service' => $service, 'method' => $method, 'args' => $args],
            'id' => random_int(1, PHP_INT_MAX),
        ]);
        $response = json_decode($raw, true);
        if (!is_array($response)) {
            throw new OdooException('Resposta no vàlida d\'Odoo.');
        }
        if (isset($response['error'])) {
            $err = $response['error'];
            $msg = $err['data']['message'] ?? $err['message'] ?? 'Error desconegut';
            throw new OdooException('Odoo: ' . $msg);
        }
        return $response['result'] ?? null;
    }
}
