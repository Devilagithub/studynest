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
echo "Migrations applied (users, courses, lessons, enrollments, login_attempts).\n";

if (in_array('--seed', $args, true)) {
    require __DIR__ . '/seed.php';
    seed($pdo);
}
