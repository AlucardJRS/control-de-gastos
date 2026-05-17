<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$auth = new Auth();
if ($auth->check()) {
    $sessionUser = $auth->user();
    if ($sessionUser !== null && !empty($sessionUser['must_change_password'])) {
        redirect('force_password.php');
    }
    redirect('dashboard.php');
}

redirect('login.php');
