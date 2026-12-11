<?php

const SOCIAL_PLATFORMS = [
    'instagram' => ['Instagram', 'https://www.instagram.com/'],
    'x' => ['X / Twitter', 'https://x.com/'],
    'youtube' => ['YouTube', 'https://www.youtube.com/@'],
    'facebook' => ['Facebook', 'https://www.facebook.com/'],
    'tiktok' => ['TikTok', 'https://www.tiktok.com/@'],
    'twitch' => ['Twitch', 'https://www.twitch.tv/'],
    'kick' => ['Kick', 'https://kick.com/'],
    'telegram' => ['Telegram', 'https://t.me/'],
    'onlyfans' => ['OnlyFans', 'https://onlyfans.com/'],
    'snapchat' => ['Snapchat', 'https://www.snapchat.com/add/'],
    'threads' => ['Threads', 'https://www.threads.com/@'],
    'linkedin' => ['LinkedIn', 'https://www.linkedin.com/in/'],
];

const APIFY_ACTORS = [
    'instagram' => 'insights_data~instagram-profile-scraper',
    'x' => 'socialdataapi~twitter-x-user-scraper',
];

const CREATOR_GENDERS = ['Female', 'Male', 'Non-binary', 'Prefer not to say'];
const CREATOR_TYPES = ['Content creator', 'Streamer', 'Both'];

function social_profile_url(string $platform, string $handle): string
{
    return SOCIAL_PLATFORMS[$platform][1] . rawurlencode($handle);
}

function social_handle(string $raw): ?string
{
    $handle = ltrim(trim($raw), '@');
    return preg_match('/^[\p{L}\p{N}][\p{L}\p{N}_.-]{0,99}$/u', $handle) ? $handle : null;
}

function integration_settings(): array
{
    $path = APP_ROOT . '/storage/integrations.json';
    $stored = is_file($path) ? json_decode((string)file_get_contents($path), true) : null;
    return array_replace(['token' => '', 'enabled' => false, 'discord_return' => '', 'instagram' => APIFY_ACTORS['instagram'], 'x' => APIFY_ACTORS['x']], is_array($stored) ? $stored : []);
}

function save_integration_settings(array $settings): void
{
    $storage = APP_ROOT . '/storage';
    $temp = tempnam($storage, '.integration-');
    if ($temp === false) {
        throw new RuntimeException('Could not open private settings storage.');
    }
    try {
        if (!chmod($temp, 0600) || file_put_contents($temp, json_encode($settings, JSON_THROW_ON_ERROR)) === false
            || !rename($temp, $storage . '/integrations.json')) {
            throw new RuntimeException('Could not save private settings.');
        }
    } finally {
        if (is_file($temp)) unlink($temp);
    }
}

function apify_api(string $token, string $path, ?array $body = null): array
{
    $handle = curl_init('https://api.apify.com/v2/' . $path);
    $headers = ['Authorization: Bearer ' . $token, 'Accept: application/json'];
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($handle, CURLOPT_POSTFIELDS, json_encode($body, JSON_THROW_ON_ERROR));
    }
    curl_setopt_array($handle, [
        CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 15,
    ]);
    $raw = curl_exec($handle);
    $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    curl_close($handle);
    if ($raw === false || $status < 200 || $status >= 300) {
        throw new RuntimeException($status ? "Apify returned HTTP $status." : 'Could not reach Apify.');
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) throw new RuntimeException('Apify returned unreadable data.');
    return $data;
}

function apify_actor_input(string $platform, string $handle): array
{
    return $platform === 'instagram'
        ? ['usernames' => [$handle], 'maxPosts' => 0]
        : ['startUrls' => [social_profile_url($platform, $handle)], 'maxItems' => 1, 'getFollowers' => true, 'getRetweeters' => false, 'getFollowing' => false];
}

/** Accept only a matching profile and an actual numeric follower count. */
function apify_followers(array $items, string $expectedHandle): ?int
{
    foreach ($items as $item) {
        if (!is_array($item)) continue;
        $item = is_array($item['user'] ?? null) ? $item['user'] : $item;
        $handle = $item['username'] ?? $item['userName'] ?? $item['screenName'] ?? $item['screen_name'] ?? null;
        $followers = $item['followersCount'] ?? $item['followers_count'] ?? $item['followers'] ?? $item['public_metrics']['followers_count'] ?? null;
        if (is_string($handle) && strcasecmp(ltrim($handle, '@'), $expectedHandle) === 0
            && (is_int($followers) || (is_string($followers) && ctype_digit($followers))) && (int)$followers >= 0) {
            return (int)$followers;
        }
    }
    return null;
}

function expanded_intake_questions(array $questions): array
{
    $definitions = [
        ['telegram', 'text', 'What is your Telegram username?', false, 'basic'],
        ['phone', 'text', 'What is your phone number, including country code?', false, 'basic'],
        ['content_niche', 'textarea', 'How would you describe your content style and niche?', true, 'basic'],
        ['creator_gender', 'choice', 'How do you describe your gender?', false, 'basic', CREATOR_GENDERS],
        ['creator_type', 'choice', 'What kind of creator are you?', true, 'basic', CREATOR_TYPES],
        ['social_profiles', 'social', 'Where do you create content?', true, 'audience'],
        ['deal_interest', 'choice', 'What types of deals are you looking for?', true, 'basic', ['Any deals', 'Gambling deals in particular']],
        ['casino_partners', 'textarea', 'Which casinos have you worked with?', false, 'contract'],
        ['casino_terms', 'textarea', 'What were the exact terms of those deals?', false, 'contract'],
        ['casino_recording', 'file', 'Upload a screen recording of your casino results.', false, 'audience'],
        ['deal_expectations', 'textarea', 'What are you looking for in a new deal?', false, 'contract'],
        ['reel_rate', 'text', 'What is your rate for an Instagram Reel? Include your currency.', false, 'contract'],
        ['stream_rate', 'text', 'What is your rate for a stream? Include your currency.', false, 'contract'],
        ['stats_files', 'file', 'Upload Instagram or X analytics screenshots or exports.', false, 'audience'],
    ];
    $replaced = ['platforms', 'handles', 'followers', 'top_countries', 'audience_age', 'audience_gender',
                 'affiliate_experience', 'past_results', ...array_column($definitions, 0)];
    $questions = array_values(array_filter($questions, fn($q) => !in_array($q['key'], $replaced, true)));
    foreach ($questions as &$question) {
        if ($question['key'] === 'full_name' && $question['label'] === "Let's start with your name.") {
            $question['label'] = 'What is your full name?';
        }
        if ($question['key'] === 'vertical' && $question['type'] === 'choice') {
            $question['options'] = array_slice(array_values(array_unique([...$question['options'], 'Sports', 'Esports', 'Fitness', 'Beauty', 'Music', 'Comedy', 'Tech', 'Travel', 'Food', 'Fashion'])), 0, 26);
        }
    }
    unset($question);
    foreach ($definitions as $definition) {
        [$key, $type, $label, $required, $group] = $definition;
        $options = $definition[5] ?? [];
        $questions[] = ['key' => $key, 'type' => $type, 'label' => $label, 'required' => $required, 'group' => $group,
                        'options' => $options, 'gambling' => str_starts_with($key, 'casino_'),
                        'help' => match ($key) {
                            'casino_recording' => 'Show the results and refresh the page in the recording.',
                            'stats_files' => 'Include account views for the past 30 and 90 days and audience location, age and gender where available.',
                            default => '',
                        }];
    }
    return $questions;
}

const INSIGHT_METRICS = [
    'male_percent' => 'Male audience (%)', 'avg_ccv' => 'Average concurrent viewers',
    'instagram_views_30d' => 'Instagram views · 30 days', 'instagram_views_90d' => 'Instagram views · 90 days',
    'x_views_30d' => 'X views · 30 days', 'x_views_90d' => 'X views · 90 days',
];

function save_creator_insights(int $id, array $input): void
{
    $source = trim((string)($input['source'] ?? ''));
    $date = (string)($input['measured_at'] ?? '');
    if (!in_array($source, ['Creator evidence', 'Connected account export'], true) || !valid_date($date)) {
        throw new RuntimeException('Choose an evidence source and enter the date measured.');
    }
    $values = [
        'audience_country' => mb_substr(trim((string)($input['audience_country'] ?? '')), 0, 100) ?: null,
        'audience_age' => mb_substr(trim((string)($input['audience_age'] ?? '')), 0, 100) ?: null,
    ];
    foreach (INSIGHT_METRICS as $field => $label) {
        $raw = trim((string)($input[$field] ?? ''));
        $number = $raw === '' ? null : filter_var($raw, FILTER_VALIDATE_INT, ['options' => [
            'min_range' => 0, 'max_range' => $field === 'male_percent' ? 100 : 2147483647,
        ]]);
        if ($number === false) throw new RuntimeException("Enter a valid number for $label.");
        $values[$field] = $number;
    }
    $values['measured_at'] = $date . ' 00:00:00';
    $values['source'] = $source;
    $columns = implode(', ', array_keys($values));
    $update = implode(', ', array_map(fn($column) => "$column = " . (db_driver() === 'sqlite' ? "excluded.$column" : "VALUES($column)"), array_keys($values)));
    $upsert = db_driver() === 'sqlite' ? "ON CONFLICT(creator_id) DO UPDATE SET $update" : "ON DUPLICATE KEY UPDATE $update";
    $placeholders = implode(',', array_fill(0, count($values) + 1, '?'));
    q("INSERT INTO creator_insights (creator_id, $columns) VALUES ($placeholders) $upsert", [$id, ...array_values($values)]);
}

function valid_date(string $date): bool
{
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $parsed !== false && $parsed->format('Y-m-d') === $date;
}

function country_filter_values(string $value): array
{
    $name = mb_strtolower(trim($value));
    foreach ([
        ['us', 'usa', 'u.s.', 'u.s.a.', 'united states', 'united states of america', 'american'],
        ['br', 'brazil', 'brasil', 'brazilian'],
        ['gb', 'uk', 'u.k.', 'united kingdom', 'great britain', 'british'],
    ] as $aliases) {
        if (in_array($name, $aliases, true)) return $aliases;
    }
    return [$name];
}

function discord_return_url(): string
{
    return integration_settings()['discord_return'] ?: (string)cfg('discord_url');
}
