<?php
/**
 * Public signing page: /sign.php?c=TOKEN
 * The signer reads the contract and signs by drawing or typing their signature.
 */
require __DIR__ . '/includes/bootstrap.php';
require APP_ROOT . '/includes/public_layout.php';

if (!tables_exist()) {
    public_message('Not available', 'This page is not set up yet.');
}

$token = (string)($_GET['c'] ?? '');
$k = find_contract_by_token($token);
if (!$k || $k['status'] === 'draft') {
    public_message('Link not valid', 'This signing link is not valid. Please ask the Recast team for a new one.');
}
if ($k['status'] === 'void') {
    public_message('Contract cancelled', 'This contract was cancelled by the Recast team, so it can no longer be signed. Message them on Discord if you think this is a mistake.');
}

// Signer's own copy (print / save as PDF)
if (!empty($_GET['copy']) && $k['status'] === 'signed') {
    contract_document_page($k);
    exit;
}

// First open → mark as opened
if ($k['status'] === 'sent' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    q('UPDATE contracts SET status = \'viewed\', viewed_at = ?, updated_at = ? WHERE id = ? AND status = \'sent\'', [now(), now(), $k['id']]);
    $k['status'] = 'viewed';
    $k['viewed_at'] = now();
}

$error = '';
$name = (string)($k['recipient_name'] ?? '');
if ($k['creator_id']) {
    $cr = q_one('SELECT * FROM creators WHERE id = ?', [$k['creator_id']]);
    if ($cr) {
        $v = contract_vars($cr);
        $name = $v['legal_name'] ?: $name;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $k['status'] !== 'signed') {
    csrf_check();
    $name  = trim(mb_substr(preg_replace('/\s+/', ' ', (string)($_POST['signer_name'] ?? '')), 0, 190));
    $type  = ($_POST['sig_type'] ?? '') === 'type' ? 'type' : 'draw';
    $data  = (string)($_POST['sig_data'] ?? '');

    if (mb_strlen($name) < 2) {
        $error = 'Please type your full name.';
    } elseif (empty($_POST['agree'])) {
        $error = 'Please tick the box to confirm you agree.';
    } elseif ($type === 'draw') {
        $raw = strpos($data, 'data:image/png;base64,') === 0 ? base64_decode(substr($data, 22), true) : false;
        $info = $raw ? @getimagesizefromstring($raw) : false;
        if (!$raw || !$info || $info[2] !== IMAGETYPE_PNG || strlen($raw) > 600 * 1024) {
            $error = 'Please draw your signature in the box.';
        } elseif (strlen($raw) < 600 || $info[0] < 20 || $info[1] < 8) {
            $error = 'Your signature looks empty — please draw it again.';
        }
    } else {
        $data = $name; // typed signature = the typed full name
    }

    if (!$error) {
        $agent = mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
        $st = q('UPDATE contracts SET status = \'signed\', signed_at = ?, signer_name = ?, signature_type = ?, signature_data = ?,
                 signer_ip = ?, signer_agent = ?, viewed_at = COALESCE(viewed_at, ?), updated_at = ?
                 WHERE id = ? AND status IN (\'sent\', \'viewed\')',
                [now(), $name, $type, $data, client_ip(), $agent, now(), now(), $k['id']]);
        if ($st->rowCount()) {
            sync_creator_contract_status($k['creator_id'] ? (int)$k['creator_id'] : null);
            notify_team('Contract signed: ' . $k['title'], [
                "$name signed \"{$k['title']}\".",
                'Signed: ' . date('j M Y, H:i'),
            ], full_url('admin/contract.php?id=' . $k['id']));
        }
        redirect('sign.php?c=' . $k['token'] . '&done=1');
    }
}

$signed = $k['status'] === 'signed';
public_head(($signed ? 'Signed · ' : 'Sign · ') . $k['title'], 'sign-body');
?>
<header class="tf-top"><?= public_brand() ?></header>

<main class="sign-wrap">
  <?php if ($signed): ?>
    <div class="signed-banner">
      <span class="check"><?= icon('check') ?></span>
      <div><strong><?= !empty($_GET['done']) ? "Done — you've signed it." : 'This contract is signed.' ?></strong>
        <span>Signed by <?= e($k['signer_name']) ?> on <?= e(fmt_date($k['signed_at'], 'j F Y \a\t H:i')) ?>. Keep a copy for your records.</span></div>
    </div>
  <?php endif; ?>

  <section class="sign-head glass">
    <div>
      <span class="eyebrow"><?= $signed ? 'Signed contract' : 'Contract to sign' ?></span>
      <h1><?= e($k['title']) ?></h1>
      <p>From <?= e(cfg('site_name')) ?><?= $k['recipient_name'] ? ' · for ' . e($k['recipient_name']) : '' ?> · sent <?= e(fmt_date($k['sent_at'])) ?></p>
    </div>
    <?php if ($signed): ?>
      <div style="display:flex;gap:10px;flex-wrap:wrap">
        <a class="btn btn-primary" href="<?= e(base_url('sign.php?c=' . $k['token'] . '&copy=1')) ?>" target="_blank" rel="noopener"><?= icon('download') ?> Download a copy</a>
        <a class="btn" href="<?= e((string)cfg('discord_url')) ?>">Back to Discord</a>
      </div>
    <?php else: ?>
      <a class="btn" href="#sign"><?= icon('arrow-down') ?> Go to signature</a>
    <?php endif; ?>
  </section>

  <section class="sign-doc">
    <div class="paper-inline">
      <div class="paper-title"><?= e($k['title']) ?></div>
      <div class="paper-body"><?= render_contract_html((string)$k['rendered_body']) ?></div>
      <?php if ($signed): ?>
        <div class="pv-sign">
          <div class="pv-sig"><?= signature_html($k) ?></div>
          <div class="pv-line"></div>
          <span><strong><?= e($k['signer_name']) ?></strong> · signed electronically <?= e(fmt_date($k['signed_at'], 'j M Y, H:i')) ?></span>
        </div>
      <?php endif; ?>
    </div>
  </section>

  <?php if (!$signed): ?>
  <form class="sign-panel glass" id="sign" method="post" action="<?= e(base_url('sign.php?c=' . $k['token'])) ?>" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="sig_type" id="sigType" value="<?= e(($_POST['sig_type'] ?? '') === 'type' ? 'type' : 'draw') ?>">
    <input type="hidden" name="sig_data" id="sigData">

    <h2>Sign the contract</h2>
    <p class="lead">Takes less than a minute. Draw your signature, or type it.</p>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

    <label class="field"><span>Your full legal name</span>
      <input class="input" name="signer_name" id="signerName" value="<?= e($name) ?>" autocomplete="name" required>
    </label>

    <div class="sig-tabs" role="tablist">
      <button type="button" data-tab="draw"><?= icon('pen') ?> Draw</button>
      <button type="button" data-tab="type"><?= icon('sign') ?> Type</button>
    </div>

    <div data-pane="draw">
      <div class="sig-pad" id="sigPad">
        <canvas id="sigCanvas" aria-label="Draw your signature here"></canvas>
        <div class="hint"><span>Sign here with your finger or mouse</span></div>
        <button type="button" class="clear" id="sigClear">Clear</button>
      </div>
    </div>
    <div data-pane="type" hidden>
      <div class="sig-typed-preview"><span id="typedPreview"></span><em id="typedEmpty">Type your name above</em></div>
    </div>

    <label class="tf-terms sign-agree">
      <input type="checkbox" name="agree" value="1" id="agree">
      <span class="tf-box"><?= icon('check') ?></span>
      <p>I have read this contract and agree to it. I understand that signing here is my electronic signature.</p>
    </label>

    <div class="tf-error" id="signError" role="alert"><?= icon('alert') ?> <span></span></div>
    <div class="tf-actions" style="margin-top:6px">
      <button class="btn btn-primary btn-lg" type="submit" id="signBtn"><?= icon('pen') ?> Sign contract</button>
    </div>
  </form>
  <?php endif; ?>
</main>
<?php if (!$signed): ?><script src="<?= e(asset('js/sign.js')) ?>"></script><?php endif; ?>
</body>
</html>
