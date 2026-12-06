@extends('layouts.admin.admin')
@section('title', $title)
@include('pages.hrd.partials.mobile-styles')
@section('content')
@include('pages.admin.modules.partials.flash')
@php
    $trim = static fn ($number): string => rtrim(rtrim(number_format((float) $number, 2, '.', ''), '0'), '.');
@endphp
<div class="ka-hrd-shell">
    <div class="ka-hrd-toolbar">
        <div>
            <h2 class="ka-page-title">{{ $title }}</h2>
            <p class="ka-page-subtitle">Bobot kriteria (jumlah kriteria aktif yang masuk skor harus 100%) dan batas bawah tiap rating. Kriteria bonus tetap dihitung dan ditampilkan, tetapi tidak masuk bobot, nilai V, dan peringkat. Perubahan berlaku pada penghitungan berikutnya; hasil yang sudah dihitung tidak berubah.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('hrd.saw.criteria.update') }}">
        @csrf
        @method('PUT')
        @if ($errors->any())
            <div class="alert alert-danger py-2">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
        @endif

        @foreach ($criteria as $criterion)
            @php
                $isBonus = old('scales') ? ! empty(old('bonus.'.$criterion->code)) : (bool) $criterion->is_bonus;
            @endphp
            <div class="card custom-card ka-card mb-3">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3">
                        <div>
                            <h5 class="mb-0">{{ $criterion->code }} · {{ $criterion->name }} @if ($criterion->is_bonus)<span class="badge bg-info text-dark align-middle">Bonus</span>@endif</h5>
                            <div class="ka-hrd-meta">{{ $criterion->type === 'benefit' ? 'Benefit (makin besar makin baik)' : 'Cost (makin kecil makin baik)' }} · satuan {{ $criterion->unit }}</div>
                        </div>
                        <div class="d-flex align-items-end gap-3 flex-wrap">
                            <div>
                                <label class="ka-hrd-meta mb-0" for="weight-{{ $criterion->code }}">Bobot (%)</label>
                                <input id="weight-{{ $criterion->code }}" type="number" step="0.01" min="0" max="100" name="weights[{{ $criterion->code }}]" value="{{ $isBonus ? '' : old('weights.'.$criterion->code, $trim($criterion->weight * 100)) }}" class="form-control saw-weight" data-code="{{ $criterion->code }}" style="width:110px" @disabled($isBonus)>
                            </div>
                            <div class="form-check mb-2">
                                <input id="active-{{ $criterion->code }}" type="checkbox" class="form-check-input saw-active" data-code="{{ $criterion->code }}" name="active[{{ $criterion->code }}]" value="1" @checked(old('weights') ? old('active.'.$criterion->code) : $criterion->is_active)>
                                <label class="form-check-label" for="active-{{ $criterion->code }}">Aktif</label>
                            </div>
                            <div class="form-check mb-2">
                                <input id="bonus-{{ $criterion->code }}" type="checkbox" class="form-check-input saw-bonus" data-code="{{ $criterion->code }}" name="bonus[{{ $criterion->code }}]" value="1" @checked($isBonus)>
                                <label class="form-check-label" for="bonus-{{ $criterion->code }}" title="Tetap dihitung dan ditampilkan, tetapi tidak masuk bobot, nilai V, dan peringkat">Bonus (tanpa bobot)</label>
                            </div>
                        </div>
                    </div>
                    <p class="ka-hrd-meta mt-2">{{ $criterion->description }}</p>
                    <div class="row g-2">
                        @foreach ($criterion->scales as $scale)
                            <div class="col-6 col-md">
                                <label class="ka-hrd-meta mb-0" for="scale-{{ $criterion->code }}-{{ $scale->rating }}">Rating {{ $scale->rating }}{{ $scale->rating === 1 ? ' (mulai dari 0)' : '' }}</label>
                                <input id="scale-{{ $criterion->code }}-{{ $scale->rating }}" type="number" step="0.01" min="0" name="scales[{{ $criterion->code }}][{{ $scale->rating }}]" value="{{ old('scales.'.$criterion->code.'.'.$scale->rating, $trim($scale->min_value)) }}" class="form-control" @readonly($scale->rating === 1)>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        @endforeach

        <div class="card custom-card ka-card mb-3">
            <div class="card-body">
                <p class="ka-hrd-meta">
                    Cara membaca: nilai masuk ke rating dengan batas bawah terbesar yang tidak melebihi nilai itu. Pada kriteria benefit rating 5 adalah terbaik (nilai terbesar).
                    Pada kriteria cost rating 1 adalah terbaik (nilai terkecil), sehingga nilai 0 tidak membuat pembagian nol. Nilai awal adalah usulan dan belum diputuskan.
                </p>
                <div class="d-flex align-items-center gap-3 flex-wrap">
                    <button class="btn btn-primary">Simpan</button>
                    <span class="ka-hrd-meta">Jumlah bobot kriteria aktif yang masuk skor (bukan bonus): <strong id="saw-weight-total">-</strong> (harus 100%)</span>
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
            document.querySelectorAll('.saw-weight').forEach(function (input) {
                var active = document.querySelector('.saw-active[data-code="' + input.dataset.code + '"]');
                var bonus = document.querySelector('.saw-bonus[data-code="' + input.dataset.code + '"]');
                input.disabled = !!(bonus && bonus.checked);
                if (active && active.checked && !input.disabled) { sum += parseFloat(input.value) || 0; }
            });
            sum = Math.round(sum * 100) / 100;
            total.textContent = sum + '%';
            total.style.color = Math.abs(sum - 100) > 0.01 ? '#dc3545' : '#198754';
        }
        document.querySelectorAll('.saw-weight, .saw-active, .saw-bonus').forEach(function (el) { el.addEventListener('input', update); el.addEventListener('change', update); });
        update();
    })();
</script>
@endsection
