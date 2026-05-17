<?php
declare(strict_types=1);

final class TransactionRepository
{
    public function create(array $payload): void
    {
        $description = trim((string) ($payload['description'] ?? ''));
        $merchant = trim((string) ($payload['merchant'] ?? ''));

        $stmt = db()->prepare(
            'INSERT INTO transactions (
                user_id,
                category_id,
                kind,
                amount,
                occurred_on,
                description_enc,
                merchant_enc,
                source,
                external_id,
                created_at,
                updated_at
            ) VALUES (
                :user_id,
                :category_id,
                :kind,
                :amount,
                :occurred_on,
                :description_enc,
                :merchant_enc,
                :source,
                :external_id,
                NOW(),
                NOW()
            )'
        );

        $stmt->execute([
            'user_id' => (int) $payload['user_id'],
            'category_id' => (int) $payload['category_id'],
            'kind' => $payload['kind'],
            'amount' => (float) $payload['amount'],
            'occurred_on' => $payload['occurred_on'],
            'description_enc' => $description === '' ? null : encryption()->encrypt($description),
            'merchant_enc' => $merchant === '' ? null : encryption()->encrypt($merchant),
            'source' => $payload['source'] ?? 'manual',
            'external_id' => $payload['external_id'] ?? null,
        ]);
    }

    public function list(array $filters = [], int $limit = 250): array
    {
        $sql = 'SELECT
                    t.*,
                    c.name AS category_name,
                    c.category_group,
                    c.color,
                    u.name AS created_by
                FROM transactions t
                INNER JOIN categories c ON c.id = t.category_id
                INNER JOIN users u ON u.id = t.user_id
                WHERE 1=1';

        $params = [];
        if (!empty($filters['kind'])) {
            $sql .= ' AND t.kind = :kind';
            $params['kind'] = $filters['kind'];
        }
        if (!empty($filters['group'])) {
            $sql .= ' AND c.category_group = :group_name';
            $params['group_name'] = $filters['group'];
        }
        if (!empty($filters['source'])) {
            $sql .= ' AND t.source = :source';
            $params['source'] = $filters['source'];
        }
        if (!empty($filters['from'])) {
            $sql .= ' AND t.occurred_on >= :from_date';
            $params['from_date'] = $filters['from'];
        }
        if (!empty($filters['to'])) {
            $sql .= ' AND t.occurred_on <= :to_date';
            $params['to_date'] = $filters['to'];
        }
        if (!empty($filters['category_id'])) {
            $sql .= ' AND t.category_id = :category_id';
            $params['category_id'] = (int) $filters['category_id'];
        }

        $sql .= ' ORDER BY t.occurred_on DESC, t.id DESC LIMIT ' . (int) $limit;

        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        foreach ($rows as &$row) {
            $row['description'] = encryption()->decrypt($row['description_enc']);
            $row['merchant'] = encryption()->decrypt($row['merchant_enc']);
        }

        return $rows;
    }

    public function monthlyTotals(string $yearMonth): array
    {
        $stmt = db()->prepare(
            'SELECT kind, COALESCE(SUM(amount),0) AS total
             FROM transactions
             WHERE DATE_FORMAT(occurred_on, "%Y-%m") = :year_month
             GROUP BY kind'
        );
        $stmt->execute(['year_month' => $yearMonth]);

        $result = ['income' => 0.0, 'expense' => 0.0];
        foreach ($stmt->fetchAll() as $row) {
            $result[$row['kind']] = (float) $row['total'];
        }

        return $result;
    }

    public function latest(int $limit = 8): array
    {
        return $this->list([], $limit);
    }
}
