<?php
/**
 * Creator onboarding — Typeform-style, one question at a time.
 * Open link:      https://your-domain/
 * Personal link:  https://your-domain/?t=INVITE_TOKEN   (created in Admin → Invites)
 */
require __DIR__ . '/includes/bootstrap.php';
require APP_ROOT . '/includes/public_layout.php';

if (!tables_exist()) {
    public_message('Almost ready', 'The onboarding portal has not been set up yet.', 'Run setup', base_url('admin/setup.php'));
}

$questions = require APP_ROOT . '/includes/questions.php';

// ------------------------------------------------------------------ invite / access
$token  = (string)($_GET['t'] ?? $_POST['t'] ?? '');
$invite = null;
if ($token !== '') {
    $invite = preg_match('/^[a-f0-9]{32}$/', $token)
        ? q_one('SELECT * FROM creators WHERE token = ?', [$token]) : null;
    if (!$invite) {
        public_message('Link not valid', 'This onboarding link is not valid. Please ask the Recast team for a new one.');
    }
    if ($invite['status'] === 'onboarded') {
        public_message("You're already in", 'This link has already been used. If you need to update your details, message the Recast team on Discord.', 'Back to Discord', (string)cfg('discord_url'));
    }
} elseif (!cfg('allow_open_onboarding')) {
    public_message('Personal link needed', 'Please use the personal onboarding link the Recast team sent you on Discord.');
}

// ------------------------------------------------------------------ handle submission
$errors = [];
$old    = [];
if ($invite) {
    $old['full_name'] = $invite['full_name'] ?? '';
    $old['email']     = $invite['email'] ?? '';
    $old['discord']   = $invite['discord'] ?? '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    // Spam trap: real people never fill this hidden field.
    if (!empty($_POST['website'])) {
        redirect('thank-you.php');
    }

    $answers = [];
    $input   = $_POST['a'] ?? [];
    foreach ($questions as $q) {
        $key = $q['key'];
        if ($q['type'] === 'file') {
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
    }

    // ---- uploads (validated now, saved only if everything else is fine)
    $pending = [];
    foreach ($questions as $q) {
        if ($q['type'] !== 'file' || empty($_FILES['f_' . $q['key']]['name'])) {
            continue;
        }
        $f = $_FILES['f_' . $q['key']];
        $count = is_array($f['name']) ? count($f['name']) : 0;
        $maxFiles = (int)cfg('max_upload_files', 5);
        $maxBytes = (int)cfg('max_upload_mb', 8) * 1024 * 1024;
        $allowed  = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];
        $finfo    = new finfo(FILEINFO_MIME_TYPE);
        $real     = 0;
        for ($i = 0; $i < $count; $i++) {
            if ($f['error'][$i] === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $real++;
            if ($real > $maxFiles) {
                $errors[$q['key']] = "You can upload up to $maxFiles files.";
                break;
            }
            if ($f['error'][$i] !== UPLOAD_ERR_OK || $f['size'][$i] > $maxBytes) {
                $errors[$q['key']] = 'Each file must be under ' . cfg('max_upload_mb', 8) . 'MB.';
                break;
            }
            $mime = $finfo->file($f['tmp_name'][$i]);
            if (!isset($allowed[$mime])) {
                $errors[$q['key']] = 'Only JPG, PNG, WEBP or PDF files please.';
                break;
            }
            $pending[] = [
                'tmp'  => $f['tmp_name'][$i],
                'name' => mb_substr(basename((string)$f['name'][$i]), 0, 120),
                'mime' => $mime,
                'ext'  => $allowed[$mime],
                'size' => (int)$f['size'][$i],
            ];
        }
    }
    if ($pending) {
        $errors['_files_lost'] = true; // only shown if another error forces a re-render
    }

    if (!array_diff_key($errors, ['_files_lost' => 1])) {
        // ---- save uploads
        $saved = [];
        $dir = 'storage/uploads/' . date('Ym');
        if (!is_dir(APP_ROOT . '/' . $dir)) {
            mkdir(APP_ROOT . '/' . $dir, 0755, true);
        }
        foreach ($pending as $p) {
            $rel = $dir . '/' . random_token(12) . '.' . $p['ext'];
            if (move_uploaded_file($p['tmp'], APP_ROOT . '/' . $rel)) {
                $saved[] = ['name' => $p['name'], 'path' => $rel, 'mime' => $p['mime'], 'size' => $p['size']];
            }
        }

        // ---- save creator
        $cols = ['full_name' => null, 'email' => null, 'discord' => null, 'vertical' => null, 'country' => null, 'followers' => null];
        foreach ($questions as $q) {
            if (!empty($q['column']) && array_key_exists($q['column'], $cols)) {
                $cols[$q['column']] = display_answer($answers[$q['key']] ?? '') ?: null;
            }
        }
        $now  = now();
        $data = json_encode($answers, JSON_UNESCAPED_UNICODE);
        $files = json_encode($saved, JSON_UNESCAPED_UNICODE);

        if ($invite) {
            q('UPDATE creators SET full_name=?, email=?, discord=?, vertical=?, country=?, followers=?, data=?, files=?,
               status=\'onboarded\', terms_accepted_at=?, terms_ip=?, updated_at=?, onboarded_at=? WHERE id=?',
              [$cols['full_name'], $cols['email'], $cols['discord'], $cols['vertical'], $cols['country'], $cols['followers'],
               $data, $files, $now, client_ip(), $now, $now, $invite['id']]);
            $id = (int)$invite['id'];
        } else {
            q('INSERT INTO creators (full_name, email, discord, vertical, country, followers, data, files, status,
               terms_accepted_at, terms_ip, created_at, updated_at, onboarded_at)
               VALUES (?,?,?,?,?,?,?,?,\'onboarded\',?,?,?,?,?)',
              [$cols['full_name'], $cols['email'], $cols['discord'], $cols['vertical'], $cols['country'], $cols['followers'],
               $data, $files, $now, client_ip(), $now, $now, $now]);
            $id = (int)db()->lastInsertId();
        }

        notify_new_creator(q_one('SELECT * FROM creators WHERE id = ?', [$id]));
        $_SESSION['onboarded_name'] = strtok((string)$cols['full_name'], ' ');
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
$letters = range('A', 'Z');
public_head('Join ' . cfg('site_name') . ' · Creator onboarding', 'tf-body');
?>
<div class="tf-progress"><i id="tfBar"></i></div>
<header class="tf-top">
  <?= public_brand() ?>
  <span class="tf-count" id="tfCount"></span>
</header>

<main class="tf-stage">
  <form class="tf-card glass" id="tf" method="post" enctype="multipart/form-data" novalidate
        action="<?= e(base_url('') . ($token ? '?t=' . urlencode($token) : '')) ?>"
        data-start="<?= (int)$firstErrorStep ?>">
    <?= csrf_field() ?>
    <?php if ($token): ?><input type="hidden" name="t" value="<?= e($token) ?>"><?php endif; ?>
    <div style="position:absolute;left:-9999px" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>

    <!-- Welcome -->
    <section class="tf-step tf-welcome" data-type="welcome">
      <span class="eyebrow">Creator onboarding</span>
      <h1>Welcome to <span class="text-blue"><?= e(cfg('site_name')) ?>.</span></h1>
      <p><?= $invite && $invite['full_name'] ? 'Hey ' . e(strtok($invite['full_name'], ' ')) . ' — a' : 'A' ?> few quick questions so we can match you with the right brands and deals.</p>
      <div class="tf-meta">
        <span><?= icon('clock') ?> Takes about 3 minutes</span>
        <span><?= icon('lock') ?> Your details stay private</span>
      </div>
      <?php if (isset($errors['_files_lost'])): ?>
        <div class="alert alert-info" style="margin:22px 0 0">Please check the highlighted answer and re-attach any screenshots.</div>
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
    <section class="tf-step" data-type="<?= e($q['type']) ?>" data-required="<?= $req ? '1' : '0' ?>" data-key="<?= e($key) ?>">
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
                 value="<?= e($val) ?>" placeholder="<?= e($q['placeholder'] ?? 'Type your answer here…') ?>"
                 autocomplete="<?= $key === 'email' ? 'email' : ($key === 'full_name' ? 'name' : 'off') ?>">

        <?php elseif ($q['type'] === 'textarea'): ?>
          <textarea class="tf-input" name="a[<?= e($key) ?>]" rows="4"
                    placeholder="<?= e($q['placeholder'] ?? 'Type your answer here…') ?>"><?= e($val) ?></textarea>

        <?php elseif ($q['type'] === 'choice' || $q['type'] === 'multi'):
            $multi = $q['type'] === 'multi';
            $cols2 = count($q['options']) > 5; ?>
          <div class="tf-choices<?= $cols2 ? ' cols-2' : '' ?>">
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

        <?php elseif ($q['type'] === 'file'): ?>
          <label class="tf-drop" data-max-files="<?= (int)cfg('max_upload_files', 5) ?>" data-max-mb="<?= (int)cfg('max_upload_mb', 8) ?>">
            <input type="file" name="f_<?= e($key) ?>[]" multiple accept=".jpg,.jpeg,.png,.webp,.pdf,image/*,application/pdf" hidden>
            <?= icon('upload') ?>
            <strong>Choose files or drag them here</strong>
            <small>Up to <?= (int)cfg('max_upload_files', 5) ?> files · <?= (int)cfg('max_upload_mb', 8) ?>MB each</small>
          </label>
          <ul class="tf-files"></ul>
        <?php endif; ?>
      </div>

      <div class="tf-error<?= $err ? ' show' : '' ?>"><?= icon('alert') ?> <span><?= e($err) ?></span></div>

      <div class="tf-actions">
        <button type="button" class="btn btn-primary" data-next>OK <?= icon('check') ?></button>
        <span class="tf-hint"><?php if ($q['type'] === 'textarea'): ?>press <kbd>Ctrl</kbd> + <kbd>Enter ↵</kbd><?php elseif ($q['type'] === 'choice' || $q['type'] === 'multi'): ?>press a letter key or <kbd>Enter ↵</kbd><?php else: ?>press <kbd>Enter ↵</kbd><?php endif; ?></span>
      </div>
    </section>
    <?php endforeach; ?>

    <!-- Terms + submit -->
    <section class="tf-step" data-type="terms" data-required="1" data-key="terms">
      <div class="tf-q">
        <span class="tf-num"><?= count($questions) + 1 ?> <?= icon('arrow-right') ?></span>
        <div>
          <h2 class="tf-label">Last step — the small print.<span class="req"> *</span></h2>
          <p class="tf-help">Please read and accept to finish.</p>
        </div>
      </div>
      <div class="tf-answer">
        <label class="tf-terms<?= !empty($_POST['terms']) ? ' is-checked' : '' ?>">
          <input type="checkbox" name="terms" value="1"<?= !empty($_POST['terms']) ? ' checked' : '' ?>>
          <span class="tf-box"><?= icon('check') ?></span>
          <p>I agree to the <a href="<?= e(base_url('terms.php')) ?>" target="_blank" rel="noopener">Recast Terms &amp; Conditions</a>, including the confidentiality (NDA) clause, and confirm the details I've given are accurate.</p>
        </label>
      </div>
      <div class="tf-error<?= isset($errors['terms']) ? ' show' : '' ?>"><?= icon('alert') ?> <span><?= e($errors['terms'] ?? '') ?></span></div>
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
