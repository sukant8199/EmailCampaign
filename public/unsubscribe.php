<?php
require_once __DIR__ . '/../app/bootstrap.php';
use App\Config\Database;
$token = $_GET['t'] ?? ''; $changed=false;
if (preg_match('/^[a-f0-9]{64}$/', $token)) { $stmt=Database::getInstance()->getConnection()->prepare("UPDATE recipients SET status='unsubscribed' WHERE unsubscribe_token=? AND status IN ('pending','sent','failed')"); $stmt->execute([$token]); $changed=$stmt->rowCount()>0; }
?><!doctype html><html><head><meta charset="utf-8"><link rel="stylesheet" href="assets/app.css"><title>Unsubscribed</title></head><body class="auth"><div class="card"><h1><?= $changed ? 'You are unsubscribed' : 'Subscription updated' ?></h1><p>You will not receive further emails from this campaign.</p></div></body></html>
