<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/admin_layout.php';

$u = require_login();
[$scope, $sp] = creator_scope();

// ---- filters (shared with export.php)
[$f, $whereSql, $params] = creator_filters($_GET);

// ---- paging
$perPage = 25;
$page    = max(1, (int)($_GET['page'] ?? 1));
$total   = (int)q_value("SELECT COUNT(*) FROM creators c WHERE $whereSql", $params);
$pages   = max(1, (int)ceil($total / $perPage));
$page    = min($page, $pages);
$offset  = ($page - 1) * $perPage;

$rows = q("SELECT c.*, m.name AS manager_name, fm.name AS form_name FROM creators c
           LEFT JOIN users m ON m.id = c.manager_id LEFT JOIN forms fm ON fm.id = c.form_id
           WHERE $whereSql ORDER BY COALESCE(c.onboarded_at, c.created_at) DESC LIMIT $perPage OFFSET $offset", $params)->fetchAll();

$verticals = q("SELECT DISTINCT c.vertical FROM creators c WHERE $scope AND c.vertical IS NOT NULL ORDER BY c.vertical", $sp)->fetchAll(PDO::FETCH_COLUMN);
$tags = all_tags();
$managers = is_role('owner', 'finance') ? managers_list() : [];
$forms = all_forms();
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
    <select class="input" name="status" aria-label="Status" onchange="this.form.submit()">
      <option value="">Any status</option>
      <?php foreach (CREATOR_STATUSES as $k => $v): ?><option value="<?= e($k) ?>"<?= $f['status'] === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
    </select>
    <select class="input" name="vertical" aria-label="Vertical" onchange="this.form.submit()">
      <option value="">Any vertical</option>
      <?php foreach ($verticals as $v): ?><option<?= $f['vertical'] === $v ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
    </select>
    <?php if (count($forms) > 1): ?>
    <select class="input" name="form" aria-label="Form" onchange="this.form.submit()">
      <option value="">Any form</option>
      <?php foreach ($forms as $fm): ?><option value="<?= (int)$fm['id'] ?>"<?= $f['form'] === (string)$fm['id'] ? ' selected' : '' ?>><?= e($fm['name']) ?></option><?php endforeach; ?>
    </select>
    <?php endif; ?>
    <?php if (can_see_group('contract')): ?>
    <select class="input" name="contract" aria-label="Contract status" onchange="this.form.submit()">
      <option value="">Any contract</option>
      <?php foreach (CONTRACT_STATUSES as $k => $v): ?><option value="<?= e($k) ?>"<?= $f['contract'] === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
    </select>
    <?php endif; ?>
    <?php if ($tags): ?>
    <select class="input" name="tag" aria-label="Tag" onchange="this.form.submit()">
      <option value="">Any tag</option>
      <?php foreach ($tags as $t): ?><option<?= mb_strtolower($f['tag']) === mb_strtolower($t) ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?>
    </select>
    <?php endif; ?>
    <?php if ($managers): ?>
    <select class="input" name="manager" aria-label="Manager" onchange="this.form.submit()">
      <option value="">Any manager</option>
      <option value="none"<?= $f['manager'] === 'none' ? ' selected' : '' ?>>Unassigned</option>
      <?php foreach ($managers as $m): ?><option value="<?= (int)$m['id'] ?>"<?= $f['manager'] === (string)$m['id'] ? ' selected' : '' ?>><?= e($m['name']) ?></option><?php endforeach; ?>
    </select>
    <?php endif; ?>
    <?php if (can_see_group('audience')): ?>
      <details class="shortlist-filters"<?= array_filter(array_intersect_key($f, array_flip(['country', 'creator_gender', 'creator_type', 'audience_country', 'min_male_percent', 'min_avg_ccv', 'min_instagram', 'min_x'])), fn($value) => $value !== '') ? ' open' : '' ?>>
        <summary>Shortlist filters</summary>
        <div class="metric-grid">
          <?php foreach (['country' => 'Creator country', 'audience_country' => 'Top audience country'] as $key => $label): ?>
            <label class="field"><span><?= e($label) ?></span><input class="input" name="<?= e($key) ?>" value="<?= e($f[$key]) ?>" placeholder="e.g. Brazil"></label>
          <?php endforeach; ?>
          <?php foreach (['creator_gender' => ['Creator gender', CREATOR_GENDERS], 'creator_type' => ['Creator type', CREATOR_TYPES]] as $key => [$label, $options]): ?>
            <label class="field"><span><?= e($label) ?></span><select class="input" name="<?= e($key) ?>"><option value="">Any</option>
              <?php foreach ($options as $option): ?><option<?= $f[$key] === $option ? ' selected' : '' ?>><?= e($option) ?></option><?php endforeach; ?>
            </select></label>
          <?php endforeach; ?>
          <?php foreach (['min_instagram' => 'Min. Instagram followers', 'min_x' => 'Min. X followers', 'min_male_percent' => 'Min. male audience (%)', 'min_avg_ccv' => 'Min. average CCV (30 days)'] as $key => $label): ?>
            <label class="field"><span><?= e($label) ?></span><input class="input" name="<?= e($key) ?>" type="number" min="0" max="<?= $key === 'min_male_percent' ? 100 : 2147483647 ?>" value="<?= e($f[$key]) ?>"></label>
          <?php endforeach; ?>
        </div>
      </details>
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
          <td><?= e($c['vertical'] ?: '—') ?><?php if (count($forms) > 1 && $c['form_name']): ?><br><small class="muted"><?= e($c['form_name']) ?></small><?php endif; ?></td>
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
