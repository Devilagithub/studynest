<?php
declare(strict_types=1);

/**
 * Admin panel (Day 6): overview stats, users list and courses list
 * with delete. Every part is admin-only: requireRole gives non-admin
 * users (student/instructor) a 403 page and guests a login redirect,
 * so no admin data leaks through direct URLs.
 */
require dirname(__DIR__, 2) . '/src/bootstrap.php';

use StudyNest\CoverUpload;
use StudyNest\View;

$user = $auth->requireRole(['admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['action'] ?? '') === 'delete_course') {
    $id = filter_input(INPUT_POST, 'course_id', FILTER_VALIDATE_INT);
    $course = $id ? $courses->findById($id) : null;
    if ($course !== null) {
        // Enrolments, lesson progress and lessons go with the course.
        $courses->delete($course['id']);
        CoverUpload::remove($course['cover_image'] ?? null);
    }
    header('Location: /admin/?deleted=1');
    exit;
}

$stats = $courses->adminStats();
$allUsers = $users->allUsers();
$allCourses = $courses->allForAdmin();

echo View::header($user, 'Admin Panel');
?>
<main class="container">
  <div class="section-head">
    <h2>Admin Panel</h2>
    <p>Overview of everything on StudyNest.</p>
  </div>

  <?php if (isset($_GET['deleted'])): ?>
    <p class="notice">Course deleted. Its enrolments and progress were removed too.</p>
  <?php endif; ?>

  <div class="stats-grid">
    <div class="stat-card">
      <span class="stat-num"><?= (int) $stats['users'] ?></span>
      <span class="stat-label">Total users</span>
    </div>
    <div class="stat-card">
      <span class="stat-num"><?= (int) $stats['courses'] ?></span>
      <span class="stat-label">Total courses</span>
    </div>
    <div class="stat-card">
      <span class="stat-num"><?= (int) $stats['enrolments'] ?></span>
      <span class="stat-label">Total enrolments</span>
    </div>
  </div>

  <div class="section-head"><h2>Users</h2></div>
  <div class="table-wrap">
    <table class="users-table">
      <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Joined</th></tr></thead>
      <tbody>
        <?php foreach ($allUsers as $row): ?>
          <tr>
            <td><?= View::e($row['name']) ?></td>
            <td><?= View::e($row['email']) ?></td>
            <td><?= View::e(ucfirst($row['role'])) ?></td>
            <td><?= View::e(date('d M Y', strtotime((string) $row['created_at']))) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <div class="section-head"><h2>Courses</h2></div>
  <div class="table-wrap">
    <table class="users-table">
      <thead><tr><th>Title</th><th>Instructor</th><th>Status</th><th>Enrolments</th><th>Action</th></tr></thead>
      <tbody>
        <?php foreach ($allCourses as $course): ?>
          <tr>
            <td><?= View::e($course['title']) ?></td>
            <td><?= View::e($course['instructor_name']) ?></td>
            <td><?= View::e(ucfirst($course['status'])) ?></td>
            <td><?= (int) $course['enrolled_count'] ?></td>
            <td>
              <form method="post" class="inline-form"
                    onsubmit="return confirm('Delete this course? Its enrolments and student progress will also be deleted.');">
                <input type="hidden" name="course_id" value="<?= (int) $course['id'] ?>">
                <button type="submit" name="action" value="delete_course" class="danger">Delete</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</main>
<?php echo View::footer(); ?>
