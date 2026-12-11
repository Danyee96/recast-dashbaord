<?php
$rows = $socialRows ?: [['platform' => '', 'handle' => '']];
$renderProfile = static function (int|string $i, array $row): void {
    ?>
    <div class="social-input-row" data-profile-row>
      <select class="input" aria-label="Social platform" name="profiles[<?= e($i) ?>][platform]">
        <option value="">Select a platform</option>
        <?php foreach (SOCIAL_PLATFORMS as $platform => [$label]): ?>
          <option value="<?= e($platform) ?>"<?= $platform === $row['platform'] ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
      <input class="input" aria-label="Social handle" name="profiles[<?= e($i) ?>][handle]" placeholder="@handle" value="<?= e($row['handle']) ?>" maxlength="101" autocomplete="off">
      <button type="button" class="btn btn-sm" data-remove-profile aria-label="Remove social profile"><?= icon('trash') ?></button>
    </div>
    <?php
};
?>
<div class="social-inputs" data-profiles>
  <div data-profile-rows><?php foreach ($rows as $i => $row) $renderProfile($i, $row); ?></div>
  <template><?php $renderProfile('INDEX', ['platform' => '', 'handle' => '']); ?></template>
  <button class="btn btn-sm" type="button" data-add-profile><?= icon('plus') ?> Add another profile</button>
</div>
