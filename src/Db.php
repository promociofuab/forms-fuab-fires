<?php
declare(strict_types=1);

namespace App;

use PDO;

final class Db
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }
        $dsn = Env::get('DB_DSN');
        if ($dsn === null) {
            $dir = APP_ROOT . '/data';
            if (!is_dir($dir)) {
                mkdir($dir, 0770, true);
            }
            $dsn = 'sqlite:' . $dir . '/app.sqlite';
        }
        $pdo = new PDO($dsn, Env::get('DB_USER'), Env::get('DB_PASSWORD'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        if (self::isSqlite($pdo)) {
            $pdo->exec('PRAGMA foreign_keys = ON');
            $pdo->exec('PRAGMA journal_mode = WAL');
            $pdo->exec('PRAGMA busy_timeout = 5000');
        }
        self::migrate($pdo);
        return self::$pdo = $pdo;
    }

    private static function isSqlite(PDO $pdo): bool
    {
        return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    }

    private static function addColumn(PDO $pdo, string $table, string $column, string $definition): void
    {
        $columns = self::isSqlite($pdo)
            ? array_column($pdo->query("PRAGMA table_info($table)")->fetchAll(), 'name')
            : array_column($pdo->query("SHOW COLUMNS FROM $table")->fetchAll(), 'Field');
        if (!in_array($column, $columns, true)) {
            $pdo->exec("ALTER TABLE $table ADD COLUMN $column $definition");
        }
    }

    private static function migrate(PDO $pdo): void
    {
        if (self::isSqlite($pdo)) {
            $pk = 'INTEGER PRIMARY KEY AUTOINCREMENT';
            $str = 'TEXT';
            $text = 'TEXT';
            $dt = 'TEXT';
            $suffix = '';
        } else {
            $pk = 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY';
            $str = 'VARCHAR(190)';
            $text = 'LONGTEXT';
            $dt = 'DATETIME';
            $suffix = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
        }
        $fk = self::isSqlite($pdo) ? 'INTEGER' : 'INT UNSIGNED';

        $pdo->exec("CREATE TABLE IF NOT EXISTS forms (
            id $pk,
            slug $str NOT NULL UNIQUE,
            title $str NOT NULL,
            intro $text,
            submit_label $str,
            success_message $text,
            redirect_url $text,
            accent_color $str,
            is_active INTEGER NOT NULL DEFAULT 1,
            fields_json $text NOT NULL,
            odoo_json $text NOT NULL,
            created_by $str,
            updated_by $str,
            created_at $dt,
            updated_at $dt
        )$suffix");

        $pdo->exec("CREATE TABLE IF NOT EXISTS submissions (
            id $pk,
            form_id $fk NOT NULL,
            data_json $text NOT NULL,
            meta_json $text,
            ip_hash $str,
            status $str NOT NULL DEFAULT 'pending',
            odoo_env $str,
            lead_id INTEGER,
            error $text,
            attempts INTEGER NOT NULL DEFAULT 0,
            created_at $dt,
            updated_at $dt,
            FOREIGN KEY (form_id) REFERENCES forms(id)
        )$suffix");

        // v0.2: destinació a contactes (res.partner). lead_id es manté per als enviaments antics.
        self::addColumn($pdo, 'submissions', 'odoo_model', $str);
        self::addColumn($pdo, 'submissions', 'odoo_id', 'INTEGER');
        self::addColumn($pdo, 'submissions', 'odoo_action', $str);

        // Fires: agrupen els formularis (un per àmbit) i tenen una pàgina pública per triar-ne un
        $pdo->exec("CREATE TABLE IF NOT EXISTS fairs (
            id $pk,
            slug $str NOT NULL UNIQUE,
            name $str NOT NULL,
            is_active INTEGER NOT NULL DEFAULT 1,
            created_by $str,
            updated_by $str,
            created_at $dt,
            updated_at $dt
        )$suffix");
        self::addColumn($pdo, 'forms', 'fair_id', $fk);

        // v1.1: identificador generat al navegador, per no duplicar els enviaments fets sense connexió
        self::addColumn($pdo, 'submissions', 'client_uid', $str);

        foreach ([
            'idx_submissions_form' => 'submissions (form_id, created_at)',
            'idx_submissions_ip' => 'submissions (ip_hash, created_at)',
            'idx_submissions_status' => 'submissions (status)',
        ] as $name => $def) {
            try {
                $pdo->exec(self::isSqlite($pdo)
                    ? "CREATE INDEX IF NOT EXISTS $name ON $def"
                    : "CREATE INDEX $name ON $def");
            } catch (\PDOException) {
                // MySQL: l'índex ja existeix
            }
        }
        try {
            $pdo->exec(self::isSqlite($pdo)
                ? 'CREATE UNIQUE INDEX IF NOT EXISTS idx_submissions_client_uid ON submissions (client_uid)'
                : 'CREATE UNIQUE INDEX idx_submissions_client_uid ON submissions (client_uid)');
        } catch (\PDOException) {
            // MySQL: l'índex ja existeix
        }
    }
}
