<?php
require_once __DIR__ . '/../app/bootstrap.php';

use App\Middleware\AuthMiddleware;

AuthMiddleware::check();
$pageTitle = $pageTitle ?? 'Email Campaign';
$cssVersion = (int) filemtime(__DIR__ . '/assets/app.css');
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <script>if(localStorage.getItem('emailCampaignTheme')==='dark')document.documentElement.classList.add('dark');</script>
  <title><?= e($pageTitle) ?></title>
  <link rel="stylesheet" href="assets/app.css?v=<?= $cssVersion ?>">
</head>
<body>
<nav>
  <a href="campaign-create.php" class="brand">Email Campaign</a>
  <a class="sender-link" href="campaign-create.php">Create campaign</a>
  <a class="sender-link" href="dashboard.php">Campaign status</a>
  <?php if (($_SESSION['user']['role'] ?? 'user') === 'admin'): ?>
    <a class="sender-link" href="admin-users.php">Manage users</a>
  <?php endif ?>
  <a class="sender-link" href="sender-settings.php">Sender settings</a>
  <span><?= e($_SESSION['user']['name']) ?></span>
  <button type="button" id="themeToggle" class="theme-toggle" aria-label="Toggle dark mode">&#9788;</button>
  <a href="logout.php">Sign out</a>
</nav>
<main>
<?php if ($message = flash('success')): ?>
  <div class="success"><?= e($message) ?></div>
<?php endif ?>
