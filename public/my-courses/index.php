<?php
declare(strict_types=1);

/** Instructor-only page: courses taught by the logged-in instructor. */
require dirname(__DIR__, 2) . '/src/bootstrap.php';

use StudyNest\View;

$user = $auth->requireRole(['instructor']);
$courses = $users->coursesForInstructor((int) $user['id']);

echo View::header($user, 'My Courses');
?>
<main class="container">
  <div class="section-head">
    <h2>My Courses</h2>
    <p><?= count($courses) ?> course(s) taught by <?= View::e($user['name']) ?>.</p>
  </div>
  <div class="grid">
    <?php foreach ($courses as $course): ?>
      <article class="card">
        <div class="card-top">
          <span class="badge"><?= View::e($course['category']) ?></span>
          <span class="badge level"><?= View::e($course['level']) ?></span>
        </div>
        <h3><?= View::e($course['title']) ?></h3>
        <div class="card-meta"><span><?= (int) $course['lesson_count'] ?> lessons</span></div>
      </article>
    <?php endforeach; ?>
  </div>
</main>
<?php echo View::footer(); ?>
