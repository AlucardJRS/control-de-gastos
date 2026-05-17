<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$auth = new Auth();
$user = $auth->requirePermission('transactions.view');

$categoryRepo = new CategoryRepository();
$transactionRepo = new TransactionRepository();

$categories = $categoryRepo->all(true);
$error = null;

if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();

    if (!Role::can($user['role'], 'transactions.write')) {
        flash('error', 'Tu rol no puede registrar movimientos.');
        redirect('transactions.php');
    }

    $kind = (string) ($_POST['kind'] ?? '');
    $categoryId = (int) ($_POST['category_id'] ?? 0);
    $amountRaw = str_replace(',', '.', (string) ($_POST['amount'] ?? '0'));
    $amount = (float) $amountRaw;
    $occurredOn = (string) ($_POST['occurred_on'] ?? '');
    $description = trim((string) ($_POST['description'] ?? ''));
    $merchant = trim((string) ($_POST['merchant'] ?? ''));

    $category = $categoryRepo->find($categoryId);

    if (!in_array($kind, ['income', 'expense'], true)) {
        $error = 'Tipo de movimiento invalido.';
    } elseif ($category === null || (int) $category['is_active'] !== 1) {
        $error = 'Categoria invalida.';
    } elseif ($category['transaction_kind'] !== $kind) {
        $error = 'La categoria seleccionada no corresponde al tipo.';
    } elseif ($amount <= 0) {
        $error = 'El importe debe ser mayor que cero.';
    } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $occurredOn)) {
        $error = 'Fecha invalida.';
    } else {
        $transactionRepo->create([
            'user_id' => $user['id'],
            'category_id' => $categoryId,
            'kind' => $kind,
            'amount' => $amount,
            'occurred_on' => $occurredOn,
            'description' => $description,
            'merchant' => $merchant,
            'source' => 'manual',
        ]);
        audit_log((int) $user['id'], 'transaction.create', [
            'kind' => $kind,
            'amount' => $amount,
            'category_id' => $categoryId,
            'source' => 'manual',
        ]);
        flash('success', 'Movimiento guardado correctamente.');
        redirect('transactions.php');
    }
}

$filters = [
    'kind' => (string) ($_GET['kind'] ?? ''),
    'group' => (string) ($_GET['group'] ?? ''),
    'source' => (string) ($_GET['source'] ?? ''),
    'from' => (string) ($_GET['from'] ?? ''),
    'to' => (string) ($_GET['to'] ?? ''),
    'category_id' => (string) ($_GET['category_id'] ?? ''),
];

$rows = $transactionRepo->list($filters, 350);

$pageTitle = 'Movimientos';
$activeNav = 'transactions';
require __DIR__ . '/partials/header.php';
?>
<?php if ($error !== null): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
<?php endif; ?>

<?php if (Role::can($user['role'], 'transactions.write')): ?>
<section class="card">
    <h1 class="section-title">Nuevo movimiento</h1>
    <form method="post" class="inline">
        <?= csrf_field() ?>
        <div class="field">
            <label for="kind">Tipo</label>
            <select id="kind" name="kind" required>
                <option value="expense">Gasto</option>
                <option value="income">Ingreso</option>
            </select>
        </div>
        <div class="field">
            <label for="category_id">Categoria</label>
            <select id="category_id" name="category_id" required>
                <option value="">Selecciona</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?= e((string) $category['id']) ?>" data-kind="<?= e($category['transaction_kind']) ?>">
                        <?= e($category['name']) ?> (<?= e($category['transaction_kind']) ?> / <?= e($category['category_group']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="amount">Importe</label>
            <input id="amount" name="amount" data-money-input required placeholder="0.00">
        </div>
        <div class="field">
            <label for="occurred_on">Fecha</label>
            <input id="occurred_on" type="date" name="occurred_on" value="<?= e(date('Y-m-d')) ?>" required>
        </div>
        <div class="field">
            <label for="merchant">Comercio / origen</label>
            <input id="merchant" name="merchant" maxlength="150" placeholder="Ej: Supermercado X">
        </div>
        <div class="field" style="min-width:280px;">
            <label for="description">Descripcion</label>
            <input id="description" name="description" maxlength="200" placeholder="Detalle opcional">
        </div>
        <button class="btn btn-primary" type="submit">Guardar</button>
    </form>
</section>
<?php endif; ?>

<section class="card">
    <h2 class="section-title">Filtros</h2>
    <form method="get" class="inline">
        <div class="field">
            <label for="f_kind">Tipo</label>
            <select id="f_kind" name="kind">
                <option value="">Todos</option>
                <option value="expense" <?= $filters['kind'] === 'expense' ? 'selected' : '' ?>>Gastos</option>
                <option value="income" <?= $filters['kind'] === 'income' ? 'selected' : '' ?>>Ingresos</option>
            </select>
        </div>
        <div class="field">
            <label for="f_group">Grupo</label>
            <select id="f_group" name="group">
                <option value="">Todos</option>
                <option value="fixed" <?= $filters['group'] === 'fixed' ? 'selected' : '' ?>>Fijo</option>
                <option value="variable" <?= $filters['group'] === 'variable' ? 'selected' : '' ?>>Variable</option>
                <option value="loan" <?= $filters['group'] === 'loan' ? 'selected' : '' ?>>Prestamo</option>
                <option value="savings" <?= $filters['group'] === 'savings' ? 'selected' : '' ?>>Ahorro</option>
                <option value="other" <?= $filters['group'] === 'other' ? 'selected' : '' ?>>Otro</option>
            </select>
        </div>
        <div class="field">
            <label for="f_source">Origen</label>
            <select id="f_source" name="source">
                <option value="">Todos</option>
                <option value="manual" <?= $filters['source'] === 'manual' ? 'selected' : '' ?>>Manual</option>
                <option value="bank_api" <?= $filters['source'] === 'bank_api' ? 'selected' : '' ?>>API banco</option>
                <option value="import" <?= $filters['source'] === 'import' ? 'selected' : '' ?>>Importacion</option>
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
            <label for="category_id_filter">Categoria</label>
            <select id="category_id_filter" name="category_id">
                <option value="">Todas</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?= e((string) $category['id']) ?>" <?= $filters['category_id'] === (string) $category['id'] ? 'selected' : '' ?>>
                        <?= e($category['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <button class="btn btn-secondary" type="submit">Aplicar</button>
        <a class="btn btn-ghost" href="<?= e(url('transactions.php')) ?>">Limpiar</a>
    </form>
</section>

<section class="card">
    <h2 class="section-title">Listado</h2>
    <div style="overflow:auto;">
        <table>
            <thead>
            <tr>
                <th>Fecha</th>
                <th>Tipo</th>
                <th>Categoria</th>
                <th>Grupo</th>
                <th>Descripcion</th>
                <th>Comercio</th>
                <th>Importe</th>
                <th>Origen</th>
                <th>Usuario</th>
            </tr>
            </thead>
            <tbody>
            <?php if ($rows === []): ?>
                <tr><td colspan="9" class="muted">Sin datos con esos filtros.</td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td><?= e($row['occurred_on']) ?></td>
                    <td><span class="badge <?= e($row['kind']) ?>"><?= e($row['kind']) ?></span></td>
                    <td><?= e($row['category_name']) ?></td>
                    <td><?= e($row['category_group']) ?></td>
                    <td><?= e($row['description'] !== '' ? $row['description'] : '-') ?></td>
                    <td><?= e($row['merchant'] !== '' ? $row['merchant'] : '-') ?></td>
                    <td><?= e(format_money((float) $row['amount'])) ?></td>
                    <td><?= e($row['source']) ?></td>
                    <td><?= e($row['created_by']) ?></td>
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
            const match = option.getAttribute('data-kind') === kind;
            option.hidden = !match;
        });

        if (categorySelect.selectedOptions.length > 0) {
            const selected = categorySelect.selectedOptions[0];
            if (selected.hidden) {
                categorySelect.value = '';
            }
        }
    };

    kindSelect.addEventListener('change', refresh);
    refresh();
})();
</script>
<?php require __DIR__ . '/partials/footer.php'; ?>
