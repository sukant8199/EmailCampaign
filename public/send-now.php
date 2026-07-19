<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/bootstrap.php';

use App\Config\Database;
use App\Middleware\AuthMiddleware;

AuthMiddleware::check();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('Method not allowed.'); }
verify_csrf();
$campaignId = (int) ($_POST['campaign_id'] ?? 0);
$db = Database::getInstance()->getConnection();
$campaign = $db->prepare("SELECT id FROM campaigns WHERE id=? AND user_id=? AND status='queued'");
$campaign->execute([$campaignId, $_SESSION['user']['id']]);
if (!$campaign->fetch()) { flash('success', 'This campaign is not available to send.'); redirect('dashboard.php'); }

$php = $_ENV['PHP_CLI_PATH'] ?? (PHP_BINDIR . DIRECTORY_SEPARATOR . 'php' . (DIRECTORY_SEPARATOR === '\\' ? '.exe' : ''));
$worker = dirname(__DIR__) . '/bin/send-campaigns.php';
if (!is_file($php)) { flash('success', 'PHP CLI was not found. Set PHP_CLI_PATH in .env.'); redirect('campaign.php?id=' . $campaignId); }
$pipes = [];
$process = proc_open([$php, $worker, '--campaign=' . $campaignId], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__));
if (!is_resource($process)) { flash('success', 'Unable to start the mail worker.'); redirect('campaign.php?id=' . $campaignId); }
$output = trim(stream_get_contents($pipes[1])); $errors = trim(stream_get_contents($pipes[2]));
fclose($pipes[1]); fclose($pipes[2]); $exitCode = proc_close($process);
flash('success', $exitCode === 0 ? ($output ?: 'Batch completed.') : ('Mail worker error: ' . ($errors ?: $output)));
redirect('campaign.php?id=' . $campaignId);
