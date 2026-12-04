<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/public_layout.php';

if (!tables_exist()) {
    redirect('admin/setup.php');
}
if (current_user()) {
    redirect('admin/index.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $pass  = (string)($_POST['password'] ?? '');

    // Simple brute-force protection: max 5 failed attempts per 10 minutes per session.
    $_SESSION['login_fails'] = array_filter($_SESSION['login_fails'] ?? [], fn($t) => $t > time() - 600);
    if (count($_SESSION['login_fails']) >= 5) {
        $error = 'Too many attempts. Please wait a few minutes and try again.';
    } else {
        $u = q_one('SELECT * FROM users WHERE LOWER(email) = ? AND active = 1', [$email]);
        if ($u && password_verify($pass, $u['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['uid'] = (int)$u['id'];
            unset($_SESSION['login_fails']);
            q('UPDATE users SET last_login_at = ? WHERE id = ?', [now(), $u['id']]);
            $to = $_SESSION['after_login'] ?? '';
            unset($_SESSION['after_login']);
            if ($to && strpos($to, '/admin/') !== false && strpos($to, '//') === false) {
                header('Location: ' . $to);
                exit;
            }
            redirect('admin/index.php');
        }
        $_SESSION['login_fails'][] = time();
        usleep(400000);
        $error = 'Wrong email or password.';
    }
}

public_head('Sign in · ' . cfg('site_name'));
?>
<div class="auth">
  <div class="card glass">
    <?= public_brand() ?>
    <h1>Team sign in</h1>
    <p class="lead">Access the creator dashboard.</p>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <form method="post">
      <?= csrf_field() ?>
      <label class="field"><span>Email</span><input class="input" type="email" name="email" autocomplete="username" required autofocus value="<?= e($_POST['email'] ?? '') ?>"></label>
      <label class="field"><span>Password</span><input class="input" type="password" name="password" autocomplete="current-password" required></label>
      <button class="btn btn-primary btn-block btn-lg" type="submit">Sign in <?= icon('arrow-right') ?></button>
    </form>
  </div>
</div>
</body>
</html>
