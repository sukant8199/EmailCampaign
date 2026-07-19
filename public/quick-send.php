<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/bootstrap.php';
use App\Config\Database; use App\Middleware\AuthMiddleware;
AuthMiddleware::check();
// Sending is handled through SES campaigns so every batch has CSV validation,
// unsubscribe links, and bounce/complaint tracking.
redirect('campaign-create.php');
$settingsStmt=$db->prepare('SELECT * FROM user_sender_settings WHERE user_id=? LIMIT 1'); $settingsStmt->execute([$userId]); $settings=$settingsStmt->fetch()?:[]; $error=null;
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf(); $fromEmail=strtolower(trim($_POST['from_email']??'')); $appPassword=$_POST['app_password']??''; $subject=trim($_POST['subject']??''); $body=trim($_POST['html_body']??''); $recipientInput=trim($_POST['recipients']??''); $emails=[];
 foreach(preg_split('/[\s,;]+/',$recipientInput) as $email){$email=strtolower(trim($email));if($email==='')continue;if(!filter_var($email,FILTER_VALIDATE_EMAIL)){$error='Every recipient must be a valid email address.';break;}$emails[$email]=true;}
 if(!$error&&(!filter_var($fromEmail,FILTER_VALIDATE_EMAIL)||!$subject||!$body||!$emails))$error='Sender email, recipients, subject, and message are required.';
 if(!$error&&count($emails)>50)$error='A quick send can contain up to 50 recipients.';
 $senderChanged=!$settings||$fromEmail!==strtolower($settings['from_email']); if(!$error&&!$appPassword&&$senderChanged)$error='Enter the Gmail App Password for this sender email.';
 if(!$error){try{$db->beginTransaction();$encryptedPassword=$appPassword?encrypt_secret($appPassword):$settings['smtp_password_encrypted'];$save=$db->prepare("INSERT INTO user_sender_settings (user_id,smtp_host,smtp_port,smtp_username,smtp_password_encrypted,from_email,from_name) VALUES (?,'smtp.gmail.com',587,?,?,?,NULL) ON DUPLICATE KEY UPDATE smtp_host=VALUES(smtp_host),smtp_port=VALUES(smtp_port),smtp_username=VALUES(smtp_username),smtp_password_encrypted=VALUES(smtp_password_encrypted),from_email=VALUES(from_email)");$save->execute([$userId,$fromEmail,$encryptedPassword,$fromEmail]);$campaign=$db->prepare("INSERT INTO campaigns (user_id,name,subject,html_body,status,started_at) VALUES (?,?,?,?, 'queued', NOW())");$campaign->execute([$userId,'Quick send '.date('Y-m-d H:i'),$subject,$body]);$campaignId=(int)$db->lastInsertId();$recipient=$db->prepare('INSERT INTO recipients (campaign_id,email,unsubscribe_token) VALUES (?,?,?)');foreach(array_keys($emails)as$email)$recipient->execute([$campaignId,$email,bin2hex(random_bytes(32))]);$db->commit();}catch(Throwable $e){if($db->inTransaction())$db->rollBack();$error='Could not prepare this email. Please try again.';}}
 if(!$error){$php=$_ENV['PHP_CLI_PATH']??(PHP_BINDIR.DIRECTORY_SEPARATOR.'php'.(DIRECTORY_SEPARATOR==='\\'?'.exe':''));$worker=dirname(__DIR__).'/bin/send-campaigns.php';$pipes=[];$process=is_file($php)?proc_open([$php,$worker,'--campaign='.$campaignId],[1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__)):false;if(!is_resource($process)){flash('success','Email batch is queued and ready to send.');redirect('quick-send.php');}$output=trim(stream_get_contents($pipes[1]));$errors=trim(stream_get_contents($pipes[2]));fclose($pipes[1]);fclose($pipes[2]);$exitCode=proc_close($process);flash('success',$exitCode===0?'Emails sent successfully. Ready to send a new batch.':('Mail error: '.($errors?:$output)));redirect('quick-send.php');}
}
$pageTitle='Quick send'; require __DIR__.'/_header.php'; ?>
<div class="title"><div><h1>Send email</h1><p>Send a simple message to up to 50 people who agreed to receive it.</p></div></div><?php if($error): ?><div class="error"><?= e($error) ?></div><?php endif ?>
<form method="post" class="quick-send-card"><?= csrf_field() ?>
<section><h2>1. Sender</h2><label>Your Gmail address<input type="email" name="from_email" required value="<?= e($_POST['from_email']??$settings['from_email']??'') ?>" placeholder="you@gmail.com"></label><label>Gmail App Password <small>Required for a new sender email.</small><input type="password" name="app_password" autocomplete="new-password" placeholder="16-character App Password"></label></section>
<section><h2>2. Recipients</h2><label>Email addresses <small>Paste emails with spaces, commas, new lines, or semicolons. Maximum 50.</small><textarea name="recipients" rows="13" required placeholder="first@example.com second@example.com"><?= e($_POST['recipients']??'') ?></textarea></label></section>
<section><h2>3. Message</h2><label>Subject<input name="subject" required value="<?= e($_POST['subject']??'') ?>" placeholder="A message from us"></label><label>Template <small>Use {{email}} to insert each recipient's email.</small><textarea name="html_body" rows="9" required placeholder="Hello {{email}},&#10;&#10;Your message goes here."><?= e($_POST['html_body']??'') ?></textarea></label></section>
<div class="quick-send-action"><button>Send to recipients</button></div></form><?php require __DIR__.'/_footer.php';
