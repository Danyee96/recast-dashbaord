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
    $newLink = full_url('onboard.php?t=' . $newToken);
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
  <h1>Invite links</h1>
</div>

<div class="invite-workspace">
  <section class="card glass">
    <h2 class="card-title">Create an invite</h2>
    <?php if ($newLink): ?>
      <div class="alert alert-success invite-created">
        <strong>New link ready</strong>
        <div class="copy-row"><input class="input" id="newLink" aria-label="New invite link" readonly value="<?= e($newLink) ?>"><button class="btn btn-sm" type="button" data-copy="newLink"><?= icon('copy') ?> Copy</button></div>
      </div>
    <?php endif; ?>
    <form class="invite-compose" method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <label class="field"><span>Onboarding form</span>
        <select class="input" name="form_id">
          <?php foreach ($forms as $f): ?>
            <option value="<?= (int)$f['id'] ?>"<?= (int)$f['id'] === $defaultId ? ' selected' : '' ?>><?= e($f['name']) ?><?= $f['audience'] ? ' — ' . e($f['audience']) : '' ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field"><span>Creator name (optional)</span><input class="input" name="full_name" placeholder="e.g. Jamie Smith"></label>
      <label class="field"><span>Discord username (optional)</span><input class="input" name="discord" placeholder="e.g. jamiecreates"></label>
      <?php if ($managers): ?>
        <label class="field"><span>Assign manager</span>
          <select class="input" name="manager_id">
            <option value="">Unassigned</option>
            <?php foreach ($managers as $m): ?><option value="<?= (int)$m['id'] ?>"><?= e($m['name']) ?></option><?php endforeach; ?>
          </select>
        </label>
      <?php else: ?>
        <p class="muted invite-assignment">This creator will be assigned to you.</p>
      <?php endif; ?>
      <?php admin_tags_field('Tags (optional)', 'e.g. UK, Gambling'); ?>
      <button class="btn btn-primary btn-block" type="submit"><?= icon('plus') ?> Create link</button>
    </form>
  </section>

  <section class="card glass">
    <h2 class="card-title">Pending invites <span class="badge plain"><?= count($pending) ?></span></h2>
    <?php if (!$pending): ?>
      <div class="empty"><?= icon('link') ?><p>No pending invites. Create one to send a creator their personal link.</p></div>
    <?php else: ?>
      <ul class="pending-invites">
        <?php foreach ($pending as $c): $linkId = 'l' . (int)$c['id']; ?>
          <li class="pending-invite">
            <div class="who">
              <span class="avatar"><?= e(initials((string)($c['full_name'] ?: '?'))) ?></span>
              <div>
                <strong><?= e($c['full_name'] ?: 'Unnamed invite') ?></strong>
                <small><?= e($c['discord'] ?: fmt_date($c['created_at'])) ?></small>
              </div>
            </div>
            <dl class="invite-details">
              <div><dt>Form</dt><dd><?= e($c['form_name'] ?: 'Default') ?></dd></div>
              <div><dt>Manager</dt><dd><?= e($c['manager_name'] ?: 'Unassigned') ?></dd></div>
            </dl>
            <div class="invite-link-row">
              <input class="input" id="<?= e($linkId) ?>" aria-label="Invite link" readonly value="<?= e(full_url('onboard.php?t=' . $c['token'])) ?>">
              <button class="btn btn-sm" type="button" data-copy="<?= e($linkId) ?>"><?= icon('copy') ?> Copy</button>
              <form method="post" data-confirm="Remove this invite? The link will stop working.">
                <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                <button class="btn btn-sm btn-danger" type="submit" aria-label="Remove invite" title="Remove invite"><?= icon('trash') ?></button>
              </form>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
</div>
<?php admin_footer();
