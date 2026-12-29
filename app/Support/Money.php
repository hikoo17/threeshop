<?php

namespace App\Support;

/**
 * Format nominal per mata uang. Nilai dari beberapa mata uang tidak pernah
 * dijumlahkan menjadi satu angka tanpa konversi.
 */
class Money
{
    private const ZERO_DECIMAL = ['IDR', 'VND', 'JPY', 'KRW', 'CLP'];

    private const SYMBOLS = [
        'IDR' => 'Rp',
        'MYR' => 'RM',
        'SGD' => 'S$',
        'PHP' => '₱',
        'THB' => '฿',
        'VND' => '₫',
        'BRL' => 'R$',
        'MXN' => 'MX$',
        'TWD' => 'NT$',
        'USD' => '$',
    ];

    public static function format(float|int|string|null $amount, ?string $currency, bool $withCurrency = true): string
    {
        $value = (float) ($amount ?? 0);
        $currency = $currency ? strtoupper($currency) : null;

        if ($currency === 'N/A') {
            $currency = null;
        }

        if ($currency === null || $currency === '') {
            $text = number_format($value, 2, ',', '.');

            return $withCurrency ? $text : $text;
        }

        $decimals = in_array($currency, self::ZERO_DECIMAL, true) ? 0 : 2;
        $number = number_format($value, $decimals, ',', '.');
        $symbol = self::SYMBOLS[$currency] ?? null;

        if (! $withCurrency) {
            return $number;
        }

        return $symbol !== null ? $symbol.' '.$number : $number.' '.$currency;
    }

    /**
     * Format ringkas untuk sumbu grafik (mis. 1,2 jt / 350 rb).
     */
    public static function compact(float|int|string|null $amount, ?string $currency = null): string
    {
        $value = (float) ($amount ?? 0);
        $abs = abs($value);
        $symbol = $currency ? (self::SYMBOLS[strtoupper($currency)] ?? strtoupper($currency).' ') : '';

        if ($abs >= 1_000_000_000) {
            return $symbol.' '.rtrim(rtrim(number_format($value / 1_000_000_000, 1, ',', '.'), '0'), ',').' M';
        }

        if ($abs >= 1_000_000) {
            return $symbol.' '.rtrim(rtrim(number_format($value / 1_000_000, 1, ',', '.'), '0'), ',').' jt';
        }

        if ($abs >= 1_000) {
            return $symbol.' '.rtrim(rtrim(number_format($value / 1_000, 1, ',', '.'), '0'), ',').' rb';
        }

        return $symbol.' '.number_format($value, 0, ',', '.');
    }

    /**
     * Konversi daftar total per mata uang menjadi satu string yang aman
     * (tidak menjumlahkan lintas mata uang).
     *
     * @param  array<string, float>  $byCurrency
     */
    public static function formatTotals(array $byCurrency, string $empty = '—'): string
    {
        if ($byCurrency === []) {
            return $empty;
        }

        $parts = [];

        foreach ($byCurrency as $currency => $amount) {
            $parts[] = self::format($amount, $currency !== '' ? $currency : null);
        }

        return implode(' · ', $parts);
    }
}
