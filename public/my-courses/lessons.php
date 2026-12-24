<?php
declare(strict_types=1);

/**
 * Instructor UI: lesson manager for one course.
 * Add, edit, move up/down (reorder) and delete lessons, with a
 * confirmation before deleting. Ownership checked on the server.
 */
require dirname(__DIR__, 2) . '/src/bootstrap.php';

use StudyNest\CourseValidator;
use StudyNest\View;

$user = $auth->requireRole(['instructor', 'admin']);
$courseId = filter_input(INPUT_GET, 'course_id', FILTER_VALIDATE_INT);
$course = $courseId ? $courses->findById($courseId) : null;

if ($course === null) {
    http_response_code(404);
    echo View::header($user, 'Course not found');
    echo '<main class="container"><div class="section-head"><h2>Course not found</h2>'
        . '<p><a href="/my-courses/">Back to My Courses</a></p></div></main>';
    echo View::footer();
    exit;
}
if ($user['role'] !== 'admin' && (int) $course['instructor_id'] !== (int) $user['id']) {
    http_response_code(403);
    echo View::header($user, 'Access denied');
    echo '<main class="container"><div class="section-head"><h2>Access denied</h2>'
        . '<p>You can only change lessons in your own courses.</p>'
        . '<p><a href="/my-courses/">Back to My Courses</a></p></div></main>';
    echo View::footer();
    exit;
}

$errors = [];
$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT);
$editing = $editId ? $courses->findLesson($editId) : null;
if ($editing !== null && $editing['course_id'] !== $course['id']) {
    $editing = null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $lessonId = filter_input(INPUT_POST, 'lesson_id', FILTER_VALIDATE_INT);
    $lesson = $lessonId ? $courses->findLesson($lessonId) : null;
    $lessonHere = $lesson !== null && $lesson['course_id'] === $course['id'];

    if ($action === 'delete' && $lessonHere) {
        $courses->deleteLesson($lesson['id']);
        header('Location: /my-courses/lessons.php?course_id=' . $course['id']);
        exit;
    }
    if (($action === 'up' || $action === 'down') && $lessonHere) {
        $ids = array_column($courses->lessonsForCourse($course['id']), 'id');
        $pos = array_search($lesson['id'], $ids, true);
        $swap = $action === 'up' ? $pos - 1 : $pos + 1;
        if ($swap >= 0 && $swap < count($ids)) {
            [$ids[$pos], $ids[$swap]] = [$ids[$swap], $ids[$pos]];
            $courses->reorderLessons($course['id'], $ids);
        }
        header('Location: /my-courses/lessons.php?course_id=' . $course['id']);
        exit;
    }
    if ($action === 'save') {
        [$errors, $data] = CourseValidator::lesson($_POST, $editing);
        if ($errors === []) {
            if ($editing !== null) {
                $courses->updateLesson($editing['id'], $data);
            } else {
                $courses->createLesson($course['id'], $data);
            }
            header('Location: /my-courses/lessons.php?course_id=' . $course['id']);
            exit;
        }
    }
}

$lessons = $courses->lessonsForCourse($course['id']);
$form = $editing ?? ['title' => '', 'content' => '', 'video_url' => '', 'sort_order' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $errors !== []) {
    $form = array_merge($form, $_POST);
}

echo View::header($user, 'Lessons');
?>
<main class="container">
  <div class="section-head">
    <h2>Lessons: <?= View::e($course['title']) ?></h2>
    <p>
      <span class="badge <?= $course['status'] === 'published' ? 'published' : 'draft' ?>">
        <?= $course['status'] === 'published' ? 'Published' : 'Draft' ?>
      </span>
      <?= count($lessons) ?> lesson(s). <a href="/my-courses/">Back to My Courses</a>
    </p>
  </div>

  <div class="lesson-list">
    <?php foreach ($lessons as $i => $lesson): ?>
      <article class="card lesson-card">
        <div>
          <h3><?= (int) $lesson['sort_order'] ?>. <?= View::e($lesson['title']) ?></h3>
          <?php if ($lesson['content'] !== ''): ?>
            <p class="desc"><?= View::e($lesson['content']) ?></p>
          <?php endif; ?>
        </div>
        <div class="card-actions">
          <a href="/my-courses/lessons.php?course_id=<?= $course['id'] ?>&edit=<?= $lesson['id'] ?>">Edit</a>
          <?php if ($i > 0): ?>
            <form method="post" class="inline-form">
              <input type="hidden" name="lesson_id" value="<?= $lesson['id'] ?>">
              <button type="submit" name="action" value="up">Move up</button>
            </form>
          <?php endif; ?>
          <?php if ($i < count($lessons) - 1): ?>
            <form method="post" class="inline-form">
              <input type="hidden" name="lesson_id" value="<?= $lesson['id'] ?>">
              <button type="submit" name="action" value="down">Move down</button>
            </form>
          <?php endif; ?>
          <form method="post" class="inline-form"
                onsubmit="return confirm('Delete this lesson?');">
            <input type="hidden" name="lesson_id" value="<?= $lesson['id'] ?>">
            <button type="submit" name="action" value="delete" class="danger">Delete</button>
          </form>
        </div>
      </article>
    <?php endforeach; ?>
    <?php if ($lessons === []): ?>
      <p>No lessons yet. Add the first one below.</p>
    <?php endif; ?>
  </div>

  <div class="form-card">
    <h2><?= $editing !== null ? 'Edit lesson' : 'Add lesson' ?></h2>
    <form method="post" novalidate>
      <div class="field">
        <label for="title">Lesson title</label>
        <input id="title" name="title" type="text" required
               value="<?= View::e((string) $form['title']) ?>"
               <?= isset($errors['title']) ? 'aria-describedby="title-error"' : '' ?>>
        <?= View::fieldError($errors, 'title') ?>
      </div>
      <div class="field">
        <label for="content">Content</label>
        <textarea id="content" name="content" rows="3"><?= View::e((string) $form['content']) ?></textarea>
        <?= View::fieldError($errors, 'content') ?>
      </div>
      <div class="field">
        <label for="video_url">Video URL (optional)</label>
        <input id="video_url" name="video_url" type="url"
               value="<?= View::e((string) ($form['video_url'] ?? '')) ?>"
               <?= isset($errors['video_url']) ? 'aria-describedby="video_url-error"' : '' ?>>
        <?= View::fieldError($errors, 'video_url') ?>
      </div>
      <div class="field">
        <label for="sort_order">Order (optional, blank = last)</label>
        <input id="sort_order" name="sort_order" type="number" min="1"
               value="<?= View::e((string) $form['sort_order']) ?>"
               <?= isset($errors['sort_order']) ? 'aria-describedby="sort_order-error"' : '' ?>>
        <?= View::fieldError($errors, 'sort_order') ?>
      </div>
      <button type="submit" name="action" value="save" class="btn auth-btn">
        <?= $editing !== null ? 'Save lesson' : 'Add lesson' ?>
      </button>
      <?php if ($editing !== null): ?>
        <p class="auth-alt">
          <a href="/my-courses/lessons.php?course_id=<?= $course['id'] ?>">Cancel editing</a>
        </p>
      <?php endif; ?>
    </form>
  </div>
</main>
<?php echo View::footer(); ?>
