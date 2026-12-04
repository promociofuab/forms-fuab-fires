<?php
declare(strict_types=1);

namespace App\Repo;

use App\Db;

final class Submissions
{
    /** 'invalid': enviament fet sense connexió que no ha passat la validació en arribar; no es reintenta sol. */
    public const STATUSES = ['pending' => 'Pendent', 'sent' => 'A Odoo', 'error' => 'Error', 'invalid' => 'Dades no vàlides'];

    public static function create(int $formId, array $data, array $meta, string $ipHash, ?string $clientUid = null): int
    {
        $pdo = Db::pdo();
        $pdo->prepare(
            'INSERT INTO submissions (form_id, data_json, meta_json, ip_hash, status, client_uid, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $formId,
            json_encode($data, JSON_UNESCAPED_UNICODE),
            json_encode($meta, JSON_UNESCAPED_UNICODE),
            $ipHash,
            'pending',
            $clientUid,
            now(),
            now(),
        ]);
        return (int) $pdo->lastInsertId();
    }

    /** Enviament amb l'identificador generat al navegador, si ja s'ha rebut. */
    public static function idByClientUid(string $clientUid): ?int
    {
        $st = Db::pdo()->prepare('SELECT id FROM submissions WHERE client_uid = ?');
        $st->execute([$clientUid]);
        $id = $st->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    public static function markInvalid(int $id, string $error): void
    {
        Db::pdo()->prepare("UPDATE submissions SET status = 'invalid', error = ?, updated_at = ? WHERE id = ?")
            ->execute([mb_substr($error, 0, 2000), now(), $id]);
    }

    public static function find(int $id): ?array
    {
        $st = Db::pdo()->prepare(
            'SELECT s.*, f.title AS form_title, f.slug AS form_slug
             FROM submissions s JOIN forms f ON f.id = s.form_id WHERE s.id = ?'
        );
        $st->execute([$id]);
        $row = $st->fetch();
        return $row ? self::hydrate($row) : null;
    }

    /** @return array{rows: list<array>, total: int} */
    public static function search(?int $formId, ?string $status, int $limit, int $offset, ?int $fairId = null): array
    {
        $where = [];
        $params = [];
        if ($fairId) {
            $where[] = 'f.fair_id = ?';
            $params[] = $fairId;
        }
        if ($formId) {
            $where[] = 's.form_id = ?';
            $params[] = $formId;
        }
        if ($status !== null && isset(self::STATUSES[$status])) {
            $where[] = 's.status = ?';
            $params[] = $status;
        }
        $sqlWhere = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $pdo = Db::pdo();

        $st = $pdo->prepare("SELECT COUNT(*) FROM submissions s JOIN forms f ON f.id = s.form_id $sqlWhere");
        $st->execute($params);
        $total = (int) $st->fetchColumn();

        $st = $pdo->prepare(
            "SELECT s.*, f.title AS form_title, f.slug AS form_slug
             FROM submissions s JOIN forms f ON f.id = s.form_id
             $sqlWhere ORDER BY s.id DESC LIMIT " . (int) $limit . ' OFFSET ' . (int) $offset
        );
        $st->execute($params);
        return ['rows' => array_map([self::class, 'hydrate'], $st->fetchAll()), 'total' => $total];
    }

    /** Enviaments pendents o amb error, per reintentar-los (els de dades no vàlides, no: cal revisar-los). */
    public static function retryable(int $maxAttempts): array
    {
        $st = Db::pdo()->prepare(
            "SELECT id FROM submissions WHERE status IN ('pending', 'error') AND attempts < ? ORDER BY id"
        );
        $st->execute([$maxAttempts]);
        return array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN));
    }

    public static function countRecent(int $formId, string $ipHash, int $seconds): int
    {
        $st = Db::pdo()->prepare('SELECT COUNT(*) FROM submissions WHERE form_id = ? AND ip_hash = ? AND created_at >= ?');
        $st->execute([$formId, $ipHash, date('Y-m-d H:i:s', time() - $seconds)]);
        return (int) $st->fetchColumn();
    }

    /** @param string $action 'created' | 'updated' */
    public static function markSent(int $id, string $env, int $odooId, string $action, string $model = 'res.partner'): void
    {
        Db::pdo()->prepare(
            "UPDATE submissions SET status = 'sent', odoo_env = ?, odoo_model = ?, odoo_id = ?, odoo_action = ?,
             error = NULL, attempts = attempts + 1, updated_at = ? WHERE id = ?"
        )->execute([$env, $model, $odooId, $action, now(), $id]);
    }

    /** Resum curt de l'enviament per als llistats: els primers valors de text (nom, cognoms, correu…). */
    public static function summary(array $row): string
    {
        $parts = [];
        foreach ($row['data'] as $value) {
            if (is_string($value) && $value !== '' && mb_strlen($value) < 80) {
                $parts[] = $value;
            }
            if (count($parts) >= 3) {
                break;
            }
        }
        return implode(' · ', $parts);
    }

    /** Text curt del registre d'Odoo associat, p. ex. "Contacte #123 (creat)". */
    public static function odooLabel(array $row): ?string
    {
        if (!empty($row['odoo_id'])) {
            $action = ['created' => 'creat', 'updated' => 'actualitzat'][$row['odoo_action'] ?? ''] ?? '';
            return 'Contacte #' . (int) $row['odoo_id'] . ($action !== '' ? " ($action)" : '');
        }
        if (!empty($row['lead_id'])) {
            return 'Lead #' . (int) $row['lead_id'];
        }
        return null;
    }

    public static function markError(int $id, string $env, string $error): void
    {
        Db::pdo()->prepare(
            "UPDATE submissions SET status = 'error', odoo_env = ?, error = ?,
             attempts = attempts + 1, updated_at = ? WHERE id = ?"
        )->execute([$env, mb_substr($error, 0, 2000), now(), $id]);
    }

    public static function countByForm(int $formId): int
    {
        $st = Db::pdo()->prepare('SELECT COUNT(*) FROM submissions WHERE form_id = ?');
        $st->execute([$formId]);
        return (int) $st->fetchColumn();
    }

    private static function hydrate(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['form_id'] = (int) $row['form_id'];
        $row['data'] = json_decode((string) $row['data_json'], true) ?: [];
        $row['meta'] = json_decode((string) ($row['meta_json'] ?? ''), true) ?: [];
        unset($row['data_json'], $row['meta_json']);
        return $row;
    }
}
