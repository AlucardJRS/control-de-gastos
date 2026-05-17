<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$auth = new Auth();
$user = $auth->requireLogin();

if (empty($user['must_change_password'])) {
    // If policy is already satisfied, do not allow entering this flow again.
    redirect('dashboard.php');
}

$repo = new UserRepository();
$dbUser = $repo->findById((int) $user['id']);
if ($dbUser === null) {
    $auth->logout();
    redirect('login.php');
}

$error = null;
if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    $currentPassword = (string) ($_POST['current_password'] ?? '');
    $newPassword = (string) ($_POST['new_password'] ?? '');
    $newPasswordConfirm = (string) ($_POST['new_password_confirm'] ?? '');

    // For first-login flow we verify the temporary password and then enforce full policy.
    if (!password_verify($currentPassword, $dbUser['password_hash'])) {
        $error = 'La contrasena temporal actual no es correcta.';
    } elseif ($newPassword !== $newPasswordConfirm) {
        $error = 'La nueva contrasena y su confirmacion no coinciden.';
    } elseif (($policyError = password_policy_validate($newPassword)) !== null) {
        $error = $policyError;
    } elseif (hash_equals($currentPassword, $newPassword)) {
        $error = 'La nueva contrasena no puede ser igual a la temporal.';
    } else {
        $repo->updatePassword((int) $user['id'], $newPassword, false);
        $_SESSION['user']['must_change_password'] = false;
        audit_log((int) $user['id'], 'user.password.changed_first_login', []);
        flash('success', 'Contrasena actualizada correctamente.');
        redirect('dashboard.php');
    }
}

$pageTitle = 'Cambio obligatorio de contrasena';
$activeNav = 'force_password';
require __DIR__ . '/partials/header.php';
?>
<?php if ($error !== null): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
<?php endif; ?>

<section class="login-wrap">
    <div class="auth-layout">
        <aside class="auth-aside">
            <span class="auth-chip">Seguridad activa</span>
            <h2>Protege tu cuenta desde el primer minuto</h2>
            <p>
                Estas iniciando con clave temporal. Define una contrasena robusta para desbloquear todas las secciones del sistema.
            </p>
            <ul class="auth-points">
                <li>Longitud minima de 12 caracteres.</li>
                <li>Mezcla letras, numeros y simbolos.</li>
                <li>Evita claves reutilizadas en otros servicios.</li>
            </ul>
        </aside>

        <article class="card login-card auth-panel">
            <h1 class="section-title">Cambio obligatorio de contrasena</h1>
            <p class="muted">
                Este usuario tiene una clave temporal. Debes crear una nueva clave antes de continuar.
            </p>
            <p class="muted"><strong>Politica:</strong> <?= e(password_policy_requirements_text()) ?></p>
            <form method="post" autocomplete="off">
                <?= csrf_field() ?>
                <div class="field">
                    <label for="current_password">Contrasena temporal actual</label>
                    <input id="current_password" name="current_password" type="password" minlength="12" required>
                </div>
                <div class="field">
                    <label for="new_password">Nueva contrasena</label>
                    <input id="new_password" name="new_password" type="password" minlength="12" required>
                </div>
                <div class="field">
                    <label for="new_password_confirm">Repetir nueva contrasena</label>
                    <input id="new_password_confirm" name="new_password_confirm" type="password" minlength="12" required>
                </div>
                <div class="toolbar">
                    <button class="btn btn-primary" type="submit">Actualizar contrasena</button>
                    <a class="btn btn-ghost" href="<?= e(url('logout.php')) ?>">Salir</a>
                </div>
            </form>
        </article>
    </div>
</section>
<?php require __DIR__ . '/partials/footer.php'; ?>
