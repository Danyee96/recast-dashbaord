<?php
/** Create or edit a reusable contract template. Owners and Finance. */
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/admin_layout.php';

require_login(['owner', 'finance']);
$t = isset($_GET['id']) ? q_one('SELECT * FROM contract_templates WHERE id = ?', [(int)$_GET['id']]) : null;
if (isset($_GET['id']) && !$t) {
    flash('error', 'Template not found.');
    redirect('admin/contracts.php?tab=templates');
}
$val = ['name' => $t['name'] ?? '', 'title' => $t['title'] ?? '', 'body' => $t['body'] ?? ''];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'delete' && $t) {
        q('DELETE FROM contract_templates WHERE id = ?', [$t['id']]);
        flash('success', 'Template deleted. Contracts already made from it are not affected.');
        redirect('admin/contracts.php?tab=templates');
    }
    $val = [
        'name'  => trim(mb_substr((string)($_POST['name'] ?? ''), 0, 160)),
        'title' => trim(mb_substr((string)($_POST['title'] ?? ''), 0, 190)),
        'body'  => rtrim(mb_substr((string)($_POST['body'] ?? ''), 0, 60000)),
    ];
    if ($val['name'] === '' || trim($val['body']) === '') {
        $error = 'Please give the template a name and some text.';
    } else {
        if ($t) {
            q('UPDATE contract_templates SET name=?, title=?, body=?, updated_at=? WHERE id=?', [$val['name'], $val['title'] ?: null, $val['body'], now(), $t['id']]);
            $id = (int)$t['id'];
        } else {
            q('INSERT INTO contract_templates (name, title, body, created_at, updated_at) VALUES (?,?,?,?,?)', [$val['name'], $val['title'] ?: null, $val['body'], now(), now()]);
            $id = (int)db()->lastInsertId();
        }
        flash('success', 'Template saved.');
        redirect('admin/template-edit.php?id=' . $id);
    }
}

admin_header($t ? 'Edit template' : 'New template', 'contracts');
?>
<form method="post">
  <?= csrf_field() ?>
  <div class="page-head">
    <div>
      <a class="eyebrow" href="<?= e(base_url('admin/contracts.php?tab=templates')) ?>" style="color:var(--stone)">← Templates</a>
      <h1><?= $t ? 'Edit template' : 'New template' ?></h1>
    </div>
    <div class="actions"><button class="btn btn-primary" type="submit"><?= icon('check') ?> Save template</button></div>
  </div>
  <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

  <div class="grid-2 contract-grid">
    <section class="card glass">
      <label class="field"><span>Template name (only the team sees this)</span><input class="input" name="name" required value="<?= e($val['name']) ?>" placeholder="e.g. Exclusive gambling agreement"></label>
      <label class="field"><span>Contract title</span><input class="input" name="title" id="cTitle" value="<?= e($val['title']) ?>" placeholder="e.g. {{company}} Creator Agreement"></label>
      <div class="label">Insert a detail <small class="muted">— filled in for each signer</small></div>
      <div class="ph-chips">
        <?php foreach (CONTRACT_PLACEHOLDERS as $ph => $label): ?>
          <button type="button" class="chip" data-ph="<?= e($ph) ?>"><?= e($label) ?></button>
        <?php endforeach; ?>
      </div>
      <textarea class="input contract-text" name="body" id="cBody" rows="22"><?= e($val['body']) ?></textarea>
      <p class="muted" style="font-size:12.5px;margin:8px 0 0">Formatting: <code># Heading</code> · <code>## Sub-heading</code> · <code>- bullet</code> · <code>**bold**</code> · blank line = new paragraph</p>
    </section>
    <aside class="card glass preview-card">
      <h2 class="card-title">Preview</h2>
      <div class="paper-inline">
        <div class="paper-title" id="pvTitle"></div>
        <div class="paper-body" id="pvBody"></div>
      </div>
      <p class="muted" style="font-size:12.5px;margin:12px 0 0">Yellow = filled in with the signer's details when a contract is created.</p>
    </aside>
  </div>
  <script type="application/json" id="editorData"><?= json_encode(['creators' => [], 'templates' => [], 'base' => null]) ?></script>
</form>
<?php if ($t): ?>
<form method="post" data-confirm="Delete this template?" style="margin-top:14px">
  <?= csrf_field() ?><input type="hidden" name="action" value="delete">
  <button class="btn btn-sm btn-danger" type="submit"><?= icon('trash') ?> Delete template</button>
</form>
<?php endif; ?>
<script src="<?= e(asset('js/contract-editor.js')) ?>"></script>
<?php admin_footer();
