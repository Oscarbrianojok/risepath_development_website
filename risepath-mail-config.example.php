<?php
declare(strict_types=1);

return [
    'transport' => 'mail', // Set to smtp for authenticated implicit TLS.
    'smtp_host' => '', // Secure outgoing server from cPanel Connect Devices
    'smtp_username' => 'partnerships@risepathdevelopment.org',
    'smtp_password' => '', // Private mailbox password; SMTP only
    'recipient' => 'partnerships@risepathdevelopment.org',
    'sender' => 'partnerships@risepathdevelopment.org',
    'site_origin' => 'https://risepathdevelopment.org',
];
