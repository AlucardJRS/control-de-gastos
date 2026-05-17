<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$auth = new Auth();
$user = $auth->requirePermission('stats.view');

$categoryRepo = new CategoryRepository();
$stats = new StatsService();

$filters = [
    'kind' => (string) ($_GET['kind'] ?? ''),
    'group' => (string) ($_GET['group'] ?? ''),
    'source' => (string) ($_GET['source'] ?? ''),
    'from' => (string) ($_GET['from'] ?? ''),
    'to' => (string) ($_GET['to'] ?? ''),
    'category_id' => (string) ($_GET['category_id'] ?? ''),
];

$summary = $stats->summary($filters);
$byGroup = $stats->byGroup($filters);
$topCategories = $stats->topCategories($filters, 10);
$series = $stats->monthlySeries($filters, 8);

$groupValues = [];
$maxGroup = 0.0;
foreach ($byGroup as $row) {
    $key = $row['kind'] . ':' . $row['category_group'];
    $groupValues[$key] = (float) $row['total'];
    if ((float) $row['total'] > $maxGroup) {
        $maxGroup = (float) $row['total'];
    }
}
if ($maxGroup <= 0.0) {
    $maxGroup = 1.0;
}

$queryString = http_build_query(array_filter($filters, fn($value) => $value !== ''));
$categories = $categoryRepo->all(true);

$pageTitle = 'Estadisticas';
$activeNav = 'stats';
require __DIR__ . '/partials/header.php';
?>
<section class="card">
    <h1 class="section-title">Estadisticas avanzadas</h1>
    <form method="get" class="inline">
        <div class="field">
            <label for="kind">Tipo</label>
            <select id="kind" name="kind">
                <option value="">Todos</option>
                <option value="expense" <?= $filters['kind'] === 'expense' ? 'selected' : '' ?>>Solo gastos</option>
                <option value="income" <?= $filters['kind'] === 'income' ? 'selected' : '' ?>>Solo ingresos</option>
            </select>
        </div>
        <div class="field">
            <label for="group">Grupo</label>
            <select id="group" name="group">
                <option value="">Todos</option>
                <option value="fixed" <?= $filters['group'] === 'fixed' ? 'selected' : '' ?>>Gasto fijo</option>
                <option value="variable" <?= $filters['group'] === 'variable' ? 'selected' : '' ?>>Gasto variable</option>
                <option value="loan" <?= $filters['group'] === 'loan' ? 'selected' : '' ?>>Prestamos</option>
                <option value="savings" <?= $filters['group'] === 'savings' ? 'selected' : '' ?>>Ahorro</option>
                <option value="other" <?= $filters['group'] === 'other' ? 'selected' : '' ?>>Otro</option>
            </select>
        </div>
        <div class="field">
            <label for="source">Origen</label>
            <select id="source" name="source">
                <option value="">Todos</option>
                <option value="manual" <?= $filters['source'] === 'manual' ? 'selected' : '' ?>>Manual</option>
                <option value="bank_api" <?= $filters['source'] === 'bank_api' ? 'selected' : '' ?>>API banco</option>
                <option value="import" <?= $filters['source'] === 'import' ? 'selected' : '' ?>>Importado</option>
                <option value="recurring" <?= $filters['source'] === 'recurring' ? 'selected' : '' ?>>Recurrente</option>
            </select>
        </div>
        <div class="field">
            <label for="from">Desde</label>
            <input id="from" type="date" name="from" value="<?= e($filters['from']) ?>">
        </div>
        <div class="field">
            <label for="to">Hasta</label>
            <input id="to" type="date" name="to" value="<?= e($filters['to']) ?>">
        </div>
        <div class="field">
            <label for="category_id">Categoria</label>
            <select id="category_id" name="category_id">
                <option value="">Todas</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?= e((string) $category['id']) ?>" <?= $filters['category_id'] === (string) $category['id'] ? 'selected' : '' ?>>
                        <?= e($category['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <button class="btn btn-secondary" type="submit">Aplicar</button>
        <a class="btn btn-ghost" href="<?= e(url('stats.php')) ?>">Limpiar</a>
        <a class="btn btn-primary" href="<?= e(url('export_pdf.php' . ($queryString !== '' ? '?' . $queryString : ''))) ?>">Exportar PDF</a>
        <button type="button" class="btn btn-ghost" onclick="window.print()">Imprimir / Guardar PDF</button>
    </form>
</section>

<section class="card">
    <div class="grid grid-3">
        <article class="kpi positive">
            <label>Ingresos</label>
            <strong><?= e(format_money($summary['income_total'])) ?></strong>
        </article>
        <article class="kpi negative">
            <label>Gastos</label>
            <strong><?= e(format_money($summary['expense_total'])) ?></strong>
        </article>
        <article class="kpi <?= $summary['net'] >= 0 ? 'positive' : 'negative' ?>">
            <label>Balance</label>
            <strong><?= e(format_money($summary['net'])) ?></strong>
        </article>
    </div>
</section>

<section class="card">
    <h2 class="section-title">Distribucion por grupo</h2>
    <div class="stat-bars">
        <?php if ($groupValues === []): ?>
            <p class="muted">No hay datos para los filtros actuales.</p>
        <?php endif; ?>
        <?php foreach ($groupValues as $label => $value): ?>
            <?php
            $parts = explode(':', $label, 2);
            $kindLabel = $parts[0];
            $groupLabel = $parts[1] ?? '';
            $percent = ($value / $maxGroup) * 100;
            ?>
            <div class="bar-row">
                <strong><?= e($groupLabel . ' (' . $kindLabel . ')') ?></strong>
                <div class="bar-track">
                    <div class="bar-fill" style="width: <?= e((string) round($percent, 2)) ?>%"></div>
                </div>
                <span><?= e(format_money($value)) ?></span>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<section class="card">
    <h2 class="section-title">Top categorias</h2>
    <div style="overflow:auto;">
        <table>
            <thead>
            <tr>
                <th>Categoria</th>
                <th>Grupo</th>
                <th>Tipo</th>
                <th>Total</th>
            </tr>
            </thead>
            <tbody>
            <?php if ($topCategories === []): ?>
                <tr><td colspan="4" class="muted">Sin datos.</td></tr>
            <?php endif; ?>
            <?php foreach ($topCategories as $row): ?>
                <tr>
                    <td><?= e($row['name']) ?></td>
                    <td><?= e($row['category_group']) ?></td>
                    <td><?= e($row['kind']) ?></td>
                    <td><?= e(format_money((float) $row['total'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="card">
    <h2 class="section-title">Serie mensual</h2>
    <div style="overflow:auto;">
        <table>
            <thead>
            <tr>
                <th>Mes</th>
                <th>Ingresos</th>
                <th>Gastos</th>
                <th>Balance</th>
            </tr>
            </thead>
            <tbody>
            <?php if ($series === []): ?>
                <tr><td colspan="4" class="muted">Sin datos.</td></tr>
            <?php endif; ?>
            <?php foreach ($series as $row): ?>
                <?php $balance = (float) $row['income_total'] - (float) $row['expense_total']; ?>
                <tr>
                    <td><?= e($row['month_key']) ?></td>
                    <td><?= e(format_money((float) $row['income_total'])) ?></td>
                    <td><?= e(format_money((float) $row['expense_total'])) ?></td>
                    <td><?= e(format_money($balance)) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require __DIR__ . '/partials/footer.php'; ?>
