@extends('layouts.admin.admin')
@section('title', $title)
@include('pages.hrd.partials.mobile-styles')
@include('pages.hrd.partials.saw-styles')
@push('styles')
<style>
    .saw-seg { display: inline-flex; flex-wrap: wrap; gap: .25rem; padding: .25rem; border-radius: 999px; background: rgba(100, 116, 139, .12); }
    .saw-seg-btn { border: 0; background: transparent; padding: .4rem 1rem; border-radius: 999px; font-weight: 600; color: #475569; }
    .saw-seg-btn.is-active { background: #fff; color: #0f4c81; box-shadow: 0 1px 3px rgba(15, 23, 42, .12); }
    .saw-year { display: inline-flex; align-items: center; gap: .6rem; }
    .saw-year-value { min-width: 4.5rem; text-align: center; font-size: 1.25rem; font-weight: 800; font-variant-numeric: tabular-nums; color: #0f172a; }
    .saw-chips { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: .5rem; }
    .saw-chips-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .saw-chip { border: 1px solid #dbe4f0; border-radius: 14px; padding: .55rem .4rem; text-align: center; font-weight: 600; background: #fff; color: #334155; }
    .saw-chip.is-active { background: #0f4c81; border-color: #0f4c81; color: #fff; }
    .saw-chip:disabled { opacity: .4; cursor: not-allowed; }
    .saw-chip small { display: block; font-weight: 500; opacity: .85; }
    [data-theme-mode="dark"] .saw-seg-btn { color: #cbd5e1; }
    [data-theme-mode="dark"] .saw-seg-btn.is-active { background: var(--ka-surface, #1f2937); color: #93c5fd; }
    [data-theme-mode="dark"] .saw-year-value { color: var(--ka-text, #e5e7eb); }
    [data-theme-mode="dark"] .saw-chip { background: var(--ka-surface, #1f2937); border-color: var(--ka-line, rgba(255, 255, 255, .1)); color: var(--ka-text, #e5e7eb); }
    [data-theme-mode="dark"] .saw-chip.is-active { background: #1d4ed8; border-color: #1d4ed8; color: #fff; }
    @media (max-width: 767.98px) {
        .saw-chips, .saw-chips-2 { grid-template-columns: repeat(4, minmax(0, 1fr)); }
        .saw-chips-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
</style>
@endpush
@section('content')
@include('pages.admin.modules.partials.flash')
@php
    $monthNames = [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'];
    $monthNamesLong = [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'];
    $criteria = $run?->criteria_snapshot ?? [];
    $scoringCriteria = \App\Services\Hrd\SawService::scoringCriteria($criteria);
    $bonusCriteria = \App\Services\Hrd\SawService::bonusCriteria($criteria);
    $number = static function ($value, int $decimals = 1): string {
        if ($value === null) {
            return '-';
        }
        $value = (float) $value;

        return abs($value - round($value)) < 0.005 ? number_format($value, 0, ',', '.') : number_format($value, $decimals, ',', '.');
    };
    $formatRating = static fn ($rating): string => $rating === null ? '-' : rtrim(rtrim(number_format((float) $rating, 2, ',', '.'), '0'), ',');
    $formatValue = static fn ($value, string $unit): string => $value === null ? '-' : $number($value).' '.$unit;
    // Warna selalu berarti "baik" (hijau) atau "perlu perhatian" (merah), termasuk kriteria yang rating 1 = terbaik.
    $ratingClass = static function (array $criterion, $rating): string {
        if ($rating === null) {
            return 'saw-r-none';
        }
        $goodHigh = $criterion['type'] === 'benefit' || (bool) ($criterion['rating_best_high'] ?? false);
        $step = (int) round((float) $rating);

        return 'saw-r'.max(1, min(5, $goodHigh ? $step : 6 - $step));
    };
    $periodLabel = match ($type) {
        'annual' => '12 bulan sampai '.$monthNamesLong[$month].' '.$year,
        'semester' => 'Semester '.($month === 12 ? '2 (Juli-Desember) ' : '1 (Januari-Juni) ').$year,
        default => $monthNamesLong[$month].' '.$year,
    };
    $typeHints = ['monthly' => 'Nilai satu bulan.', 'semester' => 'Rata-rata nilai bulanan dalam enam bulan semester.', 'annual' => 'Rata-rata nilai bulanan dalam 12 bulan.'];
    $chipLabel = match ($type) {
        'semester' => 'Pilih semester',
        'annual' => 'Pilih bulan terakhir',
        default => 'Pilih bulan',
    };
    // Periode yang belum berjalan tidak bisa dihitung, jadi tombolnya dinonaktifkan.
    $isFutureMonth = static fn (int $monthNumber): bool => \Illuminate\Support\Carbon::create($year, $monthNumber, 1)->gt(now()->startOfMonth());
    $top = $items !== null && $items->currentPage() === 1 ? $items->getCollection()->take(3) : collect();
    $podiumClasses = ['is-first', 'is-second', 'is-third'];
@endphp
<div class="ka-hrd-shell">
    <div class="ka-hrd-toolbar">
        <div>
            <h2 class="ka-page-title">Peringkat Kedisiplinan</h2>
            <p class="ka-page-subtitle">Urutan karyawan dari yang paling disiplin. Peringkat 1 paling baik.</p>
        </div>
        @if ($run)
            <a href="{{ route('hrd.saw.ranking.export', ['type' => $type, 'year' => $year, 'month' => $month]) }}" class="btn btn-success">Export CSV</a>
        @endif
    </div>

    <div class="card custom-card ka-card mb-3">
        <div class="card-body">
            @if ($errors->any())
                <div class="alert alert-danger py-2">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
            @endif

            <form method="GET" action="{{ route('hrd.saw.ranking') }}" id="saw-period-form">
                <input type="hidden" name="type" id="saw-type-input" value="{{ $type }}">
                <input type="hidden" name="year" id="saw-year-input" value="{{ $year }}">
                <input type="hidden" name="month" id="saw-month-input" value="{{ $month }}">

                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
                    <div class="saw-seg" role="group" aria-label="Jenis periode">
                        <button type="button" class="saw-seg-btn {{ $type === 'monthly' ? 'is-active' : '' }}" data-type="monthly" aria-pressed="{{ $type === 'monthly' ? 'true' : 'false' }}">Bulanan</button>
                        <button type="button" class="saw-seg-btn {{ $type === 'semester' ? 'is-active' : '' }}" data-type="semester" aria-pressed="{{ $type === 'semester' ? 'true' : 'false' }}">Semester</button>
                        <button type="button" class="saw-seg-btn {{ $type === 'annual' ? 'is-active' : '' }}" data-type="annual" aria-pressed="{{ $type === 'annual' ? 'true' : 'false' }}">Tahunan</button>
                    </div>
                    <div class="saw-year" role="group" aria-label="Tahun">
                        <button type="button" class="btn btn-light btn-sm" data-year-step="-1" aria-label="Tahun sebelumnya">&lsaquo;</button>
                        <span class="saw-year-value">{{ $year }}</span>
                        <button type="button" class="btn btn-light btn-sm" data-year-step="1" aria-label="Tahun berikutnya" @disabled($year >= now()->year)>&rsaquo;</button>
                    </div>
                </div>

                <div class="ka-hrd-meta mb-1">{{ $chipLabel }}</div>
                @if ($type === 'semester')
                    <div class="saw-chips saw-chips-2">
                        @foreach ([6 => ['Semester 1', 'Januari–Juni', 1], 12 => ['Semester 2', 'Juli–Desember', 7]] as $endMonth => [$label, $span, $startMonth])
                            <button type="button" class="saw-chip {{ $month === $endMonth ? 'is-active' : '' }}" data-month="{{ $endMonth }}" @disabled($isFutureMonth($startMonth))>{{ $label }}<small>{{ $span }}</small></button>
                        @endforeach
                    </div>
                @else
                    <div class="saw-chips">
                        @foreach ($monthNames as $monthNumber => $name)
                            <button type="button" class="saw-chip {{ $month === $monthNumber ? 'is-active' : '' }}" data-month="{{ $monthNumber }}" @disabled($isFutureMonth($monthNumber))>{{ $name }}</button>
                        @endforeach
                    </div>
                @endif
                <p class="ka-hrd-meta mt-2 mb-0">{{ $typeHints[$type] }} Periode dipilih: <strong>{{ $periodLabel }}</strong>.</p>
                <noscript><button class="btn btn-primary mt-2">Tampilkan</button></noscript>
            </form>

            <form method="POST" action="{{ route('hrd.saw.ranking.generate') }}" class="d-flex flex-wrap gap-2 align-items-center mt-3 pt-3 border-top">
                @csrf
                <input type="hidden" name="type" value="{{ $type }}">
                <input type="hidden" name="year" value="{{ $year }}">
                <input type="hidden" name="month" value="{{ $month }}">
                <button class="btn btn-sm btn-outline-primary" @if ($run) onclick="return confirm('Hitung ulang peringkat untuk periode ini? Hasil lama periode ini akan diganti.')" @endif>{{ $run ? 'Hitung ulang periode ini' : 'Hitung periode ini' }}</button>
                @if ($run)<span class="ka-hrd-meta">Terakhir dihitung {{ $run->generated_at?->format('d/m/Y H:i') ?? '-' }}</span>@endif
            </form>
        </div>
    </div>

    @if (! $run)
        <div class="card custom-card ka-card">
            <div class="card-body text-center py-5">
                <p class="fw-semibold mb-1">Periode {{ $periodLabel }} belum dihitung.</p>
                <p class="ka-hrd-meta mb-0">Klik "Hitung periode ini" di atas untuk membuat peringkatnya.</p>
            </div>
        </div>
    @else
        <div class="row g-2 mb-3">
            <div class="col-12 col-md-5"><div class="saw-tile"><span>Periode</span><strong>{{ $periodLabel }}</strong></div></div>
            <div class="col-6 col-md-3"><div class="saw-tile"><span>Karyawan dinilai</span><strong>{{ $run->total_employees }} orang</strong></div></div>
            <div class="col-6 col-md-4"><div class="saw-tile"><span>Data yang dipakai</span><strong>{{ $run->start_date->format('d/m/Y') }} – {{ $run->end_date->format('d/m/Y') }}</strong></div></div>
        </div>

        @if ($top->isNotEmpty())
            <div class="saw-podium mb-3">
                @foreach ($top as $item)
                    <div class="saw-podium-card {{ $podiumClasses[$loop->index] }}">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <span class="saw-podium-rank">{{ $item->rank_no }}</span>
                            <span class="ka-hrd-pill">Nilai V {{ number_format($item->preference_value, 4, ',', '.') }}</span>
                        </div>
                        <div class="ka-hrd-item-title mt-2">{{ $item->employee?->full_name ?? '(Karyawan Dihapus)' }}</div>
                        <div class="ka-hrd-meta">{{ $item->employee?->department?->name ?? '-' }} · {{ $number($item->metrics['active_days'] ?? null) }} hari kerja</div>
                    </div>
                @endforeach
            </div>
        @endif

        <div class="card custom-card ka-card">
            <div class="card-body">
                <div class="saw-legend mb-3">
                    <span>Warna:</span>
                    <span class="saw-r5">baik</span>
                    <span class="saw-r3">sedang</span>
                    <span class="saw-r1">perlu perhatian</span>
                    <span>Angka di dalam warna adalah rating 1-5.</span>
                </div>

                <div class="ka-hrd-card-list">
                    @forelse ($items as $item)
                        <div class="ka-hrd-item">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <div>
                                    <div class="ka-hrd-item-title">#{{ $item->rank_no }} {{ $item->employee?->full_name ?? '(Karyawan Dihapus)' }}</div>
                                    <div class="ka-hrd-meta">{{ $item->employee?->department?->name ?? '-' }} · {{ $number($item->metrics['active_days'] ?? null) }} hari kerja · jam lebih {{ $number($item->metrics['extra_hours'] ?? null) }}</div>
                                </div>
                                <span class="ka-hrd-pill">V {{ number_format($item->preference_value, 4, ',', '.') }}</span>
                            </div>
                            <div class="d-flex flex-wrap gap-2 mt-2">
                                @foreach ($scoringCriteria as $criterion)
                                    <span class="small"><span class="{{ $ratingClass($criterion, $item->ratings[$criterion['code']] ?? null) }}">{{ $formatRating($item->ratings[$criterion['code']] ?? null) }}</span> {{ $criterion['code'] }} {{ $formatValue($item->metrics[$criterion['metric_key']] ?? null, $criterion['unit']) }}</span>
                                @endforeach
                            </div>
                        </div>
                    @empty
                        <div class="text-center text-muted py-4">Belum ada data.</div>
                    @endforelse
                </div>

                <div class="table-responsive ka-hrd-table">
                    <table class="table ka-table saw-table">
                        <thead>
                            <tr>
                                <th>Peringkat</th>
                                <th>Karyawan</th>
                                <th>Hari kerja</th>
                                <th>Total jam</th>
                                <th title="Kelebihan durasi kerja di atas panjang shift. Hanya informasi, tidak mengubah peringkat.">Jam lebih</th>
                                @foreach ($scoringCriteria as $criterion)
                                    <th title="{{ $criterion['name'] }} ({{ $criterion['unit'] }}), bobot {{ $number($criterion['weight'], 2) }} poin">{{ $criterion['code'] }}<span class="saw-th-name">{{ $criterion['name'] }}</span></th>
                                @endforeach
                                <th title="Gabungan semua kriteria dengan bobotnya; makin besar makin disiplin">Nilai V</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($items as $item)
                                <tr>
                                    <td><strong>{{ $item->rank_no }}</strong></td>
                                    <td>{{ $item->employee?->full_name ?? '-' }}<div class="ka-hrd-meta">{{ $item->employee?->department?->name ?? '-' }}</div></td>
                                    <td class="text-nowrap">{{ $number($item->metrics['active_days'] ?? null) }} hari</td>
                                    <td class="text-nowrap">{{ $number($item->metrics['work_hours'] ?? null) }} jam</td>
                                    <td class="text-nowrap text-muted">{{ $number($item->metrics['extra_hours'] ?? null) }} jam</td>
                                    @foreach ($scoringCriteria as $criterion)
                                        <td class="text-nowrap">{{ $formatValue($item->metrics[$criterion['metric_key']] ?? null, $criterion['unit']) }} <span class="{{ $ratingClass($criterion, $item->ratings[$criterion['code']] ?? null) }}">{{ $formatRating($item->ratings[$criterion['code']] ?? null) }}</span></td>
                                    @endforeach
                                    <td><strong>{{ number_format($item->preference_value, 4, ',', '.') }}</strong></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $items->links() }}
            </div>
        </div>

        @if ($bonusCriteria !== [])
            <details class="card custom-card ka-card mt-3">
                <summary class="card-body fw-semibold" style="cursor: pointer;">Detail bonus lembur (tidak masuk peringkat)</summary>
                <div class="px-3 pb-3">
                    <p class="ka-hrd-meta">Bonus dihitung dan ditampilkan sebagai tambahan. Bonus tidak masuk bobot, nilai V, dan peringkat.</p>
                    <div class="table-responsive">
                        <table class="table ka-table mb-0">
                            <thead>
                                <tr>
                                    <th>Peringkat</th><th>Karyawan</th>
                                    @foreach ($bonusCriteria as $criterion)
                                        <th>{{ $criterion['name'] }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($items as $item)
                                    <tr>
                                        <td>{{ $item->rank_no }}</td>
                                        <td>{{ $item->employee?->full_name ?? '-' }}</td>
                                        @foreach ($bonusCriteria as $criterion)
                                            <td class="text-nowrap">{{ $formatValue($item->metrics[$criterion['metric_key']] ?? null, $criterion['unit']) }} <span class="{{ $ratingClass($criterion, $item->ratings[$criterion['code']] ?? null) }}">{{ $formatRating($item->ratings[$criterion['code']] ?? null) }}</span></td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </details>
        @endif

        <details class="mt-3">
            <summary class="ka-hrd-meta" style="cursor: pointer;">Cara membaca nilai</summary>
            <ol class="ka-hrd-meta mt-2 mb-0">
                <li>Setiap kriteria punya metrik, misalnya jumlah hari alpa. Metrik itu dicocokkan ke tabel rating di menu Kriteria dan Bobot.</li>
                <li>Nilai V menggabungkan semua kriteria sesuai bobotnya. Makin besar V, makin disiplin.</li>
                <li>Warna hijau berarti baik dan merah berarti perlu perhatian. Jam lebih tidak mengubah peringkat.</li>
            </ol>
        </details>
    @endif
</div>
@endsection

@push('scripts')
<script>
    (function () {
        var form = document.getElementById('saw-period-form');
        if (!form) { return; }
        var typeInput = document.getElementById('saw-type-input');
        var yearInput = document.getElementById('saw-year-input');
        var monthInput = document.getElementById('saw-month-input');
        function submitPeriod() { form.requestSubmit ? form.requestSubmit() : form.submit(); }

        form.querySelectorAll('[data-type]').forEach(function (button) {
            button.addEventListener('click', function () {
                typeInput.value = button.dataset.type;
                if (button.dataset.type === 'semester') {
                    monthInput.value = Number(monthInput.value) <= 6 ? 6 : 12;
                }
                submitPeriod();
            });
        });
        form.querySelectorAll('[data-year-step]').forEach(function (button) {
            button.addEventListener('click', function () {
                yearInput.value = Number(yearInput.value) + Number(button.dataset.yearStep);
                submitPeriod();
            });
        });
        form.querySelectorAll('[data-month]').forEach(function (button) {
            button.addEventListener('click', function () {
                monthInput.value = button.dataset.month;
                submitPeriod();
            });
        });
    })();
</script>
@endpush
