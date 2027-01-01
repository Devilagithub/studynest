<?php
declare(strict_types=1);

/**
 * Realistic fictional seed data: 2 instructors, 6 students, 20 published courses across
 * 5 categories (all levels, varied prices incl. free), 3-5 lessons per course, and enrolments with varied progress.
 * Safe to re-run: existing seed rows are cleared first.
 */
function seed(PDO $pdo): void
{
    $pdo->beginTransaction();
    foreach (['orders', 'login_attempts', 'lesson_completions', 'enrollments', 'lessons', 'courses', 'users'] as $table) {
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
        ['Advanced JavaScript Patterns', 'advanced-javascript-patterns',
         'Master closures, prototypes, async patterns and clean architecture in large JavaScript apps.',
         'Web Development', 'Advanced', 79.99, 0,
         ['Closures in depth', 'Async patterns', 'Architecture and testing']],
        ['Laravel API Development', 'laravel-api-development',
         'Build secure REST APIs with Laravel, validation, authentication and database relationships.',
         'Web Development', 'Advanced', 89.99, 1,
         ['Routing and controllers', 'Validation and resources', 'API authentication']],
        ['Responsive Web Design', 'responsive-web-design',
         'Free introduction to mobile-first layouts, flexible grids and media queries.',
         'Web Development', 'Beginner', 0, 0,
         ['Mobile-first thinking', 'Flexible grids', 'Media queries']],
        ['React Front-End Basics', 'react-front-end-basics',
         'Components, props, state and hooks for building modern interactive user interfaces.',
         'Web Development', 'Intermediate', 69.99, 0,
         ['Components and props', 'State and effects', 'Forms and lists']],
        ['SQL for Analysts', 'sql-for-analysts',
         'Query, join and summarise business data with practical SQL exercises.',
         'Data Science', 'Beginner', 0, 1,
         ['SELECT basics', 'Joins explained', 'Group by and reports']],
        ['Machine Learning Foundations', 'machine-learning-foundations',
         'Regression, classification and model evaluation explained with hands-on Python projects.',
         'Data Science', 'Advanced', 99.99, 1,
         ['What models learn', 'Regression and classification', 'Evaluating models']],
        ['Data Visualisation Studio', 'data-visualisation-studio',
         'Turn raw numbers into clear charts and dashboards people actually understand.',
         'Data Science', 'Intermediate', 49.99, 1,
         ['Choosing the right chart', 'Colour and clarity', 'Dashboard layout']],
        ['Advanced UI Systems', 'advanced-ui-systems',
         'Design systems, component libraries and accessibility for professional product teams.',
         'Design', 'Advanced', 84.99, 0,
         ['Design tokens', 'Component libraries', 'Accessibility checks']],
        ['Graphic Design Starter', 'graphic-design-starter',
         'Free starter course on composition, colour theory and typography for new designers.',
         'Design', 'Beginner', 0, 0,
         ['Composition basics', 'Colour theory', 'Typography choices']],
        ['UX Research Methods', 'ux-research-methods',
         'Interviews, usability tests and surveys that reveal what users really need.',
         'Design', 'Intermediate', 59.99, 0,
         ['Planning research', 'Usability testing', 'Sharing findings']],
        ['Social Media Strategy', 'social-media-strategy',
         'Plan content calendars, grow an audience and measure campaigns across platforms.',
         'Marketing', 'Intermediate', 44.99, 1,
         ['Audience research', 'Content calendars', 'Measuring results']],
        ['Advanced SEO Playbook', 'advanced-seo-playbook',
         'Technical SEO, site architecture and content strategy for competitive search results.',
         'Marketing', 'Advanced', 74.99, 1,
         ['Technical audits', 'Site architecture', 'Content strategy']],
        ['Email Marketing Essentials', 'email-marketing-essentials',
         'Free essentials: lists, welcome emails and campaigns that readers open.',
         'Marketing', 'Beginner', 0, 1,
         ['Building a list', 'Welcome emails', 'Campaign metrics']],
        ['Business Communication', 'business-communication',
         'Write clear emails, present ideas confidently and run productive meetings.',
         'Business', 'Beginner', 19.99, 0,
         ['Clear writing', 'Presenting ideas', 'Meeting skills']],
    ];

    $insertCourse = $pdo->prepare(
        'INSERT INTO courses (title, slug, description, category, level, price, instructor_id, status, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, \'published\', ?)'
    );
    $insertLesson = $pdo->prepare(
        'INSERT INTO lessons (course_id, title, content, video_url, sort_order)
         VALUES (?, ?, ?, ?, ?)'
    );
    $courseIds = [];
    $lessonIds = [];
    foreach ($courses as $ci => [$title, $slug, $desc, $cat, $level, $price, $inst, $lessons]) {
        // Spread creation dates so "newest" sorting is meaningful.
        $createdAt = date('Y-m-d H:i:s', strtotime('-' . (60 - $ci * 3) . ' days'));
        $insertCourse->execute([$title, $slug, $desc, $cat, $level, $price, $instructors[$inst], $createdAt]);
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

    // Day 8 sample orders: paid orders matching some enrolments above,
    // plus one failed and one pending attempt, so My Orders has history
    // for the student, instructor and admin views. Mock provider only.
    $insertOrder = $pdo->prepare(
        'INSERT INTO orders (student_id, course_id, amount, currency, status, provider, provider_ref, paid_at)
         VALUES (?, ?, ?, \'USD\', ?, \'mock\', ?, ?)'
    );
    $priceOf = fn (int $ci): float => (float) $courses[$ci][5];
    $sampleOrders = [
        // student index, course index, status
        [0, 0, 'paid'], [0, 1, 'paid'], [1, 0, 'paid'], [3, 2, 'paid'],
        [4, 6, 'failed'], [5, 9, 'pending'],
    ];
    foreach ($sampleOrders as $i => [$s, $c, $status]) {
        $insertOrder->execute([
            $students[$s], $courseIds[$c], $priceOf($c), $status,
            $status === 'pending' ? null : 'mock_seed_' . ($i + 1),
            $status === 'paid' ? date('Y-m-d H:i:s') : null,
        ]);
    }

    $pdo->commit();
    echo "Seeded 1 admin, 2 instructors, 6 students, " . count($courses) . " courses, "
        . array_sum(array_map(fn ($c) => count($c[7]), $courses))
        . " lessons, " . count($enrollments) . " enrollments, {$completionCount} lesson completions, " . count($sampleOrders) . " sample orders.\n";
}
