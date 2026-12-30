<?php
declare(strict_types=1);

/**
 * Lesson progress endpoint (Day 4, see README).
 *   POST /api/lesson-progress.php {lesson_id, completed: true|false}
 * Only an enrolled student may mark lessons; progress is recomputed as
 * completed / total lessons (0 lessons = 0%).
 */
require dirname(__DIR__, 2) . '/src/bootstrap.php';

use StudyNest\Api;
use StudyNest\ApiException;

Api::handle(function () use ($auth, $courses) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new ApiException(405, 'method_not_allowed', 'Method not allowed on this endpoint.');
    }
    $user = Api::requireUser($auth); // guests: 401
    $body = Api::body();
    $lessonId = filter_var($body['lesson_id'] ?? null, FILTER_VALIDATE_INT);
    $completedOk = array_key_exists('completed', $body)
        && (is_bool($body['completed']) || in_array($body['completed'], [0, 1, '0', '1'], true));
    if (!$lessonId || $lessonId < 1 || !$completedOk) {
        throw new ApiException(400, 'validation_failed', 'Please fix the highlighted fields.',
            ['lesson_id' => 'Lesson and completed are required.']);
    }
    $lesson = $courses->findLesson($lessonId);
    if ($lesson === null) {
        throw new ApiException(404, 'not_found', 'Lesson not found.');
    }
    if (!$courses->isEnrolled((int) $user['id'], $lesson['course_id'])) {
        throw new ApiException(403, 'forbidden', 'Enrol in this course first to track progress.');
    }
    Api::send($courses->setLessonComplete(
        (int) $user['id'], $lessonId, filter_var($body['completed'], FILTER_VALIDATE_BOOLEAN)
    ));
});
