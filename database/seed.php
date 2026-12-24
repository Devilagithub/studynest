<?php
declare(strict_types=1);

/**
 * Realistic fictional seed data: 2 instructors, 6 students, 6 courses across
 * 4 categories, 3-5 lessons per course, and enrolments with varied progress.
 * Safe to re-run: existing seed rows are cleared first.
 */
function seed(PDO $pdo): void
{
    $pdo->beginTransaction();
    foreach (['login_attempts', 'lesson_completions', 'enrollments', 'lessons', 'courses', 'users'] as $table) {
        $pdo->exec("DELETE FROM {$table}");
    }

    // Demo password for every seeded account (documented in README).
    $hash = password_hash('password123', PASSWORD_DEFAULT);

    $insertUser = $pdo->prepare(
        'INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)'
    );
    $instructors = [];
    foreach ([
        ['Ayesha Rahman', 'ayesha.rahman@studynest.test'],
        ['Daniel Carter', 'daniel.carter@studynest.test'],
    ] as [$name, $email]) {
        $insertUser->execute([$name, $email, $hash, 'instructor']);
        $instructors[] = (int) $pdo->lastInsertId();
    }

    // One fictional admin account for testing role-based access (docs/AUTH.md).
    $insertUser->execute(['Site Admin', 'admin@studynest.test', $hash, 'admin']);

    $students = [];
    foreach ([
        ['Ali Hassan', 'ali.hassan@studynest.test'],
        ['Maria Gomez', 'maria.gomez@studynest.test'],
        ['Chen Wei', 'chen.wei@studynest.test'],
        ['Fatima Noor', 'fatima.noor@studynest.test'],
        ['James Osei', 'james.osei@studynest.test'],
        ['Sara Lindqvist', 'sara.lindqvist@studynest.test'],
    ] as [$name, $email]) {
        $insertUser->execute([$name, $email, $hash, 'student']);
        $students[] = (int) $pdo->lastInsertId();
    }

    // title, slug, description, category, level, price, instructor index, lessons
    $courses = [
        ['HTML & CSS Foundations', 'html-css-foundations',
         'Build clean, responsive web pages from scratch with semantic HTML and modern CSS layouts.',
         'Web Development', 'Beginner', 29.99, 0,
         ['How the web works', 'Semantic HTML structure', 'CSS selectors and the box model', 'Flexbox and Grid layouts', 'Responsive design basics']],
        ['JavaScript for Beginners', 'javascript-for-beginners',
         'Learn variables, functions, arrays, and DOM manipulation with small practical projects.',
         'Web Development', 'Beginner', 39.99, 0,
         ['Variables and data types', 'Functions and scope', 'Arrays and objects', 'Working with the DOM']],
        ['PHP & MySQL Web Apps', 'php-mysql-web-apps',
         'Create database-driven websites with PHP, PDO prepared statements, and secure login flows.',
         'Web Development', 'Intermediate', 54.99, 1,
         ['PHP syntax refresher', 'Forms and validation', 'PDO and prepared statements', 'Sessions and secure login', 'Building a CRUD app']],
        ['Data Analysis with Python', 'data-analysis-python',
         'Clean, explore, and visualise data using Python, pandas, and charts that tell a story.',
         'Data Science', 'Intermediate', 64.99, 1,
         ['Python refresher for analysts', 'Cleaning data with pandas', 'Grouping and summaries', 'Charts and dashboards']],
        ['UI Design Essentials', 'ui-design-essentials',
         'Design clear, attractive interfaces using layout, colour, typography, and spacing principles.',
         'Design', 'Beginner', 34.99, 0,
         ['Design principles that matter', 'Colour and typography', 'Layout and spacing systems']],
        ['Digital Marketing Basics', 'digital-marketing-basics',
         'Understand SEO, social media, and email marketing well enough to run a first campaign.',
         'Marketing', 'Beginner', 24.99, 1,
         ['How digital marketing works', 'SEO fundamentals', 'Social media content', 'Email campaigns and metrics']],
    ];

    $insertCourse = $pdo->prepare(
        'INSERT INTO courses (title, slug, description, category, level, price, instructor_id, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, \'published\')'
    );
    $insertLesson = $pdo->prepare(
        'INSERT INTO lessons (course_id, title, content, video_url, sort_order)
         VALUES (?, ?, ?, ?, ?)'
    );
    $courseIds = [];
    $lessonIds = [];
    foreach ($courses as [$title, $slug, $desc, $cat, $level, $price, $inst, $lessons]) {
        $insertCourse->execute([$title, $slug, $desc, $cat, $level, $price, $instructors[$inst]]);
        $courseId = (int) $pdo->lastInsertId();
        $courseIds[] = $courseId;
        $lessonIds[$courseId] = [];
        foreach ($lessons as $i => $lessonTitle) {
            $insertLesson->execute([
                $courseId,
                $lessonTitle,
                "Lesson notes for \"{$lessonTitle}\" will be added with the lesson player.",
                'https://example.com/videos/' . $slug . '/' . ($i + 1),
                $i + 1,
            ]);
            $lessonIds[$courseId][] = (int) $pdo->lastInsertId();
        }
    }

    // student index, course index, progress percentage
    $enrollments = [
        [0, 0, 100], [0, 1, 45], [1, 0, 60], [1, 4, 20], [2, 3, 75],
        [2, 1, 10], [3, 2, 30], [3, 0, 90], [4, 5, 55], [4, 3, 5],
        [5, 4, 80], [5, 2, 0],
    ];
    $insertEnrollment = $pdo->prepare(
        'INSERT INTO enrollments (student_id, course_id, progress_percentage) VALUES (?, ?, ?)'
    );
    $insertCompletion = $pdo->prepare(
        'INSERT INTO lesson_completions (student_id, lesson_id) VALUES (?, ?)'
    );
    $completionCount = 0;
    foreach ($enrollments as [$s, $c, $progress]) {
        $lessons = $lessonIds[$courseIds[$c]];
        $done = (int) round($progress / 100 * count($lessons));
        // Stored percentage is the real completed/total value, not the target.
        $exact = count($lessons) === 0 ? 0 : (int) round($done / count($lessons) * 100);
        $insertEnrollment->execute([$students[$s], $courseIds[$c], $exact]);
        for ($i = 0; $i < $done; $i++) {
            $insertCompletion->execute([$students[$s], $lessons[$i]]);
            $completionCount++;
        }
    }

    $pdo->commit();
    echo "Seeded 1 admin, 2 instructors, 6 students, 6 courses, "
        . array_sum(array_map(fn ($c) => count($c[7]), $courses))
        . " lessons, " . count($enrollments) . " enrollments, {$completionCount} lesson completions.\n";
}
