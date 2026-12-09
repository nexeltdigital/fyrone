<?php
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/config.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: index.html");
    exit;
}

$name    = strip_tags(trim($_POST["name"] ?? ""));
$email   = filter_var(trim($_POST["email"] ?? ""), FILTER_SANITIZE_EMAIL);
$service = strip_tags(trim($_POST["service"] ?? ""));
$message = strip_tags(trim($_POST["message"] ?? ""));

$errors = [];
if (empty($name))    $errors[] = "name";
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "email";
if (empty($message)) $errors[] = "message";

if (!empty($errors)) {
    header("Location: index.html?status=validation-error#contact");
    exit;
}

$recaptchaResponse = trim($_POST["g-recaptcha-response"] ?? "");
if (empty($recaptchaResponse)) {
    header("Location: index.html?status=captcha-error#contact");
    exit;
}

$recaptchaSecret = defined('RECAPTCHA_SECRET') ? RECAPTCHA_SECRET : '';
$verifyUrl = "https://www.google.com/recaptcha/api/siteverify";
$verifyData = http_build_query([
    "secret" => $recaptchaSecret,
    "response" => $recaptchaResponse,
    "remoteip" => $_SERVER["REMOTE_ADDR"],
]);

$context = stream_context_create([
    "http" => [
        "method" => "POST",
        "header" => "Content-Type: application/x-www-form-urlencoded",
        "content" => $verifyData,
    ],
]);
$verifyResult = @file_get_contents($verifyUrl, false, $context);
$verifyJson = json_decode($verifyResult, true);

if (!$verifyJson || empty($verifyJson["success"])) {
    header("Location: index.html?status=captcha-error#contact");
    exit;
}

$serviceLabels = [
    'gws'   => 'Google Workspace',
    'm365'  => 'Microsoft 365',
    'aws'   => 'AWS Cloud',
    'gcp'   => 'Google Cloud',
    'meta'  => 'Meta Business',
    'other' => 'Other',
];
$serviceLabel = $serviceLabels[$service] ?? $service;

$mail = new PHPMailer(true);

try {
    $mail->isSMTP();
    $mail->Host       = SMTP_HOST;
    $mail->SMTPAuth   = true;
    $mail->Username   = SMTP_USERNAME;
    $mail->Password   = SMTP_PASSWORD;
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = SMTP_PORT;

    $mail->setFrom(SMTP_FROM, SMTP_FROM_NAME);
    $mail->addReplyTo($email, $name);
    $mail->addAddress(TO_EMAIL, TO_NAME);

    $mail->isHTML(true);
    $mail->Subject = "New Enquiry from $name";
    $mail->Body    = "
        <h2>New Contact Form Submission</h2>
        <table style='border-collapse:collapse;width:100%;max-width:500px;font-family:sans-serif;'>
            <tr><td style='padding:8px;border:1px solid #ddd;font-weight:bold;'>Name</td><td style='padding:8px;border:1px solid #ddd;'>$name</td></tr>
            <tr><td style='padding:8px;border:1px solid #ddd;font-weight:bold;'>Email</td><td style='padding:8px;border:1px solid #ddd;'><a href='mailto:$email'>$email</a></td></tr>
            <tr><td style='padding:8px;border:1px solid #ddd;font-weight:bold;'>Service</td><td style='padding:8px;border:1px solid #ddd;'>$serviceLabel</td></tr>
            <tr><td style='padding:8px;border:1px solid #ddd;font-weight:bold;'>Message</td><td style='padding:8px;border:1px solid #ddd;'>" . nl2br(htmlspecialchars($message)) . "</td></tr>
        </table>
    ";
    $mail->AltBody = "Name: $name\nEmail: $email\nService: $serviceLabel\n\nMessage:\n$message\n";

    $mail->send();
    header("Location: index.html?status=success#contact");
} catch (Exception $e) {
    error_log("Mail error: " . $mail->ErrorInfo);
    header("Location: index.html?status=error#contact");
}
exit;
