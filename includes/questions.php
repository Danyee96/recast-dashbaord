<?php
/**
 * ============================================================
 *  STARTER FORM
 *  These questions are used ONCE, at setup, to create the first
 *  form ("Creator onboarding"). After that, forms are created and
 *  edited in the admin: Admin → Forms. Changing this file later
 *  does not change existing forms.
 * ============================================================
 *
 *  key       unique id, letters/underscores only (don't change after going live)
 *  type      text | email | textarea | choice | multi | file
 *  label     the question
 *  help      small text under the question (optional)
 *  required  true / false
 *  options   for choice / multi
 *  group     who can see the answer in the admin:
 *              basic    → everyone
 *              audience → owners + managers
 *              contract → owners + finance
 *  column    (optional) also saved in its own column for searching/filtering
 */
return [
    [
        'key' => 'full_name', 'type' => 'text', 'required' => true, 'group' => 'basic', 'column' => 'full_name',
        'label' => "Let's start with your name.",
        'placeholder' => 'Your name or creator name',
    ],
    [
        'key' => 'email', 'type' => 'email', 'required' => true, 'group' => 'basic', 'column' => 'email',
        'label' => "What's the best email to reach you?",
        'help' => "We'll only use this for deals and contracts.",
        'placeholder' => 'name@example.com',
    ],
    [
        'key' => 'discord', 'type' => 'text', 'required' => true, 'group' => 'basic', 'column' => 'discord',
        'label' => "What's your Discord username?",
        'placeholder' => 'e.g. creatorname',
    ],
    [
        'key' => 'country', 'type' => 'text', 'required' => true, 'group' => 'basic', 'column' => 'country',
        'label' => 'Which country are you based in?',
        'placeholder' => 'e.g. United Kingdom',
    ],
    [
        'key' => 'vertical', 'type' => 'choice', 'required' => true, 'group' => 'basic', 'column' => 'vertical',
        'label' => 'What best describes your content?',
        'options' => ['Gambling / Casino', 'Gaming', 'OnlyFans', 'Telegram', 'Lifestyle', 'Other'],
    ],
    [
        'key' => 'platforms', 'type' => 'multi', 'required' => true, 'group' => 'audience',
        'label' => 'Where do you create content?',
        'help' => 'Choose as many as you like.',
        'options' => ['Kick', 'Twitch', 'YouTube', 'Instagram', 'TikTok', 'X / Twitter', 'OnlyFans', 'Telegram'],
    ],
    [
        'key' => 'handles', 'type' => 'textarea', 'required' => true, 'group' => 'audience',
        'label' => 'Drop the links to your main channels.',
        'help' => 'One link per line.',
        'placeholder' => "https://kick.com/yourname\nhttps://instagram.com/yourname",
    ],
    [
        'key' => 'followers', 'type' => 'choice', 'required' => true, 'group' => 'audience', 'column' => 'followers',
        'label' => 'Roughly how many followers do you have in total?',
        'options' => ['Under 10K', '10K – 50K', '50K – 100K', '100K – 500K', '500K – 1M', '1M+'],
    ],
    [
        'key' => 'top_countries', 'type' => 'text', 'required' => true, 'group' => 'audience',
        'label' => 'Where is most of your audience from?',
        'help' => 'Your top 2–3 countries.',
        'placeholder' => 'e.g. UK, Canada, Australia',
    ],
    [
        'key' => 'audience_age', 'type' => 'choice', 'required' => true, 'group' => 'audience',
        'label' => "What's the main age group of your audience?",
        'options' => ['18 – 24', '25 – 34', '35 – 44', '45+', 'Not sure'],
    ],
    [
        'key' => 'audience_gender', 'type' => 'choice', 'required' => true, 'group' => 'audience',
        'label' => 'And their gender split?',
        'options' => ['Mostly male', 'Mostly female', 'Fairly even', 'Not sure'],
    ],
    [
        'key' => 'affiliate_experience', 'type' => 'choice', 'required' => true, 'group' => 'audience',
        'label' => 'Have you worked with gambling or affiliate brands before?',
        'options' => ['Yes', 'No'],
    ],
    [
        'key' => 'past_results', 'type' => 'textarea', 'required' => false, 'group' => 'audience',
        'label' => 'Which brands, and how did it go?',
        'help' => 'Brands, deal types, FTDs, revenue — anything that helps us pitch you. Optional.',
        'placeholder' => 'e.g. Brand X — 3 month deal, 120 FTDs',
    ],
    [
        'key' => 'stats_files', 'type' => 'file', 'required' => false, 'group' => 'audience',
        'label' => 'Upload screenshots of your stats.',
        'help' => 'Audience demographics, analytics or affiliate dashboards. JPG, PNG, WEBP or PDF. Optional.',
    ],
    [
        'key' => 'legal_name', 'type' => 'text', 'required' => true, 'group' => 'contract',
        'label' => "What's your full legal name?",
        'help' => 'Used only for contracts.',
        'placeholder' => 'As shown on your ID',
    ],
    [
        'key' => 'address', 'type' => 'textarea', 'required' => true, 'group' => 'contract',
        'label' => "And your full address?",
        'help' => 'Used only for contracts.',
        'placeholder' => "Street, city, postcode, country",
    ],
];
