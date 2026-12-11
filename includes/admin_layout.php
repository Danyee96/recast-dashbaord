<?php
/** Admin page shell: sidebar + main area. */

function admin_header(string $title, string $active = ''): void
{
    $u = current_user();
    $nav = [
        ['dashboard', 'admin/index.php',    'home',  'Dashboard', ['owner', 'manager', 'finance']],
        ['creators',  'admin/creators.php', 'users', 'Creators',  ['owner', 'manager', 'finance']],
        ['invites',   'admin/invites.php',  'link',  'Invite links', ['owner', 'manager']],
        ['contracts', 'admin/contracts.php', 'pen',  'Contracts',    ['owner', 'finance']],
        ['deals', 'admin/deals.php', 'file', 'Deals & invoicing', ['owner', 'finance']],
        ['forms',     'admin/forms.php',    'file',  'Forms',        ['owner']],
        ['terms',     'admin/terms.php',    'file',  'Terms & Conditions', ['owner']],
    ];
    $adminNav = [
        ['settings', 'admin/settings.php', 'shield', 'Settings', ['owner']],
        ['team',   'admin/users.php',  'shield',   'Team & access', ['owner']],
        ['export', 'admin/export.php', 'download', 'Export CSV',    ['owner', 'finance', 'manager']],
    ];
    ?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#000000">
<title><?= e($title) ?> · <?= e(cfg('site_name')) ?> Admin</title>
<link rel="icon" href="<?= e(asset('img/logo.webp')) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Unbounded:wght@500;600;700;800&family=Caveat:wght@600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body>
<div class="ambient"><div class="grid"></div><i></i></div>

<div class="mobile-bar glass">
  <a class="brand" href="<?= e(base_url('admin/index.php')) ?>"><img src="<?= e(asset('img/logo.webp')) ?>" alt=""><span><?= e(strtoupper((string)cfg('site_name'))) ?></span></a>
  <button class="btn btn-sm" type="button" onclick="document.querySelector('.sidebar').classList.toggle('open')" aria-label="Menu"><?= icon('menu') ?></button>
</div>

<div class="admin">
  <aside class="sidebar glass">
    <a class="brand" href="<?= e(base_url('admin/index.php')) ?>"><img src="<?= e(asset('img/logo.webp')) ?>" alt=""><span><?= e(strtoupper((string)cfg('site_name'))) ?></span></a>
    <nav class="nav">
      <?php foreach ($nav as [$key, $href, $ico, $label, $roles]): if (!in_array($u['role'], $roles, true)) continue; ?>
        <a href="<?= e(base_url($href)) ?>" class="<?= $active === $key ? 'is-active' : '' ?>"><?= icon($ico) ?> <?= e($label) ?></a>
      <?php endforeach; ?>
      <div class="nav-label">Admin</div>
      <?php foreach ($adminNav as [$key, $href, $ico, $label, $roles]): if (!in_array($u['role'], $roles, true)) continue; ?>
        <a href="<?= e(base_url($href)) ?>" class="<?= $active === $key ? 'is-active' : '' ?>"><?= icon($ico) ?> <?= e($label) ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="me">
      <span class="avatar"><?= e(initials($u['name'])) ?></span>
      <div>
        <strong><a href="<?= e(base_url('admin/account.php')) ?>"><?= e($u['name']) ?></a></strong>
        <small><?= e(ROLES[$u['role']] ?? $u['role']) ?></small>
      </div>
      <a href="<?= e(base_url('admin/logout.php?_csrf=' . urlencode(csrf_token()))) ?>" title="Sign out" aria-label="Sign out"><?= icon('logout') ?></a>
    </div>
  </aside>

  <main class="main">
    <?php foreach (take_flashes() as $f): ?>
      <div class="alert alert-<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
    <?php endforeach;
}

function admin_tags_field(string $label, string $placeholder, string $value = ''): void
{
    $tags = all_tags();
    ?>
    <div class="field" data-tag-picker>
      <label class="label" for="creatorTags"><?= e($label) ?></label>
      <div class="tag-picker">
        <input class="input" id="creatorTags" name="tags" value="<?= e($value) ?>" placeholder="<?= e($placeholder) ?>" autocomplete="off"
          <?php if ($tags): ?>role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="tagSuggestions"<?php endif; ?>>
        <?php if ($tags): ?>
          <div class="tag-suggestions" id="tagSuggestions" role="listbox" aria-label="Existing tags" hidden>
            <?php foreach ($tags as $i => $tag): ?>
              <div id="tagSuggestion<?= (int)$i ?>" role="option" aria-selected="false"><?= e($tag) ?></div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
    <?php if ($tags): ?><script src="<?= e(asset('js/tag-picker.js')) ?>" defer></script><?php endif; ?>
    <?php
}

function admin_footer(): void
{
    ?>
  </main>
</div>
<script>
document.querySelectorAll('[data-copy]').forEach(function (btn) {
  btn.addEventListener('click', function () {
    var input = document.getElementById(btn.dataset.copy);
    input.select();
    (navigator.clipboard ? navigator.clipboard.writeText(input.value) : Promise.resolve(document.execCommand('copy')))
      .then(function () { var t = btn.innerHTML; btn.textContent = 'Copied'; setTimeout(function () { btn.innerHTML = t; }, 1400); });
  });
});
document.querySelectorAll('tr[data-href]').forEach(function (tr) {
  tr.addEventListener('click', function (e) { if (!e.target.closest('a,button,input,select')) location.href = tr.dataset.href; });
});
document.querySelectorAll('form[data-confirm]').forEach(function (f) {
  f.addEventListener('submit', function (e) { if (!confirm(f.dataset.confirm)) e.preventDefault(); });
});
</script>
<script src="<?= e(asset('js/admin-select.js')) ?>" defer></script>
</body>
</html>
<?php
}

function status_badge(string $status): string
{
    $cls = $status === 'onboarded' ? 'badge-green' : 'badge-amber';
    return '<span class="badge ' . $cls . '">' . e(CREATOR_STATUSES[$status] ?? $status) . '</span>';
}

function contract_badge(string $status): string
{
    $cls = ['signed' => 'badge-green', 'sent' => 'badge-blue'][$status] ?? 'badge-gray';
    return '<span class="badge ' . $cls . '">' . e(CONTRACT_STATUSES[$status] ?? $status) . '</span>';
}

function managers_list(): array
{
    return q("SELECT id, name FROM users WHERE active = 1 AND role IN ('owner','manager') ORDER BY name")->fetchAll();
}
