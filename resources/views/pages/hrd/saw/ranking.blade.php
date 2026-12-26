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
    $isAnnual = $type === 'annual';
    $formatRating = static fn ($rating): string => $rating === null ? '-' : rtrim(rtrim(number_format((float) $rating, 2, ',', '.'), '0'), ',');
    $formatValue = static function ($value, string $unit): string {
        if ($value === null) {
            return '-';
        }

        return ($unit === '%' ? number_format((float) $value, 2, ',', '.') : number_format((float) $value, 0, ',', '.')).' '.$unit;
    };
@endphp
<div class="ka-hrd-shell">
    <div class="ka-hrd-toolbar">
        <div>
            <h2 class="ka-page-title">{{ $title }}</h2>
            <p class="ka-page-subtitle">Peringkat dihitung dari data absensi dengan metode Simple Additive Weighting. Bobot dan skala rating diatur di menu Kriteria dan Bobot SAW.</p>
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
                    <select name="type" class="form-control" title="Tahunan = rata-rata nilai V bulanan dari 12 bulan yang berakhir pada bulan terpilih">
                        <option value="monthly" @selected($type === 'monthly')>Bulanan</option>
                        <option value="annual" @selected($type === 'annual')>Tahunan (12 bulan sampai bulan ini)</option>
                    </select>
                </div>
                <div class="col-6 col-md-2"><input type="number" name="year" value="{{ $year }}" class="form-control" placeholder="Tahun"></div>
                <div class="col-6 col-md-2">
                    <select name="month" class="form-control">
                        @foreach ($monthNames as $number => $name)
                            <option value="{{ $number }}" @selected($month === $number)>{{ $name }}</option>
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
                <div class="text-center text-muted py-4">Periode {{ $isAnnual ? '12 bulan berakhir '.$monthNames[$month].' '.$year : $monthNames[$month].' '.$year }} belum dihitung. Klik Hitung.</div>
            @else
                <p class="ka-hrd-meta">
                    Periode {{ $run->start_date->format('d/m/Y') }} sampai {{ $run->end_date->format('d/m/Y') }}, {{ $run->total_employees }} karyawan,
                    dihitung {{ $run->generated_at?->format('d/m/Y H:i') ?? '-' }}.
                    @if ($isAnnual) Nilai V adalah rata-rata V bulanan; kolom kriteria menampilkan total 12 bulan dan rating rata-rata. @endif
                </p>
                <div class="ka-hrd-card-list">
                    @foreach ($items as $item)
                        <div class="ka-hrd-item">
                            <div class="d-flex justify-content-between gap-2">
                                <div>
                                    <div class="ka-hrd-item-title">#{{ $item->rank_no }} {{ $item->employee?->full_name ?? '(Karyawan Dihapus)' }}</div>
                                    <div class="ka-hrd-meta">{{ $item->employee?->employee_number ?? '-' }} · {{ $item->employee?->department?->name ?? '-' }}</div>
                                </div>
                                <span class="ka-hrd-pill">V {{ number_format($item->preference_value, 4, ',', '.') }}</span>
                            </div>
                            @foreach ($scoringCriteria as $criterion)
                                <div class="ka-hrd-meta mt-1">{{ $criterion['code'] }} {{ $criterion['name'] }}: {{ $formatValue($item->metrics[$criterion['metric_key']] ?? null, $criterion['unit']) }} (rating {{ $formatRating($item->ratings[$criterion['code']] ?? null) }})</div>
                            @endforeach
                            @foreach ($bonusCriteria as $criterion)
                                <div class="ka-hrd-meta mt-1">Bonus {{ $criterion['code'] }} {{ $criterion['name'] }}: {{ $formatValue($item->metrics[$criterion['metric_key']] ?? null, $criterion['unit']) }} (rating {{ $formatRating($item->ratings[$criterion['code']] ?? null) }}, tidak masuk nilai V)</div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
                <div class="table-responsive ka-hrd-table">
                    <table class="table ka-table">
                        <thead>
                            <tr>
                                <th>Peringkat</th><th>NIK</th><th>Karyawan</th><th>Departemen</th>
                                @if ($isAnnual)<th>Bulan</th>@endif
                                @foreach ($scoringCriteria as $criterion)
                                    <th title="{{ $criterion['name'] }} ({{ $criterion['type'] === 'benefit' ? 'benefit' : 'cost' }}, bobot {{ rtrim(rtrim(number_format($criterion['weight'] * 100, 2, '.', ''), '0'), '.') }}%)">{{ $criterion['code'] }} {{ $criterion['name'] }}</th>
                                @endforeach
                                <th>Nilai V</th>
                                @foreach ($bonusCriteria as $criterion)
                                    <th title="Bonus: dihitung dan ditampilkan, tetapi tidak masuk bobot, nilai V, dan peringkat">{{ $criterion['code'] }} {{ $criterion['name'] }} <span class="badge bg-info text-dark">bonus</span></th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($items as $item)
                                <tr>
                                    <td class="text-nowrap"><strong>{{ $item->rank_no }}</strong></td>
                                    <td class="text-nowrap">{{ $item->employee?->employee_number ?? '-' }}</td>
                                    <td>{{ $item->employee?->full_name ?? '-' }}</td>
                                    <td>{{ $item->employee?->department?->name ?? '-' }}</td>
                                    @if ($isAnnual)<td>{{ $item->months_counted }}</td>@endif
                                    @foreach ($scoringCriteria as $criterion)
                                        <td>{{ $formatValue($item->metrics[$criterion['metric_key']] ?? null, $criterion['unit']) }} <span class="badge bg-light text-dark">{{ $formatRating($item->ratings[$criterion['code']] ?? null) }}</span></td>
                                    @endforeach
                                    <td><strong>{{ number_format($item->preference_value, 4, ',', '.') }}</strong></td>
                                    @foreach ($bonusCriteria as $criterion)
                                        <td>{{ $formatValue($item->metrics[$criterion['metric_key']] ?? null, $criterion['unit']) }} <span class="badge bg-light text-dark">{{ $formatRating($item->ratings[$criterion['code']] ?? null) }}</span></td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $items->links() }}
                <p class="ka-hrd-meta mt-2">Angka kecil di samping nilai adalah rating 1-5. Pada kriteria cost (C2, C3, C4) rating 1 adalah terbaik.@if ($bonusCriteria !== []) Kolom bonus (lembur) dihitung dan ditampilkan sebagai tambahan informasi; tidak masuk bobot, nilai V, dan peringkat.@endif</p>
            @endif
        </div>
    </div>
</div>
@endsection
