<?php
/** Shared <head> and simple message page for the public (creator-facing) side. */

function public_head(string $title, string $bodyClass = ''): void
{
    ?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#000000">
<title><?= e($title) ?></title>
<link rel="icon" href="<?= e(asset('img/logo.webp')) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Unbounded:wght@500;600;700;800&family=Caveat:wght@600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="<?= e($bodyClass) ?>">
<div class="ambient"><div class="grid"></div><i></i></div>
<?php
}

function public_brand(): string
{
    return '<a class="brand" href="' . e(base_url('')) . '"><img src="' . e(asset('img/logo.webp')) . '" alt=""><span>' . e(strtoupper((string)cfg('site_name'))) . '</span></a>';
}

/** A full-screen glass message card (used for invalid links, setup notices, etc). */
function public_message(string $title, string $message, ?string $buttonText = null, ?string $buttonUrl = null): void
{
    public_head($title . ' · ' . cfg('site_name'), 'tf-body');
    ?>
    <header class="tf-top"><?= public_brand() ?></header>
    <main class="tf-stage">
      <div class="tf-card glass tf-done">
        <h1 style="font-size:clamp(24px,4vw,34px)"><?= e($title) ?></h1>
        <p><?= e($message) ?></p>
        <?php if ($buttonText && $buttonUrl): ?>
          <a class="btn btn-primary btn-lg" href="<?= e($buttonUrl) ?>"><?= e($buttonText) ?> <?= icon('arrow-right') ?></a>
        <?php endif; ?>
      </div>
    </main>
    </body></html>
    <?php
    exit;
}
