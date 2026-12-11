<?php
/** Form builder — edit a form's settings and questions. Owners only. */
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/admin_layout.php';

require_login(['owner']);
$form = find_form((int)($_GET['id'] ?? 0));
if (!$form) {
    flash('error', 'Form not found.');
    redirect('admin/forms.php');
}

$templates = q('SELECT id, name FROM terms_templates ORDER BY name, id')->fetchAll();
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name      = trim(mb_substr((string)($_POST['name'] ?? ''), 0, 120));
    $audience  = trim(mb_substr((string)($_POST['audience'] ?? ''), 0, 160));
    $welcome   = trim(mb_substr((string)($_POST['welcome_title'] ?? ''), 0, 160));
    $intro     = trim(mb_substr((string)($_POST['intro'] ?? ''), 0, 600));
    $termsBody = trim(str_replace(["\r\n", "\r"], "\n", (string)($_POST['terms_body'] ?? '')));
    $termsTemplateId = (int)($_POST['terms_template_id'] ?? 0);
    $slugIn    = trim((string)($_POST['slug'] ?? ''));
    $active    = !empty($_POST['active']) || $form['is_default'] ? 1 : 0;
    $expanded  = empty($_POST['expanded_intake']) ? 0 : 1;
    $raw       = json_decode((string)($_POST['questions_json'] ?? ''), true);
    $questions = sanitize_questions(is_array($raw) ? $raw : []);

    if ($name === '') {
        $error = 'Please give the form a name.';
    } elseif (!$questions) {
        $error = 'Add at least one question (each needs a question text; choice questions need 2+ options).';
    } elseif (mb_strlen($termsBody) > 50000) {
        $error = 'Terms & Conditions must be 50,000 characters or fewer.';
    } elseif ($termsTemplateId && !q_value('SELECT id FROM terms_templates WHERE id = ?', [$termsTemplateId])) {
        $error = 'Choose an existing terms template.';
    } else {
        $slug = unique_form_slug($slugIn !== '' ? $slugIn : $name, (int)$form['id']);
        q('UPDATE forms SET name=?, slug=?, audience=?, welcome_title=?, intro=?, terms_body=?, terms_template_id=?, questions=?, expanded_intake=?, active=?, updated_at=? WHERE id=?',
          [$name, $slug, $audience ?: null, $welcome ?: null, $intro ?: null, $termsBody === '' ? null : $termsBody, $termsTemplateId ?: null,
           json_encode($questions, JSON_UNESCAPED_UNICODE), $expanded, $active, now(), $form['id']]);
        $dropped = (is_array($raw) ? count($raw) : 0) - count($questions);
        $note = $dropped > 0 ? " $dropped empty question" . ($dropped > 1 ? 's were' : ' was') . ' skipped.' : '';
        flash('success', 'Form saved.' . $note);
        redirect('admin/form-edit.php?id=' . $form['id']);
    }
    // keep what they typed
    $form = array_merge($form, ['name' => $name, 'audience' => $audience, 'welcome_title' => $welcome,
                                'intro' => $intro, 'terms_body' => $termsBody, 'terms_template_id' => $termsTemplateId, 'slug' => $slugIn, 'active' => $active, 'expanded_intake' => $expanded,
                                'questions' => json_encode(is_array($raw) ? $raw : [], JSON_UNESCAPED_UNICODE)]);
}

$used = (int)q_value('SELECT COUNT(*) FROM creators WHERE form_id = ? AND status = \'onboarded\'', [$form['id']]);
$builderConfig = [
    'types'   => QUESTION_TYPES,
    'groups'  => QUESTION_GROUPS,
    'columns' => QUESTION_COLUMNS,
];

admin_header('Edit form · ' . $form['name'], 'forms');
?>
<form method="post" id="builderForm">
  <?= csrf_field() ?>
  <input type="hidden" name="questions_json" id="questionsJson">

  <div class="page-head">
    <div>
      <a class="eyebrow" href="<?= e(base_url('admin/forms.php')) ?>" style="color:var(--stone)">← Forms</a>
      <h1><?= e($form['name']) ?></h1>
    </div>
    <div class="actions">
      <a class="btn" href="<?= e(base_url('onboard.php?f=' . rawurlencode($form['slug']) . '&preview=1')) ?>">Preview</a>
      <button class="btn btn-primary" type="submit"><?= icon('check') ?> Save form</button>
    </div>
  </div>

  <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
  <?php if ($used): ?>
    <div class="alert alert-info"><?= $used ?> creator<?= $used > 1 ? 's have' : ' has' ?> already filled this form. Their answers stay as they were, even if you change or delete questions.</div>
  <?php endif; ?>

  <div class="grid-2 builder-grid">
    <section>
      <div class="card glass">
        <h2 class="card-title">Questions <span class="muted" style="font:500 13px var(--font-body)" id="qCount"></span></h2>
        <div id="builder" class="qb-list"
             data-questions="<?= e($form['questions']) ?>"
             data-config="<?= e(json_encode($builderConfig)) ?>"></div>

        <div class="qb-add">
          <span class="label" style="margin:0">Add a question</span>
          <div class="qb-add-btns">
            <?php foreach (QUESTION_TYPES as $k => $v): ?>
              <button type="button" class="btn btn-sm" data-add="<?= e($k) ?>"><?= icon('plus') ?> <?= e($v) ?></button>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
      <div class="card glass">
        <h2 class="card-title">Terms &amp; Conditions</h2>
        <label class="field">
          <span>Terms template</span>
          <select class="input" name="terms_template_id" aria-describedby="termsHelp">
            <option value=""><?= $form['terms_body'] ? 'Use this form’s existing terms' : 'Use the portal terms page' ?></option>
            <?php foreach ($templates as $template): ?>
              <option value="<?= (int)$template['id'] ?>"<?= (int)$form['terms_template_id'] === (int)$template['id'] ? ' selected' : '' ?>><?= e($template['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <?php if ($form['terms_body'] !== null && $form['terms_body'] !== ''): ?>
          <details class="field existing-terms">
            <summary>Existing form terms</summary>
            <label class="field"><span>Terms used when no template is selected</span>
              <textarea class="input" name="terms_body" rows="5"><?= e($form['terms_body']) ?></textarea>
            </label>
          </details>
        <?php endif; ?>
        <p class="muted terms-help" id="termsHelp">The selected template appears on the final step. <a href="<?= e(base_url('admin/terms.php')) ?>">Manage terms templates</a>.</p>
      </div>
    </section>

    <aside>
      <div class="card glass">
        <h2 class="card-title">Form settings</h2>
        <label class="field"><span>Form name (only the team sees this)</span><input class="input" name="name" required value="<?= e($form['name']) ?>"></label>
        <label class="field"><span>Who is it for?</span><input class="input" name="audience" value="<?= e((string)$form['audience']) ?>" placeholder="e.g. Gambling streamers"></label>
        <label class="field"><span>Welcome title</span><input class="input" name="welcome_title" value="<?= e((string)$form['welcome_title']) ?>" placeholder="Welcome to Recast."></label>
        <label class="field"><span>Welcome text</span><textarea class="input" name="intro" rows="3"><?= e((string)$form['intro']) ?></textarea></label>
        <label class="field"><span>Link name</span>
          <div class="slug-row"><span><?= e(full_url('onboard.php?f=')) ?></span><input class="input" name="slug" value="<?= e($form['slug']) ?>"></div>
        </label>
        <label class="check-row">
          <input type="checkbox" name="expanded_intake" value="1"<?= $form['expanded_intake'] ? ' checked' : '' ?>>
          <span>Collect social profiles and deal preferences <small class="muted">Replaces manual follower and audience questions with handle collection and analytics evidence.</small></span>
        </label>
        <label class="check-row">
          <input type="checkbox" name="active" value="1"<?= $form['active'] ? ' checked' : '' ?><?= $form['is_default'] ? ' disabled' : '' ?>>
          <span>Form is on <small class="muted"><?= $form['is_default'] ? '(default form, always on)' : '(off = its link stops working)' ?></small></span>
        </label>
      </div>

      <div class="card glass">
        <h2 class="card-title">Share</h2>
        <p class="muted" style="font-size:13.5px;margin:0 0 10px">Send this link in Discord, or pick this form when creating a personal invite.</p>
        <div class="copy-row">
          <input class="input" id="formLink" readonly value="<?= e(form_link($form)) ?>">
          <button class="btn btn-sm" type="button" data-copy="formLink"><?= icon('copy') ?></button>
        </div>
      </div>
    </aside>
  </div>
</form>
<script src="<?= e(asset('js/form-builder.js')) ?>"></script>
<?php admin_footer();
