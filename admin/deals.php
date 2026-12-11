<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/admin_layout.php';

require_login(['owner', 'finance']);
$dealStatuses = ['Proposed', 'Active', 'Completed', 'Cancelled'];
$invoiceStatuses = ['Not invoiced', 'Invoiced', 'Paid'];
$providers = ['DocuSign', 'Breeze', 'Other'];
$id = (int)($_GET['id'] ?? 0);
$deal = $id ? q_one('SELECT * FROM deals WHERE id = ?', [$id]) : null;
if ($id && !$deal) {
    flash('error', 'Deal not found.');
    redirect('admin/deals.php');
}
$creators = q("SELECT id, full_name, email, discord FROM creators WHERE status = 'onboarded' ORDER BY full_name, id")->fetchAll();
$values = $deal ?? ['creator_id' => (int)($_GET['creator_id'] ?? 0), 'status' => 'Proposed', 'invoice_status' => 'Not invoiced'];
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $fields = ['creator_id', 'title', 'brand', 'status', 'started_on', 'ends_on', 'invoice_on', 'invoice_status',
               'invoice_reference', 'amount', 'currency', 'signing_provider', 'agreement_url', 'notes'];
    $values = [];
    foreach ($fields as $field) $values[$field] = trim((string)($_POST[$field] ?? ''));
    $values['currency'] = strtoupper($values['currency']);
    if (!q_value("SELECT id FROM creators WHERE id = ? AND status = 'onboarded'", [(int)$values['creator_id']])) {
        $error = 'Select an onboarded creator.';
    } elseif ($values['title'] === '' || $values['brand'] === '' || mb_strlen($values['title']) > 190 || mb_strlen($values['brand']) > 190) {
        $error = 'Enter a deal name and brand, each up to 190 characters.';
    } elseif (!in_array($values['status'], $dealStatuses, true) || !in_array($values['invoice_status'], $invoiceStatuses, true)) {
        $error = 'Select a valid deal and invoice status.';
    } elseif (array_filter([$values['started_on'], $values['ends_on'], $values['invoice_on']], fn($date) => $date !== '' && !valid_date($date))) {
        $error = 'Enter valid deal and invoice dates.';
    } elseif ($values['started_on'] !== '' && $values['ends_on'] !== '' && $values['ends_on'] < $values['started_on']) {
        $error = 'The end date must be on or after the start date.';
    } elseif ($values['amount'] !== '' && (!preg_match('/^\d{1,12}(\.\d{1,2})?$/D', $values['amount']) || !preg_match('/^[A-Z]{3}$/D', $values['currency']))) {
        $error = 'Enter a valid amount and three-letter currency code.';
    } elseif ($values['signing_provider'] !== '' && !in_array($values['signing_provider'], $providers, true)) {
        $error = 'Select a valid signing provider.';
    } elseif ($values['agreement_url'] !== '' && (strlen($values['agreement_url']) > 2048 || !str_starts_with($values['agreement_url'], 'https://') || !filter_var($values['agreement_url'], FILTER_VALIDATE_URL))) {
        $error = 'Enter a valid HTTPS agreement link.';
    } elseif (mb_strlen($values['notes']) > 10000 || mb_strlen($values['invoice_reference']) > 190) {
        $error = 'Use a shorter invoice reference or notes.';
    } else {
        $values['updated_at'] = now();
        $params = array_map(fn($v) => $v === '' ? null : $v, array_values($values));
        if ($deal) {
            $set = implode(', ', array_map(fn($field) => "$field = ?", array_keys($values)));
            q("UPDATE deals SET $set WHERE id = ?", [...$params, $id]);
        } else {
            $columns = implode(', ', array_keys($values));
            $slots = implode(', ', array_fill(0, count($params), '?'));
            q("INSERT INTO deals ($columns) VALUES ($slots)", $params);
            $id = (int)db()->lastInsertId();
        }
        flash('success', 'Deal saved.');
        redirect('admin/deals.php?id=' . $id);
    }
}

$invoiceFilter = (string)($_GET['invoice'] ?? '');
$where = in_array($invoiceFilter, $invoiceStatuses, true) ? 'WHERE d.invoice_status = ?' : '';
$rows = q("SELECT d.*, c.full_name FROM deals d JOIN creators c ON c.id = d.creator_id $where
           ORDER BY CASE WHEN d.invoice_status = 'Paid' THEN 1 ELSE 0 END,
                    CASE WHEN d.invoice_on IS NULL THEN 1 ELSE 0 END, d.invoice_on, d.updated_at DESC",
    $where ? [$invoiceFilter] : [])->fetchAll();
admin_header('Deals & invoicing', 'deals');
?>
<div class="page-head">
  <h1>Deals &amp; invoicing</h1>
  <?php if ($deal): ?><a class="btn" href="<?= e(base_url('admin/deals.php')) ?>"><?= icon('plus') ?> New deal</a><?php endif; ?>
</div>

<section class="card glass">
  <h2 class="card-title">Deals</h2>
  <form class="toolbar" method="get">
    <select class="input" name="invoice" aria-label="Invoice status filter" onchange="this.form.submit()">
      <option value="">Any invoice status</option>
      <?php foreach ($invoiceStatuses as $status): ?><option<?= $status === $invoiceFilter ? ' selected' : '' ?>><?= e($status) ?></option><?php endforeach; ?>
    </select>
    <button class="btn" type="submit">Filter</button>
  </form>
  <?php if (!$rows): ?><p class="muted">No deals match this view.</p>
  <?php else: ?>
    <div class="table-wrap"><table class="table">
      <thead><tr><th>Deal</th><th>Creator</th><th>Status</th><th>Invoice date</th><th>Invoice status</th></tr></thead>
      <tbody>
        <?php foreach ($rows as $row): ?>
          <tr>
            <td><a href="<?= e(base_url('admin/deals.php?id=' . $row['id'])) ?>#deal-editor"><?= e($row['title']) ?></a><br><small class="muted"><?= e($row['brand']) ?></small></td>
            <td><?= e($row['full_name'] ?: 'Unnamed creator') ?></td>
            <td><?= e($row['status']) ?></td>
            <td><?= e($row['invoice_on'] ?: '—') ?>
              <?php if ($row['invoice_on'] && $row['invoice_on'] < date('Y-m-d') && $row['invoice_status'] === 'Not invoiced' && $row['status'] !== 'Cancelled'): ?>
                <span class="badge badge-amber">Past due</span>
              <?php endif; ?>
            </td>
            <td><?= e($row['invoice_status']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</section>

<section class="card glass" id="deal-editor">
  <h2 class="card-title"><?= $deal ? 'Edit deal' : 'New deal' ?></h2>
  <?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
  <?php if (!empty($deal['agreement_url'])): ?>
    <p><a href="<?= e($deal['agreement_url']) ?>" target="_blank" rel="noopener noreferrer">Open agreement</a></p>
  <?php endif; ?>
  <form method="post">
    <?= csrf_field() ?>
    <div class="metric-grid">
      <label class="field"><span>Creator</span><select class="input" name="creator_id" data-searchable required>
        <option value="">Choose creator</option>
        <?php foreach ($creators as $creator): ?>
          <option value="<?= (int)$creator['id'] ?>" data-detail="<?= e(implode(' · ', array_filter([$creator['email'], $creator['discord']]))) ?>"<?= (int)($values['creator_id'] ?? 0) === (int)$creator['id'] ? ' selected' : '' ?>><?= e($creator['full_name'] ?: 'Unnamed creator') ?></option>
        <?php endforeach; ?>
      </select></label>
      <?php foreach (['title' => 'Deal name', 'brand' => 'Brand'] as $field => $label): ?>
        <label class="field"><span><?= e($label) ?></span><input class="input" name="<?= e($field) ?>" maxlength="190" value="<?= e($values[$field] ?? '') ?>" required></label>
      <?php endforeach; ?>
      <?php foreach (['status' => ['Deal status', $dealStatuses], 'invoice_status' => ['Invoice status', $invoiceStatuses], 'signing_provider' => ['Signing provider', ['', ...$providers]]] as $field => [$label, $options]): ?>
        <label class="field"><span><?= e($label) ?></span><select class="input" name="<?= e($field) ?>">
          <?php foreach ($options as $option): ?><option value="<?= e($option) ?>"<?= ($values[$field] ?? '') === $option ? ' selected' : '' ?>><?= e($option ?: 'None') ?></option><?php endforeach; ?>
        </select></label>
      <?php endforeach; ?>
      <?php foreach (['started_on' => 'Start date', 'ends_on' => 'End date', 'invoice_on' => 'Invoice date'] as $field => $label): ?>
        <label class="field"><span><?= e($label) ?></span><input class="input" name="<?= e($field) ?>" type="date" value="<?= e($values[$field] ?? '') ?>"></label>
      <?php endforeach; ?>
      <label class="field"><span>Amount</span><input class="input" name="amount" inputmode="decimal" value="<?= e($values['amount'] ?? '') ?>"></label>
      <label class="field"><span>Currency</span><input class="input" name="currency" maxlength="3" placeholder="USD" value="<?= e($values['currency'] ?? '') ?>"></label>
      <label class="field"><span>Invoice reference</span><input class="input" name="invoice_reference" maxlength="190" value="<?= e($values['invoice_reference'] ?? '') ?>"></label>
    </div>
    <label class="field"><span>External agreement link</span><input class="input" name="agreement_url" type="url" maxlength="2048" value="<?= e($values['agreement_url'] ?? '') ?>"></label>
    <label class="field"><span>Notes</span><textarea class="input" name="notes" maxlength="10000"><?= e($values['notes'] ?? '') ?></textarea></label>
    <button class="btn btn-primary" type="submit">Save deal</button>
  </form>
</section>
<?php admin_footer(); ?>
