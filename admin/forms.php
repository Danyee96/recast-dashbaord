<?php
/** Forms — create, duplicate, switch on/off, choose the default. Owners only. */
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/admin_layout.php';

require_login(['owner']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $form = isset($_POST['id']) ? find_form((int)$_POST['id']) : null;

    if ($action === 'create') {
        $name = trim(mb_substr((string)($_POST['name'] ?? ''), 0, 120)) ?: 'New form';
        $starter = sanitize_questions([
            ['type' => 'text',  'label' => "What's your name?", 'required' => true, 'group' => 'basic', 'column' => 'full_name', 'key' => 'full_name'],
            ['type' => 'email', 'label' => "What's the best email to reach you?", 'required' => true, 'group' => 'basic', 'column' => 'email', 'key' => 'email'],
            ['type' => 'text',  'label' => "What's your Discord username?", 'required' => true, 'group' => 'basic', 'column' => 'discord', 'key' => 'discord'],
        ]);
        q('INSERT INTO forms (name, slug, audience, welcome_title, intro, questions, expanded_intake, is_default, active, created_at, updated_at) VALUES (?,?,?,?,?,?,0,0,1,?,?)',
          [$name, unique_form_slug($name), '', 'Welcome to ' . cfg('site_name') . '.',
           'A few quick questions so we can match you with the right brands and deals.',
           json_encode($starter, JSON_UNESCAPED_UNICODE), now(), now()]);
        flash('success', 'Form created. Add your questions below.');
        redirect('admin/form-edit.php?id=' . db()->lastInsertId());
    }

    if ($form && $action === 'duplicate') {
        $name = mb_substr($form['name'] . ' (copy)', 0, 120);
        q('INSERT INTO forms (name, slug, audience, welcome_title, intro, terms_body, terms_template_id, questions, expanded_intake, is_default, active, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,0,0,?,?)',
          [$name, unique_form_slug($name), $form['audience'], $form['welcome_title'], $form['intro'], $form['terms_body'], $form['terms_template_id'], $form['questions'], $form['expanded_intake'], now(), now()]);
        flash('success', 'Copy created. It is switched off until you are ready.');
        redirect('admin/form-edit.php?id=' . db()->lastInsertId());
    }

    if ($form && $action === 'default') {
        q('UPDATE forms SET is_default = 0');
        q('UPDATE forms SET is_default = 1, active = 1, updated_at = ? WHERE id = ?', [now(), $form['id']]);
        flash('success', '"' . $form['name'] . '" is now the default form for the main link.');
    }

    if ($form && $action === 'toggle') {
        if ($form['is_default'] && $form['active']) {
            flash('error', 'The default form must stay on. Make another form the default first.');
        } else {
            q('UPDATE forms SET active = ?, updated_at = ? WHERE id = ?', [$form['active'] ? 0 : 1, now(), $form['id']]);
            flash('success', '"' . $form['name'] . '" is now ' . ($form['active'] ? 'off — its link stops working.' : 'on.'));
        }
    }

    if ($form && $action === 'delete') {
        $used = (int)q_value('SELECT COUNT(*) FROM creators WHERE form_id = ?', [$form['id']]);
        if ($form['is_default']) {
            flash('error', "You can't delete the default form.");
        } elseif ($used) {
            flash('error', "This form has $used creator" . ($used > 1 ? 's' : '') . ' linked to it, so it can only be switched off, not deleted.');
        } else {
            q('DELETE FROM forms WHERE id = ?', [$form['id']]);
            flash('success', 'Form deleted.');
        }
    }
    redirect('admin/forms.php');
}

$forms = q('SELECT f.*,
              (SELECT COUNT(*) FROM creators c WHERE c.form_id = f.id AND c.status = \'onboarded\') AS submissions,
              (SELECT COUNT(*) FROM creators c WHERE c.form_id = f.id AND c.status = \'invited\') AS pending
            FROM forms f ORDER BY f.is_default DESC, f.active DESC, f.name')->fetchAll();

admin_header('Forms', 'forms');
?>
<div class="page-head">
  <div><span class="eyebrow">Onboarding forms</span><h1>Forms</h1></div>
  <form class="actions create-form" method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="create">
    <input class="input" name="name" placeholder="New form name, e.g. OnlyFans talent">
    <button class="btn btn-primary" type="submit"><?= icon('plus') ?> Create form</button>
  </form>
</div>

<div class="alert alert-info" style="display:flex;gap:10px;align-items:flex-start">
  <span style="flex:none;margin-top:2px"><?= icon('link') ?></span>
  <span>Each form has its own link. The <strong>default</strong> form is used at <code>/onboard.php</code>. When you create a personal invite, you choose which form that creator gets.</span>
</div>

<div class="form-grid">
  <?php foreach ($forms as $f): $qs = form_questions($f); ?>
    <article class="card glass form-card<?= $f['active'] ? '' : ' is-off' ?>">
      <div class="form-card-top">
        <div>
          <div class="tags" style="margin-bottom:10px">
            <?php if ($f['is_default']): ?><span class="badge badge-blue">Default</span><?php endif; ?>
            <span class="badge <?= $f['active'] ? 'badge-green' : 'badge-gray' ?>"><?= $f['active'] ? 'On' : 'Off' ?></span>
          </div>
          <h2 class="form-card-title"><?= e($f['name']) ?></h2>
          <p class="muted" style="margin:4px 0 0;font-size:13.5px"><?= e($f['audience'] ?: 'For: anyone with the link') ?></p>
        </div>
      </div>

      <div class="form-stats">
        <div><strong><?= count($qs) ?></strong><span>questions</span></div>
        <div><strong><?= (int)$f['submissions'] ?></strong><span>onboarded</span></div>
        <div><strong><?= (int)$f['pending'] ?></strong><span>pending invites</span></div>
      </div>

      <div class="copy-row" style="margin-bottom:14px">
        <input class="input" id="fl<?= (int)$f['id'] ?>" readonly value="<?= e(form_link($f)) ?>">
        <button class="btn btn-sm" type="button" data-copy="fl<?= (int)$f['id'] ?>" title="Copy link"><?= icon('copy') ?></button>
      </div>

      <div class="form-card-actions">
        <a class="btn btn-sm btn-primary" href="<?= e(base_url('admin/form-edit.php?id=' . $f['id'])) ?>">Edit questions</a>
        <a class="btn btn-sm" href="<?= e(base_url('onboard.php?f=' . rawurlencode($f['slug']) . '&preview=1')) ?>">Preview</a>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$f['id'] ?>"><input type="hidden" name="action" value="duplicate"><button class="btn btn-sm" type="submit">Duplicate</button></form>
        <?php if (!$f['is_default']): ?>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$f['id'] ?>"><input type="hidden" name="action" value="default"><button class="btn btn-sm" type="submit">Make default</button></form>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$f['id'] ?>"><input type="hidden" name="action" value="toggle"><button class="btn btn-sm" type="submit"><?= $f['active'] ? 'Switch off' : 'Switch on' ?></button></form>
          <form method="post" data-confirm="Delete this form? This cannot be undone."><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$f['id'] ?>"><input type="hidden" name="action" value="delete"><button class="btn btn-sm btn-danger" type="submit" title="Delete"><?= icon('trash') ?></button></form>
        <?php endif; ?>
      </div>
    </article>
  <?php endforeach; ?>
</div>
<?php admin_footer();
