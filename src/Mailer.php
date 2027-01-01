<?php
declare(strict_types=1);

namespace StudyNest;

/**
 * Transactional email, development mode (Day 8).
 *
 * No real mail is sent: every rendered email is appended to a local log
 * file (storage/mail.log by default, MAIL_LOG_PATH to change it) so a
 * reviewer can open the file and read exactly what would have been sent.
 * Only fictional/test addresses are used in seed data and tests.
 * See docs/PAYMENTS.md for what changes with a real mail provider.
 */
final class Mailer
{
    private string $logPath;
    private string $appUrl;
    private string $from;

    public function __construct(?string $logPath = null)
    {
        $envPath = getenv('MAIL_LOG_PATH');
        $this->logPath = $logPath
            ?? ($envPath !== false && $envPath !== ''
                ? (str_starts_with($envPath, '/') ? $envPath : dirname(__DIR__) . '/' . $envPath)
                : dirname(__DIR__) . '/storage/mail.log');
        $appUrl = getenv('APP_URL');
        $this->appUrl = rtrim(
            $appUrl !== false && $appUrl !== '' ? $appUrl : 'http://localhost:8000',
            '/'
        );
        $from = getenv('MAIL_FROM');
        $this->from = $from !== false && $from !== '' ? $from : 'no-reply@studynest.test';
    }

    public function logPath(): string
    {
        return $this->logPath;
    }

    /** Welcome email sent once, right after registration. */
    public function welcome(array $user): string
    {
        $body = "Hi {$user['name']},\n\n"
            . "Welcome to StudyNest! Your student account is ready.\n\n"
            . "Browse courses and track your progress from your dashboard:\n"
            . "{$this->appUrl}/dashboard/\n\n"
            . "Happy learning,\nThe StudyNest team\n";
        return $this->send($user['email'], 'Welcome to StudyNest', $body);
    }

    /** Confirmation sent once, when an enrolment is first created. */
    public function enrolmentConfirmation(array $user, array $course): string
    {
        $body = "Hi {$user['name']},\n\n"
            . "You are now enrolled in \"{$course['title']}\".\n\n"
            . "Start learning from your dashboard:\n"
            . "{$this->appUrl}/dashboard/\n"
            . "Or open the course directly:\n"
            . "{$this->appUrl}/course/?slug={$course['slug']}\n\n"
            . "Happy learning,\nThe StudyNest team\n";
        return $this->send(
            $user['email'],
            "Enrolment confirmed: {$course['title']}",
            $body
        );
    }

    /**
     * Render one email and append it to the local mail log.
     * Returns the rendered message (headers + body) for tests/review.
     */
    public function send(string $to, string $subject, string $body): string
    {
        $rendered = "From: {$this->from}\n"
            . "To: {$to}\n"
            . "Subject: {$subject}\n"
            . 'Date: ' . date('Y-m-d H:i:s') . "\n\n"
            . $body;
        $dir = dirname($this->logPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        file_put_contents(
            $this->logPath,
            $rendered . "\n----- end of email -----\n\n",
            FILE_APPEND | LOCK_EX
        );
        return $rendered;
    }
}
