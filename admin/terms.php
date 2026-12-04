<?php
/** Reusable onboarding terms. Owners only. */
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/admin_layout.php';

require_login(['owner']);
$id = (int)($_GET['id'] ?? 0);
$template = $id ? q_one('SELECT * FROM terms_templates WHERE id = ?', [$id]) : null;
if ($id && !$template) {
    flash('error', 'Terms template not found.');
    redirect('admin/terms.php');
}

$name = (string)($template['name'] ?? '');
$body = (string)($template['body'] ?? '');
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name = trim((string)($_POST['name'] ?? ''));
    $body = trim(str_replace(["\r\n", "\r"], "\n", (string)($_POST['body'] ?? '')));
    if ($name === '' || mb_strlen($name) > 160) {
        $error = 'Enter a template name of up to 160 characters.';
    } elseif ($body === '' || mb_strlen($body) > 50000) {
        $error = 'Enter terms of up to 50,000 characters.';
    } else {
        $now = now();
        if ($template) {
            q('UPDATE terms_templates SET name = ?, body = ?, updated_at = ? WHERE id = ?', [$name, $body, $now, $id]);
        } else {
            q('INSERT INTO terms_templates (name, body, created_at, updated_at) VALUES (?,?,?,?)', [$name, $body, $now, $now]);
            $id = (int)db()->lastInsertId();
        }
        flash('success', 'Terms template saved.');
        redirect('admin/terms.php?id=' . $id);
    }
}

$templates = q('SELECT t.id, t.name, (SELECT COUNT(*) FROM forms f WHERE f.terms_template_id = t.id) AS form_count
                FROM terms_templates t ORDER BY t.name, t.id')->fetchAll();
$assignedCount = $id ? (int)q_value('SELECT COUNT(*) FROM forms WHERE terms_template_id = ?', [$id]) : 0;
admin_header('Terms & Conditions', 'terms');
?>
<div class="page-head">
  <h1>Terms &amp; Conditions</h1>
  <?php if ($template): ?>
    <a class="btn" href="<?= e(base_url('admin/terms.php')) ?>"><?= icon('plus') ?> New template</a>
  <?php endif; ?>
</div>

<div class="grid-2">
  <section class="card glass">
    <h2 class="card-title"><?= $template ? 'Edit template' : 'Create a template' ?></h2>
    <?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
    <?php if ($assignedCount): ?>
      <p class="muted">Changes apply to future submissions on all forms using this template.</p>
    <?php endif; ?>
    <form method="post">
      <?= csrf_field() ?>
      <label class="field"><span>Template name</span>
        <input class="input" name="name" required maxlength="160" value="<?= e($name) ?>">
      </label>
      <label class="field"><span>Terms shown to creators</span>
        <textarea class="input" name="body" rows="14" required maxlength="50000"><?= e($body) ?></textarea>
      </label>
      <button class="btn btn-primary" type="submit"><?= icon('check') ?> Save template</button>
    </form>
  </section>

  <section class="card glass">
    <h2 class="card-title">Templates</h2>
    <?php if (!$templates): ?>
      <p class="muted">Save a template to make it available in the form builder.</p>
    <?php else: ?>
      <ul class="terms-library">
        <?php foreach ($templates as $item): $count = (int)$item['form_count']; ?>
          <li>
            <a href="<?= e(base_url('admin/terms.php?id=' . $item['id'])) ?>"<?= $id === (int)$item['id'] ? ' aria-current="page"' : '' ?>>
              <strong><?= e($item['name']) ?></strong>
              <span><?= $count ?> <?= $count === 1 ? 'form' : 'forms' ?></span>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
</div>
<?php admin_footer(); ?>
