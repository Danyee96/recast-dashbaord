<?php
require __DIR__ . '/includes/bootstrap.php';
require APP_ROOT . '/includes/public_layout.php';

$name = $_SESSION['onboarded_name'] ?? '';
public_head("You're in · " . cfg('site_name'), 'tf-body');
?>
<div class="tf-progress"><i style="width:100%"></i></div>
<header class="tf-top"><?= public_brand() ?></header>
<main class="tf-stage">
  <div class="tf-card glass tf-done">
    <div class="check"><?= icon('check') ?></div>
    <h1>You're in<?= $name ? ', ' . e($name) : '' ?>.</h1>
    <p>Thanks for onboarding with <?= e(cfg('site_name')) ?>. Your details are with the team — we'll be in touch on Discord with opportunities that fit you.</p>
    <a class="btn btn-primary btn-lg" href="<?= e((string)cfg('discord_url')) ?>">Back to Discord <?= icon('arrow-right') ?></a>
  </div>
</main>
</body>
</html>
