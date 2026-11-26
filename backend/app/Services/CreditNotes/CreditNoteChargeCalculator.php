<?php

namespace App\Services\CreditNotes;

use Illuminate\Validation\ValidationException;

/**
 * Commercial deduction charges entered when a credit note is completed.
 * They reduce the amount credited to the dealer. They do not change item
 * quantities, rates, discounts, or GST.
 */
final class CreditNoteChargeCalculator
{
    /**
     * @param  list<array<string, mixed>>|array<int|string, mixed>  $rows
     * @return array{charges: list<array{particulars: string, amount: float}>, total: float, net: float}
     */
    public function normalize(float $originalAmount, array $rows): array
    {
        $original = round($originalAmount, 2);
        $errors = [];
        $charges = [];

        foreach (array_values($rows) as $index => $row) {
            if (! is_array($row)) {
                $errors["charges.{$index}"] = 'Each charge must include a name and an amount.';

                continue;
            }

            $name = trim((string) ($row['particulars'] ?? ''));
            $rawAmount = $row['amount'] ?? null;
            $rowErrors = false;

            if ($name === '') {
                $errors["charges.{$index}.particulars"] = 'Enter the charge name.';
                $rowErrors = true;
            } elseif (mb_strlen($name) > 255) {
                $errors["charges.{$index}.particulars"] = 'Charge name must be 255 characters or fewer.';
                $rowErrors = true;
            }

            if ($rawAmount === null || $rawAmount === '' || ! is_numeric($rawAmount)) {
                $errors["charges.{$index}.amount"] = 'Enter the charge amount.';
                $rowErrors = true;
            } elseif ($this->hasTooManyDecimals($rawAmount)) {
                $errors["charges.{$index}.amount"] = 'Charge amount must have at most two decimal places.';
                $rowErrors = true;
            } else {
                $amount = round((float) $rawAmount, 2);
                if ($amount <= 0) {
                    $errors["charges.{$index}.amount"] = 'Charge amount must be greater than zero.';
                    $rowErrors = true;
                }
            }

            if ($rowErrors) {
                continue;
            }

            $charges[] = [
                'particulars' => $name,
                'amount' => round((float) $rawAmount, 2),
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $total = round(array_sum(array_column($charges, 'amount')), 2);
        $net = round($original - $total, 2);

        if ($total - $original > 0.001 || $net < -0.001) {
            throw ValidationException::withMessages([
                'charges' => 'Total deduction charges cannot exceed the original Credit Note amount.',
            ]);
        }

        return [
            'charges' => $charges,
            'total' => $total,
            'net' => $net,
        ];
    }

    private function hasTooManyDecimals(mixed $amount): bool
    {
        $text = trim((string) $amount);

        return preg_match('/\.\d{3,}$/', $text) === 1;
    }
}
