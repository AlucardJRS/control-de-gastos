<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$totalUsers = (int) db()->query('SELECT COUNT(*) FROM users')->fetchColumn();
if ($totalUsers > 0) {
    flash('error', 'La configuracion inicial ya existe. Inicia sesion.');
    redirect('login.php');
}

$error = null;

if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $password2 = (string) ($_POST['password_confirm'] ?? '');

    if ($name === '' || $email === '' || $password === '') {
        $error = 'Completa todos los campos.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Email invalido.';
    } elseif (($policyError = password_policy_validate($password)) !== null) {
        $error = $policyError;
    } elseif ($password !== $password2) {
        $error = 'Las claves no coinciden.';
    } else {
        $repo = new UserRepository();
        $repo->create($name, $email, $password, Role::ADMIN, false);

        $testEmail = 'admin.pruebas@local.test';
        $testPassword = 'AdminPrueba2026$#';
        $testName = 'Admin Pruebas';
        $seed = $repo->ensureTestAdmin($testEmail, $testName, $testPassword);
        $msg = 'Usuario administrador ROOT creado. Ya puedes iniciar sesion.';
        if ($seed['created'] === true) {
            $msg .= ' Usuario de pruebas admin creado: ' . $testEmail . ' / clave temporal: ' . $testPassword;
            $msg .= ' (debera cambiarla al primer acceso).';
        }
        flash('success', $msg);
        redirect('login.php');
    }
}

$pageTitle = 'Setup inicial';
$user = null;
require __DIR__ . '/partials/header.php';
?>
<section class="login-wrap">
    <div class="auth-layout">
        <aside class="auth-aside">
            <span class="auth-chip">Primer arranque</span>
            <h2>Tu panel financiero, elegante y seguro</h2>
            <p>
                Configura el usuario ROOT y empieza a controlar ingresos, gastos, presupuestos y metricas desde un unico lugar.
            </p>
            <ul class="auth-points">
                <li>Arquitectura segura con MFA y cifrado.</li>
                <li>Diseno responsive para movil y escritorio.</li>
                <li>Roles de acceso y auditoria integrada.</li>
            </ul>
        </aside>

        <article class="card login-card auth-panel">
            <h1 class="section-title">Configuracion inicial</h1>
            <p class="muted">Crea el usuario administrador principal.</p>
            <?php if ($error !== null): ?>
                <div class="alert alert-error"><?= e($error) ?></div>
            <?php endif; ?>
            <form method="post">
                <?= csrf_field() ?>
                <div class="field">
                    <label for="name">Nombre completo</label>
                    <input id="name" name="name" required>
                </div>
                <div class="field">
                    <label for="email">Email</label>
                    <input id="email" type="email" name="email" required>
                </div>
                <div class="field">
                    <label for="password">Clave (politica fuerte)</label>
                    <input id="password" type="password" name="password" minlength="12" required>
                </div>
                <div class="field">
                    <label for="password_confirm">Repetir clave</label>
                    <input id="password_confirm" type="password" name="password_confirm" minlength="12" required>
                </div>
                <div class="toolbar">
                    <button class="btn btn-primary" type="submit">Crear administrador</button>
                </div>
                <p class="muted">Politica de clave: <?= e(password_policy_requirements_text()) ?></p>
            </form>
        </article>
    </div>
</section>
<?php require __DIR__ . '/partials/footer.php'; ?>
