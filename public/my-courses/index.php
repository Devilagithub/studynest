<?php
declare(strict_types=1);

/**
 * Instructor UI: My Courses list with Draft/Published badges.
 * Admins see every course; instructors only their own. Publish, unpublish
 * and delete are handled here with the same ownership rule as the API.
 */
require dirname(__DIR__, 2) . '/src/bootstrap.php';

use StudyNest\View;

$user = $auth->requireRole(['instructor', 'admin']);
$message = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $action = (string) ($_POST['action'] ?? '');
    $course = $id ? $courses->findById($id) : null;
    $owns = $course !== null
        && ($user['role'] === 'admin' || (int) $course['instructor_id'] === (int) $user['id']);
    if (!$owns) {
        http_response_code(403);
        $message = 'You can only change your own courses.';
    } elseif ($action === 'publish' || $action === 'unpublish') {
        $courses->setStatus($course['id'], $action === 'publish' ? 'published' : 'draft');
        $message = $action === 'publish' ? 'Course published.' : 'Course moved to draft.';
    } elseif ($action === 'delete') {
        $courses->delete($course['id']);
        $message = 'Course deleted.';
    }
}

$list = $user['role'] === 'admin'
    ? $courses->allForAdmin()
    : $courses->forInstructor((int) $user['id']);

echo View::header($user, 'My Courses');
?>
<main class="container">
  <div class="section-head">
    <h2>My Courses</h2>
    <p><?= count($list) ?> course(s)<?= $user['role'] === 'admin' ? ' on StudyNest (admin view)' : ' taught by ' . View::e($user['name']) ?>.</p>
    <p><a class="btn" href="/my-courses/edit.php">New course</a></p>
  </div>
  <?php if ($message !== null): ?>
    <p class="notice"><?= View::e($message) ?></p>
  <?php endif; ?>
  <div class="grid">
    <?php foreach ($list as $course): ?>
      <article class="card">
        <div class="card-top">
          <span class="badge <?= $course['status'] === 'published' ? 'published' : 'draft' ?>">
            <?= $course['status'] === 'published' ? 'Published' : 'Draft' ?>
          </span>
          <span class="badge level"><?= View::e($course['level']) ?></span>
        </div>
        <h3><?= View::e($course['title']) ?></h3>
        <p class="desc"><?= View::e($course['description']) ?></p>
        <div class="card-meta">
          <span><?= View::e($course['category']) ?> &middot; <?= (int) $course['lesson_count'] ?> lessons
            &middot; <?= (int) $course['enrolled_count'] ?> enrolled
            <?php if ($user['role'] === 'admin'): ?>&middot; <?= View::e($course['instructor_name']) ?><?php endif; ?>
          </span>
          <span class="price">$<?= number_format((float) $course['price'], 2) ?></span>
        </div>
        <div class="card-actions">
          <a href="/my-courses/edit.php?id=<?= (int) $course['id'] ?>">Edit</a>
          <a href="/my-courses/lessons.php?course_id=<?= (int) $course['id'] ?>">Lessons</a>
          <a href="/course/?slug=<?= urlencode($course['slug']) ?>">View</a>
          <form method="post" class="inline-form">
            <input type="hidden" name="id" value="<?= (int) $course['id'] ?>">
            <button type="submit" name="action"
                    value="<?= $course['status'] === 'published' ? 'unpublish' : 'publish' ?>">
              <?= $course['status'] === 'published' ? 'Unpublish' : 'Publish' ?>
            </button>
          </form>
          <form method="post" class="inline-form"
                onsubmit="return confirm('Delete this course and all its lessons?');">
            <input type="hidden" name="id" value="<?= (int) $course['id'] ?>">
            <button type="submit" name="action" value="delete" class="danger">Delete</button>
          </form>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
</main>
<?php echo View::footer(); ?>
