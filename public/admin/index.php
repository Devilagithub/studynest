<?php
declare(strict_types=1);

/** Admin-only page: every account with its role. */
require dirname(__DIR__, 2) . '/src/bootstrap.php';

use StudyNest\View;

$user = $auth->requireRole(['admin']);
$all = $users->allUsers();

echo View::header($user, 'Admin');
?>
<main class="container">
  <div class="section-head">
    <h2>Admin</h2>
    <p><?= count($all) ?> account(s) on StudyNest.</p>
  </div>
  <table class="users-table">
    <thead><tr><th>Name</th><th>Email</th><th>Role</th></tr></thead>
    <tbody>
      <?php foreach ($all as $row): ?>
        <tr>
          <td><?= View::e($row['name']) ?></td>
          <td><?= View::e($row['email']) ?></td>
          <td><?= View::e(ucfirst($row['role'])) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</main>
<?php echo View::footer(); ?>
