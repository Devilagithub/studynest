<?php
declare(strict_types=1);

/** Shared setup for web pages: classes, session, and ready-made services. */
require __DIR__ . '/Database.php';
require __DIR__ . '/UserRepository.php';
require __DIR__ . '/View.php';
require __DIR__ . '/Auth.php';

use StudyNest\Auth;
use StudyNest\Database;
use StudyNest\UserRepository;

Auth::startSession();

$pdo = Database::connection();
$users = new UserRepository($pdo);
$auth = new Auth($pdo, $users);
