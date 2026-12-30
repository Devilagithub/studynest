<?php
declare(strict_types=1);

namespace StudyNest;

/**
 * Server-side validation for course and lesson input. The same rules run
 * for the JSON API and the instructor forms, so browser checks are never
 * the only line of defence. Returns [errors by field, cleaned data].
 */
final class CourseValidator
{
    public const LEVELS = ['Beginner', 'Intermediate', 'Advanced'];
    public const STATUSES = ['draft', 'published'];

    /** Text value only when scalar; arrays/objects/bools are invalid input. */
    private static function text(mixed $value): ?string
    {
        return is_scalar($value) && !is_bool($value) ? trim((string) $value) : null;
    }

    public static function course(array $input, ?array $existing = null): array
    {
        $errors = [];
        $get = fn (string $key) => array_key_exists($key, $input)
            ? $input[$key]
            : ($existing[$key] ?? null);

        $title = self::text($get('title')) ?? '';
        if (mb_strlen($title) < 5 || mb_strlen($title) > 100) {
            $errors['title'] = 'Title must be between 5 and 100 characters.';
        }

        $description = self::text($get('description')) ?? '';
        if (mb_strlen($description) < 10) {
            $errors['description'] = 'Description must be at least 10 characters.';
        } elseif (mb_strlen($description) > 2000) {
            $errors['description'] = 'Description must be 2000 characters or fewer.';
        }

        $category = self::text($get('category')) ?? '';
        if (mb_strlen($category) < 2 || mb_strlen($category) > 60) {
            $errors['category'] = 'Category must be between 2 and 60 characters.';
        }

        $level = self::text($get('level')) ?? '';
        if (!in_array($level, self::LEVELS, true)) {
            $errors['level'] = 'Level must be Beginner, Intermediate, or Advanced.';
        }

        $priceRaw = $get('price');
        $price = is_numeric($priceRaw) && !is_bool($priceRaw) ? (float) $priceRaw : null;
        if ($price !== null && !is_finite($price)) { $price = null; }
        if ($price === null) {
            $errors['price'] = 'Price must be a number.';
        } elseif ($price < 0) {
            $errors['price'] = 'Price cannot be negative.';
        } elseif ($price > 10000) {
            $errors['price'] = 'Price must be 10000 or less.';
        }

        $status = self::text($get('status')) ?? '';
        if (!in_array($status, self::STATUSES, true)) {
            $errors['status'] = 'Status must be draft or published.';
        }

        $data = [
            'title' => $title,
            'description' => $description,
            'category' => $category,
            'level' => $level,
            'price' => $price === null ? 0.0 : round($price, 2),
            'status' => $status,
        ];
        return [$errors, $data];
    }

    public static function lesson(array $input, ?array $existing = null): array
    {
        $errors = [];
        $get = fn (string $key) => array_key_exists($key, $input)
            ? $input[$key]
            : ($existing[$key] ?? null);

        $title = self::text($get('title')) ?? '';
        if (mb_strlen($title) < 3 || mb_strlen($title) > 150) {
            $errors['title'] = 'Lesson title must be between 3 and 150 characters.';
        }

        $content = self::text($get('content')) ?? '';
        if (mb_strlen($content) > 5000) {
            $errors['content'] = 'Lesson content must be 5000 characters or fewer.';
        }

        $videoUrl = self::text($get('video_url')) ?? '';
        if ($videoUrl !== '' && (strlen($videoUrl) > 2048 || filter_var($videoUrl, FILTER_VALIDATE_URL) === false)) {
            $errors['video_url'] = 'Video URL must be a valid URL.';
        }

        $orderRaw = $get('sort_order');
        $order = null;
        if ($orderRaw !== null && $orderRaw !== '') {
            if (!is_numeric($orderRaw) || is_bool($orderRaw) || (int) $orderRaw < 1 || (int) $orderRaw > 10000) {
                $errors['sort_order'] = 'Order must be a positive whole number.';
            } else {
                $order = (int) $orderRaw;
            }
        }

        $data = [
            'title' => $title,
            'content' => $content,
            'video_url' => $videoUrl === '' ? null : $videoUrl,
            'sort_order' => $order,
        ];
        return [$errors, $data];
    }

    /** Unique URL slug from a title, e.g. "PHP Basics" -> "php-basics". */
    public static function slug(string $title, CourseRepository $courses): string
    {
        $base = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $title), '-'));
        if ($base === '') {
            $base = 'course';
        }
        $slug = $base;
        $suffix = 2;
        while ($courses->slugExists($slug)) {
            $slug = $base . '-' . $suffix++;
        }
        return $slug;
    }
}
