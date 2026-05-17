<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$auth = new Auth();
$user = $auth->requirePermission('users.manage');

$repo = new UserRepository();
$error = null;
$returnToInput = (string) ($_POST['return_to'] ?? $_GET['return_to'] ?? '');
$redirectTarget = in_array($returnToInput, ['users.php', 'dashboard.php'], true) ? $returnToInput : 'users.php';

if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');

    // ADMIN-only user creation with optional temporary password flag.
    if ($action === 'create') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $role = (string) ($_POST['role'] ?? Role::GUEST);
        $password = (string) ($_POST['password'] ?? '');

        if ($name === '' || $email === '' || $password === '') {
            $error = 'Completa todos los campos.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Email invalido.';
        } elseif (!in_array($role, Role::all(), true)) {
            $error = 'Rol invalido.';
        } elseif (($policyError = password_policy_validate($password)) !== null) {
            $error = $policyError;
        } else {
            try {
                $mustChangePassword = ((string) ($_POST['must_change_password'] ?? '1')) === '1';
                $repo->create($name, $email, $password, $role, $mustChangePassword);
                audit_log((int) $user['id'], 'user.create', [
                    'email' => $email,
                    'role' => $role,
                    'must_change_password' => $mustChangePassword,
                ]);
                flash('success', 'Usuario creado.');
                redirect($redirectTarget);
            } catch (Throwable $exception) {
                $error = 'No se pudo crear el usuario. Revisa si el email ya existe.';
            }
        }
    }

    if ($action === 'update') {
        $id = (int) ($_POST['id'] ?? 0);
        $role = (string) ($_POST['role'] ?? Role::GUEST);
        $active = ((string) ($_POST['active'] ?? '0')) === '1';

        if (!in_array($role, Role::all(), true)) {
            $error = 'Rol invalido.';
        } elseif ($id === (int) $user['id'] && !$active) {
            $error = 'No puedes desactivar tu propio usuario.';
        } else {
            $repo->updateRoleStatus($id, $role, $active);
            audit_log((int) $user['id'], 'user.update', [
                'target_user_id' => $id,
                'role' => $role,
                'active' => $active,
            ]);
            flash('success', 'Usuario actualizado.');
            redirect($redirectTarget);
        }
    }

    if ($action === 'reset_password') {
        // Reset assigns a temporary password and forces user to change it on next login.
        $id = (int) ($_POST['id'] ?? 0);
        $tempPassword = (string) ($_POST['temp_password'] ?? '');
        $target = $repo->findById($id);

        if ($target === null) {
            $error = 'Usuario objetivo no encontrado.';
        } elseif ($id === (int) $user['id']) {
            $error = 'No puedes resetearte desde este panel. Usa el cambio normal de contrasena.';
        } elseif (($policyError = password_policy_validate($tempPassword)) !== null) {
            $error = $policyError;
        } else {
            $repo->updatePassword($id, $tempPassword, true);
            audit_log((int) $user['id'], 'user.password.reset_by_admin', [
                'target_user_id' => $id,
            ]);
            flash('success', 'Contrasena temporal asignada. Ese usuario debera cambiarla al iniciar sesion.');
            redirect($redirectTarget);
        }
    }

    if ($action === 'create_test_admin') {
        // Deterministic helper account for QA/testing in local and staging environments.
        $testEmail = 'admin.pruebas@local.test';
        $testName = 'Admin Pruebas';
        $testPassword = 'AdminPrueba2026$#';
        $existing = $repo->findByEmail($testEmail);

        if ($existing === null) {
            $repo->create($testName, $testEmail, $testPassword, Role::ADMIN, true);
            $created = $repo->findByEmail($testEmail);
            $testId = $created ? (int) $created['id'] : null;
            audit_log((int) $user['id'], 'user.test_admin.created', ['user_id' => $testId]);
            flash('success', 'Usuario de pruebas ADMIN creado: ' . $testEmail . ' / clave temporal: ' . $testPassword);
        } else {
            $repo->updateRoleStatus((int) $existing['id'], Role::ADMIN, true);
            $repo->updatePassword((int) $existing['id'], $testPassword, true);
            audit_log((int) $user['id'], 'user.test_admin.reset', ['user_id' => (int) $existing['id']]);
            flash('success', 'Usuario de pruebas ADMIN reconfigurado: ' . $testEmail . ' / clave temporal: ' . $testPassword);
        }
        redirect($redirectTarget);
    }
}

$users = $repo->all();

$pageTitle = 'Usuarios';
$activeNav = 'users';
require __DIR__ . '/partials/header.php';
?>
<?php if ($error !== null): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
<?php endif; ?>

<section class="card">
    <h1 class="section-title">Alta de usuario</h1>
    <p class="muted">Politica de clave: <?= e(password_policy_requirements_text()) ?></p>
    <form method="post" class="inline">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create">
        <input type="hidden" name="return_to" value="<?= e($redirectTarget) ?>">
        <div class="field">
            <label for="name">Nombre</label>
            <input id="name" name="name" required maxlength="120">
        </div>
        <div class="field">
            <label for="email">Email</label>
            <input id="email" type="email" name="email" required maxlength="180">
        </div>
        <div class="field">
            <label for="password">Clave temporal</label>
            <input id="password" type="password" name="password" minlength="12" required>
        </div>
        <div class="field">
            <label for="must_change_password">Cambio en primer acceso</label>
            <select id="must_change_password" name="must_change_password">
                <option value="1" selected>Obligatorio</option>
                <option value="0">No</option>
            </select>
        </div>
        <div class="field">
            <label for="role">Rol</label>
            <select id="role" name="role">
                <option value="guest">Solo lectura</option>
                <option value="editor">Editor</option>
                <option value="admin">Administrador</option>
            </select>
        </div>
        <button class="btn btn-primary" type="submit">Crear usuario</button>
    </form>
    <form method="post" class="inline" style="margin-top:1rem;">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create_test_admin">
        <input type="hidden" name="return_to" value="<?= e($redirectTarget) ?>">
        <button class="btn btn-ghost" type="submit">Crear/Recrear ADMIN de pruebas</button>
    </form>
</section>

<section class="card">
    <h2 class="section-title">Gestion de usuarios</h2>
    <div style="overflow:auto;">
        <table>
            <thead>
            <tr>
                <th>ID</th>
                <th>Nombre</th>
                <th>Email</th>
                <th>Rol</th>
                <th>MFA</th>
                <th>Cambio clave</th>
                <th>Estado</th>
                <th>Gestion</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($users as $item): ?>
                <tr>
                    <td><?= e((string) $item['id']) ?></td>
                    <td><?= e($item['name']) ?></td>
                    <td><?= e($item['email']) ?></td>
                    <td><?= e(Role::label($item['role'])) ?></td>
                    <td><?= (int) $item['mfa_enabled'] === 1 ? 'Activa' : 'No' ?></td>
                    <td><?= (int) ($item['must_change_password'] ?? 0) === 1 ? 'Pendiente' : 'No' ?></td>
                    <td><?= (int) $item['is_active'] === 1 ? 'Activo' : 'Inactivo' ?></td>
                    <td>
                        <form method="post" class="inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="update">
                            <input type="hidden" name="id" value="<?= e((string) $item['id']) ?>">
                            <input type="hidden" name="return_to" value="<?= e($redirectTarget) ?>">
                            <div class="field" style="min-width:150px;">
                                <label>Rol</label>
                                <select name="role">
                                    <?php foreach (Role::all() as $role): ?>
                                        <option value="<?= e($role) ?>" <?= $item['role'] === $role ? 'selected' : '' ?>>
                                            <?= e(Role::label($role)) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field" style="min-width:130px;">
                                <label>Estado</label>
                                <select name="active">
                                    <option value="1" <?= (int) $item['is_active'] === 1 ? 'selected' : '' ?>>Activo</option>
                                    <option value="0" <?= (int) $item['is_active'] === 0 ? 'selected' : '' ?>>Inactivo</option>
                                </select>
                            </div>
                            <button class="btn btn-secondary" type="submit">Guardar</button>
                        </form>
                        <?php if ((int) $item['id'] !== (int) $user['id']): ?>
                            <form method="post" class="inline" style="margin-top:0.5rem;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="reset_password">
                                <input type="hidden" name="id" value="<?= e((string) $item['id']) ?>">
                                <input type="hidden" name="return_to" value="<?= e($redirectTarget) ?>">
                                <div class="field" style="min-width:220px;">
                                    <label>Clave temporal nueva</label>
                                    <input type="password" name="temp_password" minlength="12" required>
                                </div>
                                <button class="btn btn-danger" type="submit">Reset clave</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require __DIR__ . '/partials/footer.php'; ?>
