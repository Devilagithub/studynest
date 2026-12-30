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
        $scope = $_GET['scope'] ?? '';
        if (!is_string($scope) || !in_array($scope, ['', 'mine'], true)) {
            throw new ApiException(400, 'validation_failed', 'Please fix the highlighted fields.',
                ['scope' => 'Scope must be empty or mine.']);
        }
        if ($scope === 'mine') {
            $user = Api::requireWriter($auth);
            $list = $user['role'] === 'admin'
                ? $courses->allForAdmin()
                : $courses->forInstructor((int) $user['id']);
            Api::send($list);
        }
        $q = $_GET['q'] ?? ''; $category = $_GET['category'] ?? '';
        $level = $_GET['level'] ?? ''; $sort = $_GET['sort'] ?? 'newest';
        $page = $_GET['page'] ?? '1';
        $bad = [];
        if (!is_string($q) || mb_strlen($q) > 100) { $bad['q'] = 'Search must be 100 characters or fewer.'; }
        if (!is_string($category) || mb_strlen($category) > 60) { $bad['category'] = 'Category is too long.'; }
        if (!is_string($level) || !in_array($level, ['', 'Beginner', 'Intermediate', 'Advanced'], true)) {
            $bad['level'] = 'Level must be Beginner, Intermediate, or Advanced.';
        }
        if (!is_string($sort) || !in_array($sort, ['newest', 'price_asc', 'price_desc', 'title_asc'], true)) {
            $bad['sort'] = 'Sort is not supported.';
        }
        if (!is_string($page) || filter_var($page, FILTER_VALIDATE_INT) === false
            || (int) $page < 1 || (int) $page > 10000) { $bad['page'] = 'Page must be a positive whole number.'; }
        if ($bad !== []) {
            throw new ApiException(400, 'validation_failed', 'Please fix the highlighted fields.', $bad);
        }
        $result = $courses->searchPublished([
            'q' => $q, 'category' => $category, 'level' => $level,
            'sort' => $sort, 'page' => (int) $page, 'per_page' => 9,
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

    throw new ApiException(405, 'method_not_allowed', 'Method not allowed on this endpoint.');
});
