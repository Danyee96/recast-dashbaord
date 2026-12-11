<?php
$profiles = q('SELECT * FROM creator_social_profiles WHERE creator_id = ? ORDER BY platform, handle', [$id])->fetchAll();
$insights = q_one('SELECT * FROM creator_insights WHERE creator_id = ?', [$id]) ?? [];
?>
<section class="card glass">
  <h2 class="card-title">Social profiles</h2>
  <?php if (!$profiles): ?><p class="muted">No structured social profiles yet.</p><?php endif; ?>
  <div class="social-profile-list">
    <?php foreach ($profiles as $profile): ?>
      <div class="social-profile">
        <div>
          <strong><?= e(SOCIAL_PLATFORMS[$profile['platform']][0]) ?></strong>
          <a href="<?= e(social_profile_url($profile['platform'], $profile['handle'])) ?>" target="_blank" rel="noopener noreferrer">@<?= e($profile['handle']) ?></a>
        </div>
        <?php if ($profile['followers'] !== null): ?>
          <span><?= e(number_format((int)$profile['followers'])) ?> followers <small class="muted">· Apify · <?= e(fmt_date($profile['synced_at'])) ?></small></span>
        <?php endif; ?>
        <?php if ($profile['run_id']): ?><small class="muted">Sync running</small>
        <?php elseif ($profile['sync_error']): ?><small class="muted"><?= e($profile['sync_error']) ?></small><?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
  <form method="post" class="social-input-row integration-actions">
    <?= csrf_field() ?><input type="hidden" name="action" value="add_social_profile">
    <select class="input" name="platform" aria-label="Social platform" required>
      <option value="">Choose platform</option>
      <?php foreach (SOCIAL_PLATFORMS as $platform => [$label]): ?><option value="<?= e($platform) ?>"><?= e($label) ?></option><?php endforeach; ?>
    </select>
    <input class="input" name="handle" aria-label="Social handle" placeholder="@handle" maxlength="101" required>
    <button class="btn" type="submit">Add profile</button>
  </form>
</section>
<section class="card glass">
  <h2 class="card-title">Audience and viewing insights</h2>
  <p class="muted">Record figures from creator evidence or a connected-account export. Enter average concurrent viewers over the last 30 days for shortlisting.</p>
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="save_insights">
    <div class="metric-grid">
      <label class="field"><span>Top audience country</span><input class="input" name="audience_country" value="<?= e($insights['audience_country'] ?? '') ?>"></label>
      <label class="field"><span>Top audience age range</span><input class="input" name="audience_age" placeholder="e.g. 18–24" value="<?= e($insights['audience_age'] ?? '') ?>"></label>
      <?php foreach (INSIGHT_METRICS as $field => $label): ?>
        <label class="field"><span><?= e($label) ?></span><input class="input" type="number" min="0" max="<?= $field === 'male_percent' ? 100 : 2147483647 ?>" name="<?= e($field) ?>" value="<?= e($insights[$field] ?? '') ?>"></label>
      <?php endforeach; ?>
      <label class="field"><span>Date measured</span><input class="input" type="date" name="measured_at" value="<?= e(substr((string)($insights['measured_at'] ?? ''), 0, 10)) ?>" required></label>
      <label class="field"><span>Source</span><select class="input" name="source">
        <?php foreach (['Creator evidence', 'Connected account export'] as $source): ?><option<?= ($insights['source'] ?? '') === $source ? ' selected' : '' ?>><?= e($source) ?></option><?php endforeach; ?>
      </select></label>
    </div>
    <button class="btn btn-primary" type="submit">Save insights</button>
  </form>
</section>
