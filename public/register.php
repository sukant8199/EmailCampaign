<?php
require_once __DIR__ . '/../app/bootstrap.php';
use App\Config\Database; use App\Core\Session;
if (Session::has('user')) redirect('dashboard.php'); $error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf(); $name = trim($_POST['name'] ?? ''); $email = strtolower(trim($_POST['email'] ?? '')); $password = $_POST['password'] ?? '';
    if (!$name || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 10) $error = 'Enter a name, valid email, and password of at least 10 characters.';
    else try { $stmt=Database::getInstance()->getConnection()->prepare('INSERT INTO users (name,email,password) VALUES (?,?,?)'); $stmt->execute([$name,$email,password_hash($password,PASSWORD_DEFAULT)]); flash('success','Account created. Please sign in.'); redirect('login.php'); }
    catch (Throwable $e) { $error = 'An account with that email already exists.'; }
}
?><!doctype html><html><head><meta charset="utf-8"><script>if(localStorage.getItem('emailCampaignTheme')==='dark')document.documentElement.classList.add('dark');</script><title>Create account · Email Campaign</title><link rel="stylesheet" href="assets/app.css"></head><body class="auth"><form method="post" class="card"><h1>Create account</h1><p>Set up your own sender email after signing in.</p><?= csrf_field() ?><?php if($error): ?><div class="error"><?= e($error) ?></div><?php endif ?><label>Name<input name="name" required value="<?= e($_POST['name']??'') ?>"></label><label>Email<input type="email" name="email" required value="<?= e($_POST['email']??'') ?>"></label><label>Password<input type="password" name="password" required minlength="10"></label><button>Create account</button><p class="auth-link">Already have an account? <a href="login.php">Sign in</a></p></form></body></html>
