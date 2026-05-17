<?php
declare(strict_types=1);

final class UserRepository
{
    public function all(): array
    {
        $stmt = db()->query('SELECT id, name, email, role, mfa_enabled, must_change_password, is_active, created_at FROM users ORDER BY created_at DESC');
        return $stmt->fetchAll();
    }

    public function findById(int $id): ?array
    {
        $stmt = db()->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function create(
        string $name,
        string $email,
        string $password,
        string $role,
        bool $mustChangePassword = true
    ): void
    {
        $hash = password_hash(
            $password,
            app_config('security.password_algo'),
            app_config('security.password_options')
        );

        $stmt = db()->prepare(
            'INSERT INTO users (name, email, password_hash, role, mfa_enabled, must_change_password, is_active, created_at, updated_at)
             VALUES (:name, :email, :hash, :role, 0, :must_change_password, 1, NOW(), NOW())'
        );
        $stmt->execute([
            'name' => $name,
            'email' => mb_strtolower($email),
            'hash' => $hash,
            'role' => $role,
            'must_change_password' => $mustChangePassword ? 1 : 0,
        ]);
    }

    public function findByEmail(string $email): ?array
    {
        $stmt = db()->prepare('SELECT * FROM users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => mb_strtolower($email)]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function updateRoleStatus(int $id, string $role, bool $active): void
    {
        $stmt = db()->prepare(
            'UPDATE users SET role = :role, is_active = :active, updated_at = NOW() WHERE id = :id'
        );
        $stmt->execute([
            'id' => $id,
            'role' => $role,
            'active' => $active ? 1 : 0,
        ]);
    }

    public function updateMfa(int $id, ?string $secret, bool $enabled): void
    {
        $stmt = db()->prepare(
            'UPDATE users SET mfa_secret = :secret, mfa_enabled = :enabled, updated_at = NOW() WHERE id = :id'
        );
        $stmt->execute([
            'id' => $id,
            'secret' => $secret,
            'enabled' => $enabled ? 1 : 0,
        ]);
    }

    public function updatePassword(int $id, string $newPassword, bool $forceChange): void
    {
        // forceChange=true is used for temporary passwords assigned by admin/reset flows.
        $hash = password_hash(
            $newPassword,
            app_config('security.password_algo'),
            app_config('security.password_options')
        );

        $stmt = db()->prepare(
            'UPDATE users
             SET password_hash = :hash, must_change_password = :must_change_password, updated_at = NOW()
             WHERE id = :id'
        );
        $stmt->execute([
            'id' => $id,
            'hash' => $hash,
            'must_change_password' => $forceChange ? 1 : 0,
        ]);
    }

    public function ensureTestAdmin(string $email, string $name, string $temporaryPassword): array
    {
        // Convenience seeding helper used by setup and admin panel.
        $existing = $this->findByEmail($email);
        if ($existing !== null) {
            return ['created' => false, 'user_id' => (int) $existing['id']];
        }

        $this->create($name, $email, $temporaryPassword, Role::ADMIN, true);
        $created = $this->findByEmail($email);

        return [
            'created' => true,
            'user_id' => $created ? (int) $created['id'] : null,
        ];
    }
}
