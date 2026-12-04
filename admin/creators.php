<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/admin_layout.php';

$u = require_login();
[$scope, $sp] = creator_scope();

// ---- filters
$f = [
    'q'        => trim((string)($_GET['q'] ?? '')),
    'status'   => (string)($_GET['status'] ?? ''),
    'vertical' => (string)($_GET['vertical'] ?? ''),
    'contract' => (string)($_GET['contract'] ?? ''),
    'tag'      => (string)($_GET['tag'] ?? ''),
    'manager'  => (string)($_GET['manager'] ?? ''),
];
$where = [$scope];
$params = $sp;
if ($f['q'] !== '') {
    $where[] = '(c.full_name LIKE ? OR c.email LIKE ? OR c.discord LIKE ? OR c.country LIKE ? OR c.tags LIKE ?)';
    $like = '%' . $f['q'] . '%';
    array_push($params, $like, $like, $like, $like, $like);
}
if (isset(CREATOR_STATUSES[$f['status']])) { $where[] = 'c.status = ?'; $params[] = $f['status']; }
if ($f['vertical'] !== '') { $where[] = 'c.vertical = ?'; $params[] = $f['vertical']; }
if (isset(CONTRACT_STATUSES[$f['contract']])) { $where[] = 'c.contract_status = ?'; $params[] = $f['contract']; }
if ($f['tag'] !== '') {
    // Tags are stored as "UK, Gambling, VIP" — match one whole tag, case-insensitive.
    $wrapped = db_driver() === 'sqlite' ? "(', ' || LOWER(c.tags) || ',')" : "CONCAT(', ', LOWER(c.tags), ',')";
    $where[] = "$wrapped LIKE ?";
    $params[] = '%, ' . mb_strtolower($f['tag']) . ',%';
}
if ($f['manager'] === 'none') { $where[] = 'c.manager_id IS NULL'; }
elseif (ctype_digit($f['manager'])) { $where[] = 'c.manager_id = ?'; $params[] = (int)$f['manager']; }
$whereSql = implode(' AND ', $where);

// ---- paging
$perPage = 25;
$page    = max(1, (int)($_GET['page'] ?? 1));
$total   = (int)q_value("SELECT COUNT(*) FROM creators c WHERE $whereSql", $params);
$pages   = max(1, (int)ceil($total / $perPage));
$page    = min($page, $pages);
$offset  = ($page - 1) * $perPage;

$rows = q("SELECT c.*, m.name AS manager_name FROM creators c LEFT JOIN users m ON m.id = c.manager_id
           WHERE $whereSql ORDER BY COALESCE(c.onboarded_at, c.created_at) DESC LIMIT $perPage OFFSET $offset", $params)->fetchAll();

$verticals = q("SELECT DISTINCT c.vertical FROM creators c WHERE $scope AND c.vertical IS NOT NULL ORDER BY c.vertical", $sp)->fetchAll(PDO::FETCH_COLUMN);
$tags = all_tags();
$managers = is_role('owner', 'finance') ? managers_list() : [];
$qs = fn(array $over) => '?' . http_build_query(array_filter(array_merge($f, $over), fn($v) => $v !== '' && $v !== null));

admin_header('Creators', 'creators');
?>
<div class="page-head">
  <div><span class="eyebrow"><?= $total ?> creator<?= $total === 1 ? '' : 's' ?></span><h1>Creators</h1></div>
  <div class="actions">
    <a class="btn" href="<?= e(base_url('admin/export.php' . $qs([]))) ?>"><?= icon('download') ?> Export CSV</a>
    <?php if (is_role('owner', 'manager')): ?><a class="btn btn-primary" href="<?= e(base_url('admin/invites.php')) ?>"><?= icon('plus') ?> New invite</a><?php endif; ?>
  </div>
</div>

<section class="card glass">
  <form class="toolbar" method="get">
    <input class="input search" type="search" name="q" placeholder="Search name, email, Discord, country or tag…" value="<?= e($f['q']) ?>">
    <select class="input" name="status" onchange="this.form.submit()">
      <option value="">Any status</option>
      <?php foreach (CREATOR_STATUSES as $k => $v): ?><option value="<?= e($k) ?>"<?= $f['status'] === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
    </select>
    <select class="input" name="vertical" onchange="this.form.submit()">
      <option value="">Any vertical</option>
      <?php foreach ($verticals as $v): ?><option<?= $f['vertical'] === $v ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
    </select>
    <?php if (can_see_group('contract')): ?>
    <select class="input" name="contract" onchange="this.form.submit()">
      <option value="">Any contract</option>
      <?php foreach (CONTRACT_STATUSES as $k => $v): ?><option value="<?= e($k) ?>"<?= $f['contract'] === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
    </select>
    <?php endif; ?>
    <?php if ($tags): ?>
    <select class="input" name="tag" onchange="this.form.submit()">
      <option value="">Any tag</option>
      <?php foreach ($tags as $t): ?><option<?= mb_strtolower($f['tag']) === mb_strtolower($t) ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?>
    </select>
    <?php endif; ?>
    <?php if ($managers): ?>
    <select class="input" name="manager" onchange="this.form.submit()">
      <option value="">Any manager</option>
      <option value="none"<?= $f['manager'] === 'none' ? ' selected' : '' ?>>Unassigned</option>
      <?php foreach ($managers as $m): ?><option value="<?= (int)$m['id'] ?>"<?= $f['manager'] === (string)$m['id'] ? ' selected' : '' ?>><?= e($m['name']) ?></option><?php endforeach; ?>
    </select>
    <?php endif; ?>
    <button class="btn" type="submit">Filter</button>
    <?php if (array_filter($f)): ?><a class="btn" href="<?= e(base_url('admin/creators.php')) ?>">Clear</a><?php endif; ?>
  </form>

  <?php if (!$rows): ?>
    <div class="empty"><?= icon('inbox') ?><p>No creators match these filters.</p></div>
  <?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr>
        <th>Creator</th><th>Vertical</th><th>Followers</th><th>Tags</th><th>Status</th>
        <?php if (can_see_group('contract')): ?><th>Contract</th><?php endif; ?>
        <th>Manager</th><th>Date</th>
      </tr></thead>
      <tbody>
      <?php foreach ($rows as $c): ?>
        <tr class="clickable" data-href="<?= e(base_url('admin/creator.php?id=' . $c['id'])) ?>">
          <td><div class="who"><span class="avatar"><?= e(initials((string)($c['full_name'] ?: '?'))) ?></span><div>
            <strong><?= e($c['full_name'] ?: 'Awaiting onboarding') ?></strong>
            <small><?= e($c['discord'] ?: ($c['email'] ?: '—')) ?></small></div></div></td>
          <td><?= e($c['vertical'] ?: '—') ?></td>
          <td><?= can_see_group('audience') ? e($c['followers'] ?: '—') : '<span class="muted">—</span>' ?></td>
          <td><div class="tags"><?php foreach (array_slice(creator_tags($c), 0, 3) as $t): ?><span class="tag"><?= e($t) ?></span><?php endforeach; ?></div></td>
          <td><?= status_badge($c['status']) ?></td>
          <?php if (can_see_group('contract')): ?><td><?= contract_badge($c['contract_status']) ?></td><?php endif; ?>
          <td class="muted"><?= e($c['manager_name'] ?: '—') ?></td>
          <td class="muted"><?= e(fmt_date($c['onboarded_at'] ?: $c['created_at'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>

<?php if ($pages > 1): ?>
<div class="pager">
  <span>Page <?= $page ?> of <?= $pages ?></span>
  <div class="btns">
    <?php if ($page > 1): ?><a class="btn btn-sm" href="<?= e($qs(['page' => $page - 1])) ?>">Previous</a><?php endif; ?>
    <?php if ($page < $pages): ?><a class="btn btn-sm" href="<?= e($qs(['page' => $page + 1])) ?>">Next</a><?php endif; ?>
  </div>
</div>
<?php endif; ?>
<?php admin_footer();
