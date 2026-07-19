<?php
require_once __DIR__ . '/../app/bootstrap.php';
use App\Config\Database; use App\Middleware\AuthMiddleware;
AuthMiddleware::check(); $db = Database::getInstance()->getConnection();
$canDeleteCampaigns = (($_SESSION['user']['role'] ?? 'user') === 'admin');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf(); $action = $_POST['action'] ?? ''; $userId = (int) $_SESSION['user']['id'];
    if (in_array($action, ['delete-one', 'delete-all'], true) && !$canDeleteCampaigns) {
        http_response_code(403); exit('Only administrators can delete campaigns.');
    } elseif ($action === 'delete-one') {
        $delete = $db->prepare('DELETE FROM campaigns WHERE id=? AND user_id=?');
        $delete->execute([(int) ($_POST['campaign_id'] ?? 0), $userId]);
        flash('success', $delete->rowCount() ? 'Campaign deleted.' : 'Campaign was not found.');
    } elseif ($action === 'delete-all') {
        $delete = $db->prepare('DELETE FROM campaigns WHERE user_id=?'); $delete->execute([$userId]);
        flash('success', $delete->rowCount() ? 'All campaigns deleted.' : 'There are no campaigns to delete.');
    }
    redirect('dashboard.php');
}
$pageTitle = 'Dashboard'; require __DIR__ . '/_header.php';
$selectedDate = $_GET['date'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) $selectedDate = date('Y-m-d');
$events = ['sent'=>0,'delivered'=>0,'opened'=>0,'bounced'=>0,'complained'=>0];
$eventStmt = $db->prepare('SELECT e.event_type, COUNT(*) total FROM recipient_events e INNER JOIN recipients r ON r.id=e.recipient_id INNER JOIN campaigns c ON c.id=r.campaign_id WHERE c.user_id=? AND DATE(e.occurred_at)=? GROUP BY e.event_type');
$eventStmt->execute([$_SESSION['user']['id'], $selectedDate]); foreach ($eventStmt as $event) $events[$event['event_type']] = (int)$event['total'];
$stmt = $db->prepare("SELECT c.*, COUNT(r.id) recipients, SUM(r.status='sent') sent, SUM(r.status='failed') failed FROM campaigns c LEFT JOIN recipients r ON r.campaign_id=c.id WHERE c.user_id=? GROUP BY c.id ORDER BY c.id DESC");
$stmt->execute([$_SESSION['user']['id']]); $campaigns = $stmt->fetchAll();
$chart = json_encode(['labels'=>['Sent','Inbox','Opened','Bounced','Complained'],'values'=>[$events['sent'],$events['delivered'],$events['opened'],$events['bounced'],$events['complained']]], JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT);
?>
<div class="title"><div><h1>Campaigns</h1><p>Review your sent email campaigns.</p></div><div class="campaign-actions"><a class="button" href="campaign-create.php">Create campaign</a><?php if ($canDeleteCampaigns): ?><form method="post" onsubmit="return confirm('Delete all campaigns and their recipient records? This cannot be undone.');"><?= csrf_field() ?><input type="hidden" name="action" value="delete-all"><button type="submit" class="delete-button">Delete all</button></form><?php endif ?></div></div>
<section class="analytics-card"><div><div class="analytics-heading"><div><span class="eyebrow">Daily performance</span><h2>Email results</h2><p>Metrics for the selected day across all your campaigns.</p></div><form method="get" class="date-filter"><label>Choose date<input type="date" name="date" value="<?= e($selectedDate) ?>" onchange="this.form.submit()"></label></form></div><div class="metric-grid"><div><span>Sent</span><b><?= $events['sent'] ?></b></div><div><span>Inbox</span><b><?= $events['delivered'] ?></b></div><div><span>Opened</span><b><?= $events['opened'] ?></b></div><div><span>Bounced</span><b><?= $events['bounced'] ?></b></div></div><p class="analytics-note">“Inbox” means SES delivery confirmed. Opens, bounces, and complaints appear after SES event tracking is connected.</p></div><div class="chart-wrap"><canvas id="deliveryChart"></canvas></div></section>
<?php if (!$campaigns): ?><section class="empty">No campaigns yet. Send your first email.</section><?php else: ?><table><thead><tr><th>Campaign</th><th>Status</th><th>Recipients</th><th>Sent</th><th>Failed</th><th>Actions</th></tr></thead><tbody><?php foreach ($campaigns as $c): ?><tr><td><?= e($c['name']) ?><small><?= e($c['subject']) ?></small></td><td><span class="status"><?= e($c['status']) ?></span></td><td><?= (int)$c['recipients'] ?></td><td><?= (int)$c['sent'] ?></td><td><?= (int)$c['failed'] ?></td><td><div class="row-actions"><a href="campaign.php?id=<?= (int)$c['id'] ?>">Open</a><?php if ($canDeleteCampaigns): ?><form method="post" onsubmit="return confirm('Delete this campaign? This cannot be undone.');"><?= csrf_field() ?><input type="hidden" name="action" value="delete-one"><input type="hidden" name="campaign_id" value="<?= (int)$c['id'] ?>"><button type="submit" class="delete-button">Delete</button></form><?php endif ?></div></td></tr><?php endforeach ?></tbody></table><?php endif; ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script><script>const report=<?= $chart ?>;new Chart(document.getElementById('deliveryChart'),{type:'doughnut',data:{labels:report.labels,datasets:[{data:report.values,backgroundColor:['#6350e9','#21a675','#f4a340','#ee6470','#8491a8'],borderWidth:0,hoverOffset:5}]},options:{cutout:'72%',plugins:{legend:{position:'bottom',labels:{boxWidth:10,boxHeight:10,usePointStyle:true,padding:15,font:{family:'DM Sans'}}}}}});</script>
<?php require __DIR__ . '/_footer.php';
