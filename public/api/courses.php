<?php
declare(strict_types=1);

/** GET /api/courses.php - JSON list of courses read live from the database. */
require dirname(__DIR__, 2) . '/src/Database.php';
require dirname(__DIR__, 2) . '/src/CourseRepository.php';

use StudyNest\CourseRepository;
use StudyNest\Database;

header('Content-Type: application/json');

try {
    $repo = new CourseRepository(Database::connection());
    echo json_encode(['courses' => $repo->allWithInstructor()], JSON_PRETTY_PRINT);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Could not load courses. Run: php database/migrate.php --seed']);
}
