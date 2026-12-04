<?php
/**
 * ============================================================
 *  RECAST ONBOARDING PORTAL — SETTINGS
 *  This is the only file you need to edit to go live.
 * ============================================================
 */
$config = [

    // ---- Database -------------------------------------------------------
    // On Hostinger: hPanel → Databases → MySQL Databases → create one,
    // then paste the database name, username and password below.
    // For local testing on your computer you can use 'sqlite' instead
    // (no MySQL needed — a file is created in /storage automatically).
    'db' => [
        'driver'      => 'mysql',            // 'mysql' (Hostinger) or 'sqlite' (local testing)
        'host'        => 'localhost',
        'port'        => 3306,
        'name'        => 'u000000000_recast',  // database name
        'user'        => 'u000000000_recast',  // database user
        'pass'        => 'CHANGE_ME',          // database password
        'sqlite_path' => __DIR__ . '/storage/recast.sqlite',
    ],

    // ---- Site -----------------------------------------------------------
    'site_name'   => 'Recast',
    'timezone'    => 'Europe/London',

    // Leave empty to detect automatically. Set it only if links break,
    // e.g. 'https://onboard.recast.gg' (no trailing slash).
    'base_url'    => '',

    // Where the "Back to Discord" button on the thank-you screen goes.
    'discord_url' => 'https://discord.com/channels/@me',

    // true  = anyone with the main link can onboard
    // false = only creators with a personal invite link can onboard
    'allow_open_onboarding' => true,

    // ---- Notifications when a creator finishes onboarding ---------------
    // Email address(es) to notify, comma separated. Leave empty to disable.
    'notify_email' => '',
    'mail_from'    => 'no-reply@yourdomain.com',

    // Optional: a Discord channel webhook (Channel settings → Integrations →
    // Webhooks → New Webhook → Copy URL). Posts a message in that channel.
    // This is NOT a bot. Leave empty to disable.
    'discord_webhook' => '',

    // ---- Uploads ---------------------------------------------------------
    'max_upload_mb'    => 8,   // per file
    'max_upload_files' => 5,

    // Show PHP errors on screen (true only while testing).
    'debug' => false,
];

$localConfig = __DIR__ . '/includes/config.local.php';
if (is_file($localConfig)) {
    $config['db'] = array_replace($config['db'], require $localConfig);
}

return $config;
