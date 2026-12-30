<?php
declare(strict_types=1);

namespace StudyNest;

use PDO;

/**
 * Authentication: registration validation, login/logout, session handling,
 * role checks and brute-force lockout. See docs/AUTH.md for the design and
 * its documented limits.
 */
final class Auth
{
    public const MAX_FAILED_ATTEMPTS = 5;
    public const LOCKOUT_MINUTES = 15;

    public function __construct(private PDO $pdo, private UserRepository $users)
    {
    }

    /** Start the session with an HttpOnly, SameSite=Lax cookie. */
    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        session_name('STUDYNESTSESSID');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    /** Headers so protected pages are never served from the browser cache. */
    public static function noCache(): void
    {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');
    }

    /** The logged-in user (fresh from the database), or null when logged out. */
    public function user(): ?array
    {
        $id = $_SESSION['user_id'] ?? null;
        if (!is_int($id)) {
            return null;
        }
        return $this->users->findById($id);
    }

    /** Logged-in user, or redirect to the login page. */
    public function requireLogin(): array
    {
        self::noCache();
        $user = $this->user();
        if ($user === null) {
            header('Location: /login/');
            exit;
        }
        return $user;
    }

    /** Logged-in user with one of $roles, or a 403 page (direct URLs included). */
    public function requireRole(array $roles): array
    {
        $user = $this->requireLogin();
        if (!in_array($user['role'], $roles, true)) {
            http_response_code(403);
            echo View::header($user, 'Access denied');
            echo '<main class="container"><div class="section-head">'
                . '<h2>Access denied</h2>'
                . '<p>You do not have access to this page.</p>'
                . '<p><a href="/dashboard/">Back to your dashboard</a></p>'
                . '</div></main>';
            echo View::footer();
            exit;
        }
        return $user;
    }

    /** Put the user in the session, with a fresh session id (fixation guard). */
    public function loginUser(array $user): void
    {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
    }

    /** Clear the session and expire its cookie. */
    public function logout(): void
    {
        self::noCache();
        $_SESSION = [];
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'],
            'secure' => $params['secure'],
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_destroy();
    }

    /**
     * Server-side registration validation.
     * Returns [errors by field, cleaned name, cleaned email].
     */
    public function validateRegistration(string $name, string $email, string $password): array
    {
        $errors = [];
        $name = trim($name);
        $email = strtolower(trim($email));

        if ($name === '') {
            $errors['name'] = 'Please enter your name.';
        } elseif (mb_strlen($name) > 100) {
            $errors['name'] = 'Name must be 100 characters or fewer.';
        }

        if ($email === '') {
            $errors['email'] = 'Please enter your email address.';
        } elseif (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Please enter a valid email address.';
        } elseif ($this->users->findByEmail($email) !== null) {
            $errors['email'] = 'An account with this email already exists. Try logging in.';
        }

        if (strlen($password) < 8) {
            $errors['password'] = 'Password must be at least 8 characters.';
        } elseif (strlen($password) > 72) {
            // bcrypt only uses the first 72 bytes; reject longer passwords
            // instead of silently ignoring the rest.
            $errors['password'] = 'Password must be 72 characters or fewer.';
        }

        return [$errors, $name, $email];
    }

    /**
     * Try to log in. Returns [user, null] on success or [null, error message].
     * Wrong email and wrong password give the same generic message.
     * After 5 failed attempts for the same email + IP address, further
     * attempts are blocked for 15 minutes (stored in login_attempts).
     */
    public function attemptLogin(string $email, string $password, string $ip): array
    {
        $email = strtolower(trim($email));

        $lockMinutes = $this->lockedMinutesLeft($email, $ip);
        if ($lockMinutes > 0) {
            return [null, self::lockMessage($lockMinutes)];
        }

        $user = $this->users->findByEmail($email);
        if ($user === null || !password_verify($password, $user['password_hash'])) {
            $failures = $this->recordFailure($email, $ip);
            if ($failures >= self::MAX_FAILED_ATTEMPTS) {
                return [null, self::lockMessage(self::LOCKOUT_MINUTES)];
            }
            return [null, 'Invalid email or password.'];
        }

        $this->clearFailures($email, $ip);
        unset($user['password_hash']);
        return [$user, null];
    }

    private static function lockMessage(int $minutes): string
    {
        return 'Too many failed login attempts. Please try again in '
            . $minutes . ($minutes === 1 ? ' minute.' : ' minutes.');
    }

    /** Minutes left on an active lock for this email + IP, 0 when not locked. */
    private function lockedMinutesLeft(string $email, string $ip): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT locked_until FROM login_attempts WHERE email = ? AND ip_address = ?'
        );
        $stmt->execute([$email, $ip]);
        $lockedUntil = $stmt->fetchColumn();
        if (!is_string($lockedUntil) || $lockedUntil === '') {
            return 0;
        }
        $secondsLeft = strtotime($lockedUntil . ' UTC') - time();
        if ($secondsLeft <= 0) {
            $this->clearFailures($email, $ip);
            return 0;
        }
        return (int) ceil($secondsLeft / 60);
    }

    /** Count one more failure; locks the email + IP at the limit. */
    private function recordFailure(string $email, string $ip): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT failed_count FROM login_attempts WHERE email = ? AND ip_address = ?'
        );
        $stmt->execute([$email, $ip]);
        $count = $stmt->fetchColumn();
        $count = ($count === false ? 0 : (int) $count) + 1;

        $lockedUntil = $count >= self::MAX_FAILED_ATTEMPTS
            ? gmdate('Y-m-d H:i:s', time() + self::LOCKOUT_MINUTES * 60)
            : null;

        $upsert = $this->pdo->prepare(
            'INSERT INTO login_attempts (email, ip_address, failed_count, locked_until, last_failed_at)
             VALUES (?, ?, ?, ?, datetime(\'now\'))
             ON CONFLICT(email, ip_address) DO UPDATE SET
                 failed_count = excluded.failed_count,
                 locked_until = excluded.locked_until,
                 last_failed_at = excluded.last_failed_at'
        );
        $upsert->execute([$email, $ip, $count, $lockedUntil]);
        return $count;
    }

    private function clearFailures(string $email, string $ip): void
    {
        $stmt = $this->pdo->prepare(
            'DELETE FROM login_attempts WHERE email = ? AND ip_address = ?'
        );
        $stmt->execute([$email, $ip]);
    }
}
