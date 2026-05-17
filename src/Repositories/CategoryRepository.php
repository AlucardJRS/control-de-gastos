<?php
declare(strict_types=1);

final class CategoryRepository
{
    public function all(bool $onlyActive = true): array
    {
        if ($onlyActive) {
            $stmt = db()->query('SELECT * FROM categories WHERE is_active = 1 ORDER BY transaction_kind, category_group, name');
            return $stmt->fetchAll();
        }

        $stmt = db()->query('SELECT * FROM categories ORDER BY transaction_kind, category_group, name');
        return $stmt->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = db()->prepare('SELECT * FROM categories WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function create(string $name, string $group, string $kind, string $color): void
    {
        $stmt = db()->prepare(
            'INSERT INTO categories (name, category_group, transaction_kind, color, is_active, created_at, updated_at)
             VALUES (:name, :group_name, :kind, :color, 1, NOW(), NOW())'
        );
        $stmt->execute([
            'name' => $name,
            'group_name' => $group,
            'kind' => $kind,
            'color' => $color,
        ]);
    }

    public function updateStatus(int $id, bool $active): void
    {
        $stmt = db()->prepare('UPDATE categories SET is_active = :active, updated_at = NOW() WHERE id = :id');
        $stmt->execute([
            'id' => $id,
            'active' => $active ? 1 : 0,
        ]);
    }
}
