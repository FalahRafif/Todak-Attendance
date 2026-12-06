@extends('layouts.admin.admin')
@section('title', $title)
@include('pages.hrd.partials.mobile-styles')
@section('content')
@include('pages.admin.modules.partials.flash')
<div class="ka-hrd-shell">
    <div class="ka-hrd-toolbar">
        <div>
            <h2 class="ka-page-title">{{ $title }}</h2>
            <p class="ka-page-subtitle">Bobot kriteria (jumlah kriteria aktif harus 100%) dan batas bawah tiap rating. Perubahan berlaku pada penghitungan berikutnya; hasil yang sudah dihitung tidak berubah.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('hrd.saw.criteria.update') }}">
        @csrf
        @method('PUT')
        @if ($errors->any())
            <div class="alert alert-danger py-2">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
        @endif
        <div class="card custom-card ka-card mb-3">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table ka-table align-middle">
                        <thead>
                            <tr>
                                <th>Kode</th><th>Kriteria</th><th>Jenis</th><th>Satuan</th><th style="width:110px">Bobot (%)</th><th>Aktif</th>
                                <th colspan="5" class="text-center">Batas bawah nilai untuk rating 1 sampai 5</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($criteria as $criterion)
                                <tr>
                                    <td><strong>{{ $criterion->code }}</strong></td>
                                    <td>{{ $criterion->name }}<div class="ka-hrd-meta">{{ $criterion->description }}</div></td>
                                    <td>{{ $criterion->type === 'benefit' ? 'Benefit (makin besar makin baik)' : 'Cost (makin kecil makin baik)' }}</td>
                                    <td>{{ $criterion->unit }}</td>
                                    <td><input type="number" step="0.01" min="0" max="100" name="weights[{{ $criterion->code }}]" value="{{ old('weights.'.$criterion->code, rtrim(rtrim(number_format($criterion->weight * 100, 2, '.', ''), '0'), '.')) }}" class="form-control"></td>
                                    <td><input type="checkbox" class="form-check-input" name="active[{{ $criterion->code }}]" value="1" @checked(old('weights') ? old('active.'.$criterion->code) : $criterion->is_active)></td>
                                    @foreach ($criterion->scales as $scale)
                                        <td style="min-width:90px">
                                            <label class="ka-hrd-meta mb-0">Rating {{ $scale->rating }}</label>
                                            <input type="number" step="0.01" min="0" name="scales[{{ $criterion->code }}][{{ $scale->rating }}]" value="{{ old('scales.'.$criterion->code.'.'.$scale->rating, rtrim(rtrim(number_format($scale->min_value, 2, '.', ''), '0'), '.')) }}" class="form-control" @readonly($scale->rating === 1)>
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="ka-hrd-meta">
                    Cara membaca: nilai masuk ke rating dengan batas bawah terbesar yang tidak melebihi nilai itu. Rating 1 selalu mulai dari 0.
                    Pada kriteria benefit rating 5 adalah terbaik (nilai terbesar). Pada kriteria cost rating 1 adalah terbaik (nilai terkecil), sehingga nilai 0 tidak membuat pembagian nol.
                    Nilai awal adalah usulan dan belum diputuskan.
                </p>
                <button class="btn btn-primary">Simpan</button>
            </div>
        </div>
    </form>
</div>
@endsection
