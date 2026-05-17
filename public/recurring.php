<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$auth = new Auth();
$user = $auth->requirePermission('recurring.manage');

$recurringRepo = new RecurringRepository();
$categoryRepo = new CategoryRepository();
$userRepo = new UserRepository();
$recurringService = new RecurringService();

$isAdmin = $user['role'] === Role::ADMIN;
$categories = $categoryRepo->all(true);
$assignableUsers = $isAdmin ? $userRepo->all() : [];
$error = null;

if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create') {
        $targetUserId = $isAdmin ? (int) ($_POST['user_id'] ?? $user['id']) : (int) $user['id'];
        $kind = (string) ($_POST['kind'] ?? 'expense');
        $categoryId = (int) ($_POST['category_id'] ?? 0);
        $amount = (float) str_replace(',', '.', (string) ($_POST['amount'] ?? '0'));
        $dayOfMonth = (int) ($_POST['day_of_month'] ?? 1);
        $startDate = (string) ($_POST['start_date'] ?? '');
        $endDate = trim((string) ($_POST['end_date'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $merchant = trim((string) ($_POST['merchant'] ?? ''));

        $category = $categoryRepo->find($categoryId);
        $targetUser = $userRepo->findById($targetUserId);

        if ($targetUser === null || (int) $targetUser['is_active'] !== 1) {
            $error = 'Usuario objetivo invalido.';
        } elseif (!in_array($kind, ['income', 'expense'], true)) {
            $error = 'Tipo invalido.';
        } elseif ($category === null || $category['transaction_kind'] !== $kind) {
            $error = 'Categoria invalida para ese tipo.';
        } elseif ($amount <= 0) {
            $error = 'Importe invalido.';
        } elseif ($dayOfMonth < 1 || $dayOfMonth > 31) {
            $error = 'El dia del mes debe estar entre 1 y 31.';
        } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
            $error = 'Fecha de inicio invalida.';
        } elseif ($endDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
            $error = 'Fecha de fin invalida.';
        } elseif ($endDate !== '' && $endDate < $startDate) {
            $error = 'La fecha de fin no puede ser anterior al inicio.';
        } else {
            $recurringRepo->create([
                'user_id' => $targetUserId,
                'category_id' => $categoryId,
                'kind' => $kind,
                'amount' => $amount,
                'day_of_month' => $dayOfMonth,
                'start_date' => $startDate,
                'end_date' => $endDate === '' ? null : $endDate,
                'description' => $description,
                'merchant' => $merchant,
            ]);
            audit_log((int) $user['id'], 'recurring.create', [
                'target_user_id' => $targetUserId,
                'kind' => $kind,
                'amount' => $amount,
                'day_of_month' => $dayOfMonth,
            ]);
            flash('success', 'Regla recurrente creada.');
            redirect('recurring.php');
        }
    }

    if ($action === 'toggle') {
        $id = (int) ($_POST['id'] ?? 0);
        $active = ((string) ($_POST['active'] ?? '0')) === '1';
        $rule = $recurringRepo->find($id);

        if ($rule === null) {
            $error = 'Regla no encontrada.';
        } elseif (!$isAdmin && (int) $rule['user_id'] !== (int) $user['id']) {
            $error = 'No puedes modificar reglas de otro usuario.';
        } else {
            $recurringRepo->toggle($id, $active);
            audit_log((int) $user['id'], 'recurring.toggle', [
                'rule_id' => $id,
                'active' => $active,
            ]);
            flash('success', 'Estado de regla actualizado.');
            redirect('recurring.php');
        }
    }

    if ($action === 'run_now') {
        $generated = $recurringService->generateDueTransactions();
        audit_log((int) $user['id'], 'recurring.run_now', ['generated' => $generated]);
        flash('success', "Generacion completada: {$generated} movimientos creados.");
        redirect('recurring.php');
    }
}

$rules = $recurringRepo->allForUser((int) $user['id'], $isAdmin);

$pageTitle = 'Recurrentes';
$activeNav = 'recurring';
require __DIR__ . '/partials/header.php';
?>
<?php if ($error !== null): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
<?php endif; ?>

<section class="card">
    <div class="split">
        <div>
            <h1 class="section-title">Movimientos recurrentes</h1>
            <p class="muted">Automatiza nomina, hipoteca, seguros y gastos fijos mensuales.</p>
        </div>
        <form method="post" class="inline">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="run_now">
            <button class="btn btn-ghost" type="submit">Generar pendientes ahora</button>
        </form>
    </div>

    <form method="post" class="inline">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create">
        <?php if ($isAdmin): ?>
            <div class="field">
                <label for="user_id">Usuario</label>
                <select id="user_id" name="user_id">
                    <?php foreach ($assignableUsers as $assignable): ?>
                        <?php if ((int) $assignable['is_active'] !== 1) { continue; } ?>
                        <option value="<?= e((string) $assignable['id']) ?>">
                            <?= e($assignable['name'] . ' <' . $assignable['email'] . '>') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>
        <div class="field">
            <label for="kind">Tipo</label>
            <select id="kind" name="kind">
                <option value="expense">Gasto</option>
                <option value="income">Ingreso</option>
            </select>
        </div>
        <div class="field">
            <label for="category_id">Categoria</label>
            <select id="category_id" name="category_id">
                <?php foreach ($categories as $category): ?>
                    <option value="<?= e((string) $category['id']) ?>" data-kind="<?= e($category['transaction_kind']) ?>">
                        <?= e($category['name']) ?> (<?= e($category['transaction_kind']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="amount">Importe</label>
            <input id="amount" name="amount" data-money-input required placeholder="0.00">
        </div>
        <div class="field">
            <label for="day_of_month">Dia del mes</label>
            <input id="day_of_month" type="number" min="1" max="31" name="day_of_month" value="1">
        </div>
        <div class="field">
            <label for="start_date">Inicio</label>
            <input id="start_date" type="date" name="start_date" value="<?= e(date('Y-m-d')) ?>">
        </div>
        <div class="field">
            <label for="end_date">Fin (opcional)</label>
            <input id="end_date" type="date" name="end_date">
        </div>
        <div class="field">
            <label for="merchant">Comercio / origen</label>
            <input id="merchant" name="merchant" maxlength="150" placeholder="Ej: Empresa, Banco...">
        </div>
        <div class="field" style="min-width:260px;">
            <label for="description">Descripcion</label>
            <input id="description" name="description" maxlength="200" placeholder="Ej: Cuota hipoteca">
        </div>
        <button class="btn btn-primary" type="submit">Crear regla</button>
    </form>
</section>

<section class="card">
    <h2 class="section-title">Reglas existentes</h2>
    <div style="overflow:auto;">
        <table>
            <thead>
            <tr>
                <th>ID</th>
                <th>Usuario</th>
                <th>Tipo</th>
                <th>Categoria</th>
                <th>Importe</th>
                <th>Dia</th>
                <th>Inicio</th>
                <th>Fin</th>
                <th>Ultima generacion</th>
                <th>Descripcion</th>
                <th>Estado</th>
                <th>Accion</th>
            </tr>
            </thead>
            <tbody>
            <?php if ($rules === []): ?>
                <tr><td colspan="12" class="muted">No hay reglas recurrentes.</td></tr>
            <?php endif; ?>
            <?php foreach ($rules as $rule): ?>
                <tr>
                    <td><?= e((string) $rule['id']) ?></td>
                    <td><?= e($rule['owner_name']) ?></td>
                    <td><span class="badge <?= e($rule['kind']) ?>"><?= e($rule['kind']) ?></span></td>
                    <td><?= e($rule['category_name']) ?></td>
                    <td><?= e(format_money((float) $rule['amount'])) ?></td>
                    <td><?= e((string) $rule['day_of_month']) ?></td>
                    <td><?= e($rule['start_date']) ?></td>
                    <td><?= e($rule['end_date'] ?: '-') ?></td>
                    <td><?= e($rule['last_generated_on'] ?: '-') ?></td>
                    <td><?= e($rule['description'] !== '' ? $rule['description'] : '-') ?></td>
                    <td><?= (int) $rule['is_active'] === 1 ? 'Activa' : 'Pausada' ?></td>
                    <td>
                        <form method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="toggle">
                            <input type="hidden" name="id" value="<?= e((string) $rule['id']) ?>">
                            <input type="hidden" name="active" value="<?= (int) $rule['is_active'] === 1 ? '0' : '1' ?>">
                            <button class="btn <?= (int) $rule['is_active'] === 1 ? 'btn-danger' : 'btn-secondary' ?>" type="submit">
                                <?= (int) $rule['is_active'] === 1 ? 'Pausar' : 'Activar' ?>
                            </button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<script>
(() => {
    const kindSelect = document.getElementById('kind');
    const categorySelect = document.getElementById('category_id');
    if (!kindSelect || !categorySelect) return;

    const refresh = () => {
        const kind = kindSelect.value;
        const options = categorySelect.querySelectorAll('option[data-kind]');
        options.forEach((option) => {
            option.hidden = option.getAttribute('data-kind') !== kind;
        });
        const selected = categorySelect.selectedOptions[0];
        if (selected && selected.hidden) {
            categorySelect.value = '';
        }
    };

    kindSelect.addEventListener('change', refresh);
    refresh();
})();
</script>
<?php require __DIR__ . '/partials/footer.php'; ?>
