<?php
declare(strict_types=1);

final class Role
{
    public const GUEST = 'guest';
    public const EDITOR = 'editor';
    public const ADMIN = 'admin';

    public static function all(): array
    {
        return [self::GUEST, self::EDITOR, self::ADMIN];
    }

    public static function label(string $role): string
    {
        return match ($role) {
            self::GUEST => 'Solo lectura',
            self::EDITOR => 'Editor',
            self::ADMIN => 'Administrador',
            default => 'Desconocido',
        };
    }

    public static function can(string $role, string $permission): bool
    {
        $matrix = [
            self::GUEST => [
                'dashboard.view',
                'transactions.view',
                'stats.view',
            ],
            self::EDITOR => [
                'dashboard.view',
                'transactions.view',
                'transactions.write',
                'stats.view',
                'bank.import',
                'budgets.manage',
                'recurring.manage',
            ],
            self::ADMIN => [
                'dashboard.view',
                'transactions.view',
                'transactions.write',
                'stats.view',
                'bank.import',
                'budgets.manage',
                'recurring.manage',
                'categories.manage',
                'users.manage',
                'admin.view',
            ],
        ];

        return in_array($permission, $matrix[$role] ?? [], true);
    }
}
