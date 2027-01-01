<?php
declare(strict_types=1);

/**
 * Enrolment endpoint (Day 4, see README).
 *   GET    /api/enrollments.php                 my enrolled courses + progress
 *   POST   /api/enrollments.php {course_id}     enrol free course (paid: 402, use checkout)
 *   DELETE /api/enrollments.php?course_id=...   unenrol (progress is deleted)
 */
require dirname(__DIR__, 2) . '/src/bootstrap.php';

use StudyNest\Api;
use StudyNest\ApiException;

Api::handle(function () use ($auth, $courses, $checkout) {
    $method = $_SERVER['REQUEST_METHOD'];
    $user = Api::requireUser($auth); // guests: 401

    if ($method === 'GET') {
        Api::send($courses->myLearning((int) $user['id']));
    }

    if ($method === 'POST') {
        $courseId = filter_var(Api::body()['course_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$courseId || $courseId < 1) {
            throw new ApiException(400, 'validation_failed', 'Please fix the highlighted fields.',
                ['course_id' => 'Course is required.']);
        }
        $course = $courses->findById($courseId);
        // Drafts stay invisible (404), so enrolment in a draft is rejected
        // without revealing that the draft exists.
        if ($course === null || $course['status'] !== 'published') {
            throw new ApiException(404, 'not_found', 'Course not found.');
        }
        if ((int) $course['instructor_id'] === (int) $user['id']) {
            throw new ApiException(403, 'forbidden', 'You cannot enrol in your own course.');
        }
        if ($user['role'] !== 'student') {
            throw new ApiException(403, 'forbidden', 'Only students can enrol in courses.');
        }
        if ($courses->isEnrolled((int) $user['id'], $course['id'])) {
            throw new ApiException(409, 'already_enrolled', 'You are already enrolled in this course.');
        }
        if ((float) $course['price'] > 0) {
            // Paid courses enrol through checkout only (Day 8), so this
            // endpoint cannot bypass the order/payment step.
            throw new ApiException(402, 'payment_required',
                'This is a paid course. Enrol from the course page to open checkout.',
                ['course_id' => 'Checkout required for paid courses.']);
        }
        try {
            $checkout->enrolFree($user, $course);
        } catch (\PDOException) {
            // UNIQUE(student_id, course_id) is the final duplicate guard.
            throw new ApiException(409, 'already_enrolled', 'You are already enrolled in this course.');
        }
        Api::send([
            'course_id' => $course['id'], 'slug' => $course['slug'],
            'enrolled' => true, 'progress_percentage' => 0,
        ], 201);
    }

    if ($method === 'DELETE') {
        $courseId = filter_input(INPUT_GET, 'course_id', FILTER_VALIDATE_INT);
        if (!$courseId || $courseId < 1 || !$courses->isEnrolled((int) $user['id'], $courseId)) {
            throw new ApiException(404, 'not_found', 'Enrolment not found.');
        }
        $courses->unenrol((int) $user['id'], $courseId);
        Api::send(['course_id' => $courseId, 'enrolled' => false]);
    }

    throw new ApiException(405, 'method_not_allowed', 'Method not allowed on this endpoint.');
});
