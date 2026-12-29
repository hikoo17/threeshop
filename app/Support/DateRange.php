<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Rentang tanggal untuk dashboard & analytics. Batas selalu dihitung pada
 * timezone aplikasi (Asia/Jakarta) dan mencakup seluruh hari terakhir.
 */
class DateRange
{
    /**
     * @var array<string, string>
     */
    public const PRESETS = [
        'today' => 'Hari ini',
        'yesterday' => 'Kemarin',
        '7d' => '7 hari terakhir',
        '30d' => '30 hari terakhir',
        'month' => 'Bulan ini',
        'custom' => 'Rentang kustom',
    ];

    public function __construct(
        public readonly string $key,
        public readonly CarbonImmutable $start,
        public readonly CarbonImmutable $end,
        public readonly string $label,
    ) {}

    public static function fromRequest(Request $request, string $default = '30d', ?string $paramPrefix = null): self
    {
        $prefix = $paramPrefix ?? '';
        $key = (string) $request->query($prefix.'range', $default);

        if (! array_key_exists($key, self::PRESETS)) {
            $key = $default;
        }

        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $today = CarbonImmutable::now($tz)->startOfDay();

        return match ($key) {
            'today' => new self('today', $today, $today->endOfDay(), self::PRESETS['today']),
            'yesterday' => new self('yesterday', $today->subDay(), $today->subDay()->endOfDay(), self::PRESETS['yesterday']),
            '7d' => new self('7d', $today->subDays(6), $today->endOfDay(), self::PRESETS['7d']),
            'month' => new self('month', $today->startOfMonth(), $today->endOfDay(), self::PRESETS['month']),
            'custom' => self::custom(
                (string) $request->query($prefix.'from', ''),
                (string) $request->query($prefix.'to', ''),
                $today,
                $tz,
            ),
            default => new self('30d', $today->subDays(29), $today->endOfDay(), self::PRESETS['30d']),
        };
    }

    private static function custom(string $from, string $to, CarbonImmutable $today, string $tz): self
    {
        try {
            $start = $from !== '' ? CarbonImmutable::parse($from, $tz)->startOfDay() : $today->subDays(29);
        } catch (\Throwable) {
            $start = $today->subDays(29);
        }

        try {
            $end = $to !== '' ? CarbonImmutable::parse($to, $tz)->endOfDay() : $today->endOfDay();
        } catch (\Throwable) {
            $end = $today->endOfDay();
        }

        if ($start->greaterThan($end)) {
            [$start, $end] = [$end->startOfDay(), $start->endOfDay()];
        }

        // Batasi rentang agar grafik harian tetap wajar (maks. 366 hari).
        if ($start->diffInDays($end) > 366) {
            $start = $end->subDays(366)->startOfDay();
        }

        return new self('custom', $start, $end, 'Rentang kustom');
    }

    public function fromDate(): string
    {
        return $this->start->toDateString();
    }

    public function toDate(): string
    {
        return $this->end->toDateString();
    }

    /**
     * Daftar tanggal (Y-m-d) dalam rentang, untuk mengisi hari tanpa transaksi.
     *
     * @return list<string>
     */
    public function days(): array
    {
        $days = [];
        $cursor = $this->start->startOfDay();
        $last = $this->end->startOfDay();

        while ($cursor->lessThanOrEqualTo($last)) {
            $days[] = $cursor->toDateString();
            $cursor = $cursor->addDay();
        }

        return $days;
    }

    public function previous(): self
    {
        $length = $this->start->diffInDays($this->end->startOfDay()) + 1;
        $start = $this->start->subDays($length);
        $end = $this->start->subSecond();

        return new self('previous', $start, $end, 'Periode sebelumnya');
    }
}
