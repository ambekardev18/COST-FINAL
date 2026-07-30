<?php
declare(strict_types=1);
session_start();

define('ROOT_PATH', __DIR__);
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/app.php';
require_once ROOT_PATH . '/config/logger.php';

EventLogger::log('login', 'Logout', null,
    ($_SESSION['user_email'] ?? 'Unknown') . ' signed out.', 'success');

session_unset();
session_destroy();

define('ROOT_PATH', __DIR__);
require_once ROOT_PATH . '/config/app.php';

header('Location: ' . APP_BASE . '/login.php');
exit;
