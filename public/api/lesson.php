<?php
declare(strict_types=1);

/**
 * Single lesson endpoint (see docs/API.md).
 *   PUT    /api/lesson.php?id=...   edit a lesson (course owner/admin)
 *   DELETE /api/lesson.php?id=...   delete a lesson (course owner/admin)
 */
require dirname(__DIR__, 2) . '/src/bootstrap.php';

use StudyNest\Api;
use StudyNest\ApiException;
use StudyNest\CourseValidator;

Api::handle(function () use ($auth, $courses) {
    $method = $_SERVER['REQUEST_METHOD'];

    if (in_array($method, ['PUT', 'PATCH', 'DELETE'], true)) {
        $user = Api::requireWriter($auth);
        $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
        $lesson = $id ? $courses->findLesson($id) : null;
        if ($lesson === null) {
            throw new ApiException(404, 'not_found', 'Lesson not found.');
        }
        $course = $courses->findById($lesson['course_id']);
        Api::requireOwnership($user, $course);

        if ($method === 'DELETE') {
            $courses->deleteLesson($lesson['id']);
            Api::send(['deleted' => true, 'id' => $lesson['id']]);
        }

        [$errors, $data] = CourseValidator::lesson(Api::body(), $lesson);
        if ($errors !== []) {
            throw new ApiException(400, 'validation_failed', 'Please fix the highlighted fields.', $errors);
        }
        Api::send($courses->updateLesson($lesson['id'], $data));
    }

    throw new ApiException(400, 'method_not_allowed', 'Method not allowed on this endpoint.');
});
