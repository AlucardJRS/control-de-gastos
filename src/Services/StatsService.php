<?php
declare(strict_types=1);

final class StatsService
{
    public function summary(array $filters): array
    {
        [$where, $params] = $this->buildWhere($filters);

        $stmt = db()->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN t.kind = 'income' THEN t.amount ELSE 0 END),0) AS income_total,
                COALESCE(SUM(CASE WHEN t.kind = 'expense' THEN t.amount ELSE 0 END),0) AS expense_total
             FROM transactions t
             INNER JOIN categories c ON c.id = t.category_id
             WHERE {$where}"
        );
        $stmt->execute($params);
        $row = $stmt->fetch() ?: ['income_total' => 0, 'expense_total' => 0];

        return [
            'income_total' => (float) $row['income_total'],
            'expense_total' => (float) $row['expense_total'],
            'net' => (float) $row['income_total'] - (float) $row['expense_total'],
        ];
    }

    public function byGroup(array $filters): array
    {
        [$where, $params] = $this->buildWhere($filters);

        $stmt = db()->prepare(
            "SELECT c.category_group, t.kind, COALESCE(SUM(t.amount),0) AS total
             FROM transactions t
             INNER JOIN categories c ON c.id = t.category_id
             WHERE {$where}
             GROUP BY c.category_group, t.kind
             ORDER BY total DESC"
        );
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    public function topCategories(array $filters, int $limit = 10): array
    {
        [$where, $params] = $this->buildWhere($filters);

        $stmt = db()->prepare(
            "SELECT c.name, c.category_group, t.kind, COALESCE(SUM(t.amount),0) AS total
             FROM transactions t
             INNER JOIN categories c ON c.id = t.category_id
             WHERE {$where}
             GROUP BY c.id, c.name, c.category_group, t.kind
             ORDER BY total DESC
             LIMIT {$limit}"
        );
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    public function monthlySeries(array $filters, int $months = 8): array
    {
        $from = date('Y-m-01', strtotime("-" . max(1, $months - 1) . " months"));
        $to = date('Y-m-t');

        if (!empty($filters['from'])) {
            $from = $filters['from'];
        }
        if (!empty($filters['to'])) {
            $to = $filters['to'];
        }

        $localFilters = $filters;
        $localFilters['from'] = $from;
        $localFilters['to'] = $to;

        [$where, $params] = $this->buildWhere($localFilters);

        $stmt = db()->prepare(
            "SELECT DATE_FORMAT(t.occurred_on, '%Y-%m') AS month_key,
                    COALESCE(SUM(CASE WHEN t.kind = 'income' THEN t.amount ELSE 0 END),0) AS income_total,
                    COALESCE(SUM(CASE WHEN t.kind = 'expense' THEN t.amount ELSE 0 END),0) AS expense_total
             FROM transactions t
             INNER JOIN categories c ON c.id = t.category_id
             WHERE {$where}
             GROUP BY month_key
             ORDER BY month_key ASC"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    private function buildWhere(array $filters): array
    {
        $where = '1=1';
        $params = [];

        if (!empty($filters['kind'])) {
            $where .= ' AND t.kind = :kind';
            $params['kind'] = $filters['kind'];
        }
        if (!empty($filters['group'])) {
            $where .= ' AND c.category_group = :group_name';
            $params['group_name'] = $filters['group'];
        }
        if (!empty($filters['from'])) {
            $where .= ' AND t.occurred_on >= :from_date';
            $params['from_date'] = $filters['from'];
        }
        if (!empty($filters['to'])) {
            $where .= ' AND t.occurred_on <= :to_date';
            $params['to_date'] = $filters['to'];
        }
        if (!empty($filters['category_id'])) {
            $where .= ' AND t.category_id = :category_id';
            $params['category_id'] = (int) $filters['category_id'];
        }
        if (!empty($filters['source'])) {
            $where .= ' AND t.source = :source';
            $params['source'] = $filters['source'];
        }

        return [$where, $params];
    }
}
