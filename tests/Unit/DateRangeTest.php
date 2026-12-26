<?php

namespace Tests\Unit;

use App\Support\DateRange;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DateRangeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-17 09:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_defaults_follow_the_page(): void
    {
        $this->assertSame(['2026-12-01', '2026-12-31'], $this->dates([], DateRange::MONTH));
        $this->assertSame(['2026-01-01', '2026-12-31'], $this->dates([], DateRange::YEAR));
        $this->assertSame([null, null], $this->dates([], null));
    }

    public function test_dates_month_links_and_all_dates(): void
    {
        $this->assertSame(['2026-03-05', '2026-03-09'], $this->dates(['start_date' => '2026-03-09', 'end_date' => '2026-03-05'], DateRange::MONTH));
        $this->assertSame(['2026-03-05', '2026-03-05'], $this->dates(['start_date' => '2026-03-05'], DateRange::MONTH));
        $this->assertSame(['2026-06-01', '2026-06-30'], $this->dates(['month' => '2026-06'], null));           // tautan lama
        $this->assertSame([null, null], $this->dates(['start_date' => '', 'end_date' => ''], null));            // "Semua"
        $this->assertSame(['2026-12-01', '2026-12-31'], $this->dates(['start_date' => '', 'end_date' => ''], DateRange::MONTH));
        $this->assertSame(['2026-12-01', '2026-12-31'], $this->dates(['start_date' => '2026-02-31', 'month' => 'rusak'], DateRange::MONTH));
    }

    public function test_range_can_be_limited_to_one_year_and_labelled_in_indonesian(): void
    {
        $range = DateRange::fromRequest(Request::create('/x', 'GET', ['start_date' => '2024-03-01', 'end_date' => '2026-12-31']))->limitedToOneYear();

        $this->assertSame('2025-02-28', $range->end->format('Y-m-d'));
        $this->assertSame('1 Mar 2024 – 28 Feb 2025', $range->label());
        $this->assertSame('Semua tanggal', (new DateRange(null, null))->label());
    }

    /** @return array{0: ?string, 1: ?string} */
    private function dates(array $query, ?string $default): array
    {
        $range = DateRange::fromRequest(Request::create('/x', 'GET', $query), $default);

        return [$range->start?->format('Y-m-d'), $range->end?->format('Y-m-d')];
    }
}
