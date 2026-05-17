<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$auth = new Auth();
$user = $auth->requirePermission('users.manage');

$repo = new UserRepository();
$error = null;

if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');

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
        } elseif (strlen($password) < 12) {
            $error = 'La clave debe tener minimo 12 caracteres.';
        } else {
            try {
                $repo->create($name, $email, $password, $role);
                audit_log((int) $user['id'], 'user.create', [
                    'email' => $email,
                    'role' => $role,
                ]);
                flash('success', 'Usuario creado.');
                redirect('users.php');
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
            redirect('users.php');
        }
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
    <form method="post" class="inline">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create">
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
            <label for="role">Rol</label>
            <select id="role" name="role">
                <option value="guest">Solo lectura</option>
                <option value="editor">Editor</option>
                <option value="admin">Administrador</option>
            </select>
        </div>
        <button class="btn btn-primary" type="submit">Crear usuario</button>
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
                <th>Estado</th>
                <th>Guardar</th>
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
                    <td><?= (int) $item['is_active'] === 1 ? 'Activo' : 'Inactivo' ?></td>
                    <td>
                        <form method="post" class="inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="update">
                            <input type="hidden" name="id" value="<?= e((string) $item['id']) ?>">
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
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require __DIR__ . '/partials/footer.php'; ?>
