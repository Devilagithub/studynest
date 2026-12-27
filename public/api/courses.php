<?php
declare(strict_types=1);

/**
 * Course collection endpoint (see docs/API.md).
 *   GET  /api/courses.php            published courses (guests + students)
 *   GET  /api/courses.php?scope=mine own courses, drafts included
 *                                    (instructor; admin sees all)
 *   POST /api/courses.php            create a course (instructor/admin)
 */
require dirname(__DIR__, 2) . '/src/bootstrap.php';

use StudyNest\Api;
use StudyNest\ApiException;
use StudyNest\CourseValidator;

Api::handle(function () use ($auth, $courses) {
    $method = $_SERVER['REQUEST_METHOD'];

    if ($method === 'GET') {
        if (($_GET['scope'] ?? '') === 'mine') {
            $user = Api::requireWriter($auth);
            $list = $user['role'] === 'admin'
                ? $courses->allForAdmin()
                : $courses->forInstructor((int) $user['id']);
            Api::send($list);
        }
        $result = $courses->searchPublished([
            'q' => $_GET['q'] ?? '', 'category' => $_GET['category'] ?? '',
            'level' => $_GET['level'] ?? '', 'sort' => $_GET['sort'] ?? 'newest',
            'page' => $_GET['page'] ?? 1, 'per_page' => 9,
        ]);
        $data = $result['data']; unset($result['data']);
        Api::send($data, 200, $result);
    }

    if ($method === 'POST') {
        $user = Api::requireWriter($auth);
        [$errors, $data] = CourseValidator::course(Api::body());
        if ($errors !== []) {
            throw new ApiException(400, 'validation_failed', 'Please fix the highlighted fields.', $errors);
        }
        $data['slug'] = CourseValidator::slug($data['title'], $courses);
        // Admin-created courses are owned by the admin account.
        Api::send($courses->create($data, (int) $user['id']), 201);
    }

    throw new ApiException(400, 'method_not_allowed', 'Method not allowed on this endpoint.');
});
