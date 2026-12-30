<?php
declare(strict_types=1);
return [
    // Set a unique random secret of at least 32 characters before first-time setup.
    // Remove the secret after creating the administrator. Never share it publicly.
    'setup_token' => '', // Set only in the private, untracked risepath-cms-config.php
    // Enable only after verifying the private administrator number and Brevo sender.
    'brevo_sms_enabled' => false,
    'brevo_api_key' => '',
    'brevo_admin_phone' => '', // Country code and digits only
    'brevo_sender' => 'RisePath',
    'data_directory' => __DIR__ . '/risepath-private-data',
    'site_url' => 'https://risepathdevelopment.org',
];
