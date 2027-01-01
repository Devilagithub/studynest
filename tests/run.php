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
require $root . '/src/Mailer.php';
require $root . '/src/OrderRepository.php';
require $root . '/src/MockPaymentGateway.php';
require $root . '/src/CheckoutService.php';

use StudyNest\Auth;
use StudyNest\CourseRepository;
use StudyNest\CourseValidator;
use StudyNest\CheckoutService;
use StudyNest\Mailer;
use StudyNest\MockPaymentGateway;
use StudyNest\OrderRepository;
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

$mailLogPath = sys_get_temp_dir() . '/studynest_test_mail_' . bin2hex(random_bytes(6)) . '.log';
$mailer = new Mailer($mailLogPath);
$orders = new OrderRepository($pdo);
$gateway = new MockPaymentGateway();
$checkout = new CheckoutService($pdo, $courses, $orders, $mailer, $gateway);
$mailLog = function () use ($mailLogPath): string {
    return file_exists($mailLogPath) ? (string) file_get_contents($mailLogPath) : '';
};

// ---- Temporary local server (same throwaway database) -------------------
$port = 0;
$server = null;
foreach ([18231, 18247, 18263, 18281, 18301] as $candidate) {
    $env = array_merge(getenv(), ['DATABASE_PATH' => $dbPath,
        'MAIL_LOG_PATH' => $mailLogPath]);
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
$test('duplicate enrolment in the same course is blocked (409)', function () use ($base, $emptyCourse, $assert) {
    [, , $cookie] = loginCookie($base, 'student@test.local');
    $payload = json_encode(['course_id' => $emptyCourse['id']]);
    [$first] = http('POST', $base . '/api/enrollments.php', $payload,
        ['Content-Type: application/json'], $cookie);
    $assert($first === 201, "first enrolment expected 201, got {$first}");
    [$second, , , $json] = http('POST', $base . '/api/enrollments.php', $payload,
        ['Content-Type: application/json'], $cookie);
    $assert($second === 409 && ($json['error']['code'] ?? '') === 'already_enrolled',
        "duplicate enrolment expected 409 already_enrolled, got {$second}");
});
$test('progress calculation: 2 of 4 lessons = 50%, 0 lessons = 0%', function () use ($courses, $studentId, $course, $emptyCourse, $lessonIds, $assert) {
    if (!$courses->isEnrolled($studentId, $course['id'])) {
        $courses->enrol($studentId, $course['id']);
    }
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

// ---- Day 8: simulated checkout + email notifications ---------------------
$mkStudent = function (string $name, string $email) use ($users): array {
    return $users->createStudent($name, $email, password_hash('password123', PASSWORD_DEFAULT));
};
$mkCourse = function (string $title, float $price) use ($courses, $instructorId): array {
    $slug = strtolower(str_replace(' ', '-', $title));
    return $courses->create([
        'title' => $title, 'slug' => $slug,
        'description' => 'A course used only by the Day 8 checkout tests.',
        'category' => 'Web Development', 'level' => 'Beginner',
        'price' => $price, 'status' => 'published',
    ], $instructorId);
};

$test('paid course cannot enrol through the API without checkout (402)', function () use ($base, $course, $mkStudent, $courses, $assert) {
    $buyer = $mkStudent('Paid Bypass', 'bypass@test.local');
    [, , $cookie] = loginCookie($base, 'bypass@test.local');
    [$status, , , $json] = http('POST', $base . '/api/enrollments.php',
        json_encode(['course_id' => $course['id']]),
        ['Content-Type: application/json'], $cookie);
    $assert($status === 402 && ($json['error']['code'] ?? '') === 'payment_required',
        "expected 402 payment_required, got {$status}");
    $assert(!$courses->isEnrolled($buyer['id'], $course['id']),
        'paid API enrolment must not enrol');
});

$test('free course enrols immediately and sends one confirmation email', function () use ($checkout, $mkStudent, $mkCourse, $courses, $mailLog, $assert) {
    $student = $mkStudent('Free Learner', 'free@test.local');
    $free = $mkCourse('Free Checkout Course', 0.0);
    $checkout->enrolFree($student, $free);
    $checkout->enrolFree($student, $free); // repeat must not duplicate
    $assert($courses->isEnrolled($student['id'], $free['id']), 'free enrolment missing');
    $log = $mailLog();
    $assert(substr_count($log, 'Subject: Enrolment confirmed: Free Checkout Course') === 1,
        'exactly one confirmation email expected');
    $assert(str_contains($log, 'Hi Free Learner,') && str_contains($log, '/dashboard/'),
        'confirmation email must greet by name and link to the dashboard');
});

$test('paid checkout creates a pending order before payment (double-click safe)', function () use ($checkout, $mkStudent, $mkCourse, $orders, $assert) {
    $student = $mkStudent('Order First', 'order@test.local');
    $paid = $mkCourse('Paid Order Course', 49.99);
    $first = $checkout->startCheckout($student, $paid);
    $second = $checkout->startCheckout($student, $paid);
    $assert($first['status'] === 'pending', 'order must start pending');
    $assert($first['amount'] === 49.99 && $first['currency'] === 'USD',
        'order must snapshot amount and currency');
    $assert($first['id'] === $second['id'], 'double-click must reuse the pending order');
    $assert(count($orders->forUser($student)) === 1, 'only one order expected');
});

$test('mock success pays, enrols exactly once and emails exactly once', function () use ($checkout, $mkStudent, $mkCourse, $courses, $mailLog, $pdo, $assert) {
    $student = $mkStudent('Happy Buyer', 'buyer@test.local');
    $paid = $mkCourse('Paid Success Course', 29.99);
    $order = $checkout->startCheckout($student, $paid);
    $result = $checkout->confirmPayment($student, $order['id'], 'success');
    $assert($result['result'] === 'paid' && $result['order']['status'] === 'paid',
        'order must be paid after success');
    $assert($result['order']['provider_ref'] !== null, 'provider reference must be stored');
    $assert($courses->isEnrolled($student['id'], $paid['id']), 'buyer must be enrolled');
    // Refresh / double-click: confirming again changes nothing.
    $again = $checkout->confirmPayment($student, $order['id'], 'success');
    $assert($again['result'] === 'already_paid', 'repeat confirm must be idempotent');
    $count = (int) $pdo->query("SELECT COUNT(*) FROM enrollments
        WHERE student_id = {$student['id']} AND course_id = {$paid['id']}")->fetchColumn();
    $assert($count === 1, "exactly one enrolment expected, got {$count}");
    $assert(substr_count($mailLog(), 'Subject: Enrolment confirmed: Paid Success Course') === 1,
        'exactly one confirmation email expected');
});

$test('failed payment enrols nobody, retry with a new order succeeds', function () use ($checkout, $mkStudent, $mkCourse, $courses, $orders, $assert) {
    $student = $mkStudent('Retry Learner', 'retry@test.local');
    $paid = $mkCourse('Paid Retry Course', 19.99);
    $order = $checkout->startCheckout($student, $paid);
    $failed = $checkout->confirmPayment($student, $order['id'], 'failure');
    $assert($failed['result'] === 'failed' && $failed['order']['status'] === 'failed',
        'order must be marked failed');
    $assert(!$courses->isEnrolled($student['id'], $paid['id']),
        'failed payment must not enrol');
    $retry = $checkout->startCheckout($student, $paid);
    $assert($retry['id'] !== $order['id'] && $retry['status'] === 'pending',
        'retry must create a fresh pending order');
    $paidResult = $checkout->confirmPayment($student, $retry['id'], 'success');
    $assert($paidResult['result'] === 'paid', 'retry payment must succeed');
    $assert($courses->isEnrolled($student['id'], $paid['id']), 'retry buyer must be enrolled');
    $statuses = array_column($orders->forUser($student), 'status');
    sort($statuses);
    $assert($statuses === ['failed', 'paid'], 'history must show failed then paid attempts');
});

$test('webhook signature is verified and replay is idempotent', function () use ($base, $checkout, $gateway, $mkStudent, $mkCourse, $courses, $assert) {
    $student = $mkStudent('Webhook Buyer', 'webhook@test.local');
    $paid = $mkCourse('Webhook Course', 39.99);
    $order = $checkout->startCheckout($student, $paid);
    $event = $gateway->confirm($order, 'success');
    $tampered = $event;
    $tampered['amount'] = '0.01';
    [$badStatus, , , $badJson] = http('POST', $base . '/api/payment-webhook.php',
        json_encode($tampered), ['Content-Type: application/json']);
    $assert($badStatus === 400 && ($badJson['error']['code'] ?? '') === 'invalid_signature',
        "tampered webhook expected 400 invalid_signature, got {$badStatus}");
    $assert(!$courses->isEnrolled($student['id'], $paid['id']),
        'tampered webhook must not enrol');
    [$okStatus, , , $okJson] = http('POST', $base . '/api/payment-webhook.php',
        json_encode($event), ['Content-Type: application/json']);
    $assert($okStatus === 200 && ($okJson['data']['result'] ?? '') === 'paid',
        "valid webhook expected paid, got {$okStatus}");
    [$replayStatus, , , $replayJson] = http('POST', $base . '/api/payment-webhook.php',
        json_encode($event), ['Content-Type: application/json']);
    $assert($replayStatus === 200 && ($replayJson['data']['result'] ?? '') === 'already_paid',
        'replayed webhook must be a safe no-op');
    $assert($courses->isEnrolled($student['id'], $paid['id']), 'webhook buyer must be enrolled');
});

$test('welcome email renders on registration with name and dashboard link', function () use ($base, $mailLog, $assert) {
    [$status] = http('POST', $base . '/register/',
        http_build_query(['name' => 'Welcome Tester', 'email' => 'welcome@test.local',
            'password' => 'password123']),
        ['Content-Type: application/x-www-form-urlencoded']);
    $assert($status === 302, "registration expected redirect, got {$status}");
    $log = $mailLog();
    $assert(str_contains($log, 'To: welcome@test.local'), 'welcome email recipient missing');
    $assert(str_contains($log, 'Subject: Welcome to StudyNest'), 'welcome subject missing');
    $assert(str_contains($log, 'Hi Welcome Tester,') && str_contains($log, '/dashboard/'),
        'welcome email must greet by name and link to the dashboard');
});

$test('order history is role-protected (student, instructor, admin)', function () use ($checkout, $orders, $mkStudent, $mkCourse, $users, $instructorId, $assert) {
    $owner = $mkStudent('History Owner', 'history@test.local');
    $other = $mkStudent('History Other', 'history-other@test.local');
    $paid = $mkCourse('History Course', 24.99);
    $order = $checkout->startCheckout($owner, $paid);
    $checkout->confirmPayment($owner, $order['id'], 'success');
    $ownIds = array_column($orders->forUser($owner), 'id');
    $assert(in_array($order['id'], $ownIds, true), 'student must see their own order');
    $otherIds = array_column($orders->forUser($other), 'id');
    $assert(!in_array($order['id'], $otherIds, true), 'another student must not see the order');
    $instructor = $users->findById($instructorId);
    $instIds = array_column($orders->forUser($instructor), 'id');
    $assert(in_array($order['id'], $instIds, true), 'instructor must see orders for own courses');
    $admin = $users->findByEmail('admin@test.local');
    $adminIds = array_column($orders->forUser($admin), 'id');
    $assert(in_array($order['id'], $adminIds, true), 'admin must see all orders');
});

$test('checkout page is sandbox-labelled, card-free and owner-only', function () use ($base, $checkout, $mkStudent, $mkCourse, $assert) {
    $owner = $mkStudent('Checkout Owner', 'checkout@test.local');
    $paid = $mkCourse('Checkout Page Course', 14.99);
    $order = $checkout->startCheckout($owner, $paid);
    [, , $cookie] = loginCookie($base, 'checkout@test.local');
    [$status, , $body] = http('GET', $base . '/checkout/?order_id=' . $order['id'], null, [], $cookie);
    $assert($status === 200, "checkout page expected 200, got {$status}");
    $assert(str_contains($body, 'Sandbox / mock checkout'), 'sandbox label missing');
    $assert(str_contains($body, 'Simulate successful payment')
        && str_contains($body, 'Simulate failed payment'), 'simulate buttons missing');
    $assert(!str_contains(strtolower($body), 'card number')
        && !str_contains($body, 'name="card'), 'checkout must not ask for card details');
    [, , $otherCookie] = loginCookie($base, 'history-other@test.local');
    [$otherStatus] = http('GET', $base . '/checkout/?order_id=' . $order['id'], null, [], $otherCookie);
    $assert($otherStatus === 403, "another student expected 403, got {$otherStatus}");
    [$ordersStatus, , $ordersBody] = http('GET', $base . '/my-orders/', null, [], $cookie);
    $assert($ordersStatus === 200 && str_contains($ordersBody, 'Checkout Page Course')
        && str_contains($ordersBody, 'Pending'), 'My Orders must list the pending order');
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
@unlink($mailLogPath);
exit($failures === [] ? 0 : 1);
