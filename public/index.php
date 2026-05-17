<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$auth = new Auth();
if ($auth->check()) {
    redirect('dashboard.php');
}

redirect('login.php');
