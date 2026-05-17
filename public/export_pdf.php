<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$auth = new Auth();
$auth->requirePermission('stats.view');

$filters = [
    'kind' => (string) ($_GET['kind'] ?? ''),
    'group' => (string) ($_GET['group'] ?? ''),
    'source' => (string) ($_GET['source'] ?? ''),
    'from' => (string) ($_GET['from'] ?? ''),
    'to' => (string) ($_GET['to'] ?? ''),
    'category_id' => (string) ($_GET['category_id'] ?? ''),
];

$stats = new StatsService();
$budgetService = new BudgetService();
$summary = $stats->summary($filters);
$topCategories = $stats->topCategories($filters, 12);
$series = $stats->monthlySeries($filters, 12);
$budgetMonth = $filters['from'] !== '' ? substr($filters['from'], 0, 7) : date('Y-m');
$budgetAlerts = $budgetService->alerts($budgetMonth);

$lines = [];
$lines[] = 'Filtros aplicados:';
$lines[] = '- Tipo: ' . ($filters['kind'] !== '' ? $filters['kind'] : 'todos');
$lines[] = '- Grupo: ' . ($filters['group'] !== '' ? $filters['group'] : 'todos');
$lines[] = '- Origen: ' . ($filters['source'] !== '' ? $filters['source'] : 'todos');
$lines[] = '- Desde/Hasta: ' . ($filters['from'] !== '' ? $filters['from'] : '-') . ' / ' . ($filters['to'] !== '' ? $filters['to'] : '-');
$lines[] = '';
$lines[] = 'Resumen:';
$lines[] = '- Ingresos: ' . format_money($summary['income_total']);
$lines[] = '- Gastos: ' . format_money($summary['expense_total']);
$lines[] = '- Balance: ' . format_money($summary['net']);
$lines[] = '';
$lines[] = 'Top categorias:';
foreach ($topCategories as $item) {
    $lines[] = sprintf(
        '%s [%s/%s]: %s',
        $item['name'],
        $item['category_group'],
        $item['kind'],
        format_money((float) $item['total'])
    );
}
$lines[] = '';
$lines[] = 'Serie mensual:';
foreach ($series as $item) {
    $balance = (float) $item['income_total'] - (float) $item['expense_total'];
    $lines[] = sprintf(
        '%s - Ingresos %s | Gastos %s | Balance %s',
        $item['month_key'],
        format_money((float) $item['income_total']),
        format_money((float) $item['expense_total']),
        format_money($balance)
    );
}

$lines[] = '';
$lines[] = 'Alertas de presupuesto (' . $budgetMonth . '):';
if ($budgetAlerts === []) {
    $lines[] = 'Sin alertas';
} else {
    foreach ($budgetAlerts as $alert) {
        $lines[] = sprintf(
            '%s: %s de %s (%.1f%%)',
            $alert['category_name'],
            format_money((float) $alert['spent_amount']),
            format_money((float) $alert['budget_amount']),
            (float) $alert['percent']
        );
    }
}

$service = new PdfReportService();
$service->streamTextReport('Reporte financiero del hogar', $lines, 'reporte_financiero.pdf');
