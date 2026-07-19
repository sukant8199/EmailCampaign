<?php
require_once __DIR__ . '/../app/bootstrap.php';

use App\Config\Database;
use App\Middleware\AuthMiddleware;

AuthMiddleware::check();
if (($_SESSION['user']['role'] ?? 'user') !== 'admin') { http_response_code(403); exit('Admin access required.'); }

$db = Database::getInstance()->getConnection();
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf(); $name = trim($_POST['name'] ?? ''); $email = strtolower(trim($_POST['email'] ?? '')); $password = $_POST['password'] ?? ''; $role = $_POST['role'] ?? 'user';
    if (!$name || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 10 || !in_array($role, ['admin', 'user'], true)) $error = 'Enter a name, valid email, password of at least 10 characters, and role.';
    else try { $create = $db->prepare('INSERT INTO users (name,email,password,role) VALUES (?,?,?,?)'); $create->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $role]); flash('success', 'User account created successfully.'); redirect('admin-users.php'); } catch (Throwable $e) { $error = 'An account with that email already exists.'; }
}

$selectedDate = $_GET['date'] ?? date('Y-m-d');
$date = DateTime::createFromFormat('Y-m-d', $selectedDate);
if (!$date || $date->format('Y-m-d') !== $selectedDate) { $selectedDate = date('Y-m-d'); $date = new DateTime($selectedDate); }
$nextDate = (clone $date)->modify('+1 day')->format('Y-m-d');
$usersStmt = $db->prepare("SELECT u.id,u.name,u.email,u.role,u.created_at, SUM(e.event_type='sent') AS sent, SUM(e.event_type='delivered') AS delivered, SUM(e.event_type='opened') AS opened, SUM(e.event_type='bounced') AS bounced, SUM(e.event_type='complained') AS complained FROM users u LEFT JOIN campaigns c ON c.user_id=u.id LEFT JOIN recipients r ON r.campaign_id=c.id LEFT JOIN recipient_events e ON e.recipient_id=r.id AND e.occurred_at>=? AND e.occurred_at<? GROUP BY u.id,u.name,u.email,u.role,u.created_at ORDER BY u.id DESC");
$usersStmt->execute([$selectedDate, $nextDate]);
$users = $usersStmt->fetchAll();
$totals = ['sent'=>0, 'delivered'=>0, 'opened'=>0, 'bounced'=>0, 'complained'=>0];
foreach ($users as &$user) foreach ($totals as $metric => $_) { $user[$metric] = (int)($user[$metric] ?? 0); $totals[$metric] += $user[$metric]; }
unset($user);
$pageTitle = 'Manage users';
require __DIR__ . '/_header.php';
?>
<div class="title"><div><h1>User email dashboard</h1><p>Monitor team accounts and email delivery performance by day.</p></div><a href="dashboard.php">Back to campaigns</a></div>
<section class="admin-performance card"><div class="user-list-heading"><div><span class="eyebrow">Admin reporting</span><h2>Email performance</h2><p>Combined results for all users on the selected date.</p></div><form method="get" class="user-date-filter"><label>View date<input type="date" name="date" value="<?= e($selectedDate) ?>" onchange="this.form.submit()"></label></form></div><div class="admin-metric-grid"><div><span>Sent</span><b><?= $totals['sent'] ?></b></div><div><span>Inbox</span><b><?= $totals['delivered'] ?></b></div><div><span>Opened</span><b><?= $totals['opened'] ?></b></div><div><span>Bounced</span><b><?= $totals['bounced'] ?></b></div><div><span>Complaints</span><b><?= $totals['complained'] ?></b></div></div><p class="analytics-note">Inbox means delivery confirmed. Delivery, opens, bounces, and complaints appear after SES event tracking is connected.</p></section>
<div class="admin-grid"><section class="card"><h2>Create user</h2><p>New users can sign in and manage only their own campaigns.</p><?php if ($error): ?><div class="error"><?= e($error) ?></div><?php endif ?><form method="post"><?= csrf_field() ?><label>Name<input name="name" required value="<?= e($_POST['name'] ?? '') ?>"></label><label>Email<input type="email" name="email" required value="<?= e($_POST['email'] ?? '') ?>"></label><label>Temporary password<input type="password" name="password" required minlength="10"></label><label>Role<select name="role"><option value="user">User</option><option value="admin">Admin</option></select></label><button>Create user</button></form></section><section class="card"><div class="user-list-heading"><div><h2>Registered users</h2><p>Individual performance for <?= e($selectedDate) ?>.</p></div></div><div class="user-list user-performance-list"><?php foreach ($users as $user): ?><div><span class="user-avatar"><?= e(strtoupper(substr($user['name'], 0, 1))) ?></span><p><b><?= e($user['name']) ?></b><small><?= e($user['email']) ?> · <?= e($user['role']) ?></small></p><span class="status"><?= e($user['role']) ?></span><div class="user-performance"><span>Sent <b><?= $user['sent'] ?></b></span><span>Inbox <b><?= $user['delivered'] ?></b></span><span>Opened <b><?= $user['opened'] ?></b></span><span>Bounced <b><?= $user['bounced'] ?></b></span><span>Complaints <b><?= $user['complained'] ?></b></span></div></div><?php endforeach ?></div></section></div>
<?php require __DIR__ . '/_footer.php';
