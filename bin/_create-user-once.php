<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Config\Database;

[$script, $name, $email, $passwordBase64] = $argv;
$email = strtolower(trim($email));
$password = base64_decode($passwordBase64, true);
if (!$name || !filter_var($email, FILTER_VALIDATE_EMAIL) || $password === false) exit("Invalid input.\n");
$db = Database::getInstance()->getConnection();
$exists = $db->prepare('SELECT id FROM users WHERE email=?');
$exists->execute([$email]);
if ($exists->fetch()) exit("Account already exists.\n");
$create = $db->prepare('INSERT INTO users (name,email,password,role) VALUES (?,?,?,?)');
$create->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), 'user']);
echo "User account created.\n";
