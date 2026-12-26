<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Rentang tanggal dari filter halaman (`start_date` dan `end_date`, format Y-m-d). Kedua nilai kosong berarti semua
 * tanggal. Tautan lama dengan `month=Y-m` tetap diterima.
 */
final class DateRange
{
    public const MONTH = 'month';

    public const YEAR = 'year';

    public const DAY = 'day';

    public function __construct(public readonly ?Carbon $start, public readonly ?Carbon $end) {}

    /**
     * @param  string|null  $default  MONTH, YEAR, DAY, atau null (semua tanggal) bila halaman dibuka tanpa filter.
     */
    public static function fromRequest(Request $request, ?string $default = null): self
    {
        $start = self::parse($request->input('start_date'));
        $end = self::parse($request->input('end_date'));

        if ($start === null && $end === null) {
            // start_date ada tetapi kosong = pengguna memilih "Semua"
            if ($request->has('start_date') && $default === null) {
                return new self(null, null);
            }
            $month = $request->input('month');
            if (is_string($month) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1) {
                $first = Carbon::createFromFormat('!Y-m', $month);

                return new self($first->copy()->startOfMonth(), $first->copy()->endOfMonth());
            }

            return match ($default) {
                self::MONTH => new self(now()->startOfMonth(), now()->endOfMonth()),
                self::YEAR => new self(now()->startOfYear(), now()->endOfYear()),
                self::DAY => new self(now()->startOfDay(), now()->endOfDay()),
                default => new self(null, null),
            };
        }

        $start ??= $end->copy();
        $end ??= $start->copy();
        if ($end->lt($start)) {
            [$start, $end] = [$end, $start];
        }

        return new self($start->startOfDay(), $end->endOfDay());
    }

    /** Batasi panjang rentang (untuk halaman yang memuat semua kejadian sekaligus). */
    public function limitedToOneYear(): self
    {
        if ($this->start === null || $this->end === null) {
            return $this;
        }
        $last = $this->start->copy()->addYear()->subDay()->endOfDay();

        return $this->end->gt($last) ? new self($this->start, $last) : $this;
    }

    public function label(): string
    {
        if ($this->start === null || $this->end === null) {
            return 'Semua tanggal';
        }
        $format = static fn (Carbon $date): string => $date->copy()->locale('id')->translatedFormat('j M Y');

        return $this->start->isSameDay($this->end) ? $format($this->start) : $format($this->start).' – '.$format($this->end);
    }

    private static function parse(mixed $value): ?Carbon
    {
        if (! is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) !== 1 || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return Carbon::createFromFormat('!Y-m-d', $value);
    }
}
