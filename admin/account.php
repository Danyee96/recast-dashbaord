<?php
/** Change your own password. */
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/admin_layout.php';

$u = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $current = (string)($_POST['current'] ?? '');
    $new     = (string)($_POST['new'] ?? '');
    if (!password_verify($current, $u['password_hash'])) {
        flash('error', 'Your current password is wrong.');
    } elseif (strlen($new) < 8) {
        flash('error', 'New password must be at least 8 characters.');
    } else {
        q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $u['id']]);
        flash('success', 'Password updated.');
    }
    redirect('admin/account.php');
}

admin_header('My account');
?>
<div class="page-head"><div><span class="eyebrow"><?= e(ROLES[$u['role']]) ?></span><h1>My account</h1></div></div>
<section class="card glass" style="max-width:480px">
  <h2 class="card-title">Change password</h2>
  <form method="post">
    <?= csrf_field() ?>
    <label class="field"><span>Current password</span><input class="input" type="password" name="current" required autocomplete="current-password"></label>
    <label class="field"><span>New password (min 8)</span><input class="input" type="password" name="new" required minlength="8" autocomplete="new-password"></label>
    <button class="btn btn-primary" type="submit">Update password</button>
  </form>
</section>
<?php admin_footer();
