<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$auth = new Auth();
$user = $auth->requirePermission('categories.manage');

$repo = new CategoryRepository();
$error = null;

if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $group = (string) ($_POST['category_group'] ?? 'other');
        $kind = (string) ($_POST['transaction_kind'] ?? 'expense');
        $color = strtoupper(trim((string) ($_POST['color'] ?? '#1E7A78')));

        if ($name === '') {
            $error = 'Nombre obligatorio.';
        } elseif (!preg_match('/^#[A-F0-9]{6}$/', $color)) {
            $error = 'Color invalido.';
        } elseif (!in_array($group, ['fixed', 'variable', 'loan', 'savings', 'other'], true)) {
            $error = 'Grupo invalido.';
        } elseif (!in_array($kind, ['income', 'expense'], true)) {
            $error = 'Tipo invalido.';
        } else {
            $repo->create($name, $group, $kind, $color);
            audit_log((int) $user['id'], 'category.create', [
                'name' => $name,
                'group' => $group,
                'kind' => $kind,
            ]);
            flash('success', 'Categoria creada.');
            redirect('categories.php');
        }
    }

    if ($action === 'toggle') {
        $id = (int) ($_POST['id'] ?? 0);
        $active = ((string) ($_POST['active'] ?? '0')) === '1';
        $repo->updateStatus($id, $active);
        audit_log((int) $user['id'], 'category.toggle', [
            'category_id' => $id,
            'active' => $active,
        ]);
        flash('success', 'Estado actualizado.');
        redirect('categories.php');
    }
}

$categories = $repo->all(false);

$pageTitle = 'Categorias';
$activeNav = 'categories';
require __DIR__ . '/partials/header.php';
?>
<?php if ($error !== null): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
<?php endif; ?>

<section class="card">
    <h1 class="section-title">Nueva categoria</h1>
    <form method="post" class="inline">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create">
        <div class="field">
            <label for="name">Nombre</label>
            <input id="name" name="name" required maxlength="120">
        </div>
        <div class="field">
            <label for="category_group">Grupo</label>
            <select id="category_group" name="category_group">
                <option value="fixed">Fijo</option>
                <option value="variable">Variable</option>
                <option value="loan">Prestamo</option>
                <option value="savings">Ahorro</option>
                <option value="other">Otro</option>
            </select>
        </div>
        <div class="field">
            <label for="transaction_kind">Tipo</label>
            <select id="transaction_kind" name="transaction_kind">
                <option value="expense">Gasto</option>
                <option value="income">Ingreso</option>
            </select>
        </div>
        <div class="field">
            <label for="color">Color</label>
            <input id="color" name="color" value="#1E7A78" maxlength="7">
        </div>
        <button class="btn btn-primary" type="submit">Crear</button>
    </form>
</section>

<section class="card">
    <h2 class="section-title">Categorias existentes</h2>
    <div style="overflow:auto;">
        <table>
            <thead>
            <tr>
                <th>Nombre</th>
                <th>Tipo</th>
                <th>Grupo</th>
                <th>Color</th>
                <th>Estado</th>
                <th>Accion</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($categories as $category): ?>
                <tr>
                    <td><?= e($category['name']) ?></td>
                    <td><?= e($category['transaction_kind']) ?></td>
                    <td><?= e($category['category_group']) ?></td>
                    <td><span class="badge" style="background:<?= e($category['color']) ?>1A; color:<?= e($category['color']) ?>"><?= e($category['color']) ?></span></td>
                    <td><?= (int) $category['is_active'] === 1 ? 'Activa' : 'Inactiva' ?></td>
                    <td>
                        <form method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="toggle">
                            <input type="hidden" name="id" value="<?= e((string) $category['id']) ?>">
                            <input type="hidden" name="active" value="<?= (int) $category['is_active'] === 1 ? '0' : '1' ?>">
                            <button class="btn <?= (int) $category['is_active'] === 1 ? 'btn-danger' : 'btn-secondary' ?>" type="submit">
                                <?= (int) $category['is_active'] === 1 ? 'Desactivar' : 'Activar' ?>
                            </button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require __DIR__ . '/partials/footer.php'; ?>
