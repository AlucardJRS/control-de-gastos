<?php
declare(strict_types=1);

final class UserRepository
{
    public function all(): array
    {
        $stmt = db()->query('SELECT id, name, email, role, mfa_enabled, is_active, created_at FROM users ORDER BY created_at DESC');
        return $stmt->fetchAll();
    }

    public function findById(int $id): ?array
    {
        $stmt = db()->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function create(string $name, string $email, string $password, string $role): void
    {
        $hash = password_hash(
            $password,
            app_config('security.password_algo'),
            app_config('security.password_options')
        );

        $stmt = db()->prepare(
            'INSERT INTO users (name, email, password_hash, role, mfa_enabled, is_active, created_at, updated_at)
             VALUES (:name, :email, :hash, :role, 0, 1, NOW(), NOW())'
        );
        $stmt->execute([
            'name' => $name,
            'email' => mb_strtolower($email),
            'hash' => $hash,
            'role' => $role,
        ]);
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
}
