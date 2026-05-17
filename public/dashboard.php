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
