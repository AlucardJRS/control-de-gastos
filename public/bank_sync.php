<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$auth = new Auth();
$user = $auth->requirePermission('bank.import');

$categoryRepo = new CategoryRepository();
$transactionRepo = new TransactionRepository();
$bankService = new BankSyncService();

$error = null;
$info = null;

if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'register_connection') {
        $provider = trim((string) ($_POST['provider'] ?? ''));
        if ($provider === '') {
            $error = 'Indica el nombre del banco.';
        } else {
            $stmt = db()->prepare(
                'INSERT INTO bank_connections (user_id, provider, status, created_at, updated_at)
                 VALUES (:user_id, :provider, :status, NOW(), NOW())
                 ON DUPLICATE KEY UPDATE status = VALUES(status), updated_at = NOW()'
            );
            $stmt->execute([
                'user_id' => (int) $user['id'],
                'provider' => $provider,
                'status' => 'pending',
            ]);
            audit_log((int) $user['id'], 'bank.connection.register', ['provider' => $provider]);
            flash('success', 'Conexion guardada como pendiente. Cuando tengas credenciales PSD2/API, la activamos.');
            redirect('bank_sync.php');
        }
    }

    if ($action === 'import_json') {
        $payload = (string) ($_POST['payload_json'] ?? '');
        if (trim($payload) === '') {
            $error = 'Pega un JSON valido.';
        } else {
            try {
                $items = $bankService->normalizePayload($payload);
                $categories = $categoryRepo->all(true);
                $imported = 0;
                $skipped = 0;

                foreach ($items as $item) {
                    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $item['date'])) {
                        $skipped++;
                        continue;
                    }

                    $rawAmount = (float) $item['amount'];
                    if ($rawAmount === 0.0) {
                        $skipped++;
                        continue;
                    }

                    $kind = $rawAmount >= 0 ? 'income' : 'expense';
                    $amount = abs($rawAmount);

                    $categoryId = $bankService->mapCategoryIdByKeywords($item['description'] . ' ' . $item['merchant'], $categories);
                    if ($categoryId === null) {
                        foreach ($categories as $category) {
                            if ($category['transaction_kind'] === $kind) {
                                $categoryId = (int) $category['id'];
                                break;
                            }
                        }
                    }

                    if ($categoryId === null) {
                        $skipped++;
                        continue;
                    }

                    try {
                        $transactionRepo->create([
                            'user_id' => $user['id'],
                            'category_id' => $categoryId,
                            'kind' => $kind,
                            'amount' => $amount,
                            'occurred_on' => $item['date'],
                            'description' => $item['description'],
                            'merchant' => $item['merchant'],
                            'source' => 'bank_api',
                            'external_id' => $item['external_id'] !== '' ? $item['external_id'] : null,
                        ]);
                        $imported++;
                    } catch (Throwable $exception) {
                        $skipped++;
                    }
                }

                audit_log((int) $user['id'], 'bank.import.json', [
                    'imported' => $imported,
                    'skipped' => $skipped,
                ]);
                $info = "Importacion finalizada: {$imported} insertados, {$skipped} omitidos.";
            } catch (Throwable $exception) {
                $error = 'No se pudo procesar el JSON: ' . $exception->getMessage();
            }
        }
    }
}

$connectionsStmt = db()->prepare('SELECT provider, status, created_at, updated_at FROM bank_connections WHERE user_id = :user_id ORDER BY updated_at DESC');
$connectionsStmt->execute(['user_id' => $user['id']]);
$connections = $connectionsStmt->fetchAll();

$pageTitle = 'Banco y API';
$activeNav = 'bank';
require __DIR__ . '/partials/header.php';
?>
<?php if ($error !== null): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
<?php endif; ?>
<?php if ($info !== null): ?>
    <div class="alert alert-success"><?= e($info) ?></div>
<?php endif; ?>

<section class="card">
    <h1 class="section-title">Integracion bancaria (API)</h1>
    <p class="muted">
        Cuando completes los requisitos del banco (Open Banking / PSD2), aqui podras guardar proveedor y posteriormente tokens cifrados.
    </p>
    <form method="post" class="inline">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="register_connection">
        <div class="field">
            <label for="provider">Banco / proveedor</label>
            <input id="provider" name="provider" placeholder="Ej: BBVA, Santander, Plaid..." required>
        </div>
        <button class="btn btn-secondary" type="submit">Guardar como pendiente</button>
    </form>

    <div style="overflow:auto; margin-top:1rem;">
        <table>
            <thead>
            <tr>
                <th>Proveedor</th>
                <th>Estado</th>
                <th>Creada</th>
                <th>Actualizada</th>
            </tr>
            </thead>
            <tbody>
            <?php if ($connections === []): ?>
                <tr><td colspan="4" class="muted">Sin conexiones guardadas.</td></tr>
            <?php endif; ?>
            <?php foreach ($connections as $item): ?>
                <tr>
                    <td><?= e($item['provider']) ?></td>
                    <td><?= e($item['status']) ?></td>
                    <td><?= e($item['created_at']) ?></td>
                    <td><?= e($item['updated_at']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="card">
    <h2 class="section-title">Importacion manual estilo API (JSON)</h2>
    <p class="muted">
        Mientras no tengas el acceso oficial al banco, puedes simular la API pegando JSON.
    </p>
    <p class="muted">
        Formato: [{"id":"abc1","date":"2026-05-01","amount":-34.50,"description":"Supermercado","merchant":"Mercadona"}]
    </p>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="import_json">
        <div class="field">
            <label for="payload_json">JSON de movimientos</label>
            <textarea id="payload_json" name="payload_json" placeholder='[{"id":"abc1","date":"2026-05-01","amount":-34.50,"description":"Supermercado","merchant":"Mercadona"}]'></textarea>
        </div>
        <button class="btn btn-primary" type="submit">Importar y autocategorizar</button>
    </form>
</section>

<section class="card">
    <h2 class="section-title">Checklist real para API bancaria</h2>
    <ul>
        <li>Solicitar acceso developer/open banking en tu banco (AISP/PSD2).</li>
        <li>Registrar URL de callback HTTPS en tu hosting.</li>
        <li>Implementar OAuth2 + rotacion segura de tokens cifrados en DB.</li>
        <li>Programar sincronizacion diaria y reglas de reconciliacion.</li>
        <li>Configurar monitorizacion de seguridad y alertas de acceso.</li>
    </ul>
</section>
<?php require __DIR__ . '/partials/footer.php'; ?>
