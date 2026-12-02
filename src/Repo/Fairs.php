<?php
declare(strict_types=1);

namespace App\Repo;

use App\Db;

/** Fires: cada fira agrupa un formulari per àmbit i té una pàgina pública (/fira/{slug}) per triar-ne un. */
final class Fairs
{
    public static function all(): array
    {
        $rows = Db::pdo()->query(
            "SELECT fa.*,
                (SELECT COUNT(*) FROM forms f WHERE f.fair_id = fa.id) AS forms,
                (SELECT COUNT(*) FROM submissions s JOIN forms f ON f.id = s.form_id WHERE f.fair_id = fa.id) AS total,
                (SELECT COUNT(*) FROM submissions s JOIN forms f ON f.id = s.form_id WHERE f.fair_id = fa.id AND s.status <> 'sent') AS failed
             FROM fairs fa ORDER BY fa.is_active DESC, fa.created_at DESC"
        )->fetchAll();
        return array_map([self::class, 'hydrate'], $rows);
    }

    public static function find(int $id): ?array
    {
        $st = Db::pdo()->prepare('SELECT * FROM fairs WHERE id = ?');
        $st->execute([$id]);
        $row = $st->fetch();
        return $row ? self::hydrate($row) : null;
    }

    public static function findBySlug(string $slug): ?array
    {
        $st = Db::pdo()->prepare('SELECT * FROM fairs WHERE slug = ?');
        $st->execute([$slug]);
        $row = $st->fetch();
        return $row ? self::hydrate($row) : null;
    }

    public static function slugExists(string $slug): bool
    {
        $st = Db::pdo()->prepare('SELECT COUNT(*) FROM fairs WHERE slug = ?');
        $st->execute([$slug]);
        return (int) $st->fetchColumn() > 0;
    }

    public static function create(string $name, string $slug, string $user): int
    {
        $pdo = Db::pdo();
        $pdo->prepare(
            'INSERT INTO fairs (slug, name, is_active, created_by, updated_by, created_at, updated_at) VALUES (?, ?, 1, ?, ?, ?, ?)'
        )->execute([$slug, $name, $user, $user, now(), now()]);
        return (int) $pdo->lastInsertId();
    }

    public static function setActive(int $id, bool $active, string $user): void
    {
        Db::pdo()->prepare('UPDATE fairs SET is_active = ?, updated_by = ?, updated_at = ? WHERE id = ?')
            ->execute([$active ? 1 : 0, $user, now(), $id]);
    }

    private static function hydrate(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['is_active'] = (bool) $row['is_active'];
        return $row;
    }
}
