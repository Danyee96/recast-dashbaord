<?php
/** Contracts & templates. Owners and Finance. */
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/admin_layout.php';

require_login(['owner', 'finance']);
$tab = ($_GET['tab'] ?? '') === 'templates' ? 'templates' : 'contracts';

$filters = [
    ''        => ['All', []],
    'draft'   => ['Drafts', ['draft']],
    'waiting' => ['Waiting to sign', ['sent', 'viewed']],
    'signed'  => ['Signed', ['signed']],
    'void'    => ['Cancelled', ['void']],
];
$show = isset($filters[$_GET['show'] ?? '']) ? (string)($_GET['show'] ?? '') : '';
$states = $filters[$show][1];

$counts = [];
foreach (q('SELECT status, COUNT(*) AS n FROM contracts GROUP BY status')->fetchAll() as $r) {
    $counts[$r['status']] = (int)$r['n'];
}
$countFor = fn(array $s) => $s ? array_sum(array_intersect_key($counts, array_flip($s))) : array_sum($counts);

$where = $states ? 'WHERE k.status IN (' . implode(',', array_fill(0, count($states), '?')) . ')' : '';
$contracts = q("SELECT k.id, k.title, k.status, k.recipient_name, k.created_at, k.sent_at, k.signed_at, c.full_name AS creator_name, k.creator_id
                FROM contracts k LEFT JOIN creators c ON c.id = k.creator_id $where
                ORDER BY COALESCE(k.signed_at, k.sent_at, k.created_at) DESC LIMIT 300", $states)->fetchAll();
$templates = q('SELECT * FROM contract_templates ORDER BY name')->fetchAll();

admin_header('Contracts', 'contracts');
?>
<div class="page-head">
  <div><span class="eyebrow">Sign online</span><h1>Contracts</h1></div>
  <div class="actions">
    <?php if ($tab === 'templates'): ?>
      <a class="btn btn-primary" href="<?= e(base_url('admin/template-edit.php')) ?>"><?= icon('plus') ?> New template</a>
    <?php else: ?>
      <a class="btn btn-primary" href="<?= e(base_url('admin/contract-edit.php')) ?>"><?= icon('plus') ?> New contract</a>
    <?php endif; ?>
  </div>
</div>

<nav class="tabs">
  <a class="<?= $tab === 'contracts' ? 'is-active' : '' ?>" href="<?= e(base_url('admin/contracts.php')) ?>">Contracts <span><?= $countFor([]) ?></span></a>
  <a class="<?= $tab === 'templates' ? 'is-active' : '' ?>" href="<?= e(base_url('admin/contracts.php?tab=templates')) ?>">Templates <span><?= count($templates) ?></span></a>
</nav>

<?php if ($tab === 'contracts'): ?>
  <div class="chips">
    <?php foreach ($filters as $k => [$label, $s]): ?>
      <a class="chip<?= $show === $k ? ' is-active' : '' ?>" href="<?= e(base_url('admin/contracts.php' . ($k ? '?show=' . $k : ''))) ?>"><?= e($label) ?> <span><?= $countFor($s) ?></span></a>
    <?php endforeach; ?>
  </div>

  <section class="card glass">
    <?php if (!$contracts): ?>
      <div class="empty"><?= icon('pen') ?><p>No contracts here yet. Create one and send the signing link to the creator.</p></div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>Contract</th><th>Signer</th><th>Status</th><th>Sent</th><th>Signed</th></tr></thead>
          <tbody>
          <?php foreach ($contracts as $k):
              $href = $k['status'] === 'draft' ? 'admin/contract-edit.php?id=' . $k['id'] : 'admin/contract.php?id=' . $k['id']; ?>
            <tr class="clickable" data-href="<?= e(base_url($href)) ?>">
              <td><div class="who"><span class="avatar" style="font-size:11px"><?= icon('pen') ?></span><div><strong><?= e($k['title']) ?></strong><small>#<?= (int)$k['id'] ?> · created <?= e(fmt_date($k['created_at'])) ?></small></div></div></td>
              <td><?= e($k['creator_name'] ?: ($k['recipient_name'] ?: '—')) ?></td>
              <td><?= contract_state_badge($k['status']) ?></td>
              <td class="muted"><?= e(fmt_date($k['sent_at'])) ?></td>
              <td class="muted"><?= e(fmt_date($k['signed_at'])) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

<?php else: ?>
  <section class="card glass">
    <p class="muted" style="margin:0 0 16px;font-size:13.5px">Templates are reusable contract texts. Pick one when creating a contract and the creator's details fill in automatically.</p>
    <?php if (!$templates): ?>
      <div class="empty"><?= icon('file') ?><p>No templates yet.</p></div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>Template</th><th>Last edited</th></tr></thead>
          <tbody>
          <?php foreach ($templates as $t): ?>
            <tr class="clickable" data-href="<?= e(base_url('admin/template-edit.php?id=' . $t['id'])) ?>">
              <td><div class="who"><span class="avatar" style="font-size:11px"><?= icon('file') ?></span><div><strong><?= e($t['name']) ?></strong><small><?= e(mb_strimwidth(preg_replace('/\s+/', ' ', $t['body']), 0, 90, '…')) ?></small></div></div></td>
              <td class="muted"><?= e(fmt_date($t['updated_at'])) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
<?php endif; ?>
<?php admin_footer();
