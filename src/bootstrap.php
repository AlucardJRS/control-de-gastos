<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

require_once BASE_PATH . '/src/Env.php';
Env::load(BASE_PATH . '/.env');

$GLOBALS['appConfig'] = require BASE_PATH . '/config/app.php';

require_once BASE_PATH . '/src/Database.php';
require_once BASE_PATH . '/src/Csrf.php';
require_once BASE_PATH . '/src/Role.php';
require_once BASE_PATH . '/src/Encryption.php';
require_once BASE_PATH . '/src/Totp.php';
require_once BASE_PATH . '/src/helpers.php';
require_once BASE_PATH . '/src/Auth.php';
require_once BASE_PATH . '/src/Repositories/UserRepository.php';
require_once BASE_PATH . '/src/Repositories/CategoryRepository.php';
require_once BASE_PATH . '/src/Repositories/TransactionRepository.php';
require_once BASE_PATH . '/src/Repositories/BudgetRepository.php';
require_once BASE_PATH . '/src/Repositories/RecurringRepository.php';
require_once BASE_PATH . '/src/Services/StatsService.php';
require_once BASE_PATH . '/src/Services/BudgetService.php';
require_once BASE_PATH . '/src/Services/PdfReportService.php';
require_once BASE_PATH . '/src/Services/BankSyncService.php';
require_once BASE_PATH . '/src/Services/RecurringService.php';

date_default_timezone_set((string) app_config('app.timezone', 'UTC'));

$encryptionKey = (string) app_config('security.encryption_key', '');
if ($encryptionKey === '' || str_contains($encryptionKey, 'REEMPLAZAR_POR_CLAVE_SEGURA')) {
    http_response_code(500);
    echo 'Config error: define ENCRYPTION_KEY in .env before using the application.';
    exit;
}

try {
    // Lightweight safety migration for running old DB snapshots in local environments.
    // We still keep explicit SQL migration files as the canonical upgrade path.
    $checkStmt = db()->query(
        "SELECT COUNT(*) AS total
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = 'users'
           AND COLUMN_NAME = 'must_change_password'"
    );
    $mustChangeColumnExists = (int) $checkStmt->fetchColumn() > 0;
    if (!$mustChangeColumnExists) {
        db()->exec(
            "ALTER TABLE users
             ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0
             AFTER mfa_enabled"
        );
    }
} catch (Throwable $exception) {
    // Ignore bootstrap migration issues; explicit SQL migrations remain available.
}

$debug = (bool) app_config('app.debug', false);
ini_set('display_errors', $debug ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', BASE_PATH . '/storage/logs/php-error.log');

$sessionName = (string) app_config('security.session_name', 'hogar_sid');
$secureCookie = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

session_name($sessionName);
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $secureCookie,
    'httponly' => true,
    'samesite' => 'Strict',
]);
ini_set('session.use_only_cookies', '1');
ini_set('session.use_strict_mode', '1');
ini_set('session.cookie_httponly', '1');
session_start();

if (!isset($_SESSION['_started'])) {
    session_regenerate_id(true);
    $_SESSION['_started'] = time();
}

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; base-uri 'self'; frame-ancestors 'none'; form-action 'self'");
