<?php
declare(strict_types=1);

final class BankSyncService
{
    public function mapCategoryIdByKeywords(string $description, array $categories): ?int
    {
        $text = mb_strtolower($description);
        $keywordMap = [
            'hipoteca' => 'Prestamo',
            'prestamo' => 'Prestamo',
            'alquiler' => 'Vivienda',
            'supermercado' => 'Alimentacion',
            'gasolina' => 'Transporte',
            'nomina' => 'Nomina',
            'bizum' => 'Transferencias',
            'luz' => 'Suministros',
            'agua' => 'Suministros',
            'internet' => 'Suministros',
            'movil' => 'Suministros',
            'seguro' => 'Seguros',
        ];

        $targetName = null;
        foreach ($keywordMap as $keyword => $name) {
            if (str_contains($text, $keyword)) {
                $targetName = $name;
                break;
            }
        }

        if ($targetName === null) {
            return null;
        }

        foreach ($categories as $category) {
            if (mb_strtolower($category['name']) === mb_strtolower($targetName)) {
                return (int) $category['id'];
            }
        }

        return null;
    }

    public function normalizePayload(string $json): array
    {
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            throw new InvalidArgumentException('JSON invalido');
        }

        $items = [];
        foreach ($decoded as $row) {
            if (!is_array($row)) {
                continue;
            }

            $items[] = [
                'external_id' => (string) ($row['id'] ?? ''),
                'date' => (string) ($row['date'] ?? ''),
                'amount' => (float) ($row['amount'] ?? 0),
                'description' => (string) ($row['description'] ?? ''),
                'merchant' => (string) ($row['merchant'] ?? ''),
            ];
        }

        return $items;
    }
}
