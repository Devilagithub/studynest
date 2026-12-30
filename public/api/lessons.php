<?php
declare(strict_types=1);

/**
 * Lesson collection endpoint (see docs/API.md).
 *   GET  /api/lessons.php?course_id=...   lessons of a course
 *   POST /api/lessons.php?course_id=...   add a lesson (owner/admin)
 *   PUT  /api/lessons.php?course_id=...   reorder: {"order": [lessonIds]}
 */
require dirname(__DIR__, 2) . '/src/bootstrap.php';

use StudyNest\Api;
use StudyNest\ApiException;
use StudyNest\CourseValidator;

Api::handle(function () use ($auth, $courses) {
    $method = $_SERVER['REQUEST_METHOD'];
    $courseId = filter_input(INPUT_GET, 'course_id', FILTER_VALIDATE_INT);
    $course = $courseId ? $courses->findById($courseId) : null;

    if ($method === 'GET') {
        $user = $auth->user();
        // Lessons of an unpublished course are hidden from students/guests.
        if ($course === null || !Api::canView($course, $user)) {
            throw new ApiException(404, 'not_found', 'Course not found.');
        }
        $enrolled = $user !== null && $courses->isEnrolled((int) $user['id'], $course['id']);
        $fullAccess = $enrolled
            || ($user !== null && ($user['role'] === 'admin'
                || (int) $course['instructor_id'] === (int) $user['id']));
        $lessons = $courses->lessonsForCourse($course['id']);
        if (!$fullAccess) {
            $lessons = array_map(fn ($l) => [
                'id' => $l['id'],
                'course_id' => $l['course_id'],
                'title' => $l['title'],
                'sort_order' => $l['sort_order'],
            ], $lessons);
        }
        Api::send($lessons);
    }

    if (in_array($method, ['POST', 'PUT'], true)) {
        $user = Api::requireWriter($auth);
        if ($course === null) {
            throw new ApiException(404, 'not_found', 'Course not found.');
        }
        Api::requireOwnership($user, $course);

        if ($method === 'POST') {
            [$errors, $data] = CourseValidator::lesson(Api::body());
            if ($errors !== []) {
                throw new ApiException(400, 'validation_failed', 'Please fix the highlighted fields.', $errors);
            }
            Api::send($courses->createLesson($course['id'], $data), 201);
        }

        // PUT reorder: body must list every lesson id of the course once.
        $body = Api::body();
        $order = $body['order'] ?? null;
        $existingIds = array_column($courses->lessonsForCourse($course['id']), 'id');
        $orderIds = is_array($order) && count($order) <= 1000
            ? array_map(fn ($v) => is_int($v) || (is_string($v) && ctype_digit($v)) ? (int) $v : -1, $order) : [];
        $sortedExisting = $existingIds;
        $sortedOrder = $orderIds;
        sort($sortedExisting);
        sort($sortedOrder);
        if (!is_array($order) || $sortedOrder !== $sortedExisting) {
            throw new ApiException(
                400,
                'validation_failed',
                'Order must list every lesson id of this course exactly once.',
                ['order' => 'Order must list every lesson id of this course exactly once.']
            );
        }
        Api::send($courses->reorderLessons($course['id'], $orderIds));
    }

    throw new ApiException(405, 'method_not_allowed', 'Method not allowed on this endpoint.');
});
