<?php

namespace Tests\Unit;

use App\Services\Hrd\SawService;
use PHPUnit\Framework\TestCase;

/**
 * Rumus inti SAW tanpa database: rating menurut skala, normalisasi benefit dan cost, nilai V, dan peringkat.
 */
class SawScoringTest extends TestCase
{
    /** Skala sederhana: nilai langsung menjadi rating 1-5 pada kelipatan 10. */
    private function scales(): array
    {
        return [
            ['rating' => 1, 'min_value' => 0.0],
            ['rating' => 2, 'min_value' => 10.0],
            ['rating' => 3, 'min_value' => 20.0],
            ['rating' => 4, 'min_value' => 30.0],
            ['rating' => 5, 'min_value' => 40.0],
        ];
    }

    public function test_rate_uses_the_band_with_the_largest_lower_bound_not_above_the_value(): void
    {
        $cost = [['rating' => 1, 'min_value' => 0.0], ['rating' => 2, 'min_value' => 16.0], ['rating' => 3, 'min_value' => 46.0], ['rating' => 4, 'min_value' => 91.0], ['rating' => 5, 'min_value' => 181.0]];

        $this->assertSame(1, SawService::rate($cost, 0));
        $this->assertSame(1, SawService::rate($cost, 15));
        $this->assertSame(2, SawService::rate($cost, 16));
        $this->assertSame(2, SawService::rate($cost, 45));
        $this->assertSame(3, SawService::rate($cost, 46));
        $this->assertSame(4, SawService::rate($cost, 180));
        $this->assertSame(5, SawService::rate($cost, 181));
        $this->assertSame(5, SawService::rate($cost, 5000));
    }

    public function test_rate_rounds_to_two_decimals_and_falls_back_to_the_lowest_band(): void
    {
        $attendance = [['rating' => 1, 'min_value' => 0.0], ['rating' => 2, 'min_value' => 85.0], ['rating' => 3, 'min_value' => 90.0], ['rating' => 4, 'min_value' => 95.0], ['rating' => 5, 'min_value' => 98.0]];

        $this->assertSame(4, SawService::rate($attendance, 94.999999));
        $this->assertSame(3, SawService::rate($attendance, 94.99));
        $this->assertSame(5, SawService::rate($attendance, 100));
        $this->assertSame(1, SawService::rate($attendance, -3));
    }

    public function test_score_matches_a_hand_calculation(): void
    {
        $criteria = [
            ['code' => 'A', 'metric_key' => 'a', 'type' => 'benefit', 'weight' => 0.6, 'scales' => $this->scales()],
            ['code' => 'B', 'metric_key' => 'b', 'type' => 'cost', 'weight' => 0.4, 'scales' => $this->scales()],
        ];
        // Rating A: 5, 3, 2. Rating B: 1, 4, 2.
        $metrics = [
            1 => ['a' => 40, 'b' => 0],
            2 => ['a' => 20, 'b' => 30],
            3 => ['a' => 10, 'b' => 10],
        ];

        $scored = SawService::score($criteria, $metrics);

        $this->assertSame(['A' => 5, 'B' => 1], $scored[1]['ratings']);
        $this->assertSame(['A' => 3, 'B' => 4], $scored[2]['ratings']);
        // Benefit r = rating / 5, cost r = 1 / rating.
        $this->assertEqualsWithDelta(1.0, $scored[1]['normalized']['A'], 1e-9);
        $this->assertEqualsWithDelta(0.6, $scored[2]['normalized']['A'], 1e-9);
        $this->assertEqualsWithDelta(0.25, $scored[2]['normalized']['B'], 1e-9);
        $this->assertEqualsWithDelta(1.0, $scored[1]['v'], 1e-9);
        $this->assertEqualsWithDelta(0.46, $scored[2]['v'], 1e-9);
        $this->assertEqualsWithDelta(0.44, $scored[3]['v'], 1e-9);
    }

    public function test_score_is_unchanged_when_weights_do_not_sum_to_one(): void
    {
        $base = [
            ['code' => 'A', 'metric_key' => 'a', 'type' => 'benefit', 'weight' => 0.6, 'scales' => $this->scales()],
            ['code' => 'B', 'metric_key' => 'b', 'type' => 'cost', 'weight' => 0.4, 'scales' => $this->scales()],
        ];
        $scaled = [['weight' => 0.3] + $base[0], ['weight' => 0.2] + $base[1]];
        $metrics = [1 => ['a' => 40, 'b' => 0], 2 => ['a' => 20, 'b' => 30]];

        $this->assertEqualsWithDelta(SawService::score($base, $metrics)[2]['v'], SawService::score($scaled, $metrics)[2]['v'], 1e-9);
    }

    public function test_a_single_assessed_employee_gets_the_maximum_normalized_values(): void
    {
        $criteria = [['code' => 'A', 'metric_key' => 'a', 'type' => 'cost', 'weight' => 1.0, 'scales' => $this->scales()]];

        $scored = SawService::score($criteria, [7 => ['a' => 35]]);

        $this->assertEqualsWithDelta(1.0, $scored[7]['v'], 1e-9);
    }

    public function test_rank_gives_equal_values_the_same_rank_and_skips_the_next(): void
    {
        $ranks = SawService::rank([1 => 0.8, 2 => 0.9, 3 => 0.8, 4 => 0.5]);

        $this->assertSame([2 => 1, 1 => 2, 3 => 2, 4 => 4], $ranks);
    }
}
