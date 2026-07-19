<?php
require_once __DIR__ . '/../app/bootstrap.php';
use App\Config\Database;
use App\Core\Session;

if (Session::has('user')) redirect('dashboard.php');
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = strtolower(trim($_POST['email'] ?? ''));
    $stmt = Database::getInstance()->getConnection()->prepare('SELECT id,name,email,password,role FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]); $user = $stmt->fetch();
    if ($user && password_verify($_POST['password'] ?? '', $user['password'])) {
        session_regenerate_id(true); Session::set('user', ['id' => $user['id'], 'name' => $user['name'], 'email' => $user['email'], 'role' => $user['role']]);
        $settings = Database::getInstance()->getConnection()->prepare('SELECT id FROM user_sender_settings WHERE user_id=? LIMIT 1');
        $settings->execute([$user['id']]);
        redirect('quick-send.php');
    }
    $error = 'Incorrect email or password.';
}
?>
<!doctype html><html><head><meta charset="utf-8"><script>if(localStorage.getItem('emailCampaignTheme')==='dark')document.documentElement.classList.add('dark');</script><title>Sign in · Email Campaign</title><link rel="stylesheet" href="assets/app.css"></head><body class="auth"><form method="post" class="card"><h1>Email Campaign</h1><p>Sign in to manage campaigns.</p><?= csrf_field() ?><?php if ($error): ?><div class="error"><?= e($error) ?></div><?php endif ?><label>Email<input type="email" name="email" required autocomplete="email"></label><label>Password<input type="password" name="password" required autocomplete="current-password"></label><button>Sign in</button><p class="auth-link">New user? <a href="register.php">Create account</a></p></form></body></html>
