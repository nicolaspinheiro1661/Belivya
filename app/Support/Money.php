<?php

namespace App\Support;

/**
 * Parse money typed by people into integer minor units (cents). Accepts
 * the Brazilian format ("1.234,56", "150,00", "R$ 80") and the dotted
 * decimal format ("1234.56"). Returns null for anything else.
 */
final class Money
{
    public static function parseToMinor(string $input): ?int
    {
        $value = trim(str_replace(['R$', ' ', "\u{00A0}"], '', $input));

        if ($value === '' || preg_match('/^\d{1,3}(\.\d{3})*(,\d{1,2})?$|^\d+(,\d{1,2})?$|^\d+(\.\d{1,2})?$/', $value) !== 1) {
            return null;
        }

        if (str_contains($value, ',')) {
            $value = str_replace(['.', ','], ['', '.'], $value);
        } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $value) === 1) {
            // "1.500" is a thousands separator, not a decimal point.
            $value = str_replace('.', '', $value);
        }

        [$units, $fraction] = array_pad(explode('.', $value, 2), 2, '0');

        $minor = ((int) $units) * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');

        return $minor;
    }

    /**
     * Format minor units back into the Brazilian input format ("1234,56").
     */
    public static function toInput(?int $minor): string
    {
        return $minor === null ? '' : number_format($minor / 100, 2, ',', '');
    }
}
