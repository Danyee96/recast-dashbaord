<?php
/** Team & access — Owners only. */
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/admin_layout.php';

$me = require_login(['owner']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $name  = trim((string)($_POST['name'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $role  = (string)($_POST['role'] ?? '');
        $pass  = (string)($_POST['password'] ?? '');
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !isset(ROLES[$role])) {
            flash('error', 'Please fill in name, a valid email and a role.');
        } elseif (strlen($pass) < 8) {
            flash('error', 'Password must be at least 8 characters.');
        } elseif (q_value('SELECT COUNT(*) FROM users WHERE LOWER(email) = ?', [$email])) {
            flash('error', 'Someone with that email already exists.');
        } else {
            q('INSERT INTO users (name, email, password_hash, role, active, created_at) VALUES (?,?,?,?,1,?)',
              [$name, $email, password_hash($pass, PASSWORD_DEFAULT), $role, now()]);
            flash('success', "$name added. Share their email and password with them privately.");
        }
        redirect('admin/users.php');
    }

    $id = (int)($_POST['id'] ?? 0);
    $target = q_one('SELECT * FROM users WHERE id = ?', [$id]);
    if (!$target) {
        redirect('admin/users.php');
    }
    $ownerCount = (int)q_value("SELECT COUNT(*) FROM users WHERE role = 'owner' AND active = 1");
    $isLastOwner = $target['role'] === 'owner' && $target['active'] && $ownerCount <= 1;

    if ($action === 'update') {
        $role = (string)($_POST['role'] ?? $target['role']);
        $active = !empty($_POST['active']) ? 1 : 0;
        if (!isset(ROLES[$role])) {
            $role = $target['role'];
        }
        if ($isLastOwner && ($role !== 'owner' || !$active)) {
            flash('error', 'You need at least one active Owner.');
        } else {
            q('UPDATE users SET role = ?, active = ? WHERE id = ?', [$role, $active, $id]);
            if ($role !== 'manager' && $role !== 'owner') {
                q('UPDATE creators SET manager_id = NULL WHERE manager_id = ?', [$id]);
            }
            flash('success', 'Access updated for ' . $target['name'] . '.');
        }
    }

    if ($action === 'password') {
        $pass = (string)($_POST['password'] ?? '');
        if (strlen($pass) < 8) {
            flash('error', 'Password must be at least 8 characters.');
        } else {
            q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $id]);
            flash('success', 'Password reset for ' . $target['name'] . '.');
        }
    }
    redirect('admin/users.php');
}

$users = q("SELECT u.*, (SELECT COUNT(*) FROM creators c WHERE c.manager_id = u.id) AS creators
            FROM users u ORDER BY u.active DESC, u.role, u.name")->fetchAll();

admin_header('Team & access', 'team');
?>
<div class="page-head">
  <div><span class="eyebrow">Who can see what</span><h1>Team &amp; access</h1></div>
</div>

<div class="grid-2">
  <section class="card glass">
    <h2 class="card-title">Team members</h2>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>Person</th><th>Role</th><th>Creators</th><th>Last sign in</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($users as $x): ?>
          <tr<?= $x['active'] ? '' : ' style="opacity:.5"' ?>>
            <td><div class="who"><span class="avatar"><?= e(initials($x['name'])) ?></span><div><strong><?= e($x['name']) ?><?= (int)$x['id'] === (int)$me['id'] ? ' (you)' : '' ?></strong><small><?= e($x['email']) ?></small></div></div></td>
            <td colspan="1">
              <form method="post" style="display:flex;gap:8px;align-items:center">
                <?= csrf_field() ?><input type="hidden" name="action" value="update"><input type="hidden" name="id" value="<?= (int)$x['id'] ?>">
                <select class="input" name="role" aria-label="<?= e('Role for ' . $x['name']) ?>" style="height:36px;width:auto;font-size:13px">
                  <?php foreach (ROLES as $k => $v): ?><option value="<?= e($k) ?>"<?= $x['role'] === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
                </select>
                <label style="display:flex;gap:6px;align-items:center;font-size:13px;color:var(--ink-2)"><input type="checkbox" name="active" value="1"<?= $x['active'] ? ' checked' : '' ?>> Active</label>
                <button class="btn btn-sm" type="submit">Save</button>
              </form>
            </td>
            <td class="muted"><?= (int)$x['creators'] ?></td>
            <td class="muted"><?= e(fmt_date($x['last_login_at'], 'j M, H:i')) ?></td>
            <td>
              <details>
                <summary class="btn btn-sm" style="list-style:none">Reset password</summary>
                <form method="post" style="display:flex;gap:6px;margin-top:8px">
                  <?= csrf_field() ?><input type="hidden" name="action" value="password"><input type="hidden" name="id" value="<?= (int)$x['id'] ?>">
                  <input class="input" type="text" name="password" minlength="8" placeholder="New password" style="height:36px;font-size:13px">
                  <button class="btn btn-sm btn-primary" type="submit">Set</button>
                </form>
              </details>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <div>
    <section class="card glass">
      <h2 class="card-title">Add a team member</h2>
      <form method="post">
        <?= csrf_field() ?><input type="hidden" name="action" value="create">
        <label class="field"><span>Name</span><input class="input" name="name" required></label>
        <label class="field"><span>Email</span><input class="input" type="email" name="email" required></label>
        <label class="field"><span>Role</span>
          <select class="input" name="role">
            <option value="manager">Manager</option><option value="finance">Finance</option><option value="owner">Owner</option>
          </select>
        </label>
        <label class="field"><span>Temporary password (min 8)</span><input class="input" type="text" name="password" minlength="8" required></label>
        <button class="btn btn-primary btn-block" type="submit"><?= icon('plus') ?> Add member</button>
      </form>
    </section>
    <section class="card glass">
      <h2 class="card-title">What each role can see</h2>
      <div class="kv" style="gap:14px">
        <div style="display:block"><strong>Owner</strong><br><span>Everything: all creators, stats, contract details, team and exports.</span></div>
        <div style="display:block"><strong>Manager</strong><br><span>Only the creators assigned to them. Profile and audience stats — no contract or finance details.</span></div>
        <div style="display:block"><strong>Finance</strong><br><span>All creators' contract details and contract status — no audience stats.</span></div>
      </div>
    </section>
  </div>
</div>
<?php admin_footer();
