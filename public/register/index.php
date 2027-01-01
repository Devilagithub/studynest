<?php
declare(strict_types=1);

/** Register page: server-side validation, bcrypt hash, auto-login. */
require dirname(__DIR__, 2) . '/src/bootstrap.php';

use StudyNest\View;

if ($auth->user() !== null) {
    header('Location: /dashboard/');
    exit;
}

$errors = [];
$name = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$errors, $name, $email] = $auth->validateRegistration(
        is_string($_POST['name'] ?? null) ? $_POST['name'] : '',
        is_string($_POST['email'] ?? null) ? $_POST['email'] : '',
        is_string($_POST['password'] ?? null) ? $_POST['password'] : ''
    );
    if ($errors === []) {
        try {
            $user = $users->createStudent(
                $name,
                $email,
                password_hash($_POST['password'], PASSWORD_DEFAULT)
            );
            $mailer->welcome($user);
            $auth->loginUser($user);
            header('Location: /dashboard/');
            exit;
        } catch (PDOException $e) {
            // Unique email raced past the check above.
            $errors['email'] = 'An account with this email already exists. Try logging in.';
        }
    }
}

echo View::header(null, 'Register');
?>
<main class="container">
  <div class="auth-card">
    <h2>Create your account</h2>
    <p class="auth-sub">Register as a student and start learning.</p>
    <form method="post" action="/register/" novalidate>
      <div class="field">
        <label for="name">Full name</label>
        <input type="text" id="name" name="name" autocomplete="name"
               value="<?= View::e($name) ?>"
               <?= isset($errors['name']) ? 'aria-describedby="name-error"' : '' ?>>
        <?= View::fieldError($errors, 'name') ?>
      </div>
      <div class="field">
        <label for="email">Email address</label>
        <input type="email" id="email" name="email" autocomplete="email"
               value="<?= View::e($email) ?>"
               <?= isset($errors['email']) ? 'aria-describedby="email-error"' : '' ?>>
        <?= View::fieldError($errors, 'email') ?>
      </div>
      <div class="field">
        <label for="password">Password</label>
        <div class="password-row">
          <input type="password" id="password" name="password" autocomplete="new-password"
                 <?= isset($errors['password']) ? 'aria-describedby="password-error"' : '' ?>>
          <button type="button" class="toggle-password" data-target="password"
                  aria-label="Show password">Show</button>
        </div>
        <?= View::fieldError($errors, 'password') ?>
        <p class="field-hint">At least 8 characters.</p>
      </div>
      <button type="submit" class="btn auth-btn">Register</button>
    </form>
    <p class="auth-alt">Already have an account? <a href="/login/">Log in</a></p>
  </div>
</main>
<script src="/assets/js/auth.js"></script>
<?php echo View::footer(); ?>
