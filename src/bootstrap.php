<?php
declare(strict_types=1);

/** Shared setup for web pages: classes, session, and ready-made services. */
require __DIR__ . '/Database.php';
require __DIR__ . '/UserRepository.php';
require __DIR__ . '/View.php';
require __DIR__ . '/Auth.php';
require __DIR__ . '/CourseRepository.php';
require __DIR__ . '/CourseValidator.php';
require __DIR__ . '/CoverUpload.php';
require __DIR__ . '/Api.php';
require __DIR__ . '/Security.php';

use StudyNest\Auth;
use StudyNest\Database;
use StudyNest\CourseRepository;
use StudyNest\UserRepository;

\StudyNest\Security::headers();
Auth::startSession();

$pdo = Database::connection();
$users = new UserRepository($pdo);
$auth = new Auth($pdo, $users);
$courses = new CourseRepository($pdo);
