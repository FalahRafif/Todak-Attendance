@extends('layouts.admin.admin')
@section('title', $title)
@include('pages.hrd.partials.mobile-styles')
@include('pages.hrd.partials.saw-styles')
@push('styles')
<style>
    .saw-weight-widget { position: sticky; top: 4.25rem; z-index: 30; }
    .saw-weight-track { height: 10px; border-radius: 999px; background: rgba(100, 116, 139, .2); overflow: hidden; }
    .saw-weight-track > span { display: block; height: 100%; width: 0; border-radius: 999px; background: #0f4c81; transition: width .2s; }
    .saw-weight-track > span.is-ok { background: #10b981; }
    .saw-weight-track > span.is-under { background: #f59e0b; }
    .saw-weight-track > span.is-over { background: #ef4444; }
    .saw-weight-chip { display: inline-flex; align-items: center; gap: .35rem; border: 1px solid #dbe4f0; border-radius: 999px; padding: .15rem .6rem; font-size: .85rem; background: #fff; }
    .saw-weight-chip strong { font-variant-numeric: tabular-nums; }
    [data-theme-mode="dark"] .saw-weight-chip { background: var(--ka-surface, #1f2937); border-color: var(--ka-line, rgba(255, 255, 255, .1)); }
    .saw-bar { height: 6px; border-radius: 999px; background: rgba(100, 116, 139, .2); overflow: hidden; margin-top: .3rem; }
    .saw-bar-fill { display: block; height: 100%; width: 0; background: #0f4c81; border-radius: 999px; transition: width .2s; }
    .saw-rating-table th { font-size: .78rem; font-weight: 600; color: #64748b; }
    .saw-rating-table td, .saw-rating-table th { padding: .4rem .5rem; vertical-align: middle; }
    .saw-weight-input { width: 6.5rem; }
    .saw-share-box { min-width: 7.5rem; }
</style>
@endpush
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
@section('content')
@include('pages.admin.modules.partials.flash')
<div class="ka-hrd-shell">
    <div class="ka-hrd-toolbar">
        <div>
            <h2 class="ka-page-title">Kriteria dan Bobot</h2>
            <p class="ka-page-subtitle">Atur seberapa penting tiap kriteria dan batas nilainya. Perubahan berlaku untuk perhitungan berikutnya; peringkat yang sudah ada tidak berubah.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('hrd.saw.criteria.update') }}">
        @csrf
        @method('PUT')
        @if ($errors->any())
            <div class="alert alert-danger py-2">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
        @endif

        {{-- Ringkasan bobot tetap terlihat saat halaman digulir --}}
        <div class="saw-weight-widget mb-3">
            <div class="card custom-card ka-card">
                <div class="card-body py-3">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div>
                            <div class="ka-hrd-meta">Total bobot kriteria aktif</div>
                            <div><strong id="saw-weight-total" class="fs-4">-</strong> <span class="ka-hrd-meta">dari 100</span> <span id="saw-weight-status" class="small fw-semibold ms-2"></span></div>
                        </div>
                        <button class="btn btn-primary px-4">Simpan perubahan</button>
                    </div>
                    <div class="saw-weight-track mt-2"><span id="saw-weight-fill"></span></div>
                    <div class="d-flex flex-wrap gap-2 mt-2">
                        @foreach ($active as $criterion)
                            <span class="saw-weight-chip {{ $criterion->is_bonus ? 'd-none' : '' }}" data-chip="{{ $criterion->code }}">{{ $criterion->code }} <strong data-chip-value="{{ $criterion->code }}">{{ $plain($criterion->weight) }}</strong></span>
                        @endforeach
                    </div>
                    <div class="ka-hrd-meta mt-1">Poin dijumlahkan dari kriteria aktif. Bobot tiap kriteria = poinnya dibagi total poin. Angka 100 hanya memudahkan membaca.</div>
                </div>
            </div>
        </div>

        <details class="mb-3">
            <summary class="ka-hrd-meta" style="cursor: pointer;">Cara membaca tabel rating</summary>
            <div class="ka-hrd-meta mt-2">
                <div>Nilai karyawan dicocokkan ke baris rating dengan batas bawah terbesar yang tidak melebihi nilai itu. Rentang di kolom kanan menunjukkan batasnya.</div>
                <div>Contoh K1: 0 hari alpa = rating 5, 1 hari = rating 4, 2 hari = 3, 3 hari = 2, 4 hari atau lebih = 1.</div>
            </div>
        </details>

        @foreach ($active as $criterion)
            @php
                $isBonus = old('scales') ? ! empty(old('bonus.'.$criterion->code)) : (bool) $criterion->is_bonus;
                $bestHigh = (bool) $criterion->rating_best_high;
                $goodHigh = $bestHigh || $criterion->type === 'benefit';
                $ratings = $bestHigh ? [5, 4, 3, 2, 1] : [1, 2, 3, 4, 5];
                $bestRating = $bestHigh ? 5 : 1;
                $byRating = $criterion->scales->keyBy('rating');
                $rangeText = $ranges($criterion);
            @endphp
            <div class="card custom-card ka-card mb-3 saw-criterion-card" data-code="{{ $criterion->code }}">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3">
                        <div class="flex-grow-1">
                            <h5 class="mb-1">{{ $criterion->code }} · {{ $criterion->name }} @if ($criterion->is_bonus)<span class="badge bg-info text-dark align-middle">Bonus</span>@endif</h5>
                            <div class="ka-hrd-meta">{{ $goodHigh ? 'Makin besar makin baik' : 'Makin kecil makin baik' }} · satuan {{ $criterion->unit }}</div>
                        </div>
                        <div class="d-flex align-items-end gap-3 flex-wrap">
                            <div>
                                <label class="ka-hrd-meta mb-1 d-block" for="weight-{{ $criterion->code }}">Poin</label>
                                <input id="weight-{{ $criterion->code }}" type="number" step="1" min="0" max="100" name="weights[{{ $criterion->code }}]" value="{{ $isBonus ? '' : old('weights.'.$criterion->code, $plain($criterion->weight)) }}" class="form-control saw-weight saw-weight-input" data-code="{{ $criterion->code }}" @disabled($isBonus)>
                            </div>
                            <div class="saw-share-box">
                                <div class="ka-hrd-meta">Bobot</div>
                                <strong class="saw-share" data-code="{{ $criterion->code }}">-</strong>
                                <div class="saw-bar"><span class="saw-bar-fill" data-code="{{ $criterion->code }}"></span></div>
                            </div>
                            <div class="d-flex flex-column gap-1 pb-1">
                                <div class="form-check mb-0">
                                    <input id="active-{{ $criterion->code }}" type="checkbox" class="form-check-input saw-active" data-code="{{ $criterion->code }}" name="active[{{ $criterion->code }}]" value="1" @checked(old('weights') ? old('active.'.$criterion->code) : $criterion->is_active)>
                                    <label class="form-check-label" for="active-{{ $criterion->code }}" title="Jika dimatikan, kriteria dipindah ke arsip saat disimpan">Aktif</label>
                                </div>
                                @if (! $bestHigh)
                                    <div class="form-check mb-0">
                                        <input id="bonus-{{ $criterion->code }}" type="checkbox" class="form-check-input saw-bonus" data-code="{{ $criterion->code }}" name="bonus[{{ $criterion->code }}]" value="1" @checked($isBonus)>
                                        <label class="form-check-label" for="bonus-{{ $criterion->code }}" title="Tetap dihitung dan ditampilkan, tetapi tidak masuk bobot, nilai V, dan peringkat">Bonus</label>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>

                    <details class="mt-2">
                        <summary class="ka-hrd-meta" style="cursor: pointer;">Penjelasan kriteria</summary>
                        <p class="ka-hrd-meta mt-1 mb-0">{{ $criterion->description }}</p>
                    </details>

                    <div class="table-responsive mt-3">
                        <table class="table table-sm saw-rating-table mb-0">
                            <thead>
                                <tr><th style="width: 9rem;">Rating</th><th style="width: 11rem;">Batas bawah</th><th>Rentang nilai karyawan</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($ratings as $rating)
                                    <tr>
                                        <td>
                                            <span class="saw-r{{ $goodHigh ? $rating : 6 - $rating }}">{{ $rating }}</span>
                                            @if ($rating === $bestRating)<span class="ka-hrd-meta">terbaik</span>@endif
                                        </td>
                                        <td>
                                            <input id="scale-{{ $criterion->code }}-{{ $rating }}" type="number" step="0.01" min="0" name="scales[{{ $criterion->code }}][{{ $rating }}]" value="{{ old('scales.'.$criterion->code.'.'.$rating, $plain($byRating[$rating]->min_value ?? 0)) }}" class="form-control form-control-sm" aria-label="Batas bawah rating {{ $rating }}" @readonly($rating === $bestRating)>
                                        </td>
                                        <td class="ka-hrd-meta">{{ $rangeText[$rating] ?? '' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endforeach
    </form>

    @if ($inactive->isNotEmpty())
        <details class="card custom-card ka-card mt-3" id="saw-archive">
            <summary class="card-body fw-semibold" style="cursor: pointer;">Arsip kriteria lama ({{ $inactive->count() }}), tidak dipakai perhitungan</summary>
            <div class="px-3 pb-3">
                <p class="ka-hrd-meta">Disimpan sebagai catatan dan tidak bisa diubah dari halaman ini. Hasil peringkat yang sudah dihitung tetap menyimpan salinan kriterianya.</p>
                <div class="table-responsive">
                    <table class="table ka-table mb-0">
                        <thead><tr><th>Kode</th><th>Nama</th><th>Arah nilai</th><th>Satuan</th><th>Poin terakhir</th></tr></thead>
                        <tbody>
                            @foreach ($inactive as $criterion)
                                <tr>
                                    <td>{{ $criterion->code }}</td>
                                    <td>{{ $criterion->name }} @if ($criterion->is_bonus)<span class="badge bg-info text-dark">Bonus</span>@endif</td>
                                    <td>{{ $criterion->rating_best_high || $criterion->type === 'benefit' ? 'Makin besar makin baik' : 'Makin kecil makin baik' }}</td>
                                    <td>{{ $criterion->unit }}</td>
                                    <td>{{ $criterion->is_bonus ? '-' : $plain($criterion->weight) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </details>
    @endif
</div>
@endsection

@push('scripts')
<script>
    (function () {
        var total = document.getElementById('saw-weight-total');
        var status = document.getElementById('saw-weight-status');
        var fill = document.getElementById('saw-weight-fill');
        function format(number) {
            return (Math.round(number * 100) / 100).toString().replace('.', ',');
        }
        function update() {
            var sum = 0;
            var counted = [];
            document.querySelectorAll('.saw-weight').forEach(function (input) {
                var code = input.dataset.code;
                var active = document.querySelector('.saw-active[data-code="' + code + '"]');
                var bonus = document.querySelector('.saw-bonus[data-code="' + code + '"]');
                input.disabled = !!(bonus && bonus.checked);
                var on = !!(active && active.checked && !input.disabled);
                var chip = document.querySelector('[data-chip="' + code + '"]');
                if (chip) { chip.classList.toggle('d-none', !on); }
                var value = document.querySelector('[data-chip-value="' + code + '"]');
                if (value) { value.textContent = format(parseFloat(input.value) || 0); }
                if (on) { sum += parseFloat(input.value) || 0; counted.push(input); }
            });
            document.querySelectorAll('.saw-share').forEach(function (el) { el.textContent = '-'; });
            document.querySelectorAll('.saw-bar-fill').forEach(function (el) { el.style.width = '0%'; });
            counted.forEach(function (input) {
                var code = input.dataset.code;
                var share = document.querySelector('.saw-share[data-code="' + code + '"]');
                var bar = document.querySelector('.saw-bar-fill[data-code="' + code + '"]');
                if (sum > 0) {
                    var percent = (parseFloat(input.value) || 0) / sum * 100;
                    if (share) { share.textContent = format(percent) + '%'; }
                    if (bar) { bar.style.width = Math.min(100, percent).toFixed(1) + '%'; }
                }
            });

            total.textContent = format(sum) + ' / 100';
            fill.style.width = Math.min(100, Math.max(0, sum)) + '%';
            fill.className = sum === 100 ? 'is-ok' : (sum > 100 ? 'is-over' : 'is-under');
            if (counted.length === 0) {
                status.textContent = 'Belum ada kriteria aktif';
                status.className = 'small fw-semibold ms-2 text-danger';
            } else if (sum === 100) {
                status.textContent = 'Pas 100';
                status.className = 'small fw-semibold ms-2 text-success';
            } else if (sum < 100) {
                status.textContent = 'Sisa ' + format(100 - sum) + ' poin';
                status.className = 'small fw-semibold ms-2 text-warning';
            } else {
                status.textContent = 'Lebih ' + format(sum - 100) + ' poin';
                status.className = 'small fw-semibold ms-2 text-danger';
            }
        }
        document.querySelectorAll('.saw-weight, .saw-active, .saw-bonus').forEach(function (el) { el.addEventListener('input', update); el.addEventListener('change', update); });
        update();
    })();
</script>
@endpush
