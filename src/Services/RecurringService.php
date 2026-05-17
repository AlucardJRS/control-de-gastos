<?php
declare(strict_types=1);

final class RecurringService
{
    private RecurringRepository $recurringRepo;
    private TransactionRepository $transactionRepo;

    public function __construct()
    {
        $this->recurringRepo = new RecurringRepository();
        $this->transactionRepo = new TransactionRepository();
    }

    public function generateDueTransactions(): int
    {
        $today = new DateTimeImmutable(date('Y-m-d'));
        $inserted = 0;

        foreach ($this->recurringRepo->activeRules() as $rule) {
            $day = max(1, min(31, (int) $rule['day_of_month']));
            $startDate = new DateTimeImmutable($rule['start_date']);
            $endDate = !empty($rule['end_date']) ? new DateTimeImmutable($rule['end_date']) : null;

            $cursor = $this->firstDueDate($startDate, $day);
            if (!empty($rule['last_generated_on'])) {
                $cursor = $this->nextMonthDue(new DateTimeImmutable($rule['last_generated_on']), $day);
            }

            $lastProcessed = null;
            while ($cursor <= $today && ($endDate === null || $cursor <= $endDate)) {
                $externalId = 'recurring:' . (int) $rule['id'] . ':' . $cursor->format('Y-m-d');

                try {
                    $this->transactionRepo->create([
                        'user_id' => (int) $rule['user_id'],
                        'category_id' => (int) $rule['category_id'],
                        'kind' => $rule['kind'],
                        'amount' => (float) $rule['amount'],
                        'occurred_on' => $cursor->format('Y-m-d'),
                        'description' => encryption()->decrypt($rule['description_enc']),
                        'merchant' => encryption()->decrypt($rule['merchant_enc']),
                        'source' => 'recurring',
                        'external_id' => $externalId,
                    ]);
                    $inserted++;
                } catch (Throwable $exception) {
                    // Ignore duplicates or intermittent insertion errors.
                }

                $lastProcessed = $cursor;
                $cursor = $this->nextMonthDue($cursor, $day);
            }

            if ($lastProcessed !== null) {
                $this->recurringRepo->updateLastGenerated((int) $rule['id'], $lastProcessed->format('Y-m-d'));
            }
        }

        return $inserted;
    }

    private function firstDueDate(DateTimeImmutable $startDate, int $day): DateTimeImmutable
    {
        $candidate = $this->dateForMonth((int) $startDate->format('Y'), (int) $startDate->format('m'), $day);
        if ($candidate < $startDate) {
            return $this->dateForMonth(
                (int) $startDate->modify('first day of next month')->format('Y'),
                (int) $startDate->modify('first day of next month')->format('m'),
                $day
            );
        }
        return $candidate;
    }

    private function nextMonthDue(DateTimeImmutable $from, int $day): DateTimeImmutable
    {
        $nextMonth = $from->modify('first day of next month');
        return $this->dateForMonth((int) $nextMonth->format('Y'), (int) $nextMonth->format('m'), $day);
    }

    private function dateForMonth(int $year, int $month, int $day): DateTimeImmutable
    {
        $monthStart = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));
        $lastDay = (int) $monthStart->format('t');
        $targetDay = min($day, $lastDay);
        return new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $targetDay));
    }
}
