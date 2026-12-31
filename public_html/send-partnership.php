<?php
declare(strict_types=1);
ini_set('display_errors','0');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

function respond(int $code, bool $success, string $message): never
{
    http_response_code($code);
    // Native browser submission is also usable when JavaScript is unavailable.
    $accept=(string)($_SERVER['HTTP_ACCEPT']??'');
    if (str_contains($accept,'text/html')&&!str_contains($accept,'application/json')) {
        header('Content-Type: text/html; charset=utf-8');
        $title=$success?'Inquiry received':'Unable to submit inquiry';
        echo '<!doctype html><html lang="en-UG"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>'.htmlspecialchars($title,ENT_QUOTES,'UTF-8').', RisePath Development Limited</title><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700&amp;display=swap"><link rel="stylesheet" href="assets/site.css?v=9"><link rel="stylesheet" href="theme.php"><link rel="icon" href="assets/risepath-emblem.png"></head><body><main class="error-page"><div class="wrap"><h1>'.htmlspecialchars($title,ENT_QUOTES,'UTF-8').'</h1><p>'.htmlspecialchars($message,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</p><a class="button" href="partnerships.html#inquiry">Return to partnerships</a> <a class="text-link" href="contact.html">Contact us</a></div></main></body></html>';
    } else {
        echo json_encode(['success' => $success, 'message' => $message], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond(405, false, 'Only POST requests are accepted.');
}

if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 32768) {
    respond(413, false, 'Your inquiry is too large.');
}

if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site') {
    respond(403, false, 'Please submit the inquiry from the RisePath Development Limited website.');
}

function value(string $name): string
{
    $v = $_POST[$name] ?? '';
    if (!is_string($v)) {
        respond(422, false, 'Please enter valid information in every field.');
    }
    if (!preg_match('//u', $v)) {
        respond(422, false, 'Please use valid text characters.');
    }
    return trim($v);
}

function textLength(string $value): int
{
    return preg_match_all('/./us', $value);
}

function singleLine(string $name, int $max): string
{
    $v = value($name);
    if ($v === '' || textLength($v) > $max || preg_match('/[\x00-\x1F\x7F]/u', $v)) {
        respond(422, false, 'Please complete all required fields with valid information.');
    }
    return trim(strip_tags($v));
}

function allowedEmail(string $email): bool
{
    return strlen($email) <= 254
        && !preg_match('/[\r\n\x00]/', $email)
        && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

$categories = [
    'Government Institutions',
    'Local Governments',
    'International Development Organisations',
    'Environmental Agencies',
    'Research Institutions & Universities',
    'Private-Sector Organisations',
    'Civil Society Organisations',
    'Community-Based Groups',
];
$areas = [
    'Environment and Climate Action',
    'Green Economy and Renewable Energy',
    'Circular Economy and Sustainable Waste Management',
    'Research, Innovation and Technology',
    'Youth Empowerment and Economic Development',
    'Public Health and Integrated Community Development',
];

if (value('website_url') !== '') {
    respond(200, true, 'Your inquiry has been submitted.');
}

$fullName = singleLine('full_name', 120);
$organisation = singleLine('organisation_name', 180);
$email = value('work_email');
$category = value('partner_category');
$area = value('thematic_area');
$summary = value('proposal_summary');

if ($fullName === '' || $organisation === '' || !allowedEmail($email)
    || !in_array($category, $categories, true)
    || !in_array($area, $areas, true)
    || textLength($summary) < 20 || textLength($summary) > 5000
    || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', $summary)) {
    respond(422, false, 'Please check that all fields are complete and your summary is 20 to 5,000 characters.');
}

$summary = trim(strip_tags(str_replace(["\r\n", "\r"], "\n", $summary)));
if (textLength($summary) < 20) {
    respond(422, false, 'Please provide a valid proposal summary of at least 20 characters.');
}

try {
    $privateDirectory = dirname(__DIR__);
    $configPath = $privateDirectory . '/risepath-mail-config.php';
    $config = require (is_file($configPath)?$configPath:$privateDirectory.'/risepath-mail-config.example.php');
    if (!is_array($config)) {
        throw new RuntimeException('Invalid mail configuration.');
    }
    $recipient = $config['recipient'] ?? '';
    $sender = $config['sender'] ?? '';
    $origin = rtrim((string) ($config['site_origin'] ?? ''), '/');
    if (!is_string($recipient) || !is_string($sender) || !allowedEmail($recipient) || !allowedEmail($sender)
        || !preg_match('~^https://[A-Za-z0-9.-]+(?::[0-9]+)?$~D', $origin)) {
        throw new RuntimeException('Mail configuration requires valid addresses and an HTTPS website origin.');
    }
    $browserOrigin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($browserOrigin !== '' && !hash_equals($origin, $browserOrigin)) {
        respond(403, false, 'Please submit the inquiry from the official RisePath Development Limited website.');
    }
    require_once $privateDirectory.'/risepath-cms-core.php';
    try {
        $inquiryId=rp_receive_inquiry([
            'full_name'=>$fullName,'work_email'=>$email,'organisation_name'=>$organisation,
            'partner_category'=>$category,'thematic_area'=>$area,'proposal_summary'=>$summary,
        ]);
    } catch (OverflowException $e) {
        if ($e->getMessage()==='rate-limit') {
            header('Retry-After: 900');
            respond(429,false,'Too many inquiries. Please wait before trying again.');
        }
        respond(503,false,'The inquiry service is temporarily unavailable. Please email the partnership team directly.');
    }

    $body = "New partnership inquiry received via RisePath Development Limited.\n\n"
        . "Full Name: $fullName\n"
        . "Work Email: $email\n"
        . "Organisation: $organisation\n"
        . "Partner Category: $category\n"
        . "Thematic Area: $area\n\n"
        . "Proposal Summary:\n$summary\n";

    $headers = [
        'From' => 'RisePath Development Limited <' . $sender . '>',
        'Reply-To' => $email,
        'MIME-Version' => '1.0',
        'Content-Type' => 'text/plain; charset=UTF-8',
        'Content-Transfer-Encoding' => '8bit',
    ];
    // The private record is already saved. A mail transport problem must not erase it
    // or encourage a visitor to submit the same proposal again.
    $mailStatus='failed';
    try {
        $subject = 'RisePath Development Limited: New partnership inquiry';
        $transport = $config['transport'] ?? 'mail';
        if ($transport === 'smtp') {
            if (empty($config['smtp_host']) || empty($config['smtp_username']) || ($config['smtp_password'] ?? '') === '') {
                throw new RuntimeException('Incomplete SMTP settings');
            }
            foreach (['Exception', 'SMTP', 'PHPMailer'] as $class) {
                require_once $privateDirectory . '/risepath-phpmailer/' . $class . '.php';
            }
            $mailer = new \PHPMailer\PHPMailer\PHPMailer(true);
            $mailer->isSMTP();
            $mailer->Host = $config['smtp_host'];
            $mailer->Port = 465;
            $mailer->SMTPSecure = 'ssl';
            $mailer->SMTPAuth = true;
            $mailer->Username = $config['smtp_username'];
            $mailer->Password = $config['smtp_password'];
            $mailer->Timeout = 8;
            $mailer->CharSet = 'UTF-8';
            $mailer->Encoding = 'base64';
            $mailer->setFrom($sender, 'RisePath Development Limited');
            $mailer->addAddress($recipient);
            $mailer->addReplyTo($email);
            $mailer->Subject = $subject;
            $mailer->Body = $body;
            if ($mailer->send()) $mailStatus = 'accepted';
        } elseif ($transport === 'mail') {
            $headers['Content-Transfer-Encoding'] = 'base64';
            if (mail($recipient, $subject, chunk_split(base64_encode($body)), $headers)) $mailStatus = 'accepted';
        }
    } catch (Throwable $e) { error_log('RisePath mail transport unavailable'); }
    try { rp_inquiry_mail_status($inquiryId,$mailStatus); }
    catch (Throwable $e) { error_log('RisePath inquiry notification status could not be saved'); }
    if ($mailStatus==='failed') error_log('RisePath inquiry saved; email notification unavailable');
    respond(200, true, 'Thank you. Your partnership inquiry has been received.');
} catch (Throwable $exception) {
    error_log('RisePath partnership handler: ' . $exception->getMessage());
    respond(503, false, 'The inquiry service is temporarily unavailable. Please try again later.');
}
