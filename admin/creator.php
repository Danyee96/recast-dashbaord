<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/admin_layout.php';

$u = require_login();
$id = (int)($_GET['id'] ?? 0);
$c = find_visible_creator($id);
if (!$c) {
    http_response_code(404);
    admin_header('Not found', 'creators');
    echo '<div class="card glass empty">' . icon('inbox') . '<p>Creator not found, or you don\'t have access.</p></div>';
    admin_footer();
    exit;
}

$canTags     = is_role('owner', 'manager');
$canNotes    = is_role('owner', 'manager');
$canManager  = is_role('owner');
$canContract = is_role('owner', 'finance');
$canDelete   = is_role('owner');

// ------------------------------------------------------------------ actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if (can_see_group('audience') && in_array($action, ['add_social_profile', 'save_insights'], true)) {
        try {
            if ($action === 'save_insights') {
                save_creator_insights($id, $_POST);
                flash('success', 'Audience insights saved.');
            } else {
                $platform = (string)($_POST['platform'] ?? '');
                $handle = social_handle((string)($_POST['handle'] ?? ''));
                if (!isset(SOCIAL_PLATFORMS[$platform]) || $handle === null) {
                    throw new RuntimeException('Choose a platform and enter a valid handle.');
                }
                if (q_value('SELECT id FROM creator_social_profiles WHERE creator_id = ? AND platform = ? AND LOWER(handle) = ?', [$id, $platform, mb_strtolower($handle)])) {
                    throw new RuntimeException('This social profile is already linked.');
                }
                q('INSERT INTO creator_social_profiles (creator_id, platform, handle) VALUES (?,?,?)', [$id, $platform, $handle]);
                flash('success', 'Social profile added.');
            }
        } catch (RuntimeException $e) {
            if ($e instanceof PDOException) throw $e;
            flash('error', $e->getMessage());
        }
        redirect('admin/creator.php?id=' . $id);
    }

    if ($action === 'save') {
        $set = [];
        $p = [];
        if ($canTags) {
            $set[] = 'tags = ?';
            $p[] = tags_to_string(parse_tags((string)($_POST['tags'] ?? ''))) ?: null;
        }
        if ($canNotes) {
            $set[] = 'notes = ?';
            $p[] = mb_substr(trim((string)($_POST['notes'] ?? '')), 0, 5000) ?: null;
        }
        if (can_see_group('audience')) {
            foreach (['creator_gender' => CREATOR_GENDERS, 'creator_type' => CREATOR_TYPES] as $column => $choices) {
                if (!isset($_POST[$column])) continue;
                $value = (string)$_POST[$column];
                if ($value === '' || in_array($value, $choices, true)) {
                    $set[] = "$column = ?";
                    $p[] = $value === '' ? null : $value;
                }
            }
        }
        if ($canManager) {
            $mid = (int)($_POST['manager_id'] ?? 0);
            $valid = $mid && q_value("SELECT COUNT(*) FROM users WHERE id = ? AND active = 1 AND role IN ('owner','manager')", [$mid]);
            $set[] = 'manager_id = ?';
            $p[] = $valid ? $mid : null;
        }
        if ($canContract && isset(CONTRACT_STATUSES[$_POST['contract_status'] ?? ''])) {
            $set[] = 'contract_status = ?';
            $p[] = $_POST['contract_status'];
        }
        if ($set) {
            $set[] = 'updated_at = ?';
            $p[] = now();
            $p[] = $c['id'];
            q('UPDATE creators SET ' . implode(', ', $set) . ' WHERE id = ?', $p);
            flash('success', 'Saved.');
        }
        redirect('admin/creator.php?id=' . $c['id']);
    }

    if ($action === 'delete' && $canDelete) {
        if (q_value('SELECT 1 FROM deals WHERE creator_id = ? LIMIT 1', [$id])) {
            flash('error', 'This creator has deal records and cannot be deleted.');
            redirect('admin/creator.php?id=' . $id);
        }
        foreach (creator_files($c) as $file) {
            $path = APP_ROOT . '/' . $file['path'];
            if (is_file($path)) {
                @unlink($path);
            }
        }
        q('DELETE FROM creators WHERE id = ?', [$c['id']]);
        flash('success', 'Creator deleted.');
        redirect('admin/creators.php');
    }
}

$answers = creator_answers($c);
$cForm = $c['form_id'] ? find_form((int)$c['form_id']) : null;
$groupTitles = ['basic' => 'Profile', 'audience' => 'Audience & stats', 'contract' => 'Contract details'];
$managers = $canManager ? managers_list() : [];

admin_header($c['full_name'] ?: 'Creator', 'creators');
?>
<div class="page-head">
  <div class="profile-head">
    <span class="avatar lg"><?= e(initials((string)($c['full_name'] ?: '?'))) ?></span>
    <div>
      <a class="eyebrow" href="<?= e(base_url('admin/creators.php')) ?>" style="color:var(--stone)">← Creators</a>
      <h1><?= e($c['full_name'] ?: 'Awaiting onboarding') ?></h1>
      <div class="tags" style="margin-top:8px">
        <?= status_badge($c['status']) ?>
        <?php if (can_see_group('contract')): ?><?= contract_badge($c['contract_status']) ?><?php endif; ?>
        <?php foreach (creator_tags($c) as $t): ?><span class="tag"><?= e($t) ?></span><?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<div class="grid-2">
  <div>
    <?php if ($c['status'] === 'invited'): ?>
      <section class="card glass">
        <h2 class="card-title">Waiting for this creator to onboard</h2>
        <p class="muted" style="margin:0 0 12px;font-size:14px">Send them this personal link on Discord. Their answers will appear here once they finish.</p>
        <div class="copy-row">
          <input class="input" id="inviteLink" readonly value="<?= e(full_url('onboard.php?t=' . $c['token'])) ?>">
          <button class="btn btn-sm" type="button" data-copy="inviteLink"><?= icon('copy') ?> Copy</button>
        </div>
      </section>
    <?php endif; ?>

    <?php foreach ($groupTitles as $group => $title):
        if (!can_see_group($group)) continue;
        $groupAnswers = array_filter($answers, fn($a) => $a['group'] === $group);
        if (!$groupAnswers) continue;
    ?>
      <section class="card glass">
        <h2 class="card-title"><?= e($title) ?></h2>
        <dl class="answers">
          <?php foreach ($groupAnswers as $a): ?>
            <div class="answer">
              <dt><?= e($a['label']) ?></dt>
              <dd>
                <?php if ($a['type'] === 'file'): ?>
                  <?php if (!$a['files']): ?><span class="muted">None uploaded</span><?php else: ?>
                    <div class="files">
                      <?php foreach ($a['files'] as $file): $url = base_url('admin/file.php?id=' . $c['id'] . '&i=' . $file['index']); ?>
                        <?php if ($file['mime'] === 'application/pdf' || str_starts_with($file['mime'], 'video/')): ?>
                          <a class="file-thumb pdf" href="<?= e($url) ?>" target="_blank" rel="noopener"><span><?= icon('file') ?><br><?= e($file['name']) ?></span></a>
                        <?php else: ?>
                          <a class="file-thumb" href="<?= e($url) ?>" target="_blank" rel="noopener"><img src="<?= e($url) ?>" alt="<?= e($file['name']) ?>" loading="lazy"></a>
                        <?php endif; ?>
                      <?php endforeach; ?>
                    </div>
                  <?php endif; ?>
                <?php else: $ans = display_answer($a['value']); ?>
                  <?= $ans !== '' ? e($ans) : '<span class="muted">—</span>' ?>
                <?php endif; ?>
              </dd>
            </div>
          <?php endforeach; ?>
        </dl>
      </section>
    <?php endforeach; ?>
    <?php if (can_see_group('audience')) require APP_ROOT . '/includes/creator-social-panel.php'; ?>
  </div>

  <div>
    <?php if ($canTags || $canNotes || $canManager || $canContract): ?>
    <section class="card glass">
      <h2 class="card-title">Manage</h2>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <?php if ($canManager): ?>
          <label class="field"><span>Assigned manager</span>
            <select class="input" name="manager_id">
              <option value="">Unassigned</option>
              <?php foreach ($managers as $m): ?><option value="<?= (int)$m['id'] ?>"<?= (int)$c['manager_id'] === (int)$m['id'] ? ' selected' : '' ?>><?= e($m['name']) ?></option><?php endforeach; ?>
            </select>
          </label>
        <?php endif; ?>
        <?php if ($canContract): ?>
          <label class="field"><span>Contract (DocuSign)</span>
            <select class="input" name="contract_status">
              <?php foreach (CONTRACT_STATUSES as $k => $v): ?><option value="<?= e($k) ?>"<?= $c['contract_status'] === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
            </select>
          </label>
        <?php endif; ?>
        <?php if ($canTags): ?>
          <?php admin_tags_field('Tags (comma separated)', 'e.g. UK, High FTD, Kick', (string)$c['tags']); ?>
        <?php endif; ?>
        <?php if (can_see_group('audience')): ?>
          <?php foreach (['creator_gender' => ['Creator gender', CREATOR_GENDERS], 'creator_type' => ['Creator type', CREATOR_TYPES]] as $column => [$label, $choices]): ?>
            <label class="field"><span><?= e($label) ?></span><select class="input" name="<?= e($column) ?>">
              <option value="">Unspecified</option>
              <?php foreach ($choices as $choice): ?><option<?= $c[$column] === $choice ? ' selected' : '' ?>><?= e($choice) ?></option><?php endforeach; ?>
            </select></label>
          <?php endforeach; ?>
        <?php endif; ?>
        <?php if ($canNotes): ?>
          <label class="field"><span>Internal notes</span>
            <textarea class="input" name="notes" rows="5" placeholder="Only the team can see this."><?= e((string)$c['notes']) ?></textarea>
          </label>
        <?php endif; ?>
        <button class="btn btn-primary btn-block" type="submit">Save changes</button>
      </form>
    </section>
    <?php endif; ?>

    <?php if (can_manage_contracts()):
        $contracts = q('SELECT id, title, status, signed_at, sent_at, created_at FROM contracts WHERE creator_id = ? ORDER BY created_at DESC', [$c['id']])->fetchAll(); ?>
    <section class="card glass">
      <h2 class="card-title">Contracts <a class="btn btn-sm" href="<?= e(base_url('admin/contract-edit.php?creator=' . $c['id'])) ?>"><?= icon('plus') ?> New</a></h2>
      <?php if (!$contracts): ?>
        <p class="muted" style="margin:0;font-size:13.5px">No contracts yet. Create one and send them the signing link.</p>
      <?php else: ?>
        <div style="display:grid;gap:8px">
          <?php foreach ($contracts as $kk): ?>
            <a class="contract-row" href="<?= e(base_url(($kk['status'] === 'draft' ? 'admin/contract-edit.php?id=' : 'admin/contract.php?id=') . $kk['id'])) ?>">
              <span><strong><?= e($kk['title']) ?></strong><small><?= e(fmt_date($kk['signed_at'] ?: ($kk['sent_at'] ?: $kk['created_at']))) ?></small></span>
              <?= contract_state_badge($kk['status']) ?>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
    <?php endif; ?>

    <section class="card glass">
      <h2 class="card-title">Details</h2>
      <div class="kv">
        <div><span>Form</span><strong><?= e($cForm['name'] ?? '—') ?></strong></div>
        <div><span>Manager</span><strong><?= e($c['manager_name'] ?: 'Unassigned') ?></strong></div>
        <div><span>Created</span><strong><?= e(fmt_date($c['created_at'], 'j M Y, H:i')) ?></strong></div>
        <div><span>Onboarded</span><strong><?= e(fmt_date($c['onboarded_at'], 'j M Y, H:i')) ?></strong></div>
        <?php if (is_role('owner', 'finance')): ?>
          <div><span>T&amp;Cs accepted</span><strong><?= e(fmt_date($c['terms_accepted_at'], 'j M Y, H:i')) ?></strong></div>
          <?php if ($c['terms_ip']): ?><div><span>Accepted from IP</span><strong><?= e($c['terms_ip']) ?></strong></div><?php endif; ?>
        <?php endif; ?>
      </div>
      <?php if (is_role('owner', 'finance') && $c['accepted_terms_body'] !== null): ?>
        <details class="accepted-terms">
          <summary>View accepted terms</summary>
          <div class="terms-text"><?= e($c['accepted_terms_body']) ?></div>
        </details>
      <?php endif; ?>
    </section>

    <?php if ($canContract && $c['status'] === 'onboarded'): ?>
      <?php $deals = q('SELECT id, title, status FROM deals WHERE creator_id = ? ORDER BY updated_at DESC', [$id])->fetchAll(); ?>
      <section class="card glass">
        <h2 class="card-title">Deals <a class="btn btn-sm" href="<?= e(base_url('admin/deals.php?creator_id=' . $id)) ?>#deal-editor">New deal</a></h2>
        <?php if (!$deals): ?><p class="muted">No deals yet.</p><?php endif; ?>
        <?php foreach ($deals as $deal): ?>
          <a class="contract-row" href="<?= e(base_url('admin/deals.php?id=' . $deal['id'])) ?>#deal-editor">
            <span><?= e($deal['title']) ?></span><span class="badge plain"><?= e($deal['status']) ?></span>
          </a>
        <?php endforeach; ?>
      </section>
    <?php endif; ?>

    <?php if ($canDelete): ?>
    <section class="card glass">
      <form method="post" data-confirm="Delete this creator and their uploaded files? This cannot be undone.">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="delete">
        <button class="btn btn-danger btn-block" type="submit"><?= icon('trash') ?> Delete creator</button>
      </form>
    </section>
    <?php endif; ?>
  </div>
</div>
<?php admin_footer();
