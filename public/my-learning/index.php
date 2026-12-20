<?php
declare(strict_types=1);

/** Student-only page: enrolled courses with progress. */
require dirname(__DIR__, 2) . '/src/bootstrap.php';

use StudyNest\View;

$user = $auth->requireRole(['student']);
$enrollments = $users->enrollmentsForStudent((int) $user['id']);

echo View::header($user, 'My Learning');
?>
<main class="container">
  <div class="section-head">
    <h2>My Learning</h2>
    <p><?= count($enrollments) ?> enrolled course(s) for <?= View::e($user['name']) ?>.</p>
  </div>
  <?php if ($enrollments === []): ?>
    <p>You are not enrolled in any course yet. <a href="/#courses">Browse courses</a></p>
  <?php else: ?>
    <div class="grid">
      <?php foreach ($enrollments as $row): ?>
        <article class="card">
          <div class="card-top">
            <span class="badge"><?= View::e($row['category']) ?></span>
          </div>
          <h3><?= View::e($row['title']) ?></h3>
          <div class="progress"><span style="width: <?= (int) $row['progress_percentage'] ?>%"></span></div>
          <div class="card-meta"><span><?= (int) $row['progress_percentage'] ?>% complete</span></div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</main>
<?php echo View::footer(); ?>
