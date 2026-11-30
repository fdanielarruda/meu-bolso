<?php

namespace App\Services\StatementImport;

use App\Models\Transaction;
use Illuminate\Support\Collection;

/**
 * Pairs installment lines read from a statement with installments that
 * already exist in the system. Installments are created for every future
 * month when the first one is imported, so a later statement's "Parcela 2/2"
 * must reuse the existing transaction instead of creating a new purchase.
 */
class InstallmentMatcher
{
    private const MAX_AMOUNT_DIFFERENCE = 1.0;

    /**
     * Groups installments into purchase units. Shares of the same installment
     * split between people (same split_group_id) are one unit, summed together.
     *
     * @param  Collection<int, Transaction>  $transactions
     * @return Collection<int, array<string, mixed>>
     */
    public function units(Collection $transactions): Collection
    {
        return $transactions
            ->groupBy(fn (Transaction $t) => $t->split_group_id ?: 'single-'.$t->id)
            ->map(function (Collection $group) {
                $first = $group->first();

                return [
                    'id' => $first->id,
                    'ids' => $group->pluck('id')->all(),
                    'description' => $first->description,
                    'amount' => number_format((float) $group->sum(fn ($t) => (float) $t->amount), 2, '.', ''),
                    'date' => $first->date->toDateString(),
                    'invoice_month' => $first->creditCardInvoice?->reference_month?->format('Y-m'),
                    'accounts' => $group->map(fn ($t) => $t->account?->name)->filter()->unique()->values()->all(),
                    'installment_number' => $first->installment_number,
                    'installment_total' => $first->installment_total,
                ];
            })
            ->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $candidates  units from units()
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>|null> matched unit per item index
     */
    public function match(Collection $candidates, array $items, ?string $targetMonth = null): array
    {
        $available = $candidates->keyBy('id');
        $matches = [];

        foreach ($items as $index => $item) {
            $matches[$index] = null;

            if (empty($item['installment_total']) || empty($item['installment_number'])) {
                continue;
            }

            $best = null;
            $bestScore = 0;

            foreach ($available as $transaction) {
                // Same installment of the same plan: number and total must match.
                if ((int) $transaction['installment_total'] !== (int) $item['installment_total']
                    || (int) $transaction['installment_number'] !== (int) $item['installment_number']) {
                    continue;
                }

                // The value decides: it must be within R$ 1.00. The name only
                // breaks ties between installments with a similar value.
                $difference = abs((float) $transaction['amount'] - (float) $item['amount']);

                if ($difference > self::MAX_AMOUNT_DIFFERENCE) {
                    continue;
                }

                $score = (1 - $difference / (self::MAX_AMOUNT_DIFFERENCE + 0.01)) * 100
                    + ($this->sameDescription($transaction['description'], $item['description']) ? 1 : 0)
                    + ($targetMonth && ($transaction['invoice_month'] ?? null) === $targetMonth ? 0.5 : 0);

                if ($score > $bestScore) {
                    $best = $transaction;
                    $bestScore = $score;
                }
            }

            if ($best) {
                $matches[$index] = $best;
                $available->forget($best['id']);
            }
        }

        return $matches;
    }

    private function sameDescription(string $a, string $b): bool
    {
        $a = $this->normalize($a);
        $b = $this->normalize($b);

        if ($a === '' || $b === '') {
            return false;
        }

        return $a === $b || str_contains($a, $b) || str_contains($b, $a);
    }

    private function normalize(string $value): string
    {
        $value = preg_replace('/\b\d{1,2}\s*\/\s*\d{1,2}\b/', '', mb_strtolower($value));

        return preg_replace('/[^a-z0-9]/', '', \Illuminate\Support\Str::ascii($value));
    }
}
