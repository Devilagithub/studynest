<?php
declare(strict_types=1);

namespace StudyNest;

/**
 * Course cover-image upload (Day 6).
 * Rules: JPG, PNG or WebP only, maximum 2 MB. Files are stored under
 * public/uploads/covers/ with a random name; the web path is saved on
 * the course record. Type is checked from the file contents (MIME),
 * not from the name the browser sends, so a renamed .txt/.exe fails.
 */
final class CoverUpload
{
    public const MAX_BYTES = 2 * 1024 * 1024; // 2 MB
    public const PLACEHOLDER = '/assets/img/course-placeholder.svg';
    private const TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public static function dir(): string
    {
        return dirname(__DIR__) . '/public/uploads/covers';
    }

    /** Web path for a course cover, or the clean placeholder when none. */
    public static function url(?string $coverImage): string
    {
        return ($coverImage !== null && $coverImage !== '')
            ? $coverImage : self::PLACEHOLDER;
    }

    /**
     * Validate and store one uploaded file.
     * Returns [error message or null, stored web path or null].
     * A form submitted with no file chosen is not an error: [null, null].
     */
    public static function store(?array $file): array
    {
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return [null, null];
        }
        if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE
            || (int) ($file['size'] ?? 0) > self::MAX_BYTES) {
            return ['Cover image is too large. Maximum size is 2 MB.', null];
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) {
            return ['Cover image upload failed. Please choose the image again.', null];
        }
        $mime = mime_content_type($file['tmp_name']);
        if (!isset(self::TYPES[$mime]) || getimagesize($file['tmp_name']) === false) {
            return ['Cover image must be a JPG, PNG or WebP image.', null];
        }
        if (!is_dir(self::dir())) {
            mkdir(self::dir(), 0775, true);
        }
        $name = bin2hex(random_bytes(12)) . '.' . self::TYPES[$mime];
        if (!move_uploaded_file($file['tmp_name'], self::dir() . '/' . $name)) {
            return ['Cover image could not be saved. Please try again.', null];
        }
        return [null, '/uploads/covers/' . $name];
    }

    /** Remove a stored cover file (replace / course delete). Placeholder-safe. */
    public static function remove(?string $coverImage): void
    {
        if ($coverImage === null || !str_starts_with($coverImage, '/uploads/covers/')) {
            return;
        }
        $path = self::dir() . '/' . basename($coverImage);
        if (is_file($path)) {
            unlink($path);
        }
    }
}
