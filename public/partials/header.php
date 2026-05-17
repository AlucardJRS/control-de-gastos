<?php
declare(strict_types=1);

$title = $pageTitle ?? 'Gestor Economico Hogar';
$active = $activeNav ?? '';
$currentUser = $user ?? null;

if (
    $currentUser !== null &&
    empty($currentUser['must_change_password']) &&
    Role::can($currentUser['role'], 'transactions.write')
) {
    // Generate pending recurring transactions once per day per session to avoid duplicates.
    $todayKey = date('Y-m-d');
    if (($_SESSION['_recurring_sync_day'] ?? '') !== $todayKey) {
        try {
            $generated = (new RecurringService())->generateDueTransactions();
            $_SESSION['_recurring_sync_day'] = $todayKey;
            if ($generated > 0) {
                $message = "Se generaron {$generated} movimientos recurrentes pendientes.";
                $existing = $_SESSION['_flash']['success'] ?? null;
                if (is_string($existing) && $existing !== '') {
                    $message = $existing . ' | ' . $message;
                }
                flash('success', $message);
            }
        } catch (Throwable $exception) {
            // Do not block navigation if recurring sync fails.
        }
    }
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?></title>
    <link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
    <script defer src="<?= e(url('assets/js/app.js')) ?>"></script>
</head>
<body>
<div class="bg-glow bg-glow-left"></div>
<div class="bg-glow bg-glow-right"></div>
<?php if ($currentUser !== null): ?>
    <?php if (!empty($currentUser['must_change_password'])): ?>
        <header class="topbar">
            <a class="brand" href="<?= e(url('force_password.php')) ?>">
                <span class="brand-mark">GH</span>
                <span class="brand-text">Gestor Hogar</span>
            </a>
            <nav class="nav-links open">
                <a class="<?= $active === 'force_password' ? 'is-active' : '' ?>" href="<?= e(url('force_password.php')) ?>">Cambiar contrasena</a>
                <a href="<?= e(url('logout.php')) ?>">Salir</a>
            </nav>
            <div class="user-badge">
                <strong><?= e($currentUser['name']) ?></strong>
                <small>Cambio de clave pendiente</small>
            </div>
        </header>
    <?php else: ?>
        <header class="topbar">
            <a class="brand" href="<?= e(url('dashboard.php')) ?>">
                <span class="brand-mark">GH</span>
                <span class="brand-text">Gestor Hogar</span>
            </a>

            <button class="nav-toggle" type="button" data-nav-toggle aria-label="Abrir menu">Menu</button>

            <nav class="nav-links" data-nav-menu>
                <a class="<?= $active === 'dashboard' ? 'is-active' : '' ?>" href="<?= e(url('dashboard.php')) ?>">Dashboard</a>
                <a class="<?= $active === 'transactions' ? 'is-active' : '' ?>" href="<?= e(url('transactions.php')) ?>">Movimientos</a>
                <a class="<?= $active === 'stats' ? 'is-active' : '' ?>" href="<?= e(url('stats.php')) ?>">Estadisticas</a>
                <?php if (Role::can($currentUser['role'], 'budgets.manage')): ?>
                    <a class="<?= $active === 'budgets' ? 'is-active' : '' ?>" href="<?= e(url('budgets.php')) ?>">Presupuestos</a>
                <?php endif; ?>
                <?php if (Role::can($currentUser['role'], 'recurring.manage')): ?>
                    <a class="<?= $active === 'recurring' ? 'is-active' : '' ?>" href="<?= e(url('recurring.php')) ?>">Recurrentes</a>
                <?php endif; ?>
                <a class="<?= $active === 'bank' ? 'is-active' : '' ?>" href="<?= e(url('bank_sync.php')) ?>">Banco/API</a>
                <?php if (Role::can($currentUser['role'], 'categories.manage')): ?>
                    <a class="<?= $active === 'categories' ? 'is-active' : '' ?>" href="<?= e(url('categories.php')) ?>">Categorias</a>
                <?php endif; ?>
                <?php if (Role::can($currentUser['role'], 'users.manage')): ?>
                    <a class="<?= $active === 'users' ? 'is-active' : '' ?>" href="<?= e(url('users.php')) ?>">Usuarios</a>
                <?php endif; ?>
                <a class="<?= $active === 'mfa' ? 'is-active' : '' ?>" href="<?= e(url('mfa_setup.php')) ?>">MFA</a>
                <a href="<?= e(url('logout.php')) ?>">Salir</a>
            </nav>

            <div class="user-badge">
                <strong><?= e($currentUser['name']) ?></strong>
                <small><?= e(Role::label($currentUser['role'])) ?></small>
            </div>
        </header>
    <?php endif; ?>
<?php endif; ?>
<main class="container">
    <?php if ($msg = flash('success')): ?>
        <div class="alert alert-success"><?= e($msg) ?></div>
    <?php endif; ?>
    <?php if ($msg = flash('error')): ?>
        <div class="alert alert-error"><?= e($msg) ?></div>
    <?php endif; ?>
