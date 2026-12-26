@extends('layouts.admin.admin')
@section('title', $title)
@include('pages.hrd.partials.mobile-styles')
@push('styles')
<style>
    .imp-steps { display: flex; flex-wrap: wrap; gap: .5rem 1.25rem; list-style: none; padding: 0; margin: 0 0 1rem; }
    .imp-steps li { display: flex; align-items: center; gap: .5rem; color: #64748b; font-size: .9rem; }
    .imp-steps span { width: 1.6rem; height: 1.6rem; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-weight: 700; background: rgba(100, 116, 139, .15); }
    .imp-steps li.is-current { color: #0f4c81; font-weight: 600; }
    .imp-steps li.is-current span { background: #0f4c81; color: #fff; }
    .imp-mode .btn-check + .btn { border-radius: 999px; padding: .45rem 1rem; font-weight: 600; }

    .imp-stack { display: flex; height: 12px; border-radius: 999px; overflow: hidden; background: rgba(100, 116, 139, .15); }
    .imp-stack > span { display: block; height: 100%; }
    .imp-kpi { display: flex; align-items: center; gap: .75rem; border: 1px solid #e5edf7; border-radius: 16px; padding: .75rem .9rem; background: #fff; height: 100%; }
    .imp-kpi-icon { width: 2.5rem; height: 2.5rem; border-radius: 12px; display: inline-flex; align-items: center; justify-content: center; font-size: 1.25rem; flex-shrink: 0; }
    .imp-kpi-value { font-size: 1.35rem; font-weight: 800; line-height: 1.1; color: #0f172a; font-variant-numeric: tabular-nums; }
    .imp-callout { display: flex; gap: .6rem; align-items: flex-start; border-radius: 14px; padding: .75rem .9rem; font-size: .92rem; }
    .imp-callout i { font-size: 1.2rem; margin-top: .05rem; }
    .imp-callout-warn { background: rgba(245, 158, 11, .14); color: #92400e; }
    .imp-callout-ok { background: rgba(16, 185, 129, .14); color: #065f46; }
    .imp-details > summary { cursor: pointer; font-weight: 600; padding: .25rem 0; list-style-position: inside; }
    .imp-bar-row { display: grid; grid-template-columns: minmax(0, 1.4fr) minmax(0, 2fr) auto; align-items: center; gap: .6rem; margin-bottom: .5rem; font-size: .9rem; }
    .imp-bar { height: 8px; border-radius: 999px; background: rgba(100, 116, 139, .15); overflow: hidden; }
    .imp-bar > span { display: block; height: 100%; background: #0f4c81; border-radius: 999px; }
    .imp-bar-value { font-variant-numeric: tabular-nums; font-weight: 600; min-width: 3rem; text-align: right; }
    .imp-chip { display: inline-flex; align-items: center; gap: .3rem; border: 1px solid #dbe4f0; border-radius: 999px; padding: .2rem .65rem; font-size: .85rem; margin: 0 .3rem .4rem 0; background: #fff; }
    .imp-chip-danger { border-color: rgba(239, 68, 68, .4); color: #b91c1c; background: rgba(239, 68, 68, .06); }
    .imp-chip-muted { color: #475569; }

    [data-theme-mode="dark"] .imp-kpi, [data-theme-mode="dark"] .imp-chip { background: var(--ka-surface, #1f2937); border-color: var(--ka-line, rgba(255, 255, 255, .1)); }
    [data-theme-mode="dark"] .imp-kpi-value { color: var(--ka-text, #e5e7eb); }
    [data-theme-mode="dark"] .imp-chip-muted { color: #cbd5e1; }
    [data-theme-mode="dark"] .imp-callout-warn { color: #fcd34d; }
    [data-theme-mode="dark"] .imp-callout-ok { color: #6ee7b7; }
    [data-theme-mode="dark"] .imp-chip-danger { color: #fca5a5; }
    [data-theme-mode="dark"] .imp-steps li.is-current { color: #93c5fd; }
    [data-theme-mode="dark"] .imp-steps li.is-current span { background: #1d4ed8; }
</style>
@endpush
@section('content')
@include('pages.admin.modules.partials.flash')
@php
    $labels = ['hari libur' => 'Hari libur (dicatat sebagai data libur)'];
    $formatDate = static fn (?string $date): string => $date ? \Illuminate\Support\Carbon::parse($date)->format('d/m/Y') : '-';
    $count = static fn ($value): string => number_format((int) $value, 0, ',', '.');
@endphp
<div class="ka-hrd-shell">
    <div class="ka-hrd-toolbar">
        <div>
            <h2 class="ka-page-title">Impor Absensi Fingerprint</h2>
            <p class="ka-page-subtitle">Isi absensi bulan-bulan sebelum aplikasi dipakai, dari berkas ekspor mesin fingerprint (CSV).</p>
        </div>
    </div>

    <div class="card custom-card ka-card mb-3">
        <div class="card-body">
            @if ($errors->any())
                <div class="alert alert-danger py-2">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
            @endif

            <ol class="imp-steps">
                <li class="is-current"><span>1</span> Pilih berkas CSV</li>
                <li><span>2</span> Uji coba untuk memeriksa</li>
                <li><span>3</span> Simpan ke aplikasi</li>
            </ol>

            <form method="POST" action="{{ route('hrd.attendance-imports.store') }}" enctype="multipart/form-data" id="import-form">
                @csrf
                <div class="row g-3 align-items-end">
                    <div class="col-12 col-lg-5">
                        <label class="form-label fw-semibold" for="import-file">Berkas CSV dari mesin</label>
                        <input id="import-file" type="file" name="file" accept=".csv,text/csv" class="form-control" required>
                    </div>
                    <div class="col-12 col-lg-4">
                        <div class="form-label fw-semibold mb-1">Mode</div>
                        <div class="imp-mode d-flex flex-wrap gap-2" role="radiogroup" aria-label="Mode impor">
                            <input type="radio" class="btn-check" name="dry_run" id="mode-dry" value="1" checked>
                            <label class="btn btn-outline-warning" for="mode-dry"><i class="ri-eye-line"></i> Uji coba</label>
                            <input type="radio" class="btn-check" name="dry_run" id="mode-save" value="0">
                            <label class="btn btn-outline-success" for="mode-save"><i class="ri-save-3-line"></i> Simpan</label>
                        </div>
                        <div class="ka-hrd-meta mt-1" id="mode-hint">Hanya memeriksa berkas. Tidak ada data yang disimpan.</div>
                    </div>
                    <div class="col-12 col-lg-3"><button id="import-submit" class="btn btn-warning w-100 fw-semibold">Periksa berkas</button></div>
                </div>
            </form>

            <details class="imp-details mt-3">
                <summary>Format berkas yang benar</summary>
                <div class="table-responsive mt-2">
                    <table class="table table-sm ka-table mb-3">
                        <thead><tr><th>Kolom</th><th>Isi</th><th>Contoh</th></tr></thead>
                        <tbody>
                            <tr><td>Tanggal</td><td>Wajib</td><td>2 Jan 2026 atau 2026-01-02</td></tr>
                            <tr><td>Nama</td><td>Wajib, harus sama dengan nama lengkap karyawan</td><td>Nama Karyawan</td></tr>
                            <tr><td>Scan Masuk</td><td>Wajib, "-" jika kosong</td><td>08:05</td></tr>
                            <tr><td>Scan Pulang</td><td>Wajib, "-" jika kosong</td><td>17:02</td></tr>
                            <tr><td>Pengecualian</td><td>Wajib, "-" jika tidak ada</td><td>Cuti</td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="fw-semibold mb-1">Arti pengecualian</div>
                <div class="table-responsive">
                    <table class="table table-sm ka-table mb-2">
                        <thead><tr><th>Tulis di berkas</th><th>Yang dicatat di aplikasi</th></tr></thead>
                        <tbody>
                            <tr><td>Libur Nasional</td><td>Hari libur, bukan hari kerja</td></tr>
                            <tr><td>Cuti, Cuti Bersama</td><td>Cuti, dihitung sebagai cuti tahunan terpakai</td></tr>
                            <tr><td>Sakit</td><td>Sakit</td></tr>
                            <tr><td>Izin</td><td>Izin</td></tr>
                            <tr><td>WFH</td><td>Kerja dari rumah, dinilai seperti hari kantor; tanpa jam masuk dan pulang: absen tidak lengkap dan berhutang jam sehari</td></tr>
                            <tr><td>Dinas Luar</td><td>Dinas luar, jam tidak dinilai</td></tr>
                            <tr><td>- (ada scan)</td><td>Hadir di kantor</td></tr>
                            <tr><td>- (tanpa scan)</td><td>Tidak dicatat (alpa)</td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="ka-hrd-meta">Nama yang tidak dikenal ditolak. Absensi yang dicatat lewat aplikasi tidak ditimpa. Impor ulang berkas yang sama memperbarui hasil impor sebelumnya.</div>
            </details>
        </div>
    </div>

    @if ($result)
        @php
            $isDryRun = (bool) $result['dry_run'];
            $total = max(1, (int) $result['rows_total']);
            $parts = [
                ['Dibuat', (int) $result['created'], '#10b981', 'ri-add-circle-line'],
                ['Diperbarui', (int) $result['updated'], '#3b82f6', 'ri-refresh-line'],
                ['Dilewati', (int) $result['skipped'], '#94a3b8', 'ri-skip-forward-line'],
                ['Ditolak', (int) $result['rejected'], '#ef4444', 'ri-error-warning-line'],
            ];
            $exceptions = $result['by_exception'];
            $exceptionTotal = max(1, array_sum($exceptions));
            $balances = $result['leave_balances'] ?? [];
            $usedLeaveDays = array_sum(array_column($balances, 'used_days'));
            $openDetails = (int) $result['rejected'] > 0 || $result['unknown_names'] !== [];
        @endphp
        <div class="card custom-card ka-card mb-3" id="hasil-impor">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                    <div>
                        <div class="ka-hrd-meta"><i class="ri-file-list-3-line"></i> {{ $result['file_name'] }}</div>
                        <h5 class="mb-1">{{ $isDryRun ? 'Hasil uji coba' : 'Impor tersimpan' }}</h5>
                        <div class="ka-hrd-meta">{{ $formatDate($result['first_date']) }} sampai {{ $formatDate($result['last_date']) }} · {{ $count($result['employees']) }} karyawan</div>
                    </div>
                    @if ($isDryRun)
                        <span class="badge rounded-pill bg-warning text-dark px-3 py-2">Belum disimpan</span>
                    @else
                        <span class="badge rounded-pill bg-success px-3 py-2">Tersimpan</span>
                    @endif
                </div>

                <div class="imp-stack" role="img" aria-label="Komposisi {{ $count($total) }} baris">
                    @foreach ($parts as [$label, $value, $color, $icon])
                        @if ($value > 0)
                            <span style="width: {{ number_format($value / $total * 100, 2, '.', '') }}%; background: {{ $color }};" title="{{ $label }}: {{ $count($value) }}"></span>
                        @endif
                    @endforeach
                </div>

                <div class="row g-2 mt-1 mb-3">
                    @foreach ($parts as [$label, $value, $color, $icon])
                        <div class="col-6 col-md-3">
                            <div class="imp-kpi">
                                <span class="imp-kpi-icon" style="background: {{ $color }}22; color: {{ $color }};"><i class="{{ $icon }}"></i></span>
                                <div>
                                    <div class="imp-kpi-value {{ $label === 'Ditolak' && $value > 0 ? 'text-danger' : '' }}">{{ $count($value) }}</div>
                                    <div class="ka-hrd-meta">{{ $label }}</div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="ka-hrd-meta mb-3">{{ $count($result['rows_total']) }} baris dibaca · {{ $count($result['holidays_created']) }} hari libur baru · {{ $count($result['defaults_filled'] ?? 0) }} karyawan diisi departemen dan posisi bawaan</div>

                @if ($isDryRun)
                    <div class="imp-callout imp-callout-warn mb-3">
                        <i class="ri-information-line"></i>
                        <div><strong>Belum ada data yang disimpan.</strong> Jika hasilnya sesuai, pilih mode <strong>Simpan</strong> lalu proses berkas yang sama.</div>
                    </div>
                @elseif ($balances !== [])
                    <div class="imp-callout imp-callout-ok mb-3">
                        <i class="ri-checkbox-circle-line"></i>
                        <div><strong>Data tersimpan.</strong> Saldo cuti tahun {{ implode(', ', array_keys($balances)) }} dihitung ulang dengan {{ $count($usedLeaveDays) }} hari cuti terpakai.</div>
                    </div>
                @endif

                <details class="imp-details" @if ($openDetails) open @endif>
                    <summary>Rincian hasil</summary>
                    <div class="row g-4 mt-1">
                        <div class="col-12 col-lg-6">
                            <div class="fw-semibold mb-2">Pengecualian</div>
                            @foreach ($exceptions as $exception => $countValue)
                                <div class="imp-bar-row">
                                    <span>{{ $exception === '-' ? 'Tanpa pengecualian' : $exception }}</span>
                                    <span class="imp-bar"><span style="width: {{ number_format($countValue / $exceptionTotal * 100, 2, '.', '') }}%;"></span></span>
                                    <span class="imp-bar-value">{{ $count($countValue) }}</span>
                                </div>
                            @endforeach
                        </div>
                        <div class="col-12 col-lg-6">
                            <div class="fw-semibold mb-2">Dilewati</div>
                            @forelse ($result['skip_reasons'] as $reason => $countValue)
                                <span class="imp-chip imp-chip-muted">{{ $labels[$reason] ?? ucfirst($reason) }} · {{ $count($countValue) }}</span>
                            @empty
                                <div class="ka-hrd-meta mb-3">Tidak ada baris yang dilewati.</div>
                            @endforelse

                            <div class="fw-semibold mt-3 mb-2">Ditolak</div>
                            @forelse ($result['reject_reasons'] as $reason => $countValue)
                                <span class="imp-chip imp-chip-danger">{{ ucfirst($reason) }} · {{ $count($countValue) }}</span>
                            @empty
                                <div class="ka-hrd-meta">Tidak ada baris yang ditolak.</div>
                            @endforelse

                            @if ($result['unknown_names'] !== [])
                                <div class="fw-semibold mt-3 mb-2">Nama tidak dikenal</div>
                                @foreach ($result['unknown_names'] as $name)
                                    <span class="imp-chip imp-chip-danger">{{ $name }}</span>
                                @endforeach
                            @endif
                        </div>
                    </div>
                </details>
            </div>
        </div>
    @endif

    <div class="card custom-card ka-card">
        <div class="card-body">
            <h5 class="mb-3">Riwayat impor</h5>
            <div class="table-responsive ka-hrd-table">
                <table class="table ka-table">
                    <thead><tr><th>Waktu</th><th>Berkas</th><th>Periode</th><th>Baris</th><th>Hasil</th><th>Ditolak</th><th>Oleh</th></tr></thead>
                    <tbody>
                        @forelse ($imports as $import)
                            <tr>
                                <td class="text-nowrap">{{ $import->imported_at?->format('d/m/Y H:i') ?? '-' }}</td>
                                <td>{{ $import->file_name }}</td>
                                <td class="text-nowrap">{{ $import->first_date?->format('d/m/Y') ?? '-' }} – {{ $import->last_date?->format('d/m/Y') ?? '-' }}</td>
                                <td>{{ $import->rows_total }}</td>
                                <td class="text-nowrap">{{ $import->rows_created }} dibuat · {{ $import->rows_updated }} diperbarui</td>
                                <td>{{ $import->rows_rejected }}</td>
                                <td>{{ $import->importer?->name ?? '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted">Belum ada impor.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="ka-hrd-card-list">
                @forelse ($imports as $import)
                    <div class="ka-hrd-item">
                        <div class="ka-hrd-item-title">{{ $import->file_name }}</div>
                        <div class="ka-hrd-meta">{{ $import->imported_at?->format('d/m/Y H:i') ?? '-' }} · {{ $import->first_date?->format('d/m/Y') ?? '-' }} – {{ $import->last_date?->format('d/m/Y') ?? '-' }}</div>
                        <div class="ka-hrd-meta">{{ $import->rows_total }} baris · {{ $import->rows_created }} dibuat · {{ $import->rows_updated }} diperbarui · {{ $import->rows_rejected }} ditolak</div>
                    </div>
                @empty
                    <div class="text-center text-muted py-4">Belum ada impor.</div>
                @endforelse
            </div>
            {{ $imports->links() }}
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        var form = document.getElementById('import-form');
        var dry = document.getElementById('mode-dry');
        var save = document.getElementById('mode-save');
        var submit = document.getElementById('import-submit');
        var hint = document.getElementById('mode-hint');
        function sync() {
            var isDry = dry.checked;
            submit.textContent = isDry ? 'Periksa berkas' : 'Simpan ke aplikasi';
            submit.className = 'btn w-100 fw-semibold ' + (isDry ? 'btn-warning' : 'btn-success');
            hint.textContent = isDry ? 'Hanya memeriksa berkas. Tidak ada data yang disimpan.' : 'Data dari berkas akan disimpan ke aplikasi dan memperbarui hasil impor sebelumnya.';
        }
        dry.addEventListener('change', sync);
        save.addEventListener('change', sync);
        form.addEventListener('submit', function (event) {
            if (save.checked && !confirm('Data dari berkas ini akan disimpan ke aplikasi. Data hasil impor sebelumnya diperbarui. Lanjutkan?')) {
                event.preventDefault();
            }
        });
        sync();
    })();
</script>
@endpush
