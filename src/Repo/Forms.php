<?php
declare(strict_types=1);

namespace App\Repo;

use App\Db;

final class Forms
{
    private const SELECT_WITH_STATS = "SELECT f.*, fa.name AS fair_name, fa.slug AS fair_slug,
                (SELECT COUNT(*) FROM submissions s WHERE s.form_id = f.id) AS total,
                (SELECT COUNT(*) FROM submissions s WHERE s.form_id = f.id AND s.status <> 'sent') AS failed,
                (SELECT MAX(created_at) FROM submissions s WHERE s.form_id = f.id) AS last_at
             FROM forms f LEFT JOIN fairs fa ON fa.id = f.fair_id";

    /** Adreça lliure a partir de $base (afegeix -2, -3… si ja existeix). */
    public static function freeSlug(string $base): string
    {
        $slug = $base;
        for ($i = 2; self::slugExists($slug); $i++) {
            $slug = "$base-$i";
        }
        return $slug;
    }

    public static function all(): array
    {
        $rows = Db::pdo()->query(
            self::SELECT_WITH_STATS . ' ORDER BY f.is_active DESC, f.updated_at DESC'
        )->fetchAll();
        return array_map([self::class, 'hydrate'], $rows);
    }

    /** Formularis d'una fira, en l'ordre en què es van crear. */
    public static function byFair(int $fairId, bool $onlyActive = false): array
    {
        $st = Db::pdo()->prepare(self::SELECT_WITH_STATS . ' WHERE f.fair_id = ?' . ($onlyActive ? ' AND f.is_active = 1' : '') . ' ORDER BY f.id');
        $st->execute([$fairId]);
        return array_map([self::class, 'hydrate'], $st->fetchAll());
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
        // La fira només s'assigna en crear el formulari des d'una fira; l'editor no la canvia
        if (array_key_exists('fair_id', $form)) {
            $cols['fair_id'] = $form['fair_id'];
        }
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
        $row['fair_id'] = isset($row['fair_id']) ? (int) $row['fair_id'] : null;
        $row['fields'] = json_decode((string) $row['fields_json'], true) ?: [];
        $row['odoo'] = json_decode((string) $row['odoo_json'], true) ?: [];
        unset($row['fields_json'], $row['odoo_json']);
        return $row;
    }
}
