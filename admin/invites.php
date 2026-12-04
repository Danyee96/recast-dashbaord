<?php
/**
 * Personal invite links. Each link is unique to one creator, pre-fills their
 * name and auto-assigns their manager and tags when they finish onboarding.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/admin_layout.php';

$u = require_login(['owner', 'manager']);
[$scope, $sp] = creator_scope();
$newLink = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $name    = mb_substr(trim((string)($_POST['full_name'] ?? '')), 0, 190);
        $discord = mb_substr(trim((string)($_POST['discord'] ?? '')), 0, 120);
        $tags    = tags_to_string(parse_tags((string)($_POST['tags'] ?? '')));
        $mid     = $u['role'] === 'manager' ? (int)$u['id'] : (int)($_POST['manager_id'] ?? 0);
        if ($mid && !q_value("SELECT COUNT(*) FROM users WHERE id = ? AND active = 1 AND role IN ('owner','manager')", [$mid])) {
            $mid = 0;
        }
        $formId = (int)($_POST['form_id'] ?? 0);
        $chosen = $formId ? find_form($formId) : null;
        $formId = ($chosen && $chosen['active']) ? (int)$chosen['id'] : (int)(default_form()['id'] ?? 0);
        $token = random_token(16);
        q('INSERT INTO creators (token, form_id, full_name, discord, tags, manager_id, status, created_at, updated_at) VALUES (?,?,?,?,?,?,\'invited\',?,?)',
          [$token, $formId ?: null, $name ?: null, $discord ?: null, $tags ?: null, $mid ?: null, now(), now()]);
        flash('success', 'Invite link created. Copy it and send it to the creator on Discord.');
        redirect('admin/invites.php?new=' . urlencode($token));
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        q("DELETE FROM creators WHERE id = ? AND status = 'invited' AND $scope", array_merge([$id], $sp));
        flash('success', 'Invite removed. That link no longer works.');
        redirect('admin/invites.php');
    }
}

$newToken = (string)($_GET['new'] ?? '');
if (preg_match('/^[a-f0-9]{32}$/', $newToken)
    && q_value("SELECT COUNT(*) FROM creators c WHERE c.token = ? AND c.status = 'invited' AND $scope", array_merge([$newToken], $sp))) {
    $newLink = full_url('?t=' . $newToken);
}

$pending = q("SELECT c.*, m.name AS manager_name, f.name AS form_name FROM creators c
              LEFT JOIN users m ON m.id = c.manager_id LEFT JOIN forms f ON f.id = c.form_id
              WHERE $scope AND c.status = 'invited' ORDER BY c.created_at DESC", $sp)->fetchAll();
$managers = is_role('owner') ? managers_list() : [];
$forms = all_forms(true);
$defaultId = (int)(default_form()['id'] ?? 0);

admin_header('Invite links', 'invites');
?>
<div class="page-head">
  <div><span class="eyebrow">Personal onboarding links</span><h1>Invite links</h1></div>
</div>

<div class="grid-2">
  <section class="card glass">
    <h2 class="card-title">Pending invites <span class="badge plain"><?= count($pending) ?></span></h2>
    <?php if (!$pending): ?>
      <div class="empty"><?= icon('link') ?><p>No pending invites. Create one to send a creator their personal link.</p></div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>Creator</th><th>Form</th><th>Link</th><th>Manager</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($pending as $c): ?>
            <tr>
              <td><div class="who"><span class="avatar"><?= e(initials((string)($c['full_name'] ?: '?'))) ?></span><div>
                <strong><?= e($c['full_name'] ?: 'Unnamed invite') ?></strong>
                <small><?= e($c['discord'] ?: fmt_date($c['created_at'])) ?></small></div></div></td>
              <td><span class="tag"><?= e($c['form_name'] ?: 'Default') ?></span></td>
              <td style="min-width:220px"><div class="copy-row">
                <input class="input" id="l<?= (int)$c['id'] ?>" readonly value="<?= e(full_url('?t=' . $c['token'])) ?>">
                <button class="btn btn-sm" type="button" data-copy="l<?= (int)$c['id'] ?>"><?= icon('copy') ?></button>
              </div></td>
              <td class="muted"><?= e($c['manager_name'] ?: '—') ?></td>
              <td>
                <form method="post" data-confirm="Remove this invite? The link will stop working.">
                  <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                  <button class="btn btn-sm btn-danger" type="submit" title="Remove"><?= icon('trash') ?></button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

  <section class="card glass">
    <h2 class="card-title">Create an invite</h2>
    <?php if ($newLink): ?>
      <div class="alert alert-success" style="margin-bottom:14px">
        <strong style="display:block;margin-bottom:8px">New link ready</strong>
        <div class="copy-row"><input class="input" id="newLink" readonly value="<?= e($newLink) ?>"><button class="btn btn-sm" type="button" data-copy="newLink"><?= icon('copy') ?> Copy</button></div>
      </div>
    <?php endif; ?>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <label class="field"><span>Which form should they fill?</span>
        <select class="input" name="form_id">
          <?php foreach ($forms as $f): ?>
            <option value="<?= (int)$f['id'] ?>"<?= (int)$f['id'] === $defaultId ? ' selected' : '' ?>><?= e($f['name']) ?><?= $f['audience'] ? ' — ' . e($f['audience']) : '' ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field"><span>Creator name (optional)</span><input class="input" name="full_name" placeholder="Pre-fills the form for them"></label>
      <label class="field"><span>Discord username (optional)</span><input class="input" name="discord"></label>
      <?php if ($managers): ?>
        <label class="field"><span>Assign manager</span>
          <select class="input" name="manager_id">
            <option value="">Unassigned</option>
            <?php foreach ($managers as $m): ?><option value="<?= (int)$m['id'] ?>"><?= e($m['name']) ?></option><?php endforeach; ?>
          </select>
        </label>
      <?php else: ?>
        <p class="muted" style="font-size:13px;margin:0 0 14px">This creator will be assigned to you.</p>
      <?php endif; ?>
      <label class="field"><span>Tags (optional)</span><input class="input" name="tags" list="tagList" placeholder="e.g. UK, Gambling">
        <datalist id="tagList"><?php foreach (all_tags() as $t): ?><option value="<?= e($t) ?>"><?php endforeach; ?></datalist></label>
      <button class="btn btn-primary btn-block" type="submit"><?= icon('plus') ?> Create link</button>
    </form>
  </section>
</div>
<?php admin_footer();
