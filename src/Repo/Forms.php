<?php
declare(strict_types=1);

namespace App\Repo;

use App\Db;

final class Forms
{
    public static function all(): array
    {
        $rows = Db::pdo()->query(
            "SELECT f.*,
                (SELECT COUNT(*) FROM submissions s WHERE s.form_id = f.id) AS total,
                (SELECT COUNT(*) FROM submissions s WHERE s.form_id = f.id AND s.status <> 'sent') AS failed,
                (SELECT MAX(created_at) FROM submissions s WHERE s.form_id = f.id) AS last_at
             FROM forms f ORDER BY f.is_active DESC, f.updated_at DESC"
        )->fetchAll();
        return array_map([self::class, 'hydrate'], $rows);
    }

    public static function find(int $id): ?array
    {
        $st = Db::pdo()->prepare('SELECT * FROM forms WHERE id = ?');
        $st->execute([$id]);
        $row = $st->fetch();
        return $row ? self::hydrate($row) : null;
    }

    public static function findBySlug(string $slug): ?array
    {
        $st = Db::pdo()->prepare('SELECT * FROM forms WHERE slug = ?');
        $st->execute([$slug]);
        $row = $st->fetch();
        return $row ? self::hydrate($row) : null;
    }

    public static function slugExists(string $slug, ?int $exceptId = null): bool
    {
        $st = Db::pdo()->prepare('SELECT COUNT(*) FROM forms WHERE slug = ? AND id <> ?');
        $st->execute([$slug, $exceptId ?? 0]);
        return (int) $st->fetchColumn() > 0;
    }

    public static function save(array $form, ?int $id, string $user): int
    {
        $cols = [
            'slug' => $form['slug'],
            'title' => $form['title'],
            'intro' => $form['intro'],
            'submit_label' => $form['submit_label'],
            'success_message' => $form['success_message'],
            'redirect_url' => $form['redirect_url'],
            'accent_color' => $form['accent_color'],
            'is_active' => $form['is_active'] ? 1 : 0,
            'fields_json' => json_encode($form['fields'], JSON_UNESCAPED_UNICODE),
            'odoo_json' => json_encode($form['odoo'], JSON_UNESCAPED_UNICODE),
            'updated_by' => $user,
            'updated_at' => now(),
        ];
        $pdo = Db::pdo();
        if ($id === null) {
            $cols['created_by'] = $user;
            $cols['created_at'] = now();
            $names = array_keys($cols);
            $st = $pdo->prepare(sprintf(
                'INSERT INTO forms (%s) VALUES (%s)',
                implode(', ', $names),
                implode(', ', array_map(static fn ($n) => ":$n", $names))
            ));
            $st->execute($cols);
            return (int) $pdo->lastInsertId();
        }
        $set = implode(', ', array_map(static fn ($n) => "$n = :$n", array_keys($cols)));
        $st = $pdo->prepare("UPDATE forms SET $set WHERE id = :id");
        $st->execute($cols + ['id' => $id]);
        return $id;
    }

    public static function delete(int $id): void
    {
        Db::pdo()->prepare('DELETE FROM forms WHERE id = ?')->execute([$id]);
    }

    private static function hydrate(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['is_active'] = (bool) $row['is_active'];
        $row['fields'] = json_decode((string) $row['fields_json'], true) ?: [];
        $row['odoo'] = json_decode((string) $row['odoo_json'], true) ?: [];
        unset($row['fields_json'], $row['odoo_json']);
        return $row;
    }
}
