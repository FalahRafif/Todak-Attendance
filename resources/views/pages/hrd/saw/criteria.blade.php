@extends('layouts.admin.admin')
@section('title', $title)
@include('pages.hrd.partials.mobile-styles')
@section('content')
@include('pages.admin.modules.partials.flash')
@php
    $trim = static fn ($number): string => rtrim(rtrim(number_format((float) $number, 2, ',', '.'), '0'), ',');
    $plain = static fn ($number): string => rtrim(rtrim(number_format((float) $number, 2, '.', ''), '0'), '.');
    $active = $criteria->where('is_active', true);
    $inactive = $criteria->where('is_active', false);
    // Rentang tiap rating dari batas bawah: rating r berlaku dari batasnya sampai sebelum batas rating yang lebih buruk.
    $ranges = static function ($criterion) use ($trim): array {
        $scales = $criterion->scales->sortBy('min_value')->values();
        $ranges = [];
        foreach ($scales as $index => $scale) {
            $next = $scales[$index + 1] ?? null;
            $ranges[$scale->rating] = $next === null
                ? $trim($scale->min_value).' '.$criterion->unit.' atau lebih'
                : ($criterion->unit === 'hari' && floor((float) $scale->min_value) == (float) $scale->min_value && (float) $next->min_value - (float) $scale->min_value === 1.0
                    ? $trim($scale->min_value).' hari'
                    : $trim($scale->min_value).' sampai kurang dari '.$trim($next->min_value).' '.$criterion->unit);
        }

        return $ranges;
    };
@endphp
<div class="ka-hrd-shell">
    <div class="ka-hrd-toolbar">
        <div>
            <h2 class="ka-page-title">{{ $title }}</h2>
            <p class="ka-page-subtitle">Poin bobot kriteria (bilangan bulat; bobot = poin dibagi jumlah poin kriteria aktif) dan tabel rating tiap kriteria. Perubahan berlaku pada penghitungan berikutnya; hasil yang sudah dihitung tidak berubah.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('hrd.saw.criteria.update') }}">
        @csrf
        @method('PUT')
        @if ($errors->any())
            <div class="alert alert-danger py-2">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
        @endif

        @foreach ([$active, $inactive] as $groupIndex => $group)
            @if ($groupIndex === 1 && $group->isNotEmpty())
                <details class="mb-3">
                    <summary class="ka-hrd-meta mb-2">Kriteria lama yang tidak aktif ({{ $group->count() }}): dipakai pada versi sebelumnya; centang Aktif untuk memakainya lagi</summary>
            @endif
            @foreach ($group as $criterion)
                @php
                    $isBonus = old('scales') ? ! empty(old('bonus.'.$criterion->code)) : (bool) $criterion->is_bonus;
                    $bestHigh = (bool) $criterion->rating_best_high;
                    $ratings = $bestHigh ? [5, 4, 3, 2, 1] : [1, 2, 3, 4, 5];
                    $bestRating = $bestHigh ? 5 : 1;
                    $byRating = $criterion->scales->keyBy('rating');
                    $rangeText = $ranges($criterion);
                @endphp
                <div class="card custom-card ka-card mb-3 saw-criterion-card" data-code="{{ $criterion->code }}">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3">
                            <div>
                                <h5 class="mb-0">{{ $criterion->code }} · {{ $criterion->name }} @if ($criterion->is_bonus)<span class="badge bg-info text-dark align-middle">Bonus</span>@endif</h5>
                                <div class="ka-hrd-meta">
                                    {{ $criterion->type === 'benefit' ? 'Makin besar makin baik' : 'Makin kecil makin baik' }} · satuan {{ $criterion->unit }} ·
                                    {{ $bestHigh || $criterion->type === 'benefit' ? 'rating 5 = terbaik' : 'rating 1 = terbaik' }}
                                </div>
                            </div>
                            <div class="d-flex align-items-end gap-3 flex-wrap">
                                <div>
                                    <label class="ka-hrd-meta mb-0" for="weight-{{ $criterion->code }}">Poin</label>
                                    <input id="weight-{{ $criterion->code }}" type="number" step="1" min="0" max="100" name="weights[{{ $criterion->code }}]" value="{{ $isBonus ? '' : old('weights.'.$criterion->code, $plain($criterion->weight)) }}" class="form-control saw-weight" data-code="{{ $criterion->code }}" style="width:90px" @disabled($isBonus)>
                                </div>
                                <div class="mb-2"><span class="ka-hrd-meta">Bobot</span> <strong class="saw-share" data-code="{{ $criterion->code }}">-</strong></div>
                                <div class="form-check mb-2">
                                    <input id="active-{{ $criterion->code }}" type="checkbox" class="form-check-input saw-active" data-code="{{ $criterion->code }}" name="active[{{ $criterion->code }}]" value="1" @checked(old('weights') ? old('active.'.$criterion->code) : $criterion->is_active)>
                                    <label class="form-check-label" for="active-{{ $criterion->code }}">Aktif</label>
                                </div>
                                @if (! $bestHigh)
                                    <div class="form-check mb-2">
                                        <input id="bonus-{{ $criterion->code }}" type="checkbox" class="form-check-input saw-bonus" data-code="{{ $criterion->code }}" name="bonus[{{ $criterion->code }}]" value="1" @checked($isBonus)>
                                        <label class="form-check-label" for="bonus-{{ $criterion->code }}" title="Tetap dihitung dan ditampilkan, tetapi tidak masuk bobot, nilai V, dan peringkat">Bonus (tanpa bobot)</label>
                                    </div>
                                @endif
                            </div>
                        </div>
                        <p class="ka-hrd-meta mt-2 mb-2">{{ $criterion->description }}</p>
                        <div class="row g-2">
                            @foreach ($ratings as $rating)
                                <div class="col-6 col-md">
                                    <label class="ka-hrd-meta mb-0" for="scale-{{ $criterion->code }}-{{ $rating }}">Rating {{ $rating }}{{ $rating === $bestRating ? ' (terbaik, mulai 0)' : '' }} · batas bawah</label>
                                    <input id="scale-{{ $criterion->code }}-{{ $rating }}" type="number" step="0.01" min="0" name="scales[{{ $criterion->code }}][{{ $rating }}]" value="{{ old('scales.'.$criterion->code.'.'.$rating, $plain($byRating[$rating]->min_value ?? 0)) }}" class="form-control" @readonly($rating === $bestRating)>
                                    <div class="ka-hrd-meta">{{ $rangeText[$rating] ?? '' }}</div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endforeach
            @if ($groupIndex === 1 && $group->isNotEmpty())
                </details>
            @endif
        @endforeach

        <div class="card custom-card ka-card mb-3">
            <div class="card-body">
                <p class="ka-hrd-meta">
                    Cara membaca: nilai metrik masuk ke rating dengan batas bawah terbesar yang tidak melebihi nilai itu; teks di bawah tiap kotak menunjukkan rentangnya.
                    Contoh K1: 0 hari alpa = rating 5, 1 hari = 4, 2 hari = 3, 3 hari = 2, 4 hari atau lebih = 1.
                    Nilai V = jumlah (poin x r) dibagi jumlah poin, dengan r = rating dibagi rating terbesar pada periode itu.
                </p>
                <div class="d-flex align-items-center gap-3 flex-wrap">
                    <button class="btn btn-primary">Simpan</button>
                    <span class="ka-hrd-meta">Jumlah poin kriteria aktif yang masuk skor: <strong id="saw-weight-total">-</strong></span>
                </div>
            </div>
        </div>
    </form>
</div>
<script>
    (function () {
        var total = document.getElementById('saw-weight-total');
        function update() {
            var sum = 0;
            var counted = [];
            document.querySelectorAll('.saw-weight').forEach(function (input) {
                var active = document.querySelector('.saw-active[data-code="' + input.dataset.code + '"]');
                var bonus = document.querySelector('.saw-bonus[data-code="' + input.dataset.code + '"]');
                input.disabled = !!(bonus && bonus.checked);
                if (active && active.checked && !input.disabled) { sum += parseFloat(input.value) || 0; counted.push(input); }
            });
            document.querySelectorAll('.saw-share').forEach(function (el) { el.textContent = '-'; });
            counted.forEach(function (input) {
                var share = document.querySelector('.saw-share[data-code="' + input.dataset.code + '"]');
                if (share && sum > 0) { share.textContent = (Math.round((parseFloat(input.value) || 0) / sum * 1000) / 10).toString().replace('.', ',') + '%'; }
            });
            total.textContent = sum + ' poin';
            total.style.color = sum > 0 ? '#198754' : '#dc3545';
        }
        document.querySelectorAll('.saw-weight, .saw-active, .saw-bonus').forEach(function (el) { el.addEventListener('input', update); el.addEventListener('change', update); });
        update();
    })();
</script>
@endsection
