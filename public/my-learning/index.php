<?php
declare(strict_types=1);

/** Student-only page: enrolled courses with progress. */
require dirname(__DIR__, 2) . '/src/bootstrap.php';

use StudyNest\View;

$user = $auth->requireRole(['student']);
$enrollments = $courses->myLearning((int) $user['id']);

echo View::header($user, 'My Learning');
?>
<main class="container">
  <div class="section-head">
    <h2>My Learning</h2>
    <p><?= count($enrollments) ?> enrolled course(s) for <?= View::e($user['name']) ?>.</p>
  </div>
  <?php if ($enrollments === []): ?>
    <div class="card empty-state">
      <h3>No courses yet</h3>
      <p>You are not enrolled in any course yet. Pick your first course and start learning.</p>
      <p><a class="btn" href="/#courses">Browse courses</a></p>
    </div>
  <?php else: ?>
    <div class="grid">
      <?php foreach ($enrollments as $row): ?>
        <article class="card">
          <div class="card-top">
            <span class="badge"><?= View::e($row['category']) ?></span>
          </div>
          <h3><?= View::e($row['title']) ?></h3>
          <p class="desc">By <?= View::e($row['instructor_name']) ?></p>
          <div class="progress"><span style="width: <?= (int) $row['progress_percentage'] ?>%"></span></div>
          <div class="card-meta">
            <span><?= (int) $row['progress_percentage'] ?>% complete
              (<?= (int) $row['completed_lessons'] ?>/<?= (int) $row['total_lessons'] ?> lessons)</span>
          </div>
          <div class="card-actions">
            <a class="btn" href="/course/?slug=<?= urlencode($row['slug']) ?>">Continue</a>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</main>
<?php echo View::footer(); ?>
