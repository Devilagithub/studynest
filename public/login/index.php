<?php
declare(strict_types=1);

/** Login page: generic error, lockout after 5 failed attempts. */
require dirname(__DIR__, 2) . '/src/bootstrap.php';

use StudyNest\View;

if ($auth->user() !== null) {
    header('Location: /dashboard/');
    exit;
}

$errors = [];
$formError = null;
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $emailRaw = $_POST['email'] ?? '';
    $email = is_string($emailRaw) && strlen($emailRaw) <= 254 ? strtolower(trim($emailRaw)) : '';
    if ($email === '') {
        $errors['email'] = 'Please enter your email address.';
    } elseif (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $errors['email'] = 'Please enter a valid email address.';
    }
    if (!is_string($_POST['password'] ?? null) || $_POST['password'] === '' || strlen($_POST['password']) > 72) {
        $errors['password'] = 'Please enter your password.';
    }

    if ($errors === []) {
        [$user, $formError] = $auth->attemptLogin(
            $email,
            $_POST['password'],
            $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        );
        if ($user !== null) {
            $auth->loginUser($user);
            header('Location: /dashboard/');
            exit;
        }
    }
}

echo View::header(null, 'Log in');
?>
<main class="container">
  <div class="auth-card">
    <h2>Welcome back</h2>
    <p class="auth-sub">Log in to continue learning.</p>
    <?php if ($formError !== null): ?>
      <p class="form-error" role="alert"><?= View::e($formError) ?></p>
    <?php endif; ?>
    <form method="post" action="/login/" novalidate>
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
          <input type="password" id="password" name="password" autocomplete="current-password"
                 <?= isset($errors['password']) ? 'aria-describedby="password-error"' : '' ?>>
          <button type="button" class="toggle-password" data-target="password"
                  aria-label="Show password">Show</button>
        </div>
        <?= View::fieldError($errors, 'password') ?>
      </div>
      <button type="submit" class="btn auth-btn">Log in</button>
    </form>
    <p class="auth-alt">New to StudyNest? <a href="/register/">Register</a></p>
  </div>
</main>
<script src="/assets/js/auth.js"></script>
<?php echo View::footer(); ?>
