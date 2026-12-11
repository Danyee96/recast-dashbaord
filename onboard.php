<?php
/**
 * Creator onboarding — Typeform-style, one question at a time.
 *
 * Links:
 *   /onboard.php             → the default form (set in Admin → Forms)
 *   /onboard.php?f=form-slug → a specific form
 *   /onboard.php?t=TOKEN     → a personal invite (uses the form chosen on the invite)
 *   add &preview=1    → owners can preview any form without saving answers
 */
require __DIR__ . '/includes/bootstrap.php';
require APP_ROOT . '/includes/public_layout.php';

if (!tables_exist()) {
    public_message('Almost ready', 'The onboarding portal has not been set up yet.');
}

// ------------------------------------------------------------------ which form?
$token   = (string)($_GET['t'] ?? $_POST['t'] ?? '');
$slug    = (string)($_GET['f'] ?? $_POST['f'] ?? '');
$preview = !empty($_GET['preview']) && is_role('owner');
$invite  = null;
$form    = null;

if ($token !== '') {
    $invite = preg_match('/^[a-f0-9]{32}$/', $token)
        ? q_one('SELECT * FROM creators WHERE token = ?', [$token]) : null;
    if (!$invite) {
        public_message('Link not valid', 'This onboarding link is not valid. Please ask the Recast team for a new one.');
    }
    if ($invite['status'] === 'onboarded') {
        public_message("You're already in", 'This link has already been used. If you need to update your details, message the Recast team on Discord.', 'Back to Discord', discord_return_url());
    }
    $form = $invite['form_id'] ? find_form((int)$invite['form_id']) : null;
    $form = ($form && $form['active']) ? $form : default_form();
} elseif ($slug !== '') {
    $form = find_form_by_slug($slug);
    if (!$form || (!$form['active'] && !$preview)) {
        public_message('Form not available', 'This form is no longer open. Please ask the Recast team for the right link.');
    }
} else {
    if (!cfg('allow_open_onboarding')) {
        public_message('Personal link needed', 'Please use the personal onboarding link the Recast team sent you on Discord.');
    }
    $form = default_form();
}
if (!$form) {
    public_message('Almost ready', 'No onboarding form is open yet.');
}
$questions = form_questions($form);
if ($form['expanded_intake']) $questions = expanded_intake_questions($questions);
$termsBody = (string)$form['terms_body'];
if ($form['terms_template_id']) {
    $templateBody = q_value('SELECT body FROM terms_templates WHERE id = ?', [$form['terms_template_id']]);
    if ($templateBody !== false) {
        $termsBody = (string)$templateBody;
    }
}
$termsVersion = hash('sha256', $termsBody);

// ------------------------------------------------------------------ handle submission
$errors = [];
$old    = [];
$profiles = [];
$socialRows = [];
$recordingMb = min(32, max(1, intdiv(upload_ini_bytes('upload_max_filesize'), 1048576)));
if ($invite) {
    foreach ($questions as $q) {
        if (!empty($q['column']) && !empty($invite[$q['column']])) {
            $old[$q['key']] = $invite[$q['column']];
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postLimit = upload_ini_bytes('post_max_size');
    if ($postLimit > 0 && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > $postLimit) {
        http_response_code(413);
        public_message('Uploads are too large', 'Go back and choose smaller files before submitting again.');
    }
    csrf_check();

    if (!empty($_POST['website'])) { // spam trap
        redirect('thank-you.php');
    }

    $answers = [];
    $input   = $_POST['a'] ?? [];
    $gambling = ($input['deal_interest'] ?? '') === 'Gambling deals in particular';
    foreach ($questions as $q) {
        $key = $q['key'];
        if (!empty($q['gambling']) && !$gambling) continue;
        if ($q['type'] === 'file') {
            continue;
        }
        if ($q['type'] === 'social') {
            $rows = is_array($_POST['profiles'] ?? null) ? $_POST['profiles'] : [];
            if (count($rows) > 12) $errors[$key] = 'Add up to 12 profiles.';
            foreach (array_slice($rows, 0, 12) as $row) {
                if (!is_array($row)) continue;
                $platform = (string)($row['platform'] ?? '');
                $rawHandle = mb_substr((string)($row['handle'] ?? ''), 0, 110);
                $socialRows[] = ['platform' => $platform, 'handle' => $rawHandle];
                if ($platform === '' && trim($rawHandle) === '') continue;
                $handle = social_handle($rawHandle);
                if (!isset(SOCIAL_PLATFORMS[$platform]) || $handle === null) {
                    $errors[$key] = 'Choose a platform and enter your handle for each profile.';
                    continue;
                }
                $profiles[$platform . ':' . mb_strtolower($handle)] = [$platform, $handle];
            }
            if (!$profiles && !isset($errors[$key])) $errors[$key] = 'Add at least one social profile.';
            continue;
        }
        $raw = $input[$key] ?? ($q['type'] === 'multi' ? [] : '');
        if ($q['type'] === 'multi') {
            $val = array_values(array_intersect($q['options'], is_array($raw) ? $raw : []));
            $empty = !$val;
        } else {
            $val = is_string($raw) ? trim($raw) : '';
            $val = mb_substr($val, 0, $q['type'] === 'textarea' ? 3000 : 300);
            if ($q['type'] === 'choice' && $val !== '' && !in_array($val, $q['options'], true)) {
                $val = '';
            }
            $empty = $val === '';
        }
        $old[$key] = $val;

        if (!empty($q['required']) && $empty) {
            $errors[$key] = 'Please fill this in.';
        } elseif ($q['type'] === 'email' && !$empty && !filter_var($val, FILTER_VALIDATE_EMAIL)) {
            $errors[$key] = "That email doesn't look right.";
        }
        $answers[$key] = $val;
    }

    if (empty($_POST['terms'])) {
        $errors['terms'] = 'Please accept the Terms & Conditions to continue.';
    } elseif (($termsBody !== '' || isset($_POST['terms_version']))
        && !hash_equals($termsVersion, (string)($_POST['terms_version'] ?? ''))) {
        $errors['terms'] = 'The Terms & Conditions changed. Please read and accept the current terms.';
    }

    // ---- uploads (validated now, saved only when everything else is fine)
    $pending  = [];
    $maxFiles = (int)cfg('max_upload_files', 5);
    $maxBytes = (int)cfg('max_upload_mb', 8) * 1024 * 1024;
    $allowed  = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];
    $finfo    = new finfo(FILEINFO_MIME_TYPE);
    foreach ($questions as $q) {
        if ($q['type'] !== 'file') {
            continue;
        }
        if (!empty($q['gambling']) && !$gambling) continue;
        $recording = $q['key'] === 'casino_recording' && $form['expanded_intake'];
        $types = $recording ? ['video/mp4' => 'mp4', 'video/webm' => 'webm', 'video/quicktime' => 'mov'] : $allowed;
        $fileLimit = $recording ? 1 : $maxFiles;
        $byteLimit = $recording ? $recordingMb * 1048576 : $maxBytes;
        $f = $_FILES['f_' . $q['key']] ?? null;
        $count = ($f && is_array($f['name'])) ? count($f['name']) : 0;
        $real = 0;
        for ($i = 0; $i < $count; $i++) {
            if ($f['error'][$i] === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $real++;
            if ($real > $fileLimit) {
                $errors[$q['key']] = "You can upload up to $fileLimit files.";
                break;
            }
            if ($f['error'][$i] !== UPLOAD_ERR_OK || $f['size'][$i] > $byteLimit) {
                $errors[$q['key']] = 'Each file must be under ' . intdiv($byteLimit, 1048576) . 'MB.';
                break;
            }
            $mime = $finfo->file($f['tmp_name'][$i]);
            if (!isset($types[$mime])) {
                $errors[$q['key']] = $recording ? 'Upload MP4, WEBM or MOV.' : 'Only JPG, PNG, WEBP or PDF files please.';
                break;
            }
            $pending[] = ['key' => $q['key'], 'tmp' => $f['tmp_name'][$i], 'mime' => $mime, 'ext' => $types[$mime],
                          'name' => mb_substr(basename((string)$f['name'][$i]), 0, 120), 'size' => (int)$f['size'][$i]];
        }
        if (!empty($q['required']) && $real === 0 && !isset($errors[$q['key']])) {
            $errors[$q['key']] = 'Please upload at least one file.';
        }
    }

    if (!$errors && $preview) {
        public_message('Preview complete', 'Everything works. Nothing was saved because this was a preview.', 'Back to the form builder', base_url('admin/form-edit.php?id=' . $form['id']));
    }

    if (!$errors) {
        // ---- save uploads
        $saved = [];
        $dir = 'storage/uploads/' . date('Ym');
        if (!is_dir(APP_ROOT . '/' . $dir)) {
            mkdir(APP_ROOT . '/' . $dir, 0755, true);
        }
        foreach ($pending as $p) {
            $rel = $dir . '/' . random_token(12) . '.' . $p['ext'];
            if (move_uploaded_file($p['tmp'], APP_ROOT . '/' . $rel)) {
                $saved[] = ['key' => $p['key'], 'name' => $p['name'], 'path' => $rel, 'mime' => $p['mime'], 'size' => $p['size']];
            }
        }

        // ---- answers carry their own label, so editing the form later never breaks this profile
        $data = [];
        $cols = ['full_name' => null, 'email' => null, 'discord' => null, 'vertical' => null, 'country' => null, 'followers' => null];
        foreach ($questions as $q) {
            if ($q['type'] === 'social' || (!empty($q['gambling']) && !$gambling)) continue;
            $data[$q['key']] = [
                'label' => $q['label'],
                'type'  => $q['type'],
                'group' => $q['group'],
                'value' => $q['type'] === 'file' ? '' : ($answers[$q['key']] ?? ''),
            ];
            if (!empty($q['column']) && array_key_exists($q['column'], $cols)) {
                $cols[$q['column']] = mb_substr(display_answer($answers[$q['key']] ?? ''), 0, 190) ?: null;
            }
        }
        if ($invite) { // keep what the team already knew if the form didn't ask for it
            foreach ($cols as $c => $v) {
                $cols[$c] = $v ?? ($invite[$c] ?? null);
            }
        }

        $now   = now();
        $json  = json_encode($data, JSON_UNESCAPED_UNICODE);
        $files = json_encode($saved, JSON_UNESCAPED_UNICODE);

        db()->beginTransaction();
        try {
            if ($invite) {
                $changed = q('UPDATE creators SET form_id=?, full_name=?, email=?, discord=?, vertical=?, country=?, followers=?, data=?, files=?,
                   status=\'onboarded\', terms_accepted_at=?, terms_ip=?, accepted_terms_body=?, updated_at=?, onboarded_at=? WHERE id=? AND status=\'invited\'',
                  [$form['id'], $cols['full_name'], $cols['email'], $cols['discord'], $cols['vertical'], $cols['country'], $cols['followers'],
                   $json, $files, $now, client_ip(), $termsBody === '' ? null : $termsBody, $now, $now, $invite['id']]);
                $id = (int)$invite['id'];
                if (!$changed->rowCount()) throw new RuntimeException('Invite already used.');
            } else {
                q('INSERT INTO creators (form_id, full_name, email, discord, vertical, country, followers, data, files, status,
                   terms_accepted_at, terms_ip, accepted_terms_body, created_at, updated_at, onboarded_at)
                   VALUES (?,?,?,?,?,?,?,?,?,\'onboarded\',?,?,?,?,?,?)',
                  [$form['id'], $cols['full_name'], $cols['email'], $cols['discord'], $cols['vertical'], $cols['country'], $cols['followers'],
                   $json, $files, $now, client_ip(), $termsBody === '' ? null : $termsBody, $now, $now, $now]);
                $id = (int)db()->lastInsertId();
            }
            if ($form['expanded_intake']) {
                q('UPDATE creators SET creator_gender = ?, creator_type = ? WHERE id = ?', [$answers['creator_gender'] ?: null, $answers['creator_type'], $id]);
                foreach ($profiles as [$platform, $handle]) {
                    q('INSERT INTO creator_social_profiles (creator_id, platform, handle) VALUES (?,?,?)', [$id, $platform, $handle]);
                }
            }
            db()->commit();
        } catch (Throwable $e) {
            db()->rollBack();
            foreach ($saved as $file) unlink(APP_ROOT . '/' . $file['path']);
            if ($invite && $e instanceof RuntimeException && $e->getMessage() === 'Invite already used.') {
                public_message("You're already in", 'This link has already been used.');
            }
            throw $e;
        }

        notify_new_creator(q_one('SELECT * FROM creators WHERE id = ?', [$id]));
        $_SESSION['onboarded_name'] = strtok((string)$cols['full_name'], ' ') ?: '';
        redirect('thank-you.php');
    }
}

// ------------------------------------------------------------------ render
$total = count($questions) + 1; // + terms step
$firstErrorStep = 0;
if ($errors) {
    foreach ($questions as $i => $q) {
        if (isset($errors[$q['key']])) { $firstErrorStep = $i + 1; break; }
    }
    if (!$firstErrorStep && isset($errors['terms'])) {
        $firstErrorStep = $total;
    }
}
$hadFiles = $_SERVER['REQUEST_METHOD'] === 'POST' && !empty(array_filter($questions, fn($q) => $q['type'] === 'file'));

// Welcome title: last word in Recast blue
$title = trim((string)($form['welcome_title'] ?: 'Welcome to ' . cfg('site_name') . '.'));
$cut = strrpos($title, ' ');
$titleHtml = $cut === false ? '<span class="text-blue">' . e($title) . '</span>'
    : e(substr($title, 0, $cut)) . ' <span class="text-blue">' . e(substr($title, $cut + 1)) . '</span>';
$intro = trim((string)($form['intro'] ?: 'A few quick questions so we can match you with the right brands and deals.'));
$firstName = $invite && $invite['full_name'] ? strtok($invite['full_name'], ' ') : '';
$minutes = max(1, (int)ceil(count($questions) / 5));

$query = http_build_query(array_filter(['t' => $token, 'f' => $token ? '' : $slug, 'preview' => $preview ? 1 : '']));
$action = base_url('onboard.php') . ($query === '' ? '' : '?' . $query);
$letters = range('A', 'Z');
public_head(($form['name'] ?? 'Onboarding') . ' · ' . cfg('site_name'), 'tf-body');
?>
<div class="tf-progress"><i id="tfBar"></i></div>
<header class="tf-top">
  <?= public_brand() ?>
  <span class="tf-count" id="tfCount"></span>
</header>

<?php if ($preview): ?>
  <div class="preview-bar">Preview of <strong><?= e($form['name']) ?></strong> — answers are not saved. <a href="<?= e(base_url('admin/form-edit.php?id=' . $form['id'])) ?>">Back to builder</a></div>
<?php endif; ?>

<main class="tf-stage">
  <form class="tf-card glass" id="tf" method="post" enctype="multipart/form-data" novalidate
        action="<?= e($action) ?>" data-start="<?= (int)$firstErrorStep ?>">
    <?= csrf_field() ?>
    <div style="position:absolute;left:-9999px" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>

    <!-- Welcome -->
    <section class="tf-step tf-welcome" data-type="welcome">
      <span class="eyebrow"><?= e($form['audience'] ?: 'Creator onboarding') ?></span>
      <h1><?= $titleHtml ?></h1>
      <p><?= $firstName ? 'Hey ' . e($firstName) . ' — ' : '' ?><?= e($firstName ? lcfirst($intro) : $intro) ?></p>
      <div class="tf-meta">
        <span><?= icon('clock') ?> Takes about <?= $minutes ?> minute<?= $minutes > 1 ? 's' : '' ?></span>
        <span><?= icon('lock') ?> Your details stay private</span>
      </div>
      <?php if ($errors && $hadFiles): ?>
        <div class="alert alert-info" style="margin:22px 0 0">Please check the highlighted answer and re-attach any files.</div>
      <?php endif; ?>
      <div class="tf-actions">
        <button type="button" class="btn btn-primary btn-lg" data-next>Let's go <?= icon('arrow-right') ?></button>
        <span class="tf-hint">press <kbd>Enter ↵</kbd></span>
      </div>
    </section>

    <?php foreach ($questions as $i => $q):
        $key = $q['key'];
        $val = $old[$key] ?? ($q['type'] === 'multi' ? [] : '');
        $req = !empty($q['required']);
        $err = $errors[$key] ?? '';
    ?>
    <section class="tf-step" data-type="<?= e($q['type']) ?>" data-required="<?= $req ? '1' : '0' ?>" data-key="<?= e($key) ?>"<?= !empty($q['gambling']) ? ' data-gambling' : '' ?>>
      <div class="tf-q">
        <span class="tf-num"><?= $i + 1 ?> <?= icon('arrow-right') ?></span>
        <div>
          <h2 class="tf-label"><?= e($q['label']) ?><?= $req ? '<span class="req"> *</span>' : '' ?></h2>
          <?php if (!empty($q['help'])): ?><p class="tf-help"><?= e($q['help']) ?></p><?php endif; ?>
        </div>
      </div>

      <div class="tf-answer">
        <?php if (in_array($q['type'], ['text', 'email'], true)): ?>
          <input class="tf-input" type="<?= $q['type'] === 'email' ? 'email' : 'text' ?>" name="a[<?= e($key) ?>]"
                 value="<?= e($val) ?>" placeholder="<?= e(($q['placeholder'] ?? '') ?: 'Type your answer here…') ?>"
                 autocomplete="<?= ($q['column'] ?? '') === 'email' ? 'email' : (($q['column'] ?? '') === 'full_name' ? 'name' : 'off') ?>">

        <?php elseif ($q['type'] === 'textarea'): ?>
          <textarea class="tf-input" name="a[<?= e($key) ?>]" rows="4"
                    placeholder="<?= e(($q['placeholder'] ?? '') ?: 'Type your answer here…') ?>"><?= e($val) ?></textarea>

        <?php elseif ($q['type'] === 'choice' || $q['type'] === 'multi'):
            $multi = $q['type'] === 'multi'; ?>
          <div class="tf-choices<?= count($q['options']) > 5 ? ' cols-2' : '' ?>">
            <?php foreach ($q['options'] as $j => $opt):
                $checked = $multi ? in_array($opt, (array)$val, true) : $val === $opt; ?>
              <label class="tf-choice<?= $checked ? ' is-checked' : '' ?>">
                <input type="<?= $multi ? 'checkbox' : 'radio' ?>" name="a[<?= e($key) ?>]<?= $multi ? '[]' : '' ?>"
                       value="<?= e($opt) ?>"<?= $checked ? ' checked' : '' ?>>
                <span class="tf-key"><?= $letters[$j] ?></span>
                <span><?= e($opt) ?></span>
                <span class="tf-tick"><?= icon('check') ?></span>
              </label>
            <?php endforeach; ?>
          </div>

        <?php elseif ($q['type'] === 'social'): ?>
          <?php require APP_ROOT . '/includes/social-fields.php'; ?>
        <?php elseif ($q['type'] === 'file'):
          $recording = $key === 'casino_recording' && $form['expanded_intake'];
          $uploadCount = $recording ? 1 : (int)cfg('max_upload_files', 5);
          $uploadMb = $recording ? $recordingMb : (int)cfg('max_upload_mb', 8); ?>
          <label class="tf-drop" data-max-files="<?= $uploadCount ?>" data-max-mb="<?= $uploadMb ?>">
            <input type="file" name="f_<?= e($key) ?>[]"<?= $recording ? '' : ' multiple' ?> accept="<?= $recording ? '.mp4,.webm,.mov' : '.jpg,.jpeg,.png,.webp,.pdf' ?>" hidden>
            <?= icon('upload') ?>
            <strong>Choose files or drag them here</strong>
            <small><?= $recording ? 'MP4, WEBM or MOV' : 'JPG, PNG, WEBP or PDF' ?> · up to <?= $uploadCount ?> · <?= $uploadMb ?>MB each</small>
          </label>
          <ul class="tf-files"></ul>
        <?php endif; ?>
      </div>

      <div class="tf-error<?= $err ? ' show' : '' ?>" role="alert"><?= icon('alert') ?> <span><?= e($err) ?></span></div>

      <div class="tf-actions">
        <button type="button" class="btn btn-primary" data-next>OK <?= icon('check') ?></button>
        <span class="tf-hint"><?php if ($q['type'] === 'textarea'): ?>press <kbd>Ctrl</kbd> + <kbd>Enter ↵</kbd><?php elseif ($q['type'] === 'choice' || $q['type'] === 'multi'): ?>press a letter key or <kbd>Enter ↵</kbd><?php else: ?>press <kbd>Enter ↵</kbd><?php endif; ?></span>
      </div>
    </section>
    <?php endforeach; ?>

    <!-- Terms + submit (always the last step) -->
    <section class="tf-step" data-type="terms" data-required="1" data-key="terms">
      <div class="tf-q">
        <span class="tf-num"><?= count($questions) + 1 ?> <?= icon('arrow-right') ?></span>
        <div>
          <h2 class="tf-label">Last step — the small print.<span class="req"> *</span></h2>
          <p class="tf-help">Please read and accept to finish.</p>
        </div>
      </div>
      <div class="tf-answer">
        <?php if ($termsBody !== ''): ?>
          <div class="tf-terms-document terms-text" tabindex="0" role="region" aria-label="Terms &amp; Conditions"><?= e($termsBody) ?></div>
        <?php endif; ?>
        <input type="hidden" name="terms_version" value="<?= e($termsVersion) ?>">
        <?php $termsChecked = !empty($_POST['terms']) && !isset($errors['terms']); ?>
        <label class="tf-terms<?= $termsChecked ? ' is-checked' : '' ?>">
          <input type="checkbox" name="terms" value="1"<?= $termsChecked ? ' checked' : '' ?>>
          <span class="tf-box"><?= icon('check') ?></span>
          <?php if ($termsBody !== ''): ?>
            <p>I agree to the Terms &amp; Conditions above and confirm the details I've given are accurate.</p>
          <?php else: ?>
            <p>I agree to the <a href="<?= e(base_url('terms.php')) ?>" target="_blank" rel="noopener">Recast Terms &amp; Conditions</a>, including the confidentiality (NDA) clause, and confirm the details I've given are accurate.</p>
          <?php endif; ?>
        </label>
      </div>
      <div class="tf-error<?= isset($errors['terms']) ? ' show' : '' ?>" role="alert"><?= icon('alert') ?> <span><?= e($errors['terms'] ?? '') ?></span></div>
      <div class="tf-actions">
        <button type="submit" class="btn btn-primary btn-lg" id="tfSubmit">Submit <?= icon('arrow-right') ?></button>
      </div>
    </section>
  </form>
</main>

<nav class="tf-nav glass" aria-label="Question navigation">
  <button type="button" id="tfPrev" aria-label="Previous question"><?= icon('arrow-up') ?></button>
  <button type="button" id="tfNext" aria-label="Next question"><?= icon('arrow-down') ?></button>
</nav>

<script src="<?= e(asset('js/onboard.js')) ?>"></script>
</body>
</html>
