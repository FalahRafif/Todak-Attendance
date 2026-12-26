<?php

namespace Database\Seeders\Simulation;

/**
 * Pembangkit angka acak berbenih (mulberry32, 32 bit) agar data simulasi dapat diulang persis.
 * Perkalian 32 bit dilakukan lewat pecahan 16 bit supaya tidak melimpah pada integer 64 bit PHP.
 */
final class SeededRandom
{
    private int $state;

    public function __construct(int $seed)
    {
        $this->state = $seed & 0xFFFFFFFF;
    }

    /**
     * Aliran terpisah per tahap dan per indeks, supaya mengubah satu karyawan tidak menggeser data karyawan lain.
     */
    public static function stream(int $seed, int $stage, int $index = 0): self
    {
        $random = new self(($seed * 2654435761 + $stage * 40503 + $index * 9973 + 12345) & 0xFFFFFFFF);
        for ($i = 0; $i < 4; $i++) {
            $random->float();
        }

        return $random;
    }

    private static function imul(int $a, int $b): int
    {
        $a &= 0xFFFFFFFF;
        $b &= 0xFFFFFFFF;

        return (($a & 0xFFFF) * $b + ((($a >> 16) * $b) & 0xFFFF) * 65536) & 0xFFFFFFFF;
    }

    /** Bilangan pecahan pada [0, 1). */
    public function float(): float
    {
        $this->state = ($this->state + 0x6D2B79F5) & 0xFFFFFFFF;
        $t = $this->state;
        $t = self::imul($t ^ ($t >> 15), $t | 1);
        $t = ($t ^ (($t + self::imul($t ^ ($t >> 7), $t | 61)) & 0xFFFFFFFF)) & 0xFFFFFFFF;

        return (($t ^ ($t >> 14)) & 0xFFFFFFFF) / 4294967296;
    }

    public function chance(float $probability): bool
    {
        return $this->float() < $probability;
    }

    /** Bilangan bulat pada [$min, $max], batas termasuk. */
    public function between(int $min, int $max): int
    {
        return $min + (int) floor($this->float() * ($max - $min + 1));
    }

    public function uniform(float $min, float $max): float
    {
        return $min + $this->float() * ($max - $min);
    }

    /** Sebaran normal (Box-Muller). */
    public function normal(float $mean, float $sd): float
    {
        $u1 = max($this->float(), 1e-12);
        $u2 = $this->float();

        return $mean + $sd * sqrt(-2.0 * log($u1)) * cos(2.0 * M_PI * $u2);
    }

    /**
     * @template T
     *
     * @param  array<int, T>  $items
     * @return T
     */
    public function pick(array $items): mixed
    {
        return $items[$this->between(0, count($items) - 1)];
    }

    /**
     * Pilih satu kunci menurut bobot.
     *
     * @param  array<int|string, float>  $weights
     */
    public function weighted(array $weights): int|string
    {
        $total = array_sum($weights);
        $target = $this->float() * $total;
        $running = 0.0;
        $last = array_key_first($weights);
        foreach ($weights as $key => $weight) {
            $running += $weight;
            $last = $key;
            if ($target < $running) {
                return $key;
            }
        }

        return $last;
    }

    /**
     * Ambil $count kunci berbeda menurut bobot, tanpa pengembalian.
     *
     * @param  array<int|string, float>  $weights
     * @return array<int, int|string>
     */
    public function weightedSample(array $weights, int $count): array
    {
        $picked = [];
        for ($i = 0; $i < $count && $weights !== []; $i++) {
            $key = $this->weighted($weights);
            $picked[] = $key;
            unset($weights[$key]);
        }

        return $picked;
    }
}
