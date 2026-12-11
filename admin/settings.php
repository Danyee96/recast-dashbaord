<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/admin_layout.php';

require_login(['owner']);
$settings = integration_settings();
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? 'save';
    try {
        if ($action === 'test') {
            if ($settings['token'] === '') throw new RuntimeException('Save an API key first.');
            apify_api($settings['token'], 'users/me');
            flash('success', 'Apify accepted the saved API key.');
        } elseif ($action === 'discord') {
            $url = trim((string)($_POST['discord_return'] ?? ''));
            $host = strtolower((string)parse_url($url, PHP_URL_HOST));
            if ($url !== '' && (strlen($url) > 500 || !filter_var($url, FILTER_VALIDATE_URL)
                || !str_starts_with($url, 'https://') || !in_array($host, ['discord.com', 'discord.gg', 'www.discord.com'], true)
                || parse_url($url, PHP_URL_USER) !== null)) {
                throw new RuntimeException('Enter a Discord channel or invite URL beginning with https://.');
            }
            $settings['discord_return'] = $url;
            save_integration_settings($settings);
            flash('success', 'Discord settings saved.');
        } else {
            $token = trim((string)($_POST['token'] ?? ''));
            if ($token !== '' && !preg_match('/^[A-Za-z0-9_-]{8,250}$/D', $token)) {
                throw new RuntimeException('Enter a valid Apify API key.');
            }
            $settings['token'] = !empty($_POST['remove_token']) ? '' : ($token !== '' ? $token : $settings['token']);
            $settings['enabled'] = $settings['token'] !== '' && !empty($_POST['enabled']);
            foreach (APIFY_ACTORS as $platform => $default) {
                $actor = str_replace('/', '~', trim((string)($_POST[$platform] ?? ''))) ?: $default;
                if (!preg_match('/^[A-Za-z0-9_-]+(?:~[A-Za-z0-9_-]+)?$/D', $actor) || strlen($actor) > 160) {
                    throw new RuntimeException('Enter an Apify Actor ID or owner/actor name.');
                }
                $settings[$platform] = $actor;
            }
            save_integration_settings($settings);
            flash('success', 'Apify settings saved.');
        }
        redirect('admin/settings.php');
    } catch (RuntimeException $e) {
        $error = $e->getMessage();
        $settings = integration_settings();
    }
}
admin_header('Settings', 'settings');
?>
<div class="page-head"><h1>Settings</h1></div>
<section class="card glass settings-card">
  <h2 class="card-title">Apify integration <span class="badge plain"><?= $settings['token'] !== '' ? 'Key saved' : 'Not configured' ?></span></h2>
  <p class="muted">The scheduled sync imports public Instagram and X follower counts. Run <code>php includes/sync-social.php</code> with your hosting cron job.</p>
  <?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
  <form method="post">
    <?= csrf_field() ?>
    <label class="field"><span>Apify API key</span>
      <input class="input" type="password" name="token" autocomplete="new-password" maxlength="250" placeholder="<?= $settings['token'] !== '' ? 'Leave blank to keep the saved key' : 'Paste your Apify API key' ?>">
    </label>
    <?php foreach (APIFY_ACTORS as $platform => $default): ?>
      <label class="field"><span><?= e(SOCIAL_PLATFORMS[$platform][0]) ?> profile Actor</span>
        <input class="input" name="<?= e($platform) ?>" value="<?= e(str_replace('~', '/', $settings[$platform])) ?>" maxlength="160">
      </label>
    <?php endforeach; ?>
    <label class="check-row"><input type="checkbox" name="enabled" value="1"<?= $settings['enabled'] ? ' checked' : '' ?>><span>Enable public follower-count sync <small class="muted">(Apify usage charges may apply)</small></span></label>
    <?php if ($settings['token'] !== ''): ?>
      <label class="check-row"><input type="checkbox" name="remove_token" value="1"><span>Remove the saved key</span></label>
    <?php endif; ?>
    <div class="actions integration-actions">
      <button class="btn btn-primary" name="action" value="save" type="submit">Save settings</button>
      <?php if ($settings['token'] !== ''): ?><button class="btn" name="action" value="test" type="submit">Test saved key</button><?php endif; ?>
    </div>
  </form>
</section>
<section class="card glass settings-card">
  <h2 class="card-title">Discord onboarding</h2>
  <form method="post">
    <?= csrf_field() ?>
    <label class="field"><span>Creator return link</span>
      <input class="input" type="url" name="discord_return" value="<?= e($settings['discord_return']) ?>" placeholder="https://discord.com/channels/… or https://discord.gg/…" maxlength="500">
    </label>
    <button class="btn btn-primary" name="action" value="discord" type="submit">Save Discord settings</button>
  </form>
  <p class="muted">Add this onboarding link to your Discord Server Guide or welcome channel. For a creator-specific link, use Invite links.</p>
  <div class="copy-row">
    <input class="input" id="discordOnboarding" aria-label="Onboarding link for Discord" readonly value="<?= e(full_url('onboard.php')) ?>">
    <button class="btn btn-sm" type="button" data-copy="discordOnboarding"><?= icon('copy') ?> Copy</button>
  </div>
</section>
<?php admin_footer(); ?>
