<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$auth = new Auth();
$auth->logout();
flash('success', 'Sesion cerrada.');
redirect('login.php');
