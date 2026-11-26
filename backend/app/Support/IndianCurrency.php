<?php

namespace App\Support;

final class IndianCurrency
{
    public static function format(float|int|string|null $amount): string
    {
        $value = round((float) ($amount ?? 0), 2);
        $negative = $value < 0;
        $abs = abs($value);
        $paise = (int) round($abs * 100) % 100;
        $decimals = $paise === 0 ? 0 : 2;

        if ($decimals === 0) {
            $formatted = self::groupIndian((string) (int) round($abs));
        } else {
            $parts = explode('.', number_format($abs, 2, '.', ''));
            $formatted = self::groupIndian($parts[0]).'.'.($parts[1] ?? '00');
        }

        return ($negative ? '-' : '').'₹'.$formatted;
    }

    /**
     * Always show two decimal places (ledger statements).
     */
    public static function formatExact(float|int|string|null $amount): string
    {
        $value = round((float) ($amount ?? 0), 2);
        $negative = $value < 0;
        $abs = abs($value);
        $parts = explode('.', number_format($abs, 2, '.', ''));
        $formatted = self::groupIndian($parts[0]).'.'.($parts[1] ?? '00');

        return ($negative ? '-' : '').'₹'.$formatted;
    }

    /**
     * Format a signed ledger balance as amount + Dr/Cr.
     * Positive = Debit, negative = Credit.
     */
    public static function formatDrCr(float|int|string|null $signedAmount): string
    {
        $value = round((float) ($signedAmount ?? 0), 2);

        if ($value == 0.0) {
            return self::formatExact(0);
        }

        $side = $value < 0 ? 'Cr' : 'Dr';

        return self::formatExact(abs($value)).' '.$side;
    }

    private static function groupIndian(string $integer): string
    {
        $integer = ltrim($integer, '0');

        if ($integer === '') {
            return '0';
        }

        $length = strlen($integer);

        if ($length <= 3) {
            return $integer;
        }

        $lastThree = substr($integer, -3);
        $rest = substr($integer, 0, -3);
        $groupedRest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest) ?? $rest;

        return $groupedRest.','.$lastThree;
    }

    /**
     * Spell a rupee amount for printed accounting documents.
     * Uses the saved numeric value only; it does not round or recalculate it.
     */
    public static function inWords(float|int|string|null $amount): string
    {
        $value = round((float) ($amount ?? 0), 2);
        $negative = $value < 0;
        $abs = abs($value);
        $rupees = (int) floor($abs + 0.0000001);
        $paise = (int) round(($abs - $rupees) * 100);

        if ($paise === 100) {
            $rupees++;
            $paise = 0;
        }

        $text = 'Rupees '.self::integerInWords($rupees);
        if ($paise > 0) {
            $text .= ' and '.self::integerInWords($paise).' Paise';
        }
        $text .= ' Only';

        return $negative ? 'Minus '.$text : $text;
    }

    private static function integerInWords(int $number): string
    {
        if ($number === 0) {
            return 'Zero';
        }

        $parts = [];
        $crore = intdiv($number, 10000000);
        $number %= 10000000;
        $lakh = intdiv($number, 100000);
        $number %= 100000;
        $thousand = intdiv($number, 1000);
        $number %= 1000;

        if ($crore > 0) {
            $parts[] = self::belowThousand($crore).' Crore';
        }
        if ($lakh > 0) {
            $parts[] = self::belowThousand($lakh).' Lakh';
        }
        if ($thousand > 0) {
            $parts[] = self::belowThousand($thousand).' Thousand';
        }
        if ($number > 0) {
            $parts[] = self::belowThousand($number);
        }

        return implode(' ', $parts);
    }

    private static function belowThousand(int $number): string
    {
        $words = [];
        $hundreds = intdiv($number, 100);
        $rest = $number % 100;

        if ($hundreds > 0) {
            $words[] = self::belowHundred($hundreds).' Hundred';
        }
        if ($rest > 0) {
            $words[] = self::belowHundred($rest);
        }

        return implode(' ', $words);
    }

    private static function belowHundred(int $number): string
    {
        $ones = [
            0 => 'Zero', 1 => 'One', 2 => 'Two', 3 => 'Three', 4 => 'Four',
            5 => 'Five', 6 => 'Six', 7 => 'Seven', 8 => 'Eight', 9 => 'Nine',
            10 => 'Ten', 11 => 'Eleven', 12 => 'Twelve', 13 => 'Thirteen',
            14 => 'Fourteen', 15 => 'Fifteen', 16 => 'Sixteen', 17 => 'Seventeen',
            18 => 'Eighteen', 19 => 'Nineteen',
        ];
        $tens = [
            2 => 'Twenty', 3 => 'Thirty', 4 => 'Forty', 5 => 'Fifty',
            6 => 'Sixty', 7 => 'Seventy', 8 => 'Eighty', 9 => 'Ninety',
        ];

        if ($number < 20) {
            return $ones[$number];
        }

        $ten = intdiv($number, 10);
        $one = $number % 10;

        return $one === 0 ? $tens[$ten] : $tens[$ten].' '.$ones[$one];
    }
}
