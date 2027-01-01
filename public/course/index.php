<?php
declare(strict_types=1);

/**
 * Public course detail page: /course/?slug=...
 * Shows title, description, instructor, category, level, price and the
 * lesson list. Non-enrolled viewers see lesson titles only; enrolled
 * students (and the owner/admin) also see lesson content. Draft courses
 * and unknown slugs get a proper 404 page.
 */
require dirname(__DIR__, 2) . '/src/bootstrap.php';

use StudyNest\Api;
use StudyNest\CoverUpload;
use StudyNest\View;

$user = $auth->user();
$slug = trim((string) ($_GET['slug'] ?? ''));
$course = $slug !== '' ? $courses->findBySlug($slug) : null;

if ($course === null || !Api::canView($course, $user)) {
    http_response_code(404);
    echo View::header($user, 'Course not found');
    echo '<main class="container"><div class="section-head">'
        . '<h2>Course not found</h2>'
        . '<p>This course does not exist or is not published yet.</p>'
        . '<p><a href="/#courses">Browse published courses</a></p>'
        . '</div></main>';
    echo View::footer();
    exit;
}

// Day 4 actions: enrol / unenrol / mark lesson complete or unmark.
$message = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $user !== null) {
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'enrol') {
        if ((int) $course['instructor_id'] === (int) $user['id']) {
            $message = 'You cannot enrol in your own course.';
        } elseif ($user['role'] !== 'student') {
            $message = 'Only students can enrol in courses.';
        } elseif ($course['status'] !== 'published') {
            $message = 'This course is not published yet.';
        } elseif ($courses->isEnrolled((int) $user['id'], $course['id'])) {
            $message = 'You are already enrolled in this course.';
        } elseif ((float) $course['price'] > 0) {
            // Paid course (Day 8): create the pending order first, then
            // send the student to the mock sandbox checkout.
            $order = $checkout->startCheckout($user, $course);
            header('Location: /checkout/?order_id=' . $order['id']);
            exit;
        } else {
            try {
                $checkout->enrolFree($user, $course);
                $message = 'Enrolled. Happy learning!';
            } catch (\PDOException) {
                $message = 'You are already enrolled in this course.';
            }
        }
    } elseif ($action === 'unenrol'
        && $courses->isEnrolled((int) $user['id'], $course['id'])) {
        $courses->unenrol((int) $user['id'], $course['id']);
        $message = 'Unenrolled. Your progress in this course was deleted.';
    } elseif (($action === 'complete' || $action === 'unmark')
        && $courses->isEnrolled((int) $user['id'], $course['id'])) {
        $lessonId = filter_input(INPUT_POST, 'lesson_id', FILTER_VALIDATE_INT);
        $lesson = $lessonId ? $courses->findLesson($lessonId) : null;
        if ($lesson !== null && $lesson['course_id'] === $course['id']) {
            $courses->setLessonComplete((int) $user['id'], $lessonId, $action === 'complete');
        }
    }
}

if ($message === null && ($_GET['payment'] ?? '') === 'success') {
    $message = 'Payment confirmed (sandbox). You are enrolled - happy learning!';
} elseif ($message === null && ($_GET['payment'] ?? '') === 'cancelled') {
    $message = 'Checkout cancelled. Your order is still pending in My Orders if you want to resume.';
}
$enrolled = $user !== null && $courses->isEnrolled((int) $user['id'], $course['id']);
$isOwner = $user !== null && (int) $course['instructor_id'] === (int) $user['id'];
$completedIds = $enrolled ? $courses->completedLessonIds((int) $user['id'], $course['id']) : [];
$progress = $enrolled ? $courses->progressFor((int) $user['id'], $course['id']) : null;
$fullAccess = $enrolled
    || ($user !== null && ($user['role'] === 'admin'
        || (int) $course['instructor_id'] === (int) $user['id']));
$lessons = $courses->lessonsForCourse($course['id']);

echo View::header($user, $course['title']);
?>
<main class="container">
  <div class="course-hero">
    <img class="course-cover"
         src="<?= View::e(CoverUpload::url($course['cover_image'] ?? null)) ?>"
         alt="<?= View::e($course['title']) ?> cover image"
         onerror="this.onerror=null;this.src='<?= CoverUpload::PLACEHOLDER ?>'">
    <span class="badge"><?= View::e($course['category']) ?></span>
    <span class="badge level"><?= View::e($course['level']) ?></span>
    <?php if ($course['status'] === 'draft'): ?>
      <span class="badge draft">Draft</span>
    <?php endif; ?>
    <h2><?= View::e($course['title']) ?></h2>
    <p class="desc"><?= View::e($course['description']) ?></p>
    <div class="card-meta">
      <span>By <?= View::e($course['instructor_name']) ?> &middot; <?= count($lessons) ?> lessons</span>
      <span class="price">$<?= number_format((float) $course['price'], 2) ?></span>
    </div>
  </div>

  <?php if ($message !== null): ?>
    <p class="notice"><?= View::e($message) ?></p>
  <?php endif; ?>

  <div class="card enrol-box">
    <?php if ($user === null): ?>
      <p><strong>Log in to enrol</strong> in this course and track your progress.</p>
      <p><a class="btn" href="/login/">Log in</a> <a href="/register/">Register</a></p>
    <?php elseif ($isOwner): ?>
      <p><strong>Your course.</strong>
         <?= (int) $course['enrolled_count'] ?> student(s) enrolled.</p>
      <p><a href="/my-courses/lessons.php?course_id=<?= (int) $course['id'] ?>">Manage lessons</a>
         &middot; <a href="/my-courses/">My Courses</a></p>
    <?php elseif ($enrolled): ?>
      <p><strong>You are enrolled.</strong>
         <?= (int) $progress['completed'] ?> of <?= (int) $progress['total'] ?> lessons complete
         (<?= (int) $progress['percent'] ?>%).</p>
      <div class="progress"><span style="width: <?= (int) $progress['percent'] ?>%"></span></div>
      <form method="post" class="inline-form"
            onsubmit="return confirm('Unenrol? Your progress in this course will be deleted.');">
        <button type="submit" name="action" value="unenrol" class="danger">Unenrol</button>
      </form>
    <?php elseif ($user['role'] === 'student'): ?>
      <?php if ((float) $course['price'] > 0): ?>
        <p><strong>Not enrolled yet.</strong> This is a paid course
           ($<?= number_format((float) $course['price'], 2) ?>). Enrolling creates
           an order and opens the sandbox checkout - no real payment is taken.</p>
      <?php else: ?>
        <p><strong>Not enrolled yet.</strong> This course is free. Enrol to open every lesson and track progress.</p>
      <?php endif; ?>
      <form method="post">
        <button type="submit" name="action" value="enrol" class="btn auth-btn">Enrol now</button>
      </form>
    <?php else: ?>
      <p>Only students can enrol in courses.</p>
    <?php endif; ?>
  </div>

  <div class="section-head">
    <h2>Lessons</h2>
    <?php if (!$fullAccess): ?>
      <p>Enrol in this course to see the full lesson content.</p>
    <?php endif; ?>
  </div>
  <div class="lesson-list">
    <?php foreach ($lessons as $lesson): ?>
      <article class="card">
        <h3><?= (int) $lesson['sort_order'] ?>. <?= View::e($lesson['title']) ?></h3>
        <?php if ($fullAccess && $lesson['content'] !== ''): ?>
          <p class="desc"><?= View::e($lesson['content']) ?></p>
        <?php endif; ?>
        <?php if ($enrolled): ?>
          <?php $done = in_array($lesson['id'], $completedIds, true); ?>
          <form method="post" class="inline-form">
            <input type="hidden" name="lesson_id" value="<?= (int) $lesson['id'] ?>">
            <button type="submit" name="action" value="<?= $done ? 'unmark' : 'complete' ?>">
              <?= $done ? 'Completed - unmark' : 'Mark complete' ?>
            </button>
          </form>
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
    <?php if ($lessons === []): ?>
      <p>No lessons in this course yet.</p>
    <?php endif; ?>
  </div>
  <p><a href="/#courses">Back to all courses</a></p>
</main>
<?php echo View::footer(); ?>
