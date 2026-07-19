<?php
require_once __DIR__ . '/../app/bootstrap.php';
use App\Config\Database; use App\Middleware\AuthMiddleware;
AuthMiddleware::check(); $db=Database::getInstance()->getConnection(); $id=(int)($_GET['id']??0);
$stmt=$db->prepare('SELECT * FROM campaigns WHERE id=? AND user_id=?'); $stmt->execute([$id,$_SESSION['user']['id']]); $campaign=$stmt->fetch();
if(!$campaign){ http_response_code(404); exit('Campaign not found'); }
if ($_SERVER['REQUEST_METHOD']==='POST') {
  verify_csrf(); $action=$_POST['action']??'';
  if ($action==='upload' && $campaign['status']==='draft') {
    if (($_FILES['csv']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK) { flash('success','Please select a valid CSV file.'); redirect('campaign.php?id='.$id); }
    $maxBytes = max(1, (int) ($_ENV['CSV_MAX_BYTES'] ?? 5242880));
    $maxRecipients = max(1, (int) ($_ENV['CSV_MAX_RECIPIENTS'] ?? 50000));
    if (($_FILES['csv']['size'] ?? 0) < 1 || ($_FILES['csv']['size'] ?? 0) > $maxBytes || !is_uploaded_file($_FILES['csv']['tmp_name'])) { flash('success','Upload a non-empty CSV file within the configured size limit.'); redirect('campaign.php?id='.$id); }
    $handle=fopen($_FILES['csv']['tmp_name'],'r'); $headers=fgetcsv($handle);
    if(!$headers){ fclose($handle); flash('success','The CSV file was empty.'); redirect('campaign.php?id='.$id); }
    $headers=array_map(fn($h)=>strtolower(trim(str_replace("\xEF\xBB\xBF", '', (string)$h))),$headers);
    if($headers !== ['email']){ fclose($handle); flash('success','CSV must contain exactly one header column named email.'); redirect('campaign.php?id='.$id); }
    $insert=$db->prepare('INSERT IGNORE INTO recipients (campaign_id,email,unsubscribe_token) VALUES (?,?,?)'); $seen=[]; $added=0; $invalid=0; $duplicates=0; $rows=0;
    $db->beginTransaction();
    try {
      while(($row=fgetcsv($handle))!==false){ if (++$rows > $maxRecipients) throw new RuntimeException("CSV can contain at most {$maxRecipients} recipients."); $email=strtolower(trim($row[0]??'')); if(count($row)!==1 || !filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>190){ $invalid++; continue; } if(isset($seen[$email])) { $duplicates++; continue; } $seen[$email]=true; $insert->execute([$id,$email,bin2hex(random_bytes(32))]); $added += $insert->rowCount(); if(!$insert->rowCount()) $duplicates++; }
      $db->commit();
    } catch(Throwable $e) { if($db->inTransaction()) $db->rollBack(); fclose($handle); flash('success', $e instanceof RuntimeException ? $e->getMessage() : 'Could not import this CSV.'); redirect('campaign.php?id='.$id); }
    fclose($handle); flash('success',"Imported {$added} valid, unique recipients" . ($invalid ? "; skipped {$invalid} invalid rows" : '') . ($duplicates ? "; skipped {$duplicates} duplicates" : '') . '.'); redirect('campaign.php?id='.$id);
  }
  if ($action==='queue' && $campaign['status']==='draft') { $count=$db->prepare('SELECT COUNT(*) FROM recipients WHERE campaign_id=? AND status="pending"'); $count->execute([$id]); if((int)$count->fetchColumn()===0) flash('success','Import at least one valid recipient first.'); else { $db->prepare("UPDATE campaigns SET status='queued',started_at=NOW() WHERE id=?")->execute([$id]); flash('success','Campaign queued. Run the worker to start delivery.'); } redirect('campaign.php?id='.$id); }
  if ($action==='pause' && in_array($campaign['status'],['queued','sending'],true)) { $db->prepare("UPDATE campaigns SET status='paused' WHERE id=?")->execute([$id]); flash('success','Campaign paused.'); redirect('campaign.php?id='.$id); }
}
$counts=$db->prepare('SELECT status,COUNT(*) count FROM recipients WHERE campaign_id=? GROUP BY status'); $counts->execute([$id]); $summary=array_fill_keys(['pending','sent','failed','unsubscribed','bounced','complained'],0); foreach($counts as $row) $summary[$row['status']]=(int)$row['count'];
$totalRecipients = array_sum($summary); $processedRecipients = $totalRecipients - $summary['pending']; $progressPercent = $totalRecipients ? (int) round(($processedRecipients / $totalRecipients) * 100) : 0;
$pageTitle=$campaign['name']; require __DIR__.'/_header.php'; ?>
<div class="title"><div><h1><?= e($campaign['name']) ?></h1><p><strong><?= e($campaign['subject']) ?></strong> · <span class="status"><?= e($campaign['status']) ?></span></p></div><a href="dashboard.php">All campaigns</a></div>
<section class="stats"><?php foreach($summary as $status=>$count): ?><div><b><?= $count ?></b><span><?= e($status) ?></span></div><?php endforeach ?></section>
<section class="delivery-progress"><div class="progress-title"><div><span class="eyebrow">Campaign progress</span><h2><?= $summary['sent'] ?> of <?= $totalRecipients ?> emails sent</h2></div><b><?= $progressPercent ?>%</b></div><div class="progress-track" role="progressbar" aria-valuenow="<?= $progressPercent ?>" aria-valuemin="0" aria-valuemax="100"><span style="width:<?= $progressPercent ?>%"></span></div><p><?= $processedRecipients ?> processed · <?= $summary['pending'] ?> remaining<?php if($summary['failed']): ?> · <?= $summary['failed'] ?> failed<?php endif ?></p></section>
<?php if($campaign['status']==='draft'): ?><section class="card wide"><h2>1. Import contacts</h2><p>Upload a CSV containing exactly one column named <code>email</code>. Invalid and duplicate addresses are skipped. Only upload people who explicitly agreed to receive this email.</p><form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="action" value="upload"><input type="file" name="csv" accept=".csv,text/csv" required><button>Import CSV</button></form></section><section class="card wide"><h2>2. Send emails</h2><p>Your emails will be sent through Amazon SES in safe batches. Bounces and complaints are tracked after SES event notifications are configured.</p><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="queue"><button>Start sending emails</button></form></section><?php elseif($campaign['status']==='queued'): ?><section class="card wide"><h2>Ready to send emails</h2><p>Click below to send the next batch now. The progress bar updates after each batch.</p><form method="post" action="send-now.php"><?= csrf_field() ?><input type="hidden" name="campaign_id" value="<?= (int)$id ?>"><button>Send emails now</button></form><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="pause"><button class="danger">Pause campaign</button></form></section><?php elseif($campaign['status']==='sending'): ?><section class="card wide"><h2>Sending emails</h2><p>The worker is processing this campaign. Refresh shortly to see the updated progress.</p><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="pause"><button class="danger">Pause campaign</button></form></section><?php endif ?>
<?php $isHtml = (bool) preg_match('/<\s*[a-z][^>]*>/i', $campaign['html_body']); ?><section class="card wide"><h2>Email preview</h2><div class="preview"><?= $isHtml ? $campaign['html_body'] : nl2br(e($campaign['html_body'])) ?></div></section><?php require __DIR__.'/_footer.php';
