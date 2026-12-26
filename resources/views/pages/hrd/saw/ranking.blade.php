@extends('layouts.admin.admin')
@section('title', $title)
@include('pages.hrd.partials.mobile-styles')
@section('content')
@include('pages.admin.modules.partials.flash')
@php
    $monthNames = [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'];
    $criteria = $run?->criteria_snapshot ?? [];
    $scoringCriteria = \App\Services\Hrd\SawService::scoringCriteria($criteria);
    $bonusCriteria = \App\Services\Hrd\SawService::bonusCriteria($criteria);
    $isMultiMonth = $type !== 'monthly';
    $hasOldCost = collect($scoringCriteria)->contains(fn (array $criterion): bool => $criterion['type'] === 'cost' && empty($criterion['rating_best_high']));
    $number = static function ($value, int $decimals = 1): string {
        if ($value === null) {
            return '-';
        }
        $value = (float) $value;

        return abs($value - round($value)) < 0.005 ? number_format($value, 0, ',', '.') : number_format($value, $decimals, ',', '.');
    };
    $formatRating = static fn ($rating): string => $rating === null ? '-' : rtrim(rtrim(number_format((float) $rating, 2, ',', '.'), '0'), ',');
    $formatValue = static fn ($value, string $unit): string => $value === null ? '-' : $number($value).' '.$unit;
    $periodLabel = match ($type) {
        'annual' => '12 bulan berakhir '.$monthNames[$month].' '.$year,
        'semester' => 'Semester '.($month === 12 ? '2 (Juli-Desember) ' : '1 (Januari-Juni) ').$year,
        default => $monthNames[$month].' '.$year,
    };
@endphp
<style>
    .saw-table thead th { white-space: normal; vertical-align: bottom; min-width: 4.5rem; }
    .saw-table td, .saw-table th { padding-left: .55rem; padding-right: .55rem; }
    .saw-table thead th .saw-th-name { display: block; font-weight: 500; text-transform: none; letter-spacing: 0; }
</style>
<div class="ka-hrd-shell">
    <div class="ka-hrd-toolbar">
        <div>
            <h2 class="ka-page-title">{{ $title }}</h2>
            <p class="ka-page-subtitle">Peringkat dihitung dari data absensi dengan metode Simple Additive Weighting. Poin dan tabel rating diatur di menu Kriteria dan Bobot SAW. Hanya HRD yang dapat melihat halaman ini.</p>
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
            <form method="GET" class="row g-2 ka-hrd-filter">
                <div class="col-12 col-md-4">
                    <select name="type" class="form-control" title="Semester dan tahunan = rata-rata nilai V bulanan pada periode itu">
                        <option value="monthly" @selected($type === 'monthly')>Bulanan</option>
                        <option value="semester" @selected($type === 'semester')>Semester (pilih bulan mana pun di semester itu)</option>
                        <option value="annual" @selected($type === 'annual')>Tahunan (12 bulan sampai bulan ini)</option>
                    </select>
                </div>
                <div class="col-6 col-md-2"><input type="number" name="year" value="{{ $year }}" class="form-control" placeholder="Tahun"></div>
                <div class="col-6 col-md-2">
                    <select name="month" class="form-control">
                        @foreach ($monthNames as $monthNumber => $name)
                            <option value="{{ $monthNumber }}" @selected($month === $monthNumber)>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2"><button class="btn btn-primary w-100">Tampilkan</button></div>
            </form>
            <form method="POST" action="{{ route('hrd.saw.ranking.generate') }}" class="row g-2 mt-1 ka-hrd-filter">
                @csrf
                <input type="hidden" name="type" value="{{ $type }}">
                <input type="hidden" name="year" value="{{ $year }}">
                <input type="hidden" name="month" value="{{ $month }}">
                <div class="col-12 col-md-4"><button class="btn btn-outline-primary w-100" @if ($run) onclick="return confirm('Hitung ulang peringkat untuk periode ini? Hasil lama periode ini akan diganti.')" @endif>{{ $run ? 'Hitung ulang' : 'Hitung' }} periode ini</button></div>
            </form>
        </div>
    </div>

    <div class="card custom-card ka-card">
        <div class="card-body">
            @if (! $run)
                <div class="text-center text-muted py-4">Periode {{ $periodLabel }} belum dihitung. Klik Hitung.</div>
            @else
                <p class="ka-hrd-meta">
                    {{ $periodLabel }}: {{ $run->start_date->format('d/m/Y') }} sampai {{ $run->end_date->format('d/m/Y') }}, {{ $run->total_employees }} karyawan,
                    dihitung {{ $run->generated_at?->format('d/m/Y H:i') ?? '-' }}.
                    @if ($isMultiMonth) Nilai V adalah rata-rata V bulanan dari bulan yang punya data; kolom kriteria menampilkan jumlah atau rata-rata periode dan rating rata-rata. @endif
                </p>
                <div class="ka-hrd-card-list">
                    @foreach ($items as $item)
                        <div class="ka-hrd-item">
                            <div class="d-flex justify-content-between gap-2">
                                <div>
                                    <div class="ka-hrd-item-title">#{{ $item->rank_no }} {{ $item->employee?->full_name ?? '(Karyawan Dihapus)' }}</div>
                                    <div class="ka-hrd-meta">Hari kerja aktif {{ $number($item->metrics['active_days'] ?? null) }} · total jam kerja {{ $number($item->metrics['work_hours'] ?? null) }} jam</div>
                                </div>
                                <span class="ka-hrd-pill">V {{ number_format($item->preference_value, 4, ',', '.') }}</span>
                            </div>
                            @foreach ($scoringCriteria as $criterion)
                                <div class="ka-hrd-meta mt-1">{{ $criterion['code'] }} {{ $criterion['name'] }}: {{ $formatValue($item->metrics[$criterion['metric_key']] ?? null, $criterion['unit']) }} (rating {{ $formatRating($item->ratings[$criterion['code']] ?? null) }})</div>
                            @endforeach
                            <div class="ka-hrd-meta mt-1">Jam lebih (informasi): {{ $number($item->metrics['extra_hours'] ?? null) }} jam</div>
                            @foreach ($bonusCriteria as $criterion)
                                <div class="ka-hrd-meta mt-1">Bonus {{ $criterion['code'] }} {{ $criterion['name'] }}: {{ $formatValue($item->metrics[$criterion['metric_key']] ?? null, $criterion['unit']) }} (rating {{ $formatRating($item->ratings[$criterion['code']] ?? null) }}, tidak masuk nilai V)</div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
                <div class="table-responsive ka-hrd-table">
                    <table class="table ka-table saw-table">
                        <thead>
                            <tr>
                                <th>Peringkat</th><th>Karyawan</th><th>Hari kerja aktif</th><th>Total jam kerja</th>
                                @foreach ($scoringCriteria as $criterion)
                                    <th title="{{ $criterion['name'] }} ({{ $criterion['unit'] }}), bobot {{ $number($criterion['weight'], 2) }} poin">{{ $criterion['code'] }} <span class="saw-th-name">{{ $criterion['name'] }}</span></th>
                                @endforeach
                                <th>Nilai V</th>
                                <th title="Kelebihan durasi kerja di atas panjang shift; hanya informasi, tidak menutup hutang jam dan tidak masuk nilai V">Jam lebih (info)</th>
                                @foreach ($bonusCriteria as $criterion)
                                    <th title="Bonus: dihitung dan ditampilkan, tetapi tidak masuk bobot, nilai V, dan peringkat">{{ $criterion['code'] }} {{ $criterion['name'] }} <span class="badge bg-info text-dark">bonus</span></th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($items as $item)
                                <tr>
                                    <td class="text-nowrap"><strong>{{ $item->rank_no }}</strong></td>
                                    <td>{{ $item->employee?->full_name ?? '-' }}</td>
                                    <td>{{ $number($item->metrics['active_days'] ?? null) }} hari</td>
                                    <td class="text-nowrap">{{ $number($item->metrics['work_hours'] ?? null) }} jam</td>
                                    @foreach ($scoringCriteria as $criterion)
                                        <td class="text-nowrap">{{ $formatValue($item->metrics[$criterion['metric_key']] ?? null, $criterion['unit']) }} <span class="badge bg-light text-dark" title="rating">{{ $formatRating($item->ratings[$criterion['code']] ?? null) }}</span></td>
                                    @endforeach
                                    <td><strong>{{ number_format($item->preference_value, 4, ',', '.') }}</strong></td>
                                    <td class="text-nowrap text-muted">{{ $number($item->metrics['extra_hours'] ?? null) }} jam</td>
                                    @foreach ($bonusCriteria as $criterion)
                                        <td>{{ $formatValue($item->metrics[$criterion['metric_key']] ?? null, $criterion['unit']) }} <span class="badge bg-light text-dark">{{ $formatRating($item->ratings[$criterion['code']] ?? null) }}</span></td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $items->links() }}
                <div class="ka-hrd-meta mt-2">
                    <strong>Cara membaca.</strong> Angka kecil di samping nilai adalah rating 1-5 dari tabel rating di menu Kriteria @if (! $hasOldCost)(5 = terbaik)@endif.
                    Rating dibagi rating terbesar pada periode itu (r), lalu nilai V = jumlah (poin x r) dibagi jumlah poin. V terbesar = peringkat 1.
                    @if ($hasOldCost) Pada kriteria cost lama (C2, C3, C4) rating 1 adalah terbaik. @endif
                    Jam lebih hanya informasi dan tidak masuk nilai V.@if ($bonusCriteria !== []) Kolom bonus (lembur) dihitung dan ditampilkan sebagai tambahan informasi; tidak masuk bobot, nilai V, dan peringkat.@endif
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
