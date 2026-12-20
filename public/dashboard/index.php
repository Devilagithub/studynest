<?php
declare(strict_types=1);

/** Protected dashboard: logged-out visitors are redirected to /login/. */
require dirname(__DIR__, 2) . '/src/bootstrap.php';

use StudyNest\View;

$user = $auth->requireLogin();

echo View::header($user, 'Dashboard');
?>
<main class="container">
  <div class="section-head">
    <h2>Welcome, <?= View::e($user['name']) ?></h2>
    <p>You are logged in as <?= View::e($user['email']) ?>
       (<?= View::e(ucfirst($user['role'])) ?>).</p>
  </div>
  <div class="grid">
    <?php if ($user['role'] === 'instructor'): ?>
      <article class="card">
        <h3>My Courses</h3>
        <p class="desc">The courses you teach on StudyNest.</p>
        <div class="card-meta"><a href="/my-courses/">Open My Courses</a></div>
      </article>
    <?php elseif ($user['role'] === 'student'): ?>
      <article class="card">
        <h3>My Learning</h3>
        <p class="desc">Your enrolled courses and progress.</p>
        <div class="card-meta"><a href="/my-learning/">Open My Learning</a></div>
      </article>
    <?php elseif ($user['role'] === 'admin'): ?>
      <article class="card">
        <h3>Admin</h3>
        <p class="desc">All StudyNest accounts and roles.</p>
        <div class="card-meta"><a href="/admin/">Open Admin</a></div>
      </article>
    <?php endif; ?>
    <article class="card">
      <h3>Browse courses</h3>
      <p class="desc">See every course on the home page.</p>
      <div class="card-meta"><a href="/#courses">Open courses</a></div>
    </article>
  </div>
</main>
<?php echo View::footer(); ?>
