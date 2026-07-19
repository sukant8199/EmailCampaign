<?php
/**
 * Amazon SNS HTTPS endpoint for SES bounce and complaint notifications.
 * Set SES_SNS_TOPIC_ARN in .env and subscribe this public HTTPS URL to the SES SNS topic.
 */
declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use App\Config\Database;
use Dotenv\Dotenv;

$root = dirname(__DIR__);
if (file_exists($root . '/.env')) Dotenv::createImmutable($root)->safeLoad();

function sns_fail(int $status): never { http_response_code($status); exit; }

function sns_signing_string(array $message): string {
    $fields = $message['Type'] === 'Notification'
        ? ['Message', 'MessageId', 'Subject', 'Timestamp', 'TopicArn', 'Type']
        : ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'];
    $string = '';
    foreach ($fields as $field) {
        if ($field === 'Subject' && !isset($message[$field])) continue;
        if (!isset($message[$field]) || !is_string($message[$field])) sns_fail(400);
        $string .= $field . "\n" . $message[$field] . "\n";
    }
    return $string;
}

function sns_is_valid(array $message): bool {
    if (!in_array($message['Type'] ?? '', ['Notification', 'SubscriptionConfirmation'], true)) return false;
    if (!in_array((string) ($message['SignatureVersion'] ?? ''), ['1', '2'], true)) return false;
    $url = (string) ($message['SigningCertURL'] ?? '');
    if (!preg_match('#^https://sns\.[a-z0-9-]+\.amazonaws\.com(?:\.cn)?/SimpleNotificationService-[A-Za-z0-9]+\.pem$#', $url)) return false;
    $context = stream_context_create(['http' => ['timeout' => 5], 'https' => ['timeout' => 5]]);
    $certificate = @file_get_contents($url, false, $context);
    $key = $certificate ? openssl_pkey_get_public($certificate) : false;
    if ($key === false) return false;
    $algorithm = $message['SignatureVersion'] === '2' ? OPENSSL_ALGO_SHA256 : OPENSSL_ALGO_SHA1;
    $verified = openssl_verify(sns_signing_string($message), base64_decode((string) ($message['Signature'] ?? ''), true) ?: '', $key, $algorithm) === 1;
    openssl_free_key($key);
    return $verified;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') sns_fail(405);
$message = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($message) || !sns_is_valid($message)) sns_fail(403);
if (($message['TopicArn'] ?? '') !== ($_ENV['SES_SNS_TOPIC_ARN'] ?? '')) sns_fail(403);

if ($message['Type'] === 'SubscriptionConfirmation') {
    $url = (string) ($message['SubscribeURL'] ?? '');
    if (!preg_match('#^https://sns\.[a-z0-9-]+\.amazonaws\.com(?:\.cn)?/#', $url)) sns_fail(400);
    @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 5], 'https' => ['timeout' => 5]]));
    http_response_code(200); exit;
}

$event = json_decode((string) ($message['Message'] ?? ''), true);
$type = $event['notificationType'] ?? '';
$messageId = $event['mail']['messageId'] ?? '';
if (!in_array($type, ['Bounce', 'Complaint'], true) || !is_string($messageId) || $messageId === '') { http_response_code(200); exit; }
$addresses = $type === 'Bounce'
    ? array_column($event['bounce']['bouncedRecipients'] ?? [], 'emailAddress')
    : array_column($event['complaint']['complainedRecipients'] ?? [], 'emailAddress');
$status = $type === 'Bounce' ? 'bounced' : 'complained';
$metadata = json_encode(['ses_message_id' => $messageId, 'notification_type' => $type, 'timestamp' => $event['mail']['timestamp'] ?? null], JSON_UNESCAPED_SLASHES);

$db = Database::getInstance()->getConnection();
$find = $db->prepare('SELECT id FROM recipients WHERE ses_message_id=? AND email=? LIMIT 1');
$update = $db->prepare("UPDATE recipients SET status=? WHERE id=? AND status='sent'");
$record = $db->prepare('INSERT INTO recipient_events (recipient_id,event_type,metadata) VALUES (?,?,?)');
foreach (array_unique(array_filter($addresses, 'is_string')) as $address) {
    $find->execute([$messageId, strtolower(trim($address))]);
    $recipientId = $find->fetchColumn();
    if (!$recipientId) continue;
    $update->execute([$status, $recipientId]);
    if ($update->rowCount()) $record->execute([$recipientId, $status, $metadata]);
}
http_response_code(200);
