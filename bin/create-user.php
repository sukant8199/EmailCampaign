<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Config\Database;

if (PHP_SAPI !== 'cli' || $argc !== 4) {
    exit("Usage: php bin/create-user.php \"Name\" email@example.com password\n");
}
[$script, $name, $email, $password] = $argv;
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 10) exit("Use a valid email and a password of at least 10 characters.\n");
$db = Database::getInstance()->getConnection();
$stmt = $db->prepare('INSERT INTO users (name, email, password) VALUES (?, ?, ?)');
$stmt->execute([$name, strtolower($email), password_hash($password, PASSWORD_DEFAULT)]);
echo "User created.\n";
