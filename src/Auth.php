<?php
declare(strict_types=1);

final class Auth
{
    public function check(): bool
    {
        return isset($_SESSION['user']) && is_array($_SESSION['user']);
    }

    public function user(): ?array
    {
        if (!$this->check()) {
            return null;
        }

        return $_SESSION['user'];
    }

    public function requireLogin(): array
    {
        $user = $this->user();
        if ($user === null) {
            flash('error', 'Debes iniciar sesion.');
            redirect('login.php');
        }

        // Hard gate: users with temporary password can only access password-change and logout.
        $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        $allowedWhenForced = ['force_password.php', 'logout.php'];
        if (
            !empty($user['must_change_password']) &&
            !in_array($script, $allowedWhenForced, true)
        ) {
            flash('error', 'Debes cambiar la contrasena temporal antes de continuar.');
            redirect('force_password.php');
        }

        return $user;
    }

    public function requirePermission(string $permission): array
    {
        $user = $this->requireLogin();
        if (!Role::can($user['role'], $permission)) {
            flash('error', 'No tienes permisos para esta accion.');
            redirect('dashboard.php');
        }

        return $user;
    }

    public function attempt(string $email, string $password, ?string $totpCode = null): array
    {
        $email = mb_strtolower(trim($email));
        if ($this->isRateLimited($email)) {
            return ['ok' => false, 'message' => 'Demasiados intentos. Espera 15 minutos.'];
        }

        $stmt = db()->prepare('SELECT * FROM users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();

        if (!$user || (int) $user['is_active'] !== 1) {
            $this->registerFailedAttempt($email);
            return ['ok' => false, 'message' => 'Credenciales invalidas.'];
        }

        if (!password_verify($password, $user['password_hash'])) {
            $this->registerFailedAttempt($email);
            return ['ok' => false, 'message' => 'Credenciales invalidas.'];
        }

        if ((int) $user['mfa_enabled'] === 1) {
            $secret = encryption()->decrypt($user['mfa_secret']);
            if ($secret === '' || !Totp::verifyCode($secret, (string) $totpCode)) {
                $this->registerFailedAttempt($email);
                return ['ok' => false, 'message' => 'Codigo MFA invalido.'];
            }
        }

        if (password_needs_rehash(
            $user['password_hash'],
            app_config('security.password_algo'),
            app_config('security.password_options')
        )) {
            $newHash = password_hash(
                $password,
                app_config('security.password_algo'),
                app_config('security.password_options')
            );
            $update = db()->prepare('UPDATE users SET password_hash = :hash, updated_at = NOW() WHERE id = :id');
            $update->execute(['hash' => $newHash, 'id' => $user['id']]);
        }

        $this->clearFailedAttempts($email);
        $this->login($user);
        $this->audit((int) $user['id'], 'auth.login', ['email' => $email]);

        return ['ok' => true, 'message' => null];
    }

    public function logout(): void
    {
        $current = $this->user();
        if ($current !== null) {
            $this->audit((int) $current['id'], 'auth.logout', []);
        }

        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                (bool) $params['secure'],
                (bool) $params['httponly']
            );
        }

        session_destroy();
    }

    private function login(array $user): void
    {
        session_regenerate_id(true);
        // Keep only the minimum identity/authorization fields in session.
        $_SESSION['user'] = [
            'id' => (int) $user['id'],
            'name' => $user['name'],
            'email' => $user['email'],
            'role' => $user['role'],
            'mfa_enabled' => (int) $user['mfa_enabled'] === 1,
            'must_change_password' => (int) ($user['must_change_password'] ?? 0) === 1,
        ];
    }

    private function isRateLimited(string $email): bool
    {
        $stmt = db()->prepare(
            'SELECT COUNT(*) FROM login_attempts
             WHERE email = :email AND ip_address = :ip AND attempted_at >= (NOW() - INTERVAL 15 MINUTE)'
        );
        $stmt->execute([
            'email' => $email,
            'ip' => $this->ipAddress(),
        ]);

        return (int) $stmt->fetchColumn() >= 5;
    }

    private function registerFailedAttempt(string $email): void
    {
        $stmt = db()->prepare(
            'INSERT INTO login_attempts (email, ip_address, attempted_at) VALUES (:email, :ip, NOW())'
        );
        $stmt->execute([
            'email' => $email,
            'ip' => $this->ipAddress(),
        ]);
    }

    private function clearFailedAttempts(string $email): void
    {
        $stmt = db()->prepare('DELETE FROM login_attempts WHERE email = :email AND ip_address = :ip');
        $stmt->execute([
            'email' => $email,
            'ip' => $this->ipAddress(),
        ]);
    }

    private function ipAddress(): string
    {
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }

    private function audit(int $userId, string $action, array $meta): void
    {
        $stmt = db()->prepare(
            'INSERT INTO audit_logs (user_id, action, ip_address, user_agent, meta_json, created_at)
             VALUES (:user_id, :action, :ip, :ua, :meta, NOW())'
        );
        $stmt->execute([
            'user_id' => $userId,
            'action' => $action,
            'ip' => $this->ipAddress(),
            'ua' => substr($_SERVER['HTTP_USER_AGENT'] ?? 'unknown', 0, 255),
            'meta' => json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
    }
}
