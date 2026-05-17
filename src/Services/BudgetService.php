<?php
declare(strict_types=1);

final class BudgetService
{
    public function monthlyStatus(string $monthKey): array
    {
        $stmt = db()->prepare(
            "SELECT
                c.id AS category_id,
                c.name AS category_name,
                c.category_group,
                c.color,
                COALESCE(b.amount, 0) AS budget_amount,
                COALESCE(SUM(
                    CASE
                        WHEN t.kind = 'expense' AND DATE_FORMAT(t.occurred_on, '%Y-%m') = :month_key THEN t.amount
                        ELSE 0
                    END
                ), 0) AS spent_amount
            FROM categories c
            LEFT JOIN budgets b
                ON b.category_id = c.id
                AND b.month_key = :month_key_b
            LEFT JOIN transactions t
                ON t.category_id = c.id
            WHERE c.transaction_kind = 'expense' AND c.is_active = 1
            GROUP BY c.id, c.name, c.category_group, c.color, b.amount
            ORDER BY c.category_group, c.name"
        );
        $stmt->execute([
            'month_key' => $monthKey,
            'month_key_b' => $monthKey,
        ]);

        $rows = $stmt->fetchAll();
        $result = [];
        foreach ($rows as $row) {
            $budget = (float) $row['budget_amount'];
            $spent = (float) $row['spent_amount'];
            $percent = $budget > 0 ? ($spent / $budget) * 100 : 0.0;
            $status = 'no_budget';

            if ($budget > 0 && $percent >= 100) {
                $status = 'over';
            } elseif ($budget > 0 && $percent >= 80) {
                $status = 'warning';
            } elseif ($budget > 0) {
                $status = 'ok';
            }

            $row['budget_amount'] = $budget;
            $row['spent_amount'] = $spent;
            $row['percent'] = $percent;
            $row['status'] = $status;
            $result[] = $row;
        }

        return $result;
    }

    public function alerts(string $monthKey): array
    {
        $alerts = [];
        foreach ($this->monthlyStatus($monthKey) as $row) {
            if ($row['status'] === 'warning' || $row['status'] === 'over') {
                $alerts[] = $row;
            }
        }
        return $alerts;
    }
}
