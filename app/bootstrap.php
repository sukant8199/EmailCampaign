<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

use Dotenv\Dotenv;
use App\Core\Session;

$root = dirname(__DIR__);
if (file_exists($root . '/.env')) Dotenv::createImmutable($root)->safeLoad();
Session::start();

date_default_timezone_set($_ENV['APP_TIMEZONE'] ?? 'UTC');
