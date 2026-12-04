<?php
/** One contract: signing link, status timeline, signed copy. Owners and Finance. */
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/admin_layout.php';

$me = require_login(['owner', 'finance']);
$k = find_contract((int)($_GET['id'] ?? 0));
if (!$k) {
    flash('error', 'Contract not found.');
    redirect('admin/contracts.php');
}
if ($k['status'] === 'draft') {
    redirect('admin/contract-edit.php?id=' . $k['id']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'void' && in_array($k['status'], ['sent', 'viewed'], true)) {
        q('UPDATE contracts SET status = \'void\', voided_at = ?, updated_at = ? WHERE id = ?', [now(), now(), $k['id']]);
        sync_creator_contract_status($k['creator_id'] ? (int)$k['creator_id'] : null);
        flash('success', 'Contract cancelled. The signing link no longer works.');
    }
    if ($action === 'copy') {
        q('INSERT INTO contracts (token, creator_id, recipient_name, recipient_email, title, body, status, created_by, created_at, updated_at)
           VALUES (?,?,?,?,?,?,\'draft\',?,?,?)',
          [random_token(32), $k['creator_id'], $k['recipient_name'], $k['recipient_email'], $k['title'], $k['body'], $me['id'], now(), now()]);
        flash('success', 'Copied into a new draft.');
        redirect('admin/contract-edit.php?id=' . db()->lastInsertId());
    }
    if ($action === 'delete' && $k['status'] === 'void') {
        q('DELETE FROM contracts WHERE id = ?', [$k['id']]);
        flash('success', 'Contract deleted.');
        redirect('admin/contracts.php');
    }
    redirect('admin/contract.php?id=' . $k['id']);
}

$link = contract_link($k);
$signer = $k['creator_name'] ?: ($k['recipient_name'] ?: 'the signer');
$mailto = $k['recipient_email']
    ? 'mailto:' . rawurlencode($k['recipient_email'])
      . '?subject=' . rawurlencode('Please sign: ' . $k['title'])
      . '&body=' . rawurlencode("Hi " . strtok((string)($k['recipient_name'] ?: ''), ' ') . ",\n\nPlease read and sign your contract here:\n$link\n\nIt takes about a minute.\n\nThanks,\n" . cfg('site_name'))
    : '';
$discordMsg = "Hey! Here's your " . cfg('site_name') . " contract to sign — takes about a minute: $link";
$open = in_array($k['status'], ['sent', 'viewed'], true);

admin_header($k['title'], 'contracts');
?>
<div class="page-head">
  <div>
    <a class="eyebrow" href="<?= e(base_url('admin/contracts.php')) ?>" style="color:var(--stone)">← Contracts</a>
    <h1><?= e($k['title']) ?></h1>
    <div class="tags" style="margin-top:8px"><?= contract_state_badge($k['status']) ?><span class="tag">#<?= (int)$k['id'] ?></span><span class="tag">For <?= e($signer) ?></span></div>
  </div>
  <div class="actions">
    <a class="btn" href="<?= e(base_url('admin/contract-print.php?id=' . $k['id'])) ?>" target="_blank" rel="noopener"><?= icon('download') ?> <?= $k['status'] === 'signed' ? 'Signed copy / PDF' : 'Print / PDF' ?></a>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="copy"><button class="btn" type="submit"><?= icon('copy') ?> Copy to new</button></form>
  </div>
</div>

<div class="grid-2 contract-grid">
  <section class="card glass">
    <div class="paper-inline">
      <div class="paper-title"><?= e($k['title']) ?></div>
      <div class="paper-body"><?= render_contract_html((string)($k['rendered_body'] ?? $k['body'])) ?></div>
      <div class="pv-sign">
        <?php if ($k['status'] === 'signed'): ?>
          <div class="pv-sig"><?= signature_html($k) ?></div>
          <div class="pv-line"></div>
          <span><strong><?= e($k['signer_name']) ?></strong> · signed <?= e(fmt_date($k['signed_at'], 'j M Y, H:i')) ?></span>
        <?php else: ?>
          <div class="pv-line"></div><span>Waiting for signature</span>
        <?php endif; ?>
      </div>
    </div>
  </section>

  <aside>
    <?php if ($open): ?>
      <section class="card glass">
        <h2 class="card-title">Send the signing link</h2>
        <p class="muted" style="font-size:13.5px;margin:0 0 10px">Send this to <?= e($signer) ?> on Discord or by email. They can sign on their phone or computer.</p>
        <div class="copy-row" style="margin-bottom:10px">
          <input class="input" id="signLink" readonly value="<?= e($link) ?>">
          <button class="btn btn-sm" type="button" data-copy="signLink"><?= icon('copy') ?> Copy</button>
        </div>
        <div class="copy-row" style="margin-bottom:10px">
          <input class="input" id="dmText" readonly value="<?= e($discordMsg) ?>">
          <button class="btn btn-sm" type="button" data-copy="dmText" title="Copy a ready-to-send Discord message">Copy message</button>
        </div>
        <?php if ($mailto): ?>
          <a class="btn btn-block" href="<?= e($mailto) ?>"><?= icon('arrow-right') ?> Email it to <?= e($k['recipient_email']) ?></a>
        <?php endif; ?>
      </section>
    <?php endif; ?>

    <section class="card glass">
      <h2 class="card-title">Timeline</h2>
      <ol class="timeline">
        <li class="done"><strong>Created</strong><span><?= e(fmt_date($k['created_at'], 'j M Y, H:i')) ?><?= $k['created_by_name'] ? ' by ' . e($k['created_by_name']) : '' ?></span></li>
        <li class="<?= $k['sent_at'] ? 'done' : '' ?>"><strong>Signing link created</strong><span><?= e(fmt_date($k['sent_at'], 'j M Y, H:i')) ?></span></li>
        <li class="<?= $k['viewed_at'] ? 'done' : '' ?>"><strong>Opened by signer</strong><span><?= $k['viewed_at'] ? e(fmt_date($k['viewed_at'], 'j M Y, H:i')) : 'Not yet' ?></span></li>
        <?php if ($k['status'] === 'void'): ?>
          <li class="void"><strong>Cancelled</strong><span><?= e(fmt_date($k['voided_at'], 'j M Y, H:i')) ?></span></li>
        <?php else: ?>
          <li class="<?= $k['signed_at'] ? 'done' : '' ?>"><strong>Signed</strong><span><?= $k['signed_at'] ? e(fmt_date($k['signed_at'], 'j M Y, H:i')) . ' · ' . e($k['signer_name']) : 'Not yet' ?></span></li>
        <?php endif; ?>
      </ol>
    </section>

    <?php if ($k['status'] === 'signed'): ?>
      <section class="card glass">
        <h2 class="card-title">Signing record</h2>
        <div class="kv">
          <div><span>Signed by</span><strong><?= e($k['signer_name']) ?></strong></div>
          <div><span>Method</span><strong><?= $k['signature_type'] === 'draw' ? 'Drawn signature' : 'Typed signature' ?></strong></div>
          <div><span>IP address</span><strong><?= e($k['signer_ip']) ?></strong></div>
          <div style="display:block"><span>Document fingerprint (SHA-256)</span><br><code style="font-size:11px;word-break:break-all;color:var(--ink-2)"><?= e($k['body_hash']) ?></code></div>
        </div>
      </section>
    <?php endif; ?>

    <?php if ($k['creator_id']): ?>
      <a class="btn btn-block" href="<?= e(base_url('admin/creator.php?id=' . $k['creator_id'])) ?>" style="margin-top:18px">View <?= e($k['creator_name'] ?: 'creator') ?>'s profile</a>
    <?php endif; ?>

    <?php if ($open): ?>
      <form method="post" data-confirm="Cancel this contract? The signing link will stop working." style="margin-top:12px">
        <?= csrf_field() ?><input type="hidden" name="action" value="void">
        <button class="btn btn-block btn-danger" type="submit">Cancel contract</button>
      </form>
    <?php elseif ($k['status'] === 'void'): ?>
      <form method="post" data-confirm="Delete this cancelled contract for good?" style="margin-top:12px">
        <?= csrf_field() ?><input type="hidden" name="action" value="delete">
        <button class="btn btn-block btn-danger" type="submit"><?= icon('trash') ?> Delete</button>
      </form>
    <?php endif; ?>
  </aside>
</div>
<?php admin_footer();
