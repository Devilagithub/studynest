<?php
declare(strict_types=1);

/**
 * StudyNest automated tests (Day 7). No framework needed:
 *   php tests/run.php
 * Runs against a throwaway SQLite database in the system temp folder and a
 * temporary local server; the real seeded database is never touched.
 * Exit code 0 = all tests passed, 1 = at least one failure.
 */
$root = dirname(__DIR__);
require $root . '/src/Database.php';
require $root . '/src/UserRepository.php';
require $root . '/src/Auth.php';
require $root . '/src/CourseRepository.php';
require $root . '/src/CourseValidator.php';

use StudyNest\Auth;
use StudyNest\CourseRepository;
use StudyNest\CourseValidator;
use StudyNest\UserRepository;

// ---- Throwaway test database -------------------------------------------
$dbPath = sys_get_temp_dir() . '/studynest_test_' . bin2hex(random_bytes(6)) . '.sqlite';
$pdo = new PDO('sqlite:' . $dbPath, null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$pdo->exec('PRAGMA foreign_keys = ON');
$pdo->exec(file_get_contents($root . '/database/schema.sql'));

$hash = password_hash('password123', PASSWORD_DEFAULT);
$mkUser = function (string $name, string $email, string $role) use ($pdo, $hash): int {
    $pdo->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)')
        ->execute([$name, $email, $hash, $role]);
    return (int) $pdo->lastInsertId();
};
$instructorId = $mkUser('Test Instructor', 'instructor@test.local', 'instructor');
$studentId = $mkUser('Test Student', 'student@test.local', 'student');
$mkUser('Test Admin', 'admin@test.local', 'admin');

$users = new UserRepository($pdo);
$auth = new Auth($pdo, $users);
$courses = new CourseRepository($pdo);
$course = $courses->create([
    'title' => 'Testing Basics Course', 'slug' => 'testing-basics-course',
    'description' => 'A course used only by the automated tests.',
    'category' => 'Web Development', 'level' => 'Beginner', 'price' => 10.0,
    'status' => 'published',
], $instructorId);
$lessonIds = [];
for ($i = 1; $i <= 4; $i++) {
    $lessonIds[] = $courses->createLesson($course['id'], [
        'title' => "Lesson {$i}", 'content' => 'Content', 'video_url' => null, 'sort_order' => null,
    ])['id'];
}
$emptyCourse = $courses->create([
    'title' => 'Course Without Lessons', 'slug' => 'course-without-lessons',
    'description' => 'Used to prove progress with zero lessons is 0 percent.',
    'category' => 'Design', 'level' => 'Beginner', 'price' => 0.0, 'status' => 'published',
], $instructorId);

// ---- Temporary local server (same throwaway database) -------------------
$port = 0;
$server = null;
foreach ([18231, 18247, 18263, 18281, 18301] as $candidate) {
    $env = array_merge(getenv(), ['DATABASE_PATH' => $dbPath]);
    $server = proc_open(
        [PHP_BINARY, '-S', '127.0.0.1:' . $candidate, '-t', $root . '/public'],
        [['pipe', 'r'], ['file', sys_get_temp_dir() . '/studynest_test_server.log', 'a'],
         ['file', sys_get_temp_dir() . '/studynest_test_server.log', 'a']],
        $pipes, $root, $env
    );
    if (!is_resource($server)) {
        continue;
    }
    for ($i = 0; $i < 50; $i++) {
        usleep(100000);
        $probe = @file_get_contents("http://127.0.0.1:{$candidate}/api/courses.php");
        if ($probe !== false) {
            $port = $candidate;
            break 2;
        }
    }
    proc_terminate($server);
    proc_close($server);
    $server = null;
}
if ($port === 0) {
    fwrite(STDERR, "Could not start the temporary test server.\n");
    exit(1);
}
$base = "http://127.0.0.1:{$port}";

/** Minimal HTTP client: returns [status, headers(lowercase name => values), body, json]. */
function http(string $method, string $url, ?string $body = null, array $headers = [], ?string $cookie = null): array
{
    $lines = $headers;
    if ($cookie !== null) {
        $lines[] = 'Cookie: ' . $cookie;
    }
    $context = stream_context_create(['http' => [
        'method' => $method, 'ignore_errors' => true, 'follow_location' => 0,
        'timeout' => 10, 'header' => implode("\r\n", $lines), 'content' => $body ?? '',
    ]]);
    $responseBody = file_get_contents($url, false, $context);
    $status = 0;
    $parsed = [];
    foreach ($http_response_header ?? [] as $line) {
        if (preg_match('#^HTTP/\S+ (\d+)#', $line, $m)) {
            $status = (int) $m[1];
        } elseif (str_contains($line, ':')) {
            [$name, $value] = explode(':', $line, 2);
            $parsed[strtolower(trim($name))][] = trim($value);
        }
    }
    return [$status, $parsed, (string) $responseBody, json_decode((string) $responseBody, true)];
}

function loginCookie(string $base, string $email): array
{
    [$status, $headers] = http('POST', $base . '/login/',
        http_build_query(['email' => $email, 'password' => 'password123']),
        ['Content-Type: application/x-www-form-urlencoded']);
    $cookie = null;
    foreach ($headers['set-cookie'] ?? [] as $value) {
        if (preg_match('/^(STUDYNESTSESSID=[^;]+)/', $value, $m)) {
            $cookie = $m[1];
        }
    }
    return [$status, $headers, $cookie];
}

// ---- Test runner ---------------------------------------------------------
$tests = [];
$test = function (string $name, callable $fn) use (&$tests): void {
    $tests[] = [$name, $fn];
};
$assert = function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$test('registration validation rejects empty name, bad email and short password', function () use ($auth, $assert) {
    [$errors] = $auth->validateRegistration('', 'not-an-email', 'short');
    $assert(isset($errors['name'], $errors['email'], $errors['password']),
        'expected name, email and password errors, got ' . json_encode($errors));
});
$test('registration validation accepts valid input and rejects duplicate email', function () use ($auth, $assert) {
    [$ok] = $auth->validateRegistration('New Student', 'new@test.local', 'password123');
    $assert($ok === [], 'valid registration should have no errors');
    [$dup] = $auth->validateRegistration('Copy Cat', 'student@test.local', 'password123');
    $assert(isset($dup['email']), 'duplicate email must be rejected');
});
$test('passwords are stored hashed, never in plain text', function () use ($users, $assert) {
    $user = $users->createStudent('Hash Check', 'hash@test.local',
        password_hash('password123', PASSWORD_DEFAULT));
    $row = $users->findByEmail('hash@test.local');
    $assert($row['password_hash'] !== 'password123', 'plain password stored!');
    $assert(password_verify('password123', $row['password_hash']), 'hash does not verify');
    $assert($user['role'] === 'student', 'new accounts are students');
});
$test('login with correct password succeeds', function () use ($auth, $assert) {
    [$user, $error] = $auth->attemptLogin('student@test.local', 'password123', '10.0.0.1');
    $assert($user !== null && $error === null, 'correct login failed');
    $assert(!isset($user['password_hash']), 'password hash must not be returned');
});
$test('login with wrong password fails with a generic message', function () use ($auth, $assert) {
    [$user, $error] = $auth->attemptLogin('student@test.local', 'wrong-password', '10.0.0.2');
    $assert($user === null && $error === 'Invalid email or password.', 'wrong login not rejected generically');
    [$user2, $error2] = $auth->attemptLogin('nobody@test.local', 'whatever123', '10.0.0.3');
    $assert($user2 === null && $error2 === $error, 'unknown email must give the same message');
});
$test('login rate limiting locks after 5 failed attempts', function () use ($auth, $assert) {
    $error = null;
    for ($i = 0; $i < 5; $i++) {
        [, $error] = $auth->attemptLogin('instructor@test.local', 'bad-password', '10.0.0.9');
    }
    $assert(str_contains((string) $error, 'Too many failed login attempts'),
        'expected lockout message, got ' . var_export($error, true));
    [$user] = $auth->attemptLogin('instructor@test.local', 'password123', '10.0.0.9');
    $assert($user === null, 'even the correct password is blocked while locked');
});
$test('instructor can create a course through the API (201)', function () use ($base, $assert) {
    [, , $cookie] = loginCookie($base, 'instructor@test.local');
    $assert($cookie !== null, 'instructor login cookie missing');
    [$status, , , $json] = http('POST', $base . '/api/courses.php', json_encode([
        'title' => 'Created In Tests', 'description' => 'Created by the automated test suite.',
        'category' => 'Web Development', 'level' => 'Beginner', 'price' => 5, 'status' => 'published',
    ]), ['Content-Type: application/json'], $cookie);
    $assert($status === 201, "expected 201, got {$status}");
    $assert(($json['data']['title'] ?? '') === 'Created In Tests', 'created course not returned');
});
$test('student is blocked from creating a course (403, error shape)', function () use ($base, $assert) {
    [, , $cookie] = loginCookie($base, 'student@test.local');
    [$status, , $body, $json] = http('POST', $base . '/api/courses.php', json_encode([
        'title' => 'Student Course', 'description' => 'Students must not create courses.',
        'category' => 'Design', 'level' => 'Beginner', 'price' => 0, 'status' => 'published',
    ]), ['Content-Type: application/json'], $cookie);
    $assert($status === 403, "expected 403, got {$status}: {$body}");
    $assert(($json['error']['code'] ?? '') === 'forbidden', 'error code must be forbidden');
});
$test('guest is blocked from creating a course (401)', function () use ($base, $assert) {
    [$status, , , $json] = http('POST', $base . '/api/courses.php', '{}',
        ['Content-Type: application/json']);
    $assert($status === 401 && ($json['error']['code'] ?? '') === 'unauthenticated',
        "expected 401 unauthenticated, got {$status}");
});
$test('duplicate enrolment in the same course is blocked (409)', function () use ($base, $course, $assert) {
    [, , $cookie] = loginCookie($base, 'student@test.local');
    $payload = json_encode(['course_id' => $course['id']]);
    [$first] = http('POST', $base . '/api/enrollments.php', $payload,
        ['Content-Type: application/json'], $cookie);
    $assert($first === 201, "first enrolment expected 201, got {$first}");
    [$second, , , $json] = http('POST', $base . '/api/enrollments.php', $payload,
        ['Content-Type: application/json'], $cookie);
    $assert($second === 409 && ($json['error']['code'] ?? '') === 'already_enrolled',
        "duplicate enrolment expected 409 already_enrolled, got {$second}");
});
$test('progress calculation: 2 of 4 lessons = 50%, 0 lessons = 0%', function () use ($courses, $studentId, $course, $emptyCourse, $lessonIds, $assert) {
    $courses->setLessonComplete($studentId, $lessonIds[0], true);
    $progress = $courses->setLessonComplete($studentId, $lessonIds[1], true);
    $assert($progress['completed'] === 2 && $progress['total'] === 4 && $progress['percent'] === 50,
        'expected 2/4 = 50%, got ' . json_encode($progress));
    $empty = $courses->progressFor($studentId, $emptyCourse['id']);
    $assert($empty['percent'] === 0, 'zero-lesson course must be 0%');
});
$test('course validation rejects oversized title and negative price', function () use ($assert) {
    [$errors] = CourseValidator::course([
        'title' => str_repeat('A', 101), 'description' => 'Long enough description.',
        'category' => 'Design', 'level' => 'Beginner', 'price' => -1, 'status' => 'published',
    ]);
    $assert(isset($errors['title'], $errors['price']), 'oversized/negative input must be rejected');
    [$typeErrors] = CourseValidator::course([
        'title' => ['array', 'attack'], 'description' => 'Long enough description.',
        'category' => 'Design', 'level' => 'Beginner', 'price' => 1, 'status' => 'published',
    ]);
    $assert(isset($typeErrors['title']), 'non-text title must be rejected, not crash');
});
$test('every API error uses one shape and leaks no internals', function () use ($base, $assert) {
    [$status, , $body, $json] = http('GET', $base . '/api/course.php?slug=does-not-exist');
    $assert($status === 404, "expected 404, got {$status}");
    $assert(isset($json['error']['code'], $json['error']['message'])
        && array_key_exists('fields', $json['error']), 'error shape incomplete: ' . $body);
    foreach (['SELECT', 'sqlite', 'Stack trace', '/home/', 'PDOException'] as $leak) {
        $assert(!str_contains($body, $leak), "error response leaks '{$leak}'");
    }
});
$test('invalid JSON body is rejected with 400 in the same shape', function () use ($base, $assert) {
    [, , $cookie] = loginCookie($base, 'instructor@test.local');
    [$status, , , $json] = http('POST', $base . '/api/courses.php', '{not json',
        ['Content-Type: application/json'], $cookie);
    $assert($status === 400 && ($json['error']['code'] ?? '') === 'invalid_json',
        "expected 400 invalid_json, got {$status}");
});
$test('oversized request body is rejected with 413', function () use ($base, $assert) {
    [, , $cookie] = loginCookie($base, 'instructor@test.local');
    [$status, , , $json] = http('POST', $base . '/api/courses.php',
        json_encode(['title' => str_repeat('A', 70000)]),
        ['Content-Type: application/json'], $cookie);
    $assert($status === 413 && ($json['error']['code'] ?? '') === 'payload_too_large',
        "expected 413 payload_too_large, got {$status}");
});
$test('wrong HTTP method returns 405 in the same shape', function () use ($base, $assert) {
    [$status, , , $json] = http('DELETE', $base . '/api/courses.php');
    $assert($status === 405 && ($json['error']['code'] ?? '') === 'method_not_allowed',
        "expected 405 method_not_allowed, got {$status}");
});
$test('security headers are sent and CORS allows only the own site', function () use ($base, $port, $assert) {
    [, $headers] = http('GET', $base . '/api/courses.php', null, ['Origin: https://evil.example']);
    foreach (['x-content-type-options', 'x-frame-options', 'referrer-policy',
              'content-security-policy'] as $name) {
        $assert(isset($headers[$name]), "missing security header {$name}");
    }
    $assert(!isset($headers['access-control-allow-origin']),
        'foreign origin must not receive CORS permission');
    [, $own] = http('GET', $base . '/api/courses.php', null,
        ["Origin: http://127.0.0.1:{$port}"]);
    $assert(($own['access-control-allow-origin'][0] ?? '') === "http://127.0.0.1:{$port}",
        'own origin should be allowed');
});
$test('session cookie is HttpOnly and SameSite=Lax', function () use ($base, $assert) {
    [, $headers, $cookie] = loginCookie($base, 'student@test.local');
    $assert($cookie !== null, 'login did not set a session cookie');
    $raw = implode(' ', $headers['set-cookie'] ?? []);
    $assert(str_contains($raw, 'HttpOnly'), 'cookie is not HttpOnly');
    $assert(str_contains($raw, 'SameSite=Lax'), 'cookie is not SameSite=Lax');
});
$test('oversized or invalid catalogue query input is rejected (400)', function () use ($base, $assert) {
    [$status, , , $json] = http('GET', $base . '/api/courses.php?q=' . str_repeat('a', 101));
    $assert($status === 400 && isset($json['error']['fields']['q']),
        "expected 400 with q field error, got {$status}");
    [$status2] = http('GET', $base . '/api/courses.php?level=Expert');
    $assert($status2 === 400, "invalid level expected 400, got {$status2}");
});
$test('student with no enrolments gets an empty list, not an error', function () use ($base, $assert) {
    [, , $cookie] = loginCookie($base, 'hash@test.local');
    [$status, , , $json] = http('GET', $base . '/api/enrollments.php', null, [], $cookie);
    $assert($status === 200 && ($json['data'] ?? null) === [],
        "expected 200 with empty data, got {$status}");
});
$test('frontend has friendly retry error and empty states', function () use ($root, $assert) {
    $js = file_get_contents($root . '/public/assets/js/app.js');
    $assert(str_contains($js, 'Retry') && str_contains($js, 'could not be loaded'),
        'home page error must be friendly with a Retry button');
    $home = file_get_contents($root . '/public/index.php');
    $assert(str_contains($home, 'No courses found'), 'no-courses empty state missing');
    $learning = file_get_contents($root . '/public/my-learning/index.php');
    $assert(str_contains($learning, 'No courses yet'), 'no-enrolments empty state missing');
});

// ---- Run ------------------------------------------------------------------
$passed = 0;
$failures = [];
foreach ($tests as $index => [$name, $fn]) {
    try {
        $fn();
        $passed++;
        echo 'PASS ' . ($index + 1) . '. ' . $name . "\n";
    } catch (Throwable $e) {
        $failures[] = $name . ' - ' . $e->getMessage();
        echo 'FAIL ' . ($index + 1) . '. ' . $name . ' - ' . $e->getMessage() . "\n";
    }
}
echo "\n{$passed}/" . count($tests) . " tests passed.\n";

if (is_resource($server)) {
    proc_terminate($server);
    proc_close($server);
}
$pdo = null;
@unlink($dbPath);
@unlink($dbPath . '-journal');
exit($failures === [] ? 0 : 1);
