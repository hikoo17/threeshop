<?php

namespace Tests\Unit;

use App\Support\DateRange;
use App\Support\Money;
use App\Support\OrderStatus;
use Illuminate\Http\Request;
use Tests\TestCase;

class CommerceSupportTest extends TestCase
{
    public function test_order_status_group_mapping_matches_metric_definitions(): void
    {
        $this->assertSame('unpaid', OrderStatus::group('UNPAID'));
        $this->assertSame('pending', OrderStatus::group('READY_TO_SHIP'));
        $this->assertSame('pending', OrderStatus::group('PROCESSED'));
        $this->assertSame('pending', OrderStatus::group('RETRY_SHIP'));
        $this->assertSame('shipping', OrderStatus::group('SHIPPED'));
        $this->assertSame('shipping', OrderStatus::group('TO_CONFIRM_RECEIVE'));
        $this->assertSame('completed', OrderStatus::group('COMPLETED'));
        $this->assertSame('cancelled', OrderStatus::group('CANCELLED'));
        $this->assertSame('cancelled', OrderStatus::group('IN_CANCEL'));
        $this->assertSame('return', OrderStatus::group('TO_RETURN'));

        // Status yang tidak dikenal tidak boleh dihitung sebagai penjualan.
        $this->assertSame('other', OrderStatus::group('SOMETHING_NEW'));
        $this->assertNotContains('other', OrderStatus::SALES_GROUPS);
        $this->assertSame(['pending', 'shipping', 'completed'], OrderStatus::SALES_GROUPS);
        $this->assertNotContains('unpaid', OrderStatus::SALES_GROUPS);
        $this->assertNotContains('cancelled', OrderStatus::SALES_GROUPS);
        $this->assertNotContains('return', OrderStatus::SALES_GROUPS);
    }

    public function test_money_format_is_per_currency_and_handles_na(): void
    {
        $this->assertSame('Rp 89.000', Money::format(89000, 'IDR'));
        $this->assertSame('89.000', Money::format(89000, 'IDR', false));
        $this->assertSame('$ 12,50', Money::format(12.5, 'usd'));
        // Key "N/A" dari API diperlakukan sebagai tanpa mata uang (tidak ditampilkan sebagai kode).
        $this->assertStringNotContainsString('N/A', Money::format(1000, 'N/A'));
        $this->assertStringContainsString('1.000,00', Money::format(1000, 'N/A'));
    }

    public function test_date_range_presets_and_custom_range_are_bounded(): void
    {
        $today = DateRange::fromRequest(Request::create('/dashboard', 'GET', ['range' => 'today']));
        $this->assertSame('today', $today->key);
        $this->assertTrue($today->start->isSameDay($today->end));
        $this->assertSame('00:00:00', $today->start->format('H:i:s'));
        $this->assertSame('23:59:59', $today->end->format('H:i:s'));

        $default = DateRange::fromRequest(Request::create('/dashboard', 'GET', []));
        $this->assertSame('30d', $default->key);
        $this->assertSame(30, (int) $default->start->diffInDays($default->end->startOfDay()) + 1);

        $unknown = DateRange::fromRequest(Request::create('/dashboard', 'GET', ['range' => 'bogus']));
        $this->assertSame('30d', $unknown->key);

        // Rentang kustom yang terbalik ditukar sehingga start <= end.
        $custom = DateRange::fromRequest(Request::create('/dashboard', 'GET', [
            'range' => 'custom',
            'from' => '2026-12-10',
            'to' => '2026-12-01',
        ]));
        $this->assertSame('custom', $custom->key);
        $this->assertTrue($custom->start->lte($custom->end));
        $this->assertSame('2026-12-01', $custom->start->format('Y-m-d'));
        $this->assertSame('2026-12-10', $custom->end->format('Y-m-d'));
    }
}
