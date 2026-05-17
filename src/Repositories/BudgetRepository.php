<?php
declare(strict_types=1);

final class BudgetRepository
{
    public function upsert(int $categoryId, string $monthKey, float $amount, int $updatedBy): void
    {
        $stmt = db()->prepare(
            'INSERT INTO budgets (category_id, month_key, amount, updated_by, created_at, updated_at)
             VALUES (:category_id, :month_key, :amount, :updated_by, NOW(), NOW())
             ON DUPLICATE KEY UPDATE amount = VALUES(amount), updated_by = VALUES(updated_by), updated_at = NOW()'
        );
        $stmt->execute([
            'category_id' => $categoryId,
            'month_key' => $monthKey,
            'amount' => $amount,
            'updated_by' => $updatedBy,
        ]);
    }

    public function deleteByCategoryMonth(int $categoryId, string $monthKey): void
    {
        $stmt = db()->prepare('DELETE FROM budgets WHERE category_id = :category_id AND month_key = :month_key');
        $stmt->execute([
            'category_id' => $categoryId,
            'month_key' => $monthKey,
        ]);
    }

    public function listMonth(string $monthKey): array
    {
        $stmt = db()->prepare(
            'SELECT b.id, b.category_id, b.month_key, b.amount, b.updated_by, b.updated_at,
                    c.name AS category_name, c.category_group, c.color
             FROM budgets b
             INNER JOIN categories c ON c.id = b.category_id
             WHERE b.month_key = :month_key
             ORDER BY c.category_group, c.name'
        );
        $stmt->execute(['month_key' => $monthKey]);
        return $stmt->fetchAll();
    }

    public function findByCategoryMonth(int $categoryId, string $monthKey): ?array
    {
        $stmt = db()->prepare(
            'SELECT * FROM budgets WHERE category_id = :category_id AND month_key = :month_key LIMIT 1'
        );
        $stmt->execute([
            'category_id' => $categoryId,
            'month_key' => $monthKey,
        ]);
        $row = $stmt->fetch();
        return $row ?: null;
    }
}
