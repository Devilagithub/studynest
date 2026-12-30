<?php
declare(strict_types=1);

namespace StudyNest;

/** An error the API can safely show to the client (no internals leak). */
final class ApiException extends \Exception
{
    public function __construct(
        public int $status,
        public string $errorCode,
        string $message,
        public array $fields = [],
    ) {
        parent::__construct($message);
    }
}

/**
 * Consistent JSON responses for every endpoint (see docs/API.md):
 *   success: {"data": ...}
 *   error:   {"error": {"code": "...", "message": "...", "fields": {...}}}
 */
final class Api
{
    public static function send(mixed $data, int $status = 200, ?array $meta = null): never
    {
        http_response_code($status);
        header('Content-Type: application/json');
        $payload = ['data' => $data];
        if ($meta !== null) { $payload['meta'] = $meta; }
        echo json_encode($payload, JSON_PRETTY_PRINT);
        exit;
    }

    public static function fail(ApiException $e): never
    {
        http_response_code($e->status);
        header('Content-Type: application/json');
        // One consistent shape for every error, fields always present.
        $error = ['code' => $e->errorCode, 'message' => $e->getMessage(),
                  'fields' => (object) $e->fields];
        echo json_encode(['error' => $error], JSON_PRETTY_PRINT);
        exit;
    }

    /** Run an endpoint, turning known errors into the error shape. */
    public static function handle(callable $endpoint): void
    {
        try {
            if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
                if (!Security::isSameOrigin()) {
                    throw new ApiException(403, 'forbidden', 'Cross-origin requests are not allowed.');
                }
                http_response_code(204);
                exit;
            }
            $endpoint();
        } catch (ApiException $e) {
            self::fail($e);
        } catch (\Throwable) {
            // Never leak stack traces or database messages to the client.
            self::fail(new ApiException(500, 'server_error', 'Something went wrong. Please try again.'));
        }
    }

    /** Request body as an array: JSON first, form fields as a fallback. */
    public static function body(): array
    {
        $length = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($length > 65536) {
            throw new ApiException(413, 'payload_too_large', 'Request is too large.');
        }
        $raw = file_get_contents('php://input');
        if (is_string($raw) && strlen($raw) > 65536) {
            throw new ApiException(413, 'payload_too_large', 'Request is too large.');
        }
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
            throw new ApiException(400, 'invalid_json', 'Request body must be valid JSON.');
        }
        foreach ($_POST as $value) {
            if (is_array($value) || (is_string($value) && strlen($value) > 10000)) {
                throw new ApiException(400, 'validation_failed',
                    'Please fix the highlighted fields.', ['body' => 'Invalid or oversized input.']);
            }
        }
        return $_POST;
    }

    /** Logged-in user or 401. */
    public static function requireUser(Auth $auth): array
    {
        $user = $auth->user();
        if ($user === null) {
            throw new ApiException(401, 'unauthenticated', 'Please log in first.');
        }
        return $user;
    }

    /**
     * User allowed to write courses/lessons, or 401/403.
     * Students get a clear 403 on every write attempt.
     */
    public static function requireWriter(Auth $auth): array
    {
        $user = self::requireUser($auth);
        if (!in_array($user['role'], ['instructor', 'admin'], true)) {
            throw new ApiException(403, 'forbidden', 'Students cannot create or change courses.');
        }
        return $user;
    }

    /**
     * Ownership rule, checked on the server for every write:
     * an instructor may only change their own course, an admin any course.
     */
    public static function requireOwnership(array $user, array $course): void
    {
        if ($user['role'] === 'admin') {
            return;
        }
        if ((int) $course['instructor_id'] !== (int) $user['id']) {
            throw new ApiException(403, 'forbidden', 'You can only change your own courses.');
        }
    }

    /** May this viewer see a course (and its lessons) at all? */
    public static function canView(array $course, ?array $user): bool
    {
        if ($course['status'] === 'published') {
            return true;
        }
        return $user !== null
            && ($user['role'] === 'admin' || (int) $course['instructor_id'] === (int) $user['id']);
    }
}
