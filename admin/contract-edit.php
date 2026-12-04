<?php
/** Write a contract (or load a template), then create its signing link. Owners and Finance. */
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/admin_layout.php';

$me = require_login(['owner', 'finance']);

$k = isset($_GET['id']) ? find_contract((int)$_GET['id']) : null;
if (isset($_GET['id']) && !$k) {
    flash('error', 'Contract not found.');
    redirect('admin/contracts.php');
}
if ($k && $k['status'] !== 'draft') {
    redirect('admin/contract.php?id=' . $k['id']); // sent contracts are locked
}

$val = [
    'creator_id'      => (int)($k['creator_id'] ?? ($_GET['creator'] ?? 0)),
    'recipient_name'  => (string)($k['recipient_name'] ?? ''),
    'recipient_email' => (string)($k['recipient_email'] ?? ''),
    'title'           => (string)($k['title'] ?? ''),
    'body'            => (string)($k['body'] ?? ''),
];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? 'save';

    if ($action === 'delete' && $k) {
        q('DELETE FROM contracts WHERE id = ? AND status = \'draft\'', [$k['id']]);
        flash('success', 'Draft deleted.');
        redirect('admin/contracts.php');
    }

    $val = [
        'creator_id'      => (int)($_POST['creator_id'] ?? 0),
        'recipient_name'  => trim(mb_substr((string)($_POST['recipient_name'] ?? ''), 0, 190)),
        'recipient_email' => trim(mb_substr((string)($_POST['recipient_email'] ?? ''), 0, 190)),
        'title'           => trim(mb_substr((string)($_POST['title'] ?? ''), 0, 190)),
        'body'            => rtrim(mb_substr((string)($_POST['body'] ?? ''), 0, 60000)),
    ];
    $creator = $val['creator_id'] ? q_one('SELECT * FROM creators WHERE id = ?', [$val['creator_id']]) : null;
    if (!$creator) {
        $val['creator_id'] = 0;
    }

    if ($val['title'] === '' || trim($val['body']) === '') {
        $error = 'Please add a title and the contract text.';
    } elseif (!$creator && $val['recipient_name'] === '') {
        $error = 'Choose a creator, or type the name of the person signing.';
    } elseif ($val['recipient_email'] !== '' && !filter_var($val['recipient_email'], FILTER_VALIDATE_EMAIL)) {
        $error = "The signer's email doesn't look right.";
    }

    $rendered = null;
    if (!$error && $action === 'send') {
        $vars = contract_vars($creator, $val['recipient_name'], $val['recipient_email']);
        [$title, $m1] = fill_placeholders($val['title'], $vars);
        [$rendered, $m2] = fill_placeholders($val['body'], $vars);
        $missing = array_unique(array_merge($m1, $m2));
        if ($missing) {
            $error = 'These placeholders have no value for this signer: '
                . implode(', ', array_map(fn($m) => '{{' . $m . '}}', $missing))
                . '. Type the details in directly, or fill them in on the creator\'s profile.';
            $rendered = null;
        }
    }

    if (!$error) {
        $now = now();
        $name  = $val['recipient_name'] !== '' ? $val['recipient_name'] : ($creator['full_name'] ?? null);
        $email = $val['recipient_email'] !== '' ? $val['recipient_email'] : ($creator['email'] ?? null);
        if ($k) {
            q('UPDATE contracts SET creator_id=?, recipient_name=?, recipient_email=?, title=?, body=?, updated_at=? WHERE id=? AND status=\'draft\'',
              [$val['creator_id'] ?: null, $name, $email, $val['title'], $val['body'], $now, $k['id']]);
            $id = (int)$k['id'];
        } else {
            q('INSERT INTO contracts (token, creator_id, recipient_name, recipient_email, title, body, status, created_by, created_at, updated_at)
               VALUES (?,?,?,?,?,?,\'draft\',?,?,?)',
              [random_token(32), $val['creator_id'] ?: null, $name, $email, $val['title'], $val['body'], $me['id'], $now, $now]);
            $id = (int)db()->lastInsertId();
        }

        if ($action === 'send') {
            q('UPDATE contracts SET title=?, rendered_body=?, body_hash=?, status=\'sent\', sent_at=?, updated_at=? WHERE id=?',
              [$title, $rendered, hash('sha256', $rendered), $now, $now, $id]);
            sync_creator_contract_status($val['creator_id'] ?: null);
            flash('success', 'Signing link created. Copy it and send it to the signer.');
            redirect('admin/contract.php?id=' . $id);
        }
        flash('success', 'Draft saved.');
        redirect('admin/contract-edit.php?id=' . $id);
    }
}

// Data for the editor: creators (with placeholder values) and templates.
$creators = q("SELECT * FROM creators WHERE full_name IS NOT NULL AND full_name <> '' ORDER BY full_name")->fetchAll();
$creatorVars = [];
foreach ($creators as $c) {
    $v = contract_vars($c);
    $v['_haslegal'] = $v['legal_name'] !== (string)$c['full_name'];
    $creatorVars[$c['id']] = $v;
}
$templates = q('SELECT id, name, title, body FROM contract_templates ORDER BY name')->fetchAll();
$editorData = [
    'creators'  => $creatorVars,
    'templates' => array_column($templates, null, 'id'),
    'base'      => contract_vars(null),
];

admin_header($k ? 'Edit contract' : 'New contract', 'contracts');
?>
<form method="post" id="contractForm">
  <?= csrf_field() ?>
  <div class="page-head">
    <div>
      <a class="eyebrow" href="<?= e(base_url('admin/contracts.php')) ?>" style="color:var(--stone)">← Contracts</a>
      <h1><?= $k ? 'Edit draft' : 'New contract' ?></h1>
    </div>
    <div class="actions">
      <button class="btn" type="submit" name="action" value="save">Save draft</button>
      <button class="btn btn-primary" type="submit" name="action" value="send" data-send><?= icon('link') ?> Create signing link</button>
    </div>
  </div>

  <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

  <div class="grid-2 contract-grid">
    <section>
      <div class="card glass">
        <h2 class="card-title">1. Who is signing?</h2>
        <label class="field"><span>Creator</span>
          <select class="input" name="creator_id" id="creatorSelect">
            <option value="0">Someone not in the creators list</option>
            <?php foreach ($creators as $c): ?>
              <option value="<?= (int)$c['id'] ?>"<?= $val['creator_id'] === (int)$c['id'] ? ' selected' : '' ?>><?= e($c['full_name']) ?><?= $c['email'] ? ' — ' . e($c['email']) : '' ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <div class="qb-row3">
          <label class="field"><span>Signer name <small class="muted">(optional for creators)</small></span><input class="input" name="recipient_name" id="recipientName" value="<?= e($val['recipient_name']) ?>" placeholder="Taken from the creator"></label>
          <label class="field"><span>Signer email <small class="muted">(optional)</small></span><input class="input" type="email" name="recipient_email" id="recipientEmail" value="<?= e($val['recipient_email']) ?>" placeholder="Taken from the creator"></label>
        </div>
      </div>

      <div class="card glass">
        <h2 class="card-title">2. Contract text
          <span style="display:flex;gap:8px">
            <select class="input" id="templateSelect" aria-label="Contract template" style="height:36px;font-size:13px;width:auto;min-width:200px">
              <option value="">Load a template…</option>
              <?php foreach ($templates as $t): ?><option value="<?= (int)$t['id'] ?>"><?= e($t['name']) ?></option><?php endforeach; ?>
            </select>
          </span>
        </h2>
        <label class="field"><span>Title</span><input class="input" name="title" id="cTitle" value="<?= e($val['title']) ?>" placeholder="e.g. Recast Creator Agreement" required></label>
        <div class="label">Insert a detail <small class="muted">— filled in automatically for the signer</small></div>
        <div class="ph-chips">
          <?php foreach (CONTRACT_PLACEHOLDERS as $ph => $label): ?>
            <button type="button" class="chip" data-ph="<?= e($ph) ?>"><?= e($label) ?></button>
          <?php endforeach; ?>
        </div>
        <textarea class="input contract-text" name="body" id="cBody" rows="20" placeholder="Write or paste the contract here…"><?= e($val['body']) ?></textarea>
        <p class="muted" style="font-size:12.5px;margin:8px 0 0">Formatting: <code># Heading</code> · <code>## Sub-heading</code> · <code>- bullet</code> · <code>**bold**</code> · blank line = new paragraph</p>
      </div>
    </section>

    <aside>
      <div class="card glass preview-card">
        <h2 class="card-title">Preview <span class="muted" style="font:500 12px var(--font-body)">as the signer will see it</span></h2>
        <div class="paper-inline">
          <div class="paper-title" id="pvTitle"></div>
          <div class="paper-body" id="pvBody"></div>
          <div class="pv-sign"><div class="pv-line"></div><span>Signature</span></div>
        </div>
        <p class="pv-missing" id="pvMissing"></p>
      </div>
    </aside>
  </div>
  <script type="application/json" id="editorData"><?= json_encode($editorData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
</form>

<?php if ($k): ?>
<form method="post" data-confirm="Delete this draft?" style="margin-top:14px">
  <?= csrf_field() ?><input type="hidden" name="action" value="delete">
  <button class="btn btn-sm btn-danger" type="submit"><?= icon('trash') ?> Delete draft</button>
</form>
<?php endif; ?>
<script src="<?= e(asset('js/contract-editor.js')) ?>"></script>
<?php admin_footer();
