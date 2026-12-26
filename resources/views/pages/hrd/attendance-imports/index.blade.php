@extends('layouts.admin.admin')
@section('title', $title)
@include('pages.hrd.partials.mobile-styles')
@section('content')
@include('pages.admin.modules.partials.flash')
@php
    $labels = ['hari libur' => 'Hari libur (dicatat sebagai data libur)'];
@endphp
<div class="ka-hrd-shell">
    <div class="ka-hrd-toolbar">
        <div>
            <h2 class="ka-page-title">{{ $title }}</h2>
            <p class="ka-page-subtitle">Memasukkan absensi lama dari ekspor dashboard mesin fingerprint (CSV) agar peringkat kedisiplinan dapat dihitung untuk bulan sebelum aplikasi dipakai.</p>
        </div>
    </div>

    <div class="card custom-card ka-card mb-3">
        <div class="card-body">
            @if ($errors->any())
                <div class="alert alert-danger py-2">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
            @endif
            <form method="POST" action="{{ route('hrd.attendance-imports.store') }}" enctype="multipart/form-data" class="row g-2 align-items-end">
                @csrf
                <div class="col-12 col-md-6">
                    <label class="ka-hrd-meta mb-0" for="import-file">Berkas CSV</label>
                    <input id="import-file" type="file" name="file" accept=".csv,text/csv" class="form-control" required>
                </div>
                <div class="col-12 col-md-3">
                    <div class="form-check">
                        <input id="import-dry-run" type="checkbox" class="form-check-input" name="dry_run" value="1" checked>
                        <label class="form-check-label" for="import-dry-run">Uji coba dulu (tidak menyimpan)</label>
                    </div>
                </div>
                <div class="col-12 col-md-3"><button class="btn btn-primary w-100">Proses</button></div>
            </form>
            <div class="ka-hrd-meta mt-3">
                <strong>Format.</strong> Kolom wajib: Tanggal, Nama, Scan Masuk, Scan Pulang, Pengecualian (kolom lain diabaikan). Tanggal "2 Jan 2026" atau "2026-01-02"; jam "8:05"; kosong ditulis "-".
                Nama harus sama dengan nama lengkap karyawan di aplikasi.
                Pengecualian: Libur Nasional menjadi data hari libur; Cuti dan Cuti Bersama menjadi status cuti; Sakit dan Izin menjadi status sakit dan izin; WFH menjadi mode kerja WFH dan dinilai seperti hari kantor; Dinas Luar menjadi mode kerja dinas luar (jam tidak dinilai); baris tanpa scan dan tanpa pengecualian tidak disimpan (alpa).
                Menit terlambat dan durasi dihitung ulang dari jam scan dan shift karyawan pada tanggal itu. Absensi yang dicatat lewat aplikasi tidak ditimpa; impor ulang berkas yang sama memperbarui hasil impor sebelumnya.
            </div>
        </div>
    </div>

    @if ($result)
        <div class="card custom-card ka-card mb-3">
            <div class="card-body">
                <h5>{{ $result['dry_run'] ? 'Hasil uji coba (belum disimpan)' : 'Hasil impor' }}: {{ $result['file_name'] }}</h5>
                <p class="ka-hrd-meta mb-2">
                    {{ $result['rows_total'] }} baris, {{ $result['employees'] }} karyawan, tanggal {{ $result['first_date'] ?? '-' }} sampai {{ $result['last_date'] ?? '-' }}.
                    Dibuat {{ $result['created'] }}, diperbarui {{ $result['updated'] }}, dilewati {{ $result['skipped'] }}, ditolak {{ $result['rejected'] }}, hari libur baru {{ $result['holidays_created'] }}.
                </p>
                <div class="row g-3">
                    <div class="col-12 col-md-4">
                        <div class="ka-hrd-meta"><strong>Per pengecualian</strong></div>
                        @foreach ($result['by_exception'] as $exception => $count)<div class="ka-hrd-meta">{{ $exception === '-' ? '(tanpa pengecualian)' : $exception }}: {{ $count }}</div>@endforeach
                    </div>
                    <div class="col-12 col-md-4">
                        <div class="ka-hrd-meta"><strong>Dilewati</strong></div>
                        @forelse ($result['skip_reasons'] as $reason => $count)<div class="ka-hrd-meta">{{ $labels[$reason] ?? ucfirst($reason) }}: {{ $count }}</div>@empty<div class="ka-hrd-meta">-</div>@endforelse
                    </div>
                    <div class="col-12 col-md-4">
                        <div class="ka-hrd-meta"><strong>Ditolak</strong></div>
                        @forelse ($result['reject_reasons'] as $reason => $count)<div class="ka-hrd-meta text-danger">{{ ucfirst($reason) }}: {{ $count }}</div>@empty<div class="ka-hrd-meta">-</div>@endforelse
                        @if ($result['unknown_names'] !== [])<div class="ka-hrd-meta text-danger">Nama tidak dikenal: {{ implode(', ', $result['unknown_names']) }}</div>@endif
                    </div>
                </div>
            </div>
        </div>
    @endif

    <div class="card custom-card ka-card">
        <div class="card-body">
            <h5>Riwayat impor</h5>
            <div class="table-responsive ka-hrd-table">
                <table class="table ka-table">
                    <thead><tr><th>Waktu impor</th><th>Berkas</th><th>Rentang tanggal</th><th>Baris</th><th>Dibuat</th><th>Diperbarui</th><th>Dilewati</th><th>Ditolak</th><th>Oleh</th></tr></thead>
                    <tbody>
                        @forelse ($imports as $import)
                            <tr>
                                <td class="text-nowrap">{{ $import->imported_at?->format('d/m/Y H:i') ?? '-' }}</td>
                                <td>{{ $import->file_name }}</td>
                                <td class="text-nowrap">{{ $import->first_date?->format('d/m/Y') ?? '-' }} - {{ $import->last_date?->format('d/m/Y') ?? '-' }}</td>
                                <td>{{ $import->rows_total }}</td>
                                <td>{{ $import->rows_created }}</td>
                                <td>{{ $import->rows_updated }}</td>
                                <td>{{ $import->rows_skipped }}</td>
                                <td>{{ $import->rows_rejected }}</td>
                                <td>{{ $import->importer?->name ?? '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="text-center text-muted">Belum ada impor.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="ka-hrd-card-list">
                @foreach ($imports as $import)
                    <div class="ka-hrd-item">
                        <div class="ka-hrd-item-title">{{ $import->file_name }}</div>
                        <div class="ka-hrd-meta">{{ $import->imported_at?->format('d/m/Y H:i') ?? '-' }} · {{ $import->first_date?->format('d/m/Y') ?? '-' }} - {{ $import->last_date?->format('d/m/Y') ?? '-' }}</div>
                        <div class="ka-hrd-meta">Baris {{ $import->rows_total }} · dibuat {{ $import->rows_created }} · diperbarui {{ $import->rows_updated }} · dilewati {{ $import->rows_skipped }} · ditolak {{ $import->rows_rejected }}</div>
                    </div>
                @endforeach
            </div>
            {{ $imports->links() }}
        </div>
    </div>
</div>
@endsection
