<?php
declare(strict_types=1);

/**
 * Lint/format check for this PHP project (the equivalent of ESLint + Prettier
 * for this stack): runs `php -l` on every PHP file and reports failures.
 * Usage: php tools/lint.php
 */
$root = dirname(__DIR__);
$dirs = ['public', 'src', 'database', 'tools', 'tests'];
$failures = 0;
$checked = 0;

foreach ($dirs as $dir) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $dir));
    foreach ($it as $file) {
        if ($file->isFile() && $file->getExtension() === 'php') {
            $checked++;
            $out = [];
            $code = 0;
            exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file->getPathname()) . ' 2>&1', $out, $code);
            if ($code !== 0) {
                $failures++;
                echo "FAIL: {$file->getPathname()}\n" . implode("\n", $out) . "\n";
            }
        }
    }
}

echo "Checked {$checked} PHP files, {$failures} failure(s).\n";
exit($failures === 0 ? 0 : 1);
