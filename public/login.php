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

$totalUsers = (int) db()->query('SELECT COUNT(*) FROM users')->fetchColumn();
if ($totalUsers === 0) {
    redirect('setup.php');
}

$error = null;
if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $totp = trim((string) ($_POST['totp_code'] ?? ''));

    remember_old(['email' => $email]);
    $result = $auth->attempt($email, $password, $totp);
    if ($result['ok'] === true) {
        clear_old();
        $sessionUser = $auth->user();
        if ($sessionUser !== null && !empty($sessionUser['must_change_password'])) {
            redirect('force_password.php');
        }
        redirect('dashboard.php');
    }
    $error = $result['message'] ?? 'No se pudo iniciar sesion.';
}

$pageTitle = 'Acceso seguro';
$user = null;
require __DIR__ . '/partials/header.php';
?>
<section class="login-wrap">
    <article class="card login-card">
        <h1 class="section-title">Acceso seguro</h1>
        <p class="muted">Gestion de ingresos y gastos del hogar.</p>
        <?php if ($error !== null): ?>
            <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>
        <form method="post" autocomplete="off">
            <?= csrf_field() ?>
            <div class="field">
                <label for="email">Email</label>
                <input id="email" name="email" type="email" required value="<?= e(old('email')) ?>">
            </div>
            <div class="field">
                <label for="password">Clave</label>
                <input id="password" name="password" type="password" required minlength="12">
            </div>
            <div class="field">
                <label for="totp_code">Codigo MFA (si ya esta activado)</label>
                <input id="totp_code" name="totp_code" inputmode="numeric" pattern="\d{6}" maxlength="6" placeholder="123456">
            </div>
            <div class="toolbar">
                <button class="btn btn-primary" type="submit">Entrar</button>
            </div>
        </form>
    </article>
</section>
<?php require __DIR__ . '/partials/footer.php'; ?>
