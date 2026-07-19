<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
use App\Config\Database;
if (PHP_SAPI !== 'cli') exit("Run this from the command line.\n");
$db = Database::getInstance()->getConnection();
$column = $db->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='role'"); $column->execute();
if (!(int)$column->fetchColumn()) $db->exec("ALTER TABLE users ADD COLUMN role ENUM('admin','user') NOT NULL DEFAULT 'user' AFTER password");
$db->exec("UPDATE users SET role='admin' ORDER BY id LIMIT 1");
echo "Admin users database update applied.\n";
