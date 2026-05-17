<?php
declare(strict_types=1);

final class RecurringRepository
{
    public function create(array $payload): void
    {
        $description = trim((string) ($payload['description'] ?? ''));
        $merchant = trim((string) ($payload['merchant'] ?? ''));

        $stmt = db()->prepare(
            'INSERT INTO recurring_transactions (
                user_id,
                category_id,
                kind,
                amount,
                day_of_month,
                start_date,
                end_date,
                description_enc,
                merchant_enc,
                last_generated_on,
                is_active,
                created_at,
                updated_at
            ) VALUES (
                :user_id,
                :category_id,
                :kind,
                :amount,
                :day_of_month,
                :start_date,
                :end_date,
                :description_enc,
                :merchant_enc,
                NULL,
                1,
                NOW(),
                NOW()
            )'
        );

        $stmt->execute([
            'user_id' => (int) $payload['user_id'],
            'category_id' => (int) $payload['category_id'],
            'kind' => (string) $payload['kind'],
            'amount' => (float) $payload['amount'],
            'day_of_month' => (int) $payload['day_of_month'],
            'start_date' => (string) $payload['start_date'],
            'end_date' => $payload['end_date'] ?: null,
            'description_enc' => $description === '' ? null : encryption()->encrypt($description),
            'merchant_enc' => $merchant === '' ? null : encryption()->encrypt($merchant),
        ]);
    }

    public function allForUser(int $viewerUserId, bool $isAdmin): array
    {
        $sql = 'SELECT r.*, c.name AS category_name, c.category_group, u.name AS owner_name
                FROM recurring_transactions r
                INNER JOIN categories c ON c.id = r.category_id
                INNER JOIN users u ON u.id = r.user_id';
        $params = [];

        if (!$isAdmin) {
            $sql .= ' WHERE r.user_id = :user_id';
            $params['user_id'] = $viewerUserId;
        }

        $sql .= ' ORDER BY r.is_active DESC, r.id DESC';

        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        foreach ($rows as &$row) {
            $row['description'] = encryption()->decrypt($row['description_enc']);
            $row['merchant'] = encryption()->decrypt($row['merchant_enc']);
        }

        return $rows;
    }

    public function find(int $id): ?array
    {
        $stmt = db()->prepare('SELECT * FROM recurring_transactions WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $row['description'] = encryption()->decrypt($row['description_enc']);
        $row['merchant'] = encryption()->decrypt($row['merchant_enc']);
        return $row;
    }

    public function activeRules(): array
    {
        $stmt = db()->query(
            'SELECT * FROM recurring_transactions
             WHERE is_active = 1
             ORDER BY id ASC'
        );
        return $stmt->fetchAll();
    }

    public function toggle(int $id, bool $active): void
    {
        $stmt = db()->prepare(
            'UPDATE recurring_transactions
             SET is_active = :active, updated_at = NOW()
             WHERE id = :id'
        );
        $stmt->execute([
            'id' => $id,
            'active' => $active ? 1 : 0,
        ]);
    }

    public function updateLastGenerated(int $id, string $date): void
    {
        $stmt = db()->prepare(
            'UPDATE recurring_transactions
             SET last_generated_on = :last_generated_on, updated_at = NOW()
             WHERE id = :id'
        );
        $stmt->execute([
            'id' => $id,
            'last_generated_on' => $date,
        ]);
    }
}
