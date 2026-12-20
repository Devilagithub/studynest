<?php
declare(strict_types=1);

/** Logout (POST only): destroy the session, then back to the home page. */
require dirname(__DIR__) . '/src/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $auth->logout();
}
header('Location: /');
exit;
