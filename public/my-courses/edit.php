<?php
declare(strict_types=1);

/**
 * Instructor UI: create / edit course form with inline server errors.
 * Ownership is checked on the server; another instructor's course id
 * in the URL gives a 403 page, not the form.
 */
require dirname(__DIR__, 2) . '/src/bootstrap.php';

use StudyNest\CourseValidator;
use StudyNest\View;

$user = $auth->requireRole(['instructor', 'admin']);
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$course = $id ? $courses->findById($id) : null;

if ($id && $course === null) {
    http_response_code(404);
    echo View::header($user, 'Course not found');
    echo '<main class="container"><div class="section-head"><h2>Course not found</h2>'
        . '<p><a href="/my-courses/">Back to My Courses</a></p></div></main>';
    echo View::footer();
    exit;
}
if ($course !== null && $user['role'] !== 'admin'
    && (int) $course['instructor_id'] !== (int) $user['id']) {
    http_response_code(403);
    echo View::header($user, 'Access denied');
    echo '<main class="container"><div class="section-head"><h2>Access denied</h2>'
        . '<p>You can only change your own courses.</p>'
        . '<p><a href="/my-courses/">Back to My Courses</a></p></div></main>';
    echo View::footer();
    exit;
}

$errors = [];
$values = $course ?? [
    'title' => '', 'description' => '', 'category' => '',
    'level' => 'Beginner', 'price' => '0', 'status' => 'draft',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$errors, $data] = CourseValidator::course($_POST, $course);
    $values = array_merge($values, $_POST);
    if ($errors === []) {
        if ($course === null) {
            $data['slug'] = CourseValidator::slug($data['title'], $courses);
            $courses->create($data, (int) $user['id']);
        } else {
            $courses->update($course['id'], $data);
        }
        header('Location: /my-courses/');
        exit;
    }
}

echo View::header($user, $course === null ? 'New course' : 'Edit course');
?>
<main class="container">
  <div class="form-card">
    <h2><?= $course === null ? 'New course' : 'Edit course' ?></h2>
    <p class="auth-sub">Courses start as drafts until you publish them.</p>
    <form method="post" novalidate>
      <div class="field">
        <label for="title">Title</label>
        <input id="title" name="title" type="text" required
               value="<?= View::e((string) $values['title']) ?>"
               <?= isset($errors['title']) ? 'aria-describedby="title-error"' : '' ?>>
        <?= View::fieldError($errors, 'title') ?>
      </div>
      <div class="field">
        <label for="description">Description</label>
        <textarea id="description" name="description" rows="4" required
          <?= isset($errors['description']) ? 'aria-describedby="description-error"' : '' ?>><?= View::e((string) $values['description']) ?></textarea>
        <?= View::fieldError($errors, 'description') ?>
      </div>
      <div class="field">
        <label for="category">Category</label>
        <input id="category" name="category" type="text" required
               value="<?= View::e((string) $values['category']) ?>"
               <?= isset($errors['category']) ? 'aria-describedby="category-error"' : '' ?>>
        <?= View::fieldError($errors, 'category') ?>
      </div>
      <div class="field">
        <label for="level">Level</label>
        <select id="level" name="level">
          <?php foreach (CourseValidator::LEVELS as $level): ?>
            <option value="<?= View::e($level) ?>" <?= $values['level'] === $level ? 'selected' : '' ?>>
              <?= View::e($level) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <?= View::fieldError($errors, 'level') ?>
      </div>
      <div class="field">
        <label for="price">Price (USD)</label>
        <input id="price" name="price" type="number" step="0.01" min="0" required
               value="<?= View::e((string) $values['price']) ?>"
               <?= isset($errors['price']) ? 'aria-describedby="price-error"' : '' ?>>
        <?= View::fieldError($errors, 'price') ?>
      </div>
      <div class="field">
        <label for="status">Status</label>
        <select id="status" name="status">
          <option value="draft" <?= $values['status'] === 'draft' ? 'selected' : '' ?>>Draft</option>
          <option value="published" <?= $values['status'] === 'published' ? 'selected' : '' ?>>Published</option>
        </select>
        <?= View::fieldError($errors, 'status') ?>
      </div>
      <button type="submit" class="btn auth-btn">
        <?= $course === null ? 'Create course' : 'Save changes' ?>
      </button>
      <p class="auth-alt"><a href="/my-courses/">Back to My Courses</a></p>
    </form>
  </div>
</main>
<?php echo View::footer(); ?>
