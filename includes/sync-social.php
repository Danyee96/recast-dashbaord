<?php
/** Runs from cron. Only public, allowlisted profiles are passed to Apify. */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/bootstrap.php';

if (!tables_exist()) exit(0);
$settings = integration_settings();
if (!$settings['enabled'] || $settings['token'] === '') exit(0);
$lock = fopen(APP_ROOT . '/storage/.apify-worker-lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) exit(0);

$retryBefore = date('Y-m-d H:i:s', strtotime('-24 hours'));
$refreshBefore = date('Y-m-d H:i:s', strtotime('-7 days'));
$profiles = q("SELECT * FROM creator_social_profiles
    WHERE platform IN ('instagram','x') AND
    (run_id IS NOT NULL OR ((attempted_at IS NULL OR attempted_at < ?) AND (synced_at IS NULL OR synced_at < ?)))
    ORDER BY CASE WHEN run_id IS NOT NULL THEN 0 ELSE 1 END, attempted_at, id LIMIT 5", [$retryBefore, $refreshBefore])->fetchAll();
foreach ($profiles as $profile) {
    $id = $profile['id'];
    try {
        if ($profile['run_id'] === null) {
            q('UPDATE creator_social_profiles SET attempted_at = ? WHERE id = ?', [now(), $id]);
            $started = apify_api($settings['token'], 'actors/' . rawurlencode($settings[$profile['platform']]) . '/runs?timeout=120', apify_actor_input($profile['platform'], $profile['handle']));
            $runId = $started['data']['id'] ?? null;
            if (!is_string($runId) || $runId === '') throw new RuntimeException('Apify did not return a run ID.');
            q('UPDATE creator_social_profiles SET run_id = ?, attempted_at = ?, sync_error = NULL WHERE id = ?', [$runId, now(), $id]);
            continue;
        }
        $run = rawurlencode($profile['run_id']);
        $state = apify_api($settings['token'], "actor-runs/$run")['data']['status'] ?? '';
        if (in_array($state, ['READY', 'RUNNING', 'TIMING-OUT', 'ABORTING'], true)) continue;
        if ($state !== 'SUCCEEDED') throw new RuntimeException('Apify run could not be completed.');
        $items = apify_api($settings['token'], "actor-runs/$run/dataset/items?clean=true&limit=10");
        $followers = apify_followers($items, $profile['handle']);
        if ($followers === null) throw new RuntimeException('No matching public follower count was returned.');
        q('UPDATE creator_social_profiles SET followers = ?, synced_at = ?, run_id = NULL, sync_error = NULL WHERE id = ?', [$followers, now(), $id]);
    } catch (RuntimeException $e) {
        if ($e instanceof PDOException) throw $e;
        $keepRun = $profile['run_id'] !== null && (str_contains($e->getMessage(), 'Could not reach') || preg_match('/HTTP (429|5[0-9]{2})\./', $e->getMessage()));
        q('UPDATE creator_social_profiles SET run_id = ?, attempted_at = ?, sync_error = ? WHERE id = ?', [$keepRun ? $profile['run_id'] : null, now(), $e->getMessage(), $id]);
    }
}
