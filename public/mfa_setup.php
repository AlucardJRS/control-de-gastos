<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$auth = new Auth();
$user = $auth->requireLogin();
$repo = new UserRepository();
$dbUser = $repo->findById((int) $user['id']);

if ($dbUser === null) {
    $auth->logout();
    redirect('login.php');
}

$error = null;
$pendingSecret = (string) ($_SESSION['mfa_pending_secret'] ?? '');

if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'generate') {
        $pendingSecret = Totp::generateSecret();
        $_SESSION['mfa_pending_secret'] = $pendingSecret;
        flash('success', 'Secreto MFA generado. Escanea o copia el codigo y confirma.');
        redirect('mfa_setup.php');
    }

    if ($action === 'enable') {
        $code = (string) ($_POST['code'] ?? '');
        $pendingSecret = (string) ($_SESSION['mfa_pending_secret'] ?? '');
        if ($pendingSecret === '') {
            $error = 'Primero genera un secreto MFA.';
        } elseif (!Totp::verifyCode($pendingSecret, $code)) {
            $error = 'Codigo MFA incorrecto.';
        } else {
            $repo->updateMfa((int) $user['id'], encryption()->encrypt($pendingSecret), true);
            audit_log((int) $user['id'], 'mfa.enable', []);
            unset($_SESSION['mfa_pending_secret']);
            $_SESSION['user']['mfa_enabled'] = true;
            flash('success', 'MFA activado correctamente.');
            redirect('mfa_setup.php');
        }
    }

    if ($action === 'disable') {
        $code = (string) ($_POST['code'] ?? '');
        $secret = encryption()->decrypt((string) $dbUser['mfa_secret']);
        if ($secret === '' || !Totp::verifyCode($secret, $code)) {
            $error = 'Codigo MFA incorrecto.';
        } else {
            $repo->updateMfa((int) $user['id'], null, false);
            audit_log((int) $user['id'], 'mfa.disable', []);
            $_SESSION['user']['mfa_enabled'] = false;
            flash('success', 'MFA desactivado.');
            redirect('mfa_setup.php');
        }
    }
}

$dbUser = $repo->findById((int) $user['id']);
$mfaEnabled = $dbUser !== null && (int) $dbUser['mfa_enabled'] === 1;
$pendingSecret = (string) ($_SESSION['mfa_pending_secret'] ?? '');
$uri = $pendingSecret !== '' ? Totp::provisioningUri('GestorHogar', $user['email'], $pendingSecret) : '';

$pageTitle = 'MFA';
$activeNav = 'mfa';
require __DIR__ . '/partials/header.php';
?>
<?php if ($error !== null): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
<?php endif; ?>

<section class="card">
    <h1 class="section-title">Autenticacion de doble factor (MFA)</h1>
    <p class="muted">
        Compatible con Google Authenticator, Microsoft Authenticator, Authy y similares.
    </p>
    <p><strong>Estado actual:</strong> <?= $mfaEnabled ? 'Activado' : 'No activado' ?></p>

    <?php if (!$mfaEnabled): ?>
        <form method="post" class="inline">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="generate">
            <button class="btn btn-secondary" type="submit">Generar secreto MFA</button>
        </form>

        <?php if ($pendingSecret !== ''): ?>
            <article class="card" style="margin-top:1rem;">
                <h2 class="section-title">Paso 1: guardar secreto</h2>
                <p class="muted">Copia este secreto en tu app autenticadora:</p>
                <p><code><?= e($pendingSecret) ?></code></p>
                <p class="muted">URI OTP (por si usas importacion manual):</p>
                <p style="word-break:break-all;"><code><?= e($uri) ?></code></p>
                <h2 class="section-title">Paso 2: confirmar codigo</h2>
                <form method="post" class="inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="enable">
                    <div class="field">
                        <label for="code">Codigo de 6 digitos</label>
                        <input id="code" name="code" pattern="\d{6}" maxlength="6" required>
                    </div>
                    <button class="btn btn-primary" type="submit">Activar MFA</button>
                </form>
            </article>
        <?php endif; ?>
    <?php else: ?>
        <article class="card">
            <h2 class="section-title">Desactivar MFA</h2>
            <p class="muted">Introduce un codigo actual para desactivar.</p>
            <form method="post" class="inline">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="disable">
                <div class="field">
                    <label for="disable_code">Codigo de 6 digitos</label>
                    <input id="disable_code" name="code" pattern="\d{6}" maxlength="6" required>
                </div>
                <button class="btn btn-danger" type="submit" data-confirm="Seguro que quieres desactivar MFA?">Desactivar</button>
            </form>
        </article>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/partials/footer.php'; ?>
