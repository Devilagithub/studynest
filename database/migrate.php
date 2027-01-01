<?php
declare(strict_types=1);

/**
 * Run migrations, optionally with seed data.
 * Usage: php database/migrate.php [--seed] [--fresh]
 *   --seed   also insert the sample data from database/seed.php
 *   --fresh  delete the existing database file first
 */
require dirname(__DIR__) . '/src/Database.php';

use StudyNest\Database;

$args = $argv ?? [];
if (in_array('--fresh', $args, true) && file_exists(Database::path())) {
    unlink(Database::path());
    echo "Removed existing database.\n";
}

$pdo = Database::connection();
$pdo->exec(file_get_contents(__DIR__ . '/schema.sql'));

// Day 3 migration for databases created before courses had a status:
// existing courses were visible on the home page, so mark them published.
$columns = $pdo->query('PRAGMA table_info(courses)')->fetchAll(PDO::FETCH_COLUMN, 1);
if (!in_array('status', $columns, true)) {
    $pdo->exec("ALTER TABLE courses ADD COLUMN status TEXT NOT NULL DEFAULT 'draft'
                CHECK (status IN ('draft', 'published'))");
    $pdo->exec("UPDATE courses SET status = 'published'");
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_courses_status ON courses(status)');
}
// Day 6 migration: course cover image path (nullable, placeholder shown when empty).
if (!in_array('cover_image', $columns, true)) {
    $pdo->exec('ALTER TABLE courses ADD COLUMN cover_image TEXT');
}
echo "Migrations applied (users, courses, lessons, enrollments, lesson_completions, login_attempts, orders).\n";

if (in_array('--seed', $args, true)) {
    require __DIR__ . '/seed.php';
    seed($pdo);
}
