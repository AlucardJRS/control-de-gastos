<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$auth = new Auth();
$user = $auth->requirePermission('dashboard.view');

$transactions = new TransactionRepository();
$stats = new StatsService();
$budgetService = new BudgetService();

$monthKey = date('Y-m');
$monthTotals = $transactions->monthlyTotals($monthKey);
$monthFilters = [
    'from' => date('Y-m-01'),
    'to' => date('Y-m-t'),
];
$summary = $stats->summary($monthFilters);
$groupTotals = $stats->byGroup($monthFilters);
$budgetAlerts = $budgetService->alerts($monthKey);
$latest = $transactions->latest(10);
$adminUsers = [];
if ($user['role'] === Role::ADMIN) {
    // Dashboard includes a compact admin user-management panel for faster operations.
    $adminUsers = (new UserRepository())->all();
}

$totalsByGroup = [
    'fixed' => 0.0,
    'variable' => 0.0,
    'loan' => 0.0,
    'savings' => 0.0,
    'other' => 0.0,
];
foreach ($groupTotals as $row) {
    if ($row['kind'] !== 'expense') {
        continue;
    }
    $group = $row['category_group'];
    if (array_key_exists($group, $totalsByGroup)) {
        $totalsByGroup[$group] += (float) $row['total'];
    }
}

$pageTitle = 'Dashboard';
$activeNav = 'dashboard';
require __DIR__ . '/partials/header.php';
?>
<section class="card">
    <div class="split">
        <div>
            <h1 class="section-title">Resumen de <?= e($monthKey) ?></h1>
            <p class="muted">Saldo mensual y control por tipo de gasto.</p>
        </div>
        <div class="toolbar">
            <a class="btn btn-secondary" href="<?= e(url('transactions.php')) ?>">Anadir movimiento</a>
            <a class="btn btn-ghost" href="<?= e(url('stats.php')) ?>">Ver estadisticas completas</a>
        </div>
    </div>
    <div class="grid grid-3">
        <article class="kpi positive">
            <label>Ingresos (mes)</label>
            <strong><?= e(format_money((float) $monthTotals['income'])) ?></strong>
        </article>
        <article class="kpi negative">
            <label>Gastos (mes)</label>
            <strong><?= e(format_money((float) $monthTotals['expense'])) ?></strong>
        </article>
        <article class="kpi <?= $summary['net'] >= 0 ? 'positive' : 'negative' ?>">
            <label>Balance (mes)</label>
            <strong><?= e(format_money((float) $summary['net'])) ?></strong>
        </article>
    </div>
</section>

<?php if ($budgetAlerts !== []): ?>
<section class="card">
    <div class="split">
        <h2 class="section-title">Alertas de presupuesto</h2>
        <?php if (Role::can($user['role'], 'budgets.manage')): ?>
            <a class="btn btn-ghost" href="<?= e(url('budgets.php?month=' . $monthKey)) ?>">Gestionar presupuestos</a>
        <?php endif; ?>
    </div>
    <div style="overflow:auto;">
        <table>
            <thead>
            <tr>
                <th>Categoria</th>
                <th>Presupuesto</th>
                <th>Gastado</th>
                <th>Consumo</th>
                <th>Estado</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($budgetAlerts as $alert): ?>
                <?php
                $statusLabel = $alert['status'] === 'over' ? 'Sobrepasado' : 'Cerca del limite';
                $statusClass = $alert['status'] === 'over' ? 'badge expense' : 'badge';
                ?>
                <tr>
                    <td><?= e($alert['category_name']) ?></td>
                    <td><?= e(format_money((float) $alert['budget_amount'])) ?></td>
                    <td><?= e(format_money((float) $alert['spent_amount'])) ?></td>
                    <td><?= e(number_format((float) $alert['percent'], 1, ',', '.')) ?>%</td>
                    <td><span class="<?= e($statusClass) ?>"><?= e($statusLabel) ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<?php if ($user['role'] === Role::ADMIN): ?>
<section class="card">
    <div class="split">
        <div>
            <h2 class="section-title">Gestor rapido de usuarios (solo ROOT ADMIN)</h2>
            <p class="muted">Alta, permisos y reset de claves temporales desde dashboard.</p>
        </div>
        <a class="btn btn-ghost" href="<?= e(url('users.php')) ?>">Abrir gestor completo</a>
    </div>
    <p class="muted">Politica de clave: <?= e(password_policy_requirements_text()) ?></p>

    <form method="post" action="<?= e(url('users.php')) ?>" class="inline">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create">
        <input type="hidden" name="return_to" value="dashboard.php">
        <input type="hidden" name="must_change_password" value="1">
        <div class="field">
            <label for="u_name">Nombre</label>
            <input id="u_name" name="name" required maxlength="120">
        </div>
        <div class="field">
            <label for="u_email">Email</label>
            <input id="u_email" name="email" type="email" required maxlength="180">
        </div>
        <div class="field">
            <label for="u_password">Clave temporal</label>
            <input id="u_password" name="password" type="password" minlength="12" required>
        </div>
        <div class="field">
            <label for="u_role">Rol</label>
            <select id="u_role" name="role">
                <option value="guest">Solo lectura</option>
                <option value="editor">Editor</option>
                <option value="admin">Administrador</option>
            </select>
        </div>
        <button class="btn btn-primary" type="submit">Crear usuario</button>
    </form>

    <form method="post" action="<?= e(url('users.php')) ?>" class="inline" style="margin-top:0.8rem;">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create_test_admin">
        <input type="hidden" name="return_to" value="dashboard.php">
        <button class="btn btn-ghost" type="submit">Crear/Recrear ADMIN de pruebas</button>
    </form>

    <div style="overflow:auto; margin-top:0.8rem;">
        <table>
            <thead>
            <tr>
                <th>Usuario</th>
                <th>Rol</th>
                <th>Estado</th>
                <th>Cambio clave</th>
                <th>Accion</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($adminUsers as $adminUser): ?>
                <tr>
                    <td><?= e($adminUser['name']) ?> (<?= e($adminUser['email']) ?>)</td>
                    <td><?= e(Role::label($adminUser['role'])) ?></td>
                    <td><?= (int) $adminUser['is_active'] === 1 ? 'Activo' : 'Inactivo' ?></td>
                    <td><?= (int) ($adminUser['must_change_password'] ?? 0) === 1 ? 'Pendiente' : 'No' ?></td>
                    <td>
                        <form method="post" action="<?= e(url('users.php')) ?>" class="inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="update">
                            <input type="hidden" name="id" value="<?= e((string) $adminUser['id']) ?>">
                            <input type="hidden" name="return_to" value="dashboard.php">
                            <div class="field" style="min-width:140px;">
                                <label>Rol</label>
                                <select name="role">
                                    <?php foreach (Role::all() as $role): ?>
                                        <option value="<?= e($role) ?>" <?= $adminUser['role'] === $role ? 'selected' : '' ?>>
                                            <?= e(Role::label($role)) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field" style="min-width:120px;">
                                <label>Estado</label>
                                <select name="active">
                                    <option value="1" <?= (int) $adminUser['is_active'] === 1 ? 'selected' : '' ?>>Activo</option>
                                    <option value="0" <?= (int) $adminUser['is_active'] === 0 ? 'selected' : '' ?>>Inactivo</option>
                                </select>
                            </div>
                            <button class="btn btn-secondary" type="submit">Guardar</button>
                        </form>

                        <?php if ((int) $adminUser['id'] !== (int) $user['id']): ?>
                            <form method="post" action="<?= e(url('users.php')) ?>" class="inline" style="margin-top:0.5rem;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="reset_password">
                                <input type="hidden" name="id" value="<?= e((string) $adminUser['id']) ?>">
                                <input type="hidden" name="return_to" value="dashboard.php">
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
<?php endif; ?>

<section class="card">
    <h2 class="section-title">Gastos por grupo (mes actual)</h2>
    <div class="grid grid-3">
        <article class="kpi">
            <label>Fijos</label>
            <strong><?= e(format_money($totalsByGroup['fixed'])) ?></strong>
        </article>
        <article class="kpi">
            <label>Variables</label>
            <strong><?= e(format_money($totalsByGroup['variable'])) ?></strong>
        </article>
        <article class="kpi">
            <label>Prestamos</label>
            <strong><?= e(format_money($totalsByGroup['loan'])) ?></strong>
        </article>
        <article class="kpi">
            <label>Ahorro</label>
            <strong><?= e(format_money($totalsByGroup['savings'])) ?></strong>
        </article>
        <article class="kpi">
            <label>Otros</label>
            <strong><?= e(format_money($totalsByGroup['other'])) ?></strong>
        </article>
    </div>
</section>

<section class="card">
    <h2 class="section-title">Ultimos movimientos</h2>
    <div style="overflow:auto;">
        <table>
            <thead>
            <tr>
                <th>Fecha</th>
                <th>Tipo</th>
                <th>Categoria</th>
                <th>Descripcion</th>
                <th>Importe</th>
                <th>Origen</th>
                <th>Creado por</th>
            </tr>
            </thead>
            <tbody>
            <?php if ($latest === []): ?>
                <tr><td colspan="7" class="muted">No hay movimientos.</td></tr>
            <?php endif; ?>
            <?php foreach ($latest as $row): ?>
                <tr>
                    <td><?= e($row['occurred_on']) ?></td>
                    <td><span class="badge <?= e($row['kind']) ?>"><?= e($row['kind']) ?></span></td>
                    <td><?= e($row['category_name']) ?></td>
                    <td><?= e($row['description'] !== '' ? $row['description'] : '-') ?></td>
                    <td><?= e(format_money((float) $row['amount'])) ?></td>
                    <td><?= e($row['source']) ?></td>
                    <td><?= e($row['created_by']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require __DIR__ . '/partials/footer.php'; ?>
