<?php
declare(strict_types=1);

namespace StudyNest;

use PDO;

/** Single place that opens the database connection. */
final class Database
{
    private static ?PDO $pdo = null;

    public static function path(): string
    {
        $env = getenv('DATABASE_PATH');
        if ($env !== false && $env !== '') {
            return str_starts_with($env, '/') ? $env : dirname(__DIR__) . '/' . $env;
        }
        return dirname(__DIR__) . '/storage/studynest.sqlite';
    }

    public static function connection(): PDO
    {
        if (self::$pdo === null) {
            $path = self::path();
            $dir = dirname($path);
            if (!is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
            self::$pdo = new PDO('sqlite:' . $path, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            // SQLite enforces foreign keys only when asked, per connection.
            self::$pdo->exec('PRAGMA foreign_keys = ON');
        }
        return self::$pdo;
    }
}
