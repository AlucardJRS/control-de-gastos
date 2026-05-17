<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$auth = new Auth();
$user = $auth->requirePermission('budgets.manage');

$budgetRepo = new BudgetRepository();
$budgetService = new BudgetService();
$categoryRepo = new CategoryRepository();

$monthKey = (string) ($_GET['month'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $monthKey)) {
    $monthKey = date('Y-m');
}

$error = null;

if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'set_budget') {
        $categoryId = (int) ($_POST['category_id'] ?? 0);
        $amount = (float) str_replace(',', '.', (string) ($_POST['amount'] ?? '0'));
        $category = $categoryRepo->find($categoryId);

        if ($category === null || $category['transaction_kind'] !== 'expense') {
            $error = 'Categoria invalida para presupuesto.';
        } elseif ($amount < 0) {
            $error = 'El presupuesto no puede ser negativo.';
        } else {
            if ($amount === 0.0) {
                $budgetRepo->deleteByCategoryMonth($categoryId, $monthKey);
            } else {
                $budgetRepo->upsert($categoryId, $monthKey, $amount, (int) $user['id']);
            }
            audit_log((int) $user['id'], 'budget.set', [
                'category_id' => $categoryId,
                'month_key' => $monthKey,
                'amount' => $amount,
            ]);
            flash('success', 'Presupuesto actualizado.');
            redirect('budgets.php?month=' . rawurlencode($monthKey));
        }
    }

    if ($action === 'clone_previous') {
        $previousMonth = date('Y-m', strtotime($monthKey . '-01 -1 month'));
        $previousBudgets = $budgetRepo->listMonth($previousMonth);
        foreach ($previousBudgets as $row) {
            $budgetRepo->upsert((int) $row['category_id'], $monthKey, (float) $row['amount'], (int) $user['id']);
        }
        audit_log((int) $user['id'], 'budget.clone_previous', [
            'from' => $previousMonth,
            'to' => $monthKey,
            'count' => count($previousBudgets),
        ]);
        flash('success', 'Presupuestos clonados desde ' . $previousMonth . '.');
        redirect('budgets.php?month=' . rawurlencode($monthKey));
    }
}

$rows = $budgetService->monthlyStatus($monthKey);
$alerts = $budgetService->alerts($monthKey);

$totalBudget = 0.0;
$totalSpent = 0.0;
foreach ($rows as $row) {
    $totalBudget += (float) $row['budget_amount'];
    $totalSpent += (float) $row['spent_amount'];
}
$remaining = $totalBudget - $totalSpent;

$pageTitle = 'Presupuestos';
$activeNav = 'budgets';
require __DIR__ . '/partials/header.php';
?>
<?php if ($error !== null): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
<?php endif; ?>

<section class="card">
    <div class="split">
        <div>
            <h1 class="section-title">Presupuestos mensuales</h1>
            <p class="muted">Define limites por categoria y recibe alertas de sobre-gasto.</p>
        </div>
        <div class="toolbar">
            <form method="get" class="inline">
                <div class="field">
                    <label for="month">Mes</label>
                    <input id="month" type="month" name="month" value="<?= e($monthKey) ?>">
                </div>
                <button class="btn btn-secondary" type="submit">Ver mes</button>
            </form>
            <form method="post" class="inline">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="clone_previous">
                <button class="btn btn-ghost" type="submit">Clonar mes anterior</button>
            </form>
        </div>
    </div>

    <div class="grid grid-3">
        <article class="kpi">
            <label>Presupuesto total</label>
            <strong><?= e(format_money($totalBudget)) ?></strong>
        </article>
        <article class="kpi negative">
            <label>Gastado</label>
            <strong><?= e(format_money($totalSpent)) ?></strong>
        </article>
        <article class="kpi <?= $remaining >= 0 ? 'positive' : 'negative' ?>">
            <label>Disponible</label>
            <strong><?= e(format_money($remaining)) ?></strong>
        </article>
    </div>
</section>

<?php if ($alerts !== []): ?>
<section class="card">
    <h2 class="section-title">Alertas del mes <?= e($monthKey) ?></h2>
    <div style="overflow:auto;">
        <table>
            <thead>
            <tr>
                <th>Categoria</th>
                <th>Presupuesto</th>
                <th>Gastado</th>
                <th>% consumo</th>
                <th>Estado</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($alerts as $alert): ?>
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
    <h2 class="section-title">Configurar presupuesto por categoria</h2>
    <div style="overflow:auto;">
        <table>
            <thead>
            <tr>
                <th>Categoria</th>
                <th>Grupo</th>
                <th>Presupuesto</th>
                <th>Gastado</th>
                <th>%</th>
                <th>Estado</th>
                <th>Actualizar</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <?php
                $percent = (float) $row['percent'];
                $status = $row['status'];
                $statusLabel = match ($status) {
                    'over' => 'Sobrepasado',
                    'warning' => 'Cerca limite',
                    'ok' => 'Controlado',
                    default => 'Sin presupuesto',
                };
                ?>
                <tr>
                    <td><?= e($row['category_name']) ?></td>
                    <td><?= e($row['category_group']) ?></td>
                    <td><?= e(format_money((float) $row['budget_amount'])) ?></td>
                    <td><?= e(format_money((float) $row['spent_amount'])) ?></td>
                    <td><?= e(number_format($percent, 1, ',', '.')) ?>%</td>
                    <td>
                        <span class="badge <?= $status === 'over' ? 'expense' : ($status === 'ok' ? 'income' : '') ?>">
                            <?= e($statusLabel) ?>
                        </span>
                    </td>
                    <td>
                        <form method="post" class="inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="set_budget">
                            <input type="hidden" name="category_id" value="<?= e((string) $row['category_id']) ?>">
                            <div class="field" style="min-width:140px;">
                                <label>Nuevo importe</label>
                                <input name="amount" data-money-input value="<?= e(number_format((float) $row['budget_amount'], 2, '.', '')) ?>">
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
