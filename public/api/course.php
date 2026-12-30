<?php
declare(strict_types=1);

/**
 * Single course endpoint (see docs/API.md).
 *   GET    /api/course.php?slug=...            one course + lesson titles
 *   PUT    /api/course.php?id=...              update (owner/admin)
 *   DELETE /api/course.php?id=...              delete (owner/admin)
 *   POST   /api/course.php?id=...&action=publish|unpublish
 */
require dirname(__DIR__, 2) . '/src/bootstrap.php';

use StudyNest\Api;
use StudyNest\ApiException;
use StudyNest\CourseValidator;

Api::handle(function () use ($auth, $courses) {
    $method = $_SERVER['REQUEST_METHOD'];

    if ($method === 'GET') {
        $slugRaw = $_GET['slug'] ?? '';
        $slug = is_string($slugRaw) && strlen($slugRaw) <= 120 ? trim($slugRaw) : '';
        $course = $slug !== '' ? $courses->findBySlug($slug) : null;
        $user = $auth->user();
        // Drafts are invisible to guests/students: answer 404, not 403,
        // so a draft's existence is not revealed.
        if ($course === null || !Api::canView($course, $user)) {
            throw new ApiException(404, 'not_found', 'Course not found.');
        }
        $enrolled = $user !== null && $courses->isEnrolled((int) $user['id'], $course['id']);
        $fullAccess = $enrolled
            || ($user !== null && ($user['role'] === 'admin'
                || (int) $course['instructor_id'] === (int) $user['id']));
        $lessons = $courses->lessonsForCourse($course['id']);
        if (!$fullAccess) {
            // Non-enrolled viewers only see lesson titles.
            $lessons = array_map(fn ($l) => [
                'id' => $l['id'],
                'title' => $l['title'],
                'sort_order' => $l['sort_order'],
            ], $lessons);
        }
        $course['lessons'] = $lessons;
        Api::send($course);
    }

    if (in_array($method, ['PUT', 'PATCH', 'DELETE', 'POST'], true)) {
        $user = Api::requireWriter($auth);
        $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
        $course = $id ? $courses->findById($id) : null;
        if ($course === null) {
            throw new ApiException(404, 'not_found', 'Course not found.');
        }
        Api::requireOwnership($user, $course);

        if ($method === 'DELETE') {
            $courses->delete($course['id']);
            Api::send(['deleted' => true, 'id' => $course['id']]);
        }

        if ($method === 'POST') {
            $actionRaw = $_GET['action'] ?? '';
            $action = is_string($actionRaw) ? $actionRaw : '';
            if (!in_array($action, ['publish', 'unpublish'], true)) {
                throw new ApiException(400, 'invalid_action', 'Action must be publish or unpublish.');
            }
            Api::send($courses->setStatus(
                $course['id'],
                $action === 'publish' ? 'published' : 'draft'
            ));
        }

        // PUT/PATCH update; omitted fields keep their current values.
        [$errors, $data] = CourseValidator::course(Api::body(), $course);
        if ($errors !== []) {
            throw new ApiException(400, 'validation_failed', 'Please fix the highlighted fields.', $errors);
        }
        Api::send($courses->update($course['id'], $data));
    }

    throw new ApiException(405, 'method_not_allowed', 'Method not allowed on this endpoint.');
});
