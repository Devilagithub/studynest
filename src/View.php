<?php
declare(strict_types=1);

namespace StudyNest;

/** Shared page header/footer so every page shows the same role-aware nav. */
final class View
{
    public static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }

    public static function header(?array $user, string $title): string
    {
        $nav = '<a href="/">Home</a><a href="/#courses">Courses</a>';
        if ($user === null) {
            $nav .= '<a href="/login/">Log in</a><a href="/register/">Register</a>';
        } else {
            $nav .= '<a href="/dashboard/">Dashboard</a><a href="/my-orders/">My Orders</a>';
            if ($user['role'] === 'instructor') {
                $nav .= '<a href="/my-courses/">My Courses</a>';
            } elseif ($user['role'] === 'student') {
                $nav .= '<a href="/my-learning/">My Learning</a>';
            } elseif ($user['role'] === 'admin') {
                $nav .= '<a href="/my-courses/">My Courses</a><a href="/admin/">Admin</a>';
            }
            $nav .= '<span class="nav-user">' . self::e($user['name'])
                . ' (' . self::e(ucfirst($user['role'])) . ')</span>'
                . '<form class="logout-form" method="post" action="/logout.php">'
                . '<button type="submit" class="logout-btn">Log out</button></form>';
        }

        return '<!DOCTYPE html>' . "\n"
            . '<html lang="en"><head><meta charset="UTF-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
            . '<title>' . self::e($title) . ' - StudyNest</title>'
            . '<link rel="stylesheet" href="/assets/css/style.css?v=5"></head><body>'
            . '<header class="site-header"><div class="container header-inner">'
            . '<a class="logo" href="/">Study<span>Nest</span></a>'
            . '<nav>' . $nav . '</nav>'
            . '</div></header>' . "\n";
    }

    public static function footer(): string
    {
        return '<footer class="site-footer"><div class="container">'
            . 'StudyNest - built with PHP, PDO, and SQLite.</div></footer>'
            . '</body></html>' . "\n";
    }

    /** Inline error text under a form field, empty when the field is fine. */
    public static function fieldError(array $errors, string $field): string
    {
        if (!isset($errors[$field])) {
            return '';
        }
        return '<p class="field-error" id="' . $field . '-error">'
            . self::e($errors[$field]) . '</p>';
    }
}
