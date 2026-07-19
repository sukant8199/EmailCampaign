<?php
/** Run from Windows Task Scheduler or cron every minute: php bin/send-campaigns.php */
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Config\Database;
use Aws\SesV2\SesV2Client;
use PHPMailer\PHPMailer\PHPMailer;

if (PHP_SAPI !== 'cli') exit("This worker must run from the command line.\n");
$driver = strtolower(trim($_ENV['MAIL_DRIVER'] ?? 'ses'));
$defaultFrom = trim($_ENV['AWS_SES_FROM_EMAIL'] ?? $_ENV['SES_FROM_EMAIL'] ?? '');
$region = trim($_ENV['AWS_REGION'] ?? $_ENV['SES_REGION'] ?? '');
if (!in_array($driver, ['ses', 'smtp'], true)) exit("MAIL_DRIVER must be ses or smtp.\n");
if ($driver === 'ses' && !$region) exit("Set AWS_REGION in .env first.\n");
$db = Database::getInstance()->getConnection();
$batchSize = max(1, min(500, (int) ($_ENV['SES_MAX_PER_RUN'] ?? 100))); $delay = max(0, (int) ($_ENV['SES_DELAY_US'] ?? 100000));
$targetCampaignId = null;
foreach ($argv ?? [] as $argument) if (preg_match('/^--campaign=(\d+)$/', $argument, $matches)) $targetCampaignId = (int) $matches[1];

/* Claim one campaign. The lock expires after five minutes if a worker is interrupted. */
$claimSql = "UPDATE campaigns SET status='sending', locked_at=NOW(), started_at=COALESCE(started_at,NOW()) WHERE status='queued' AND (locked_at IS NULL OR locked_at < DATE_SUB(NOW(), INTERVAL 5 MINUTE))";
if ($targetCampaignId) { $claim = $db->prepare($claimSql . ' AND id=?'); $claim->execute([$targetCampaignId]); }
else $db->exec($claimSql . ' ORDER BY id LIMIT 1');
if ($targetCampaignId) { $campaignStmt = $db->prepare("SELECT * FROM campaigns WHERE id=? AND status='sending' AND locked_at >= DATE_SUB(NOW(), INTERVAL 1 MINUTE)"); $campaignStmt->execute([$targetCampaignId]); $campaign = $campaignStmt->fetch(); }
else $campaign = $db->query("SELECT * FROM campaigns WHERE status='sending' AND locked_at >= DATE_SUB(NOW(), INTERVAL 1 MINUTE) ORDER BY locked_at DESC, id DESC LIMIT 1")->fetch();
if (!$campaign) { echo "No queued campaign.\n"; exit; }
$from = trim((string) ($campaign['from_email'] ?? '')) ?: $defaultFrom;
if ($driver === 'ses' && !filter_var($from, FILTER_VALIDATE_EMAIL)) exit("This campaign has no valid SES sender email.\n");
$smtp = null;
if ($driver === 'smtp') {
    $senderStmt = $db->prepare('SELECT * FROM user_sender_settings WHERE user_id=? LIMIT 1'); $senderStmt->execute([$campaign['user_id']]); $smtp = $senderStmt->fetch();
    if ($smtp) {
        $smtp = ['host' => $smtp['smtp_host'], 'port' => (int)$smtp['smtp_port'], 'username' => $smtp['smtp_username'], 'password' => decrypt_secret($smtp['smtp_password_encrypted']), 'from_email' => $smtp['from_email'], 'from_name' => $smtp['from_name'] ?? ''];
    } else {
        $smtp = ['host' => $_ENV['SMTP_HOST'] ?? 'smtp.gmail.com', 'port' => (int)($_ENV['SMTP_PORT'] ?? 587), 'username' => $_ENV['SMTP_USERNAME'] ?? '', 'password' => $_ENV['SMTP_PASSWORD'] ?? '', 'from_email' => $_ENV['MAIL_FROM_EMAIL'] ?? '', 'from_name' => $_ENV['MAIL_FROM_NAME'] ?? ''];
    }
    if (!$smtp['username'] || !$smtp['password'] || !$smtp['from_email']) exit("This campaign owner has not configured sender settings.\n");
}
$client = null;
if ($driver === 'ses') {
    $accessKey = $_ENV['AWS_ACCESS_KEY'] ?? $_ENV['AWS_ACCESS_KEY_ID'] ?? '';
    $secretKey = $_ENV['AWS_SECRET_KEY'] ?? $_ENV['AWS_SECRET_ACCESS_KEY'] ?? '';
    $client = new SesV2Client(['version' => 'latest', 'region' => $region, 'credentials' => ['key' => $accessKey, 'secret' => $secretKey]]);
}
$configurationSet = trim($_ENV['SES_CONFIGURATION_SET'] ?? '');
$recipients = $db->prepare("SELECT * FROM recipients WHERE campaign_id=? AND status='pending' ORDER BY id LIMIT {$batchSize}"); $recipients->execute([$campaign['id']]); $recipients = $recipients->fetchAll();
$markSent = $db->prepare("UPDATE recipients SET status='sent', attempts=attempts+1, ses_message_id=?, sent_at=NOW(), error_message=NULL WHERE id=? AND status='pending'");
$markFailed = $db->prepare("UPDATE recipients SET status='failed', attempts=attempts+1, error_message=? WHERE id=? AND status='pending'");
$recordEvent = $db->prepare("INSERT INTO recipient_events (recipient_id, event_type) VALUES (?, 'sent')");
$baseUrl = rtrim($_ENV['APP_URL'] ?? '', '/'); $fromName = $_ENV['AWS_SES_FROM_NAME'] ?? $_ENV['SES_FROM_NAME'] ?? ''; $sent = 0; $failed = 0;
foreach ($recipients as $recipient) {
    $message = strtr($campaign['html_body'], ['{{name}}' => trim((string)($recipient['name'] ?? '')), '{{email}}' => $recipient['email']]);
    $body = preg_match('/<\s*[a-z][^>]*>/i', $message)
        ? $message
        : '<div style="font-family:Arial,sans-serif;font-size:16px;line-height:1.6;color:#172033">' . nl2br(htmlspecialchars($message, ENT_QUOTES, 'UTF-8')) . '</div>';
    $unsubscribe = $baseUrl . '/unsubscribe.php?t=' . $recipient['unsubscribe_token'];
    $body .= '<hr><p style="font-size:12px;color:#667085">You received this email because you subscribed. <a href="' . htmlspecialchars($unsubscribe, ENT_QUOTES, 'UTF-8') . '">Unsubscribe</a></p>';
    try {
        if ($driver === 'ses') {
            $request = ['FromEmailAddress' => $fromName ? sprintf('%s <%s>', $fromName, $from) : $from, 'Destination' => ['ToAddresses' => [$recipient['email']]], 'Content' => ['Simple' => ['Subject' => ['Data' => $campaign['subject'], 'Charset' => 'UTF-8'], 'Body' => ['Html' => ['Data' => $body, 'Charset' => 'UTF-8']]]]];
            if ($configurationSet !== '') $request['ConfigurationSetName'] = $configurationSet;
            $result = $client->sendEmail($request);
            $messageId = $result['MessageId'] ?? null;
        } else {
            $mailer = new PHPMailer(true);
            $mailer->isSMTP(); $mailer->Host = $smtp['host']; $mailer->SMTPAuth = true;
            $mailer->Username = $smtp['username']; $mailer->Password = $smtp['password'];
            $mailer->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS; $mailer->Port = $smtp['port'];
            $mailer->CharSet = 'UTF-8'; $mailer->setFrom($smtp['from_email'], $smtp['from_name'] ?: $smtp['from_email']);
            $mailer->addAddress($recipient['email'], $recipient['name'] ?? ''); $mailer->isHTML(true); $mailer->Subject = $campaign['subject']; $mailer->Body = $body; $mailer->AltBody = trim(strip_tags($message));
            $mailer->send(); $messageId = null;
        }
        $markSent->execute([$messageId, $recipient['id']]);
        if ($markSent->rowCount()) $recordEvent->execute([$recipient['id']]);
        $sent++;
    } catch (Throwable $e) {
        $markFailed->execute([substr($e->getMessage(), 0, 500), $recipient['id']]); $failed++; fwrite(STDERR, "Failed {$recipient['email']}: {$e->getMessage()}\n");
    }
    if ($delay) usleep($delay);
}
$remaining = $db->prepare("SELECT COUNT(*) FROM recipients WHERE campaign_id=? AND status='pending'"); $remaining->execute([$campaign['id']]);
if ((int)$remaining->fetchColumn() === 0) $db->prepare("UPDATE campaigns SET status='completed', completed_at=NOW(), locked_at=NULL WHERE id=?")->execute([$campaign['id']]);
else $db->prepare("UPDATE campaigns SET status='queued', locked_at=NULL WHERE id=?")->execute([$campaign['id']]);
echo "Campaign {$campaign['id']}: sent {$sent}, failed {$failed}.\n";
