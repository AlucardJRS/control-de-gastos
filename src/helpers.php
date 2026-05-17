<?php
declare(strict_types=1);

function app_config(string $key, mixed $default = null): mixed
{
    $config = $GLOBALS['appConfig'] ?? [];
    $segments = explode('.', $key);
    $value = $config;

    foreach ($segments as $segment) {
        if (!is_array($value) || !array_key_exists($segment, $value)) {
            return $default;
        }
        $value = $value[$segment];
    }

    return $value;
}

function db(): PDO
{
    return Database::connection(app_config('db', []));
}

function encryption(): Encryption
{
    static $instance = null;
    if ($instance instanceof Encryption) {
        return $instance;
    }

    $instance = new Encryption((string) app_config('security.encryption_key', ''));
    return $instance;
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = ''): string
{
    $base = rtrim((string) app_config('app.url', ''), '/');
    $path = ltrim($path, '/');
    if ($path === '') {
        return $base;
    }
    return $base . '/' . $path;
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

function flash(string $key, ?string $message = null): ?string
{
    if ($message !== null) {
        $_SESSION['_flash'][$key] = $message;
        return null;
    }

    if (!isset($_SESSION['_flash'][$key])) {
        return null;
    }

    $value = (string) $_SESSION['_flash'][$key];
    unset($_SESSION['_flash'][$key]);
    return $value;
}

function old(string $key, string $default = ''): string
{
    $value = $_SESSION['_old'][$key] ?? $default;
    return is_scalar($value) ? (string) $value : $default;
}

function remember_old(array $payload): void
{
    $_SESSION['_old'] = $payload;
}

function clear_old(): void
{
    unset($_SESSION['_old']);
}

function require_post(): void
{
    if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        http_response_code(405);
        echo 'Metodo no permitido';
        exit;
    }
}

function require_csrf(): void
{
    $token = $_POST['_csrf'] ?? null;
    if (!Csrf::validate(is_string($token) ? $token : null)) {
        http_response_code(419);
        echo 'Token CSRF invalido';
        exit;
    }
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(Csrf::token()) . '">';
}

function format_money(float $amount): string
{
    return number_format($amount, 2, ',', '.') . ' EUR';
}

function audit_log(?int $userId, string $action, array $meta = []): void
{
    $stmt = db()->prepare(
        'INSERT INTO audit_logs (user_id, action, ip_address, user_agent, meta_json, created_at)
         VALUES (:user_id, :action, :ip, :ua, :meta, NOW())'
    );

    $stmt->execute([
        'user_id' => $userId,
        'action' => $action,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
        'ua' => substr($_SERVER['HTTP_USER_AGENT'] ?? 'unknown', 0, 255),
        'meta' => json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ]);
}

function password_policy_requirements_text(): string
{
    return 'Minimo 12 caracteres, al menos 1 minuscula, 1 mayuscula, 1 numero y 2 caracteres especiales.';
}

function password_policy_validate(string $password): ?string
{
    // Centralized strong-password policy used in: setup, user creation, admin reset and forced change flow.
    if (strlen($password) < 12) {
        return 'La clave debe tener minimo 12 caracteres.';
    }

    if (!preg_match('/[a-z]/', $password)) {
        return 'La clave debe incluir al menos una letra minuscula.';
    }

    if (!preg_match('/[A-Z]/', $password)) {
        return 'La clave debe incluir al menos una letra mayuscula.';
    }

    if (!preg_match('/\d/', $password)) {
        return 'La clave debe incluir al menos un numero.';
    }

    // Any non-alphanumeric character counts as special (e.g. $ % @ # ! ...).
    $specialCount = preg_match_all('/[^A-Za-z0-9]/', $password);
    if ($specialCount === false || $specialCount < 2) {
        return 'La clave debe incluir al menos dos caracteres especiales.';
    }

    return null;
}
