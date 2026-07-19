<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
use App\Config\Database;
if (PHP_SAPI !== 'cli') exit("Run this from the command line.\n");
Database::getInstance()->getConnection()->exec((string) file_get_contents(dirname(__DIR__) . '/database/update-user-senders.sql'));
echo "User sender settings database update applied.\n";
