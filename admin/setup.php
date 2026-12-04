<?php
/**
 * One-time setup: creates the database tables and the first Owner account.
 * Locks itself automatically once an Owner exists.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/public_layout.php';

$dbError = null;
try {
    db();
} catch (Throwable $e) {
    $dbError = $e->getMessage();
}

if (!$dbError && tables_exist() && (int)q_value('SELECT COUNT(*) FROM users') > 0) {
    redirect('admin/login.php');
}

$error = '';
if (!$dbError && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name  = trim((string)($_POST['name'] ?? ''));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $pass  = (string)($_POST['password'] ?? '');

    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter your name and a valid email.';
    } elseif (strlen($pass) < 8) {
        $error = 'Password must be at least 8 characters.';
    } else {
        install_schema();
        q('INSERT INTO users (name, email, password_hash, role, active, created_at) VALUES (?,?,?,?,1,?)',
          [$name, $email, password_hash($pass, PASSWORD_DEFAULT), 'owner', now()]);
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)db()->lastInsertId();
        flash('success', 'Setup complete. Welcome to your Recast admin.');
        redirect('admin/index.php');
    }
}

public_head('Setup · ' . cfg('site_name'));
?>
<div class="auth">
  <div class="card glass">
    <?= public_brand() ?>
    <h1>Set up the portal</h1>
    <?php if ($dbError): ?>
      <p class="lead">We couldn't connect to the database.</p>
      <div class="alert alert-error">Check the database name, user and password in <strong>config.php</strong>.<?php if (cfg('debug')): ?><br><small><?= e($dbError) ?></small><?php endif; ?></div>
    <?php else: ?>
      <p class="lead">Create the first Owner account. You can add the rest of the team after.</p>
      <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
      <form method="post">
        <?= csrf_field() ?>
        <label class="field"><span>Your name</span><input class="input" name="name" required value="<?= e($_POST['name'] ?? '') ?>"></label>
        <label class="field"><span>Email</span><input class="input" type="email" name="email" required value="<?= e($_POST['email'] ?? '') ?>"></label>
        <label class="field"><span>Password (min 8 characters)</span><input class="input" type="password" name="password" required minlength="8"></label>
        <button class="btn btn-primary btn-block btn-lg" type="submit">Create Owner account <?= icon('arrow-right') ?></button>
      </form>
    <?php endif; ?>
  </div>
</div>
</body>
</html>
