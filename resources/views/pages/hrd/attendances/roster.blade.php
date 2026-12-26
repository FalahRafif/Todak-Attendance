@extends('layouts.admin.admin')
@section('title', $title)
@include('pages.hrd.partials.mobile-styles')
@section('content')
@include('pages.admin.modules.partials.flash')
@php
    $states = \App\Services\Hrd\AttendanceRosterService::STATES;
    $filters = \App\Services\Hrd\AttendanceRosterService::FILTERS;
    $reviews = ['pending' => ['Perlu Review', 'bg-warning text-dark'], 'approved' => ['Disetujui', 'bg-success'], 'rejected' => ['Ditandai', 'bg-danger']];
    $clock = fn ($value) => $value?->format('H:i') ?? '-';
@endphp
<div class="ka-hrd-shell">
    <div class="ka-hrd-toolbar">
        <div>
            <h2 class="ka-page-title">{{ $title }}</h2>
            <p class="ka-page-subtitle">{{ $date->copy()->locale('id')->translatedFormat('l, j F Y') }} · semua karyawan aktif ditampilkan, termasuk yang belum absen.</p>
        </div>
        <div class="d-flex gap-2 flex-wrap"><a href="{{ route('hrd.attendances.map', request()->query()) }}" class="btn btn-primary">Peta Absensi</a><a href="{{ route('api.hrd.reports.daily-attendance.export', request()->query()) }}" class="btn btn-success">Export CSV</a></div>
    </div>
    <div class="d-flex flex-wrap gap-2 mb-3" data-roster-filters>
        @foreach($filters as $key => $label)
            <a href="{{ route('hrd.attendances', array_merge(request()->except(['page', 'filter']), ['filter' => $key])) }}" class="btn btn-sm {{ $filter === $key ? 'btn-primary' : 'btn-outline-primary' }}" @if($filter === $key) aria-current="page" @endif>{{ $label }} <span class="badge bg-light text-dark ms-1">{{ $filterCounts[$key] }}</span></a>
        @endforeach
    </div>
    <div class="card custom-card ka-card mb-3">
        <div class="card-body">
            <form class="row g-2 ka-hrd-filter">
                <input type="hidden" name="filter" value="{{ $filter }}">
                <div class="col-6 col-md-2"><input type="date" name="date" value="{{ $date->format('Y-m-d') }}" class="form-control"></div>
                <div class="col-6 col-md-2"><select name="employee_id" class="form-control"><option value="">Karyawan</option>@foreach($employees as $employee)<option value="{{ $employee->id }}" @selected((int) request('employee_id') === $employee->id)>{{ $employee->full_name }}</option>@endforeach</select></div>
                <div class="col-6 col-md-2"><select name="department_id" class="form-control"><option value="">Departemen</option>@foreach($departments as $department)<option value="{{ $department->id }}" @selected((int) request('department_id') === $department->id)>{{ $department->name }}</option>@endforeach</select></div>
                <div class="col-6 col-md-2"><select name="work_location_id" class="form-control"><option value="">Lokasi Kerja</option>@foreach($workLocations as $location)<option value="{{ $location->id }}" @selected((int) request('work_location_id') === $location->id)>{{ $location->name }}</option>@endforeach</select></div>
                <div class="col-6 col-md-2"><select name="shift_id" class="form-control"><option value="">Shift</option>@foreach($shifts as $shift)<option value="{{ $shift->id }}" @selected((int) request('shift_id') === $shift->id)>{{ $shift->name }}</option>@endforeach</select></div>
                <div class="col-6 col-md-2"><button class="btn btn-primary w-100">Filter</button></div>
            </form>
        </div>
    </div>
    <div class="card custom-card ka-card">
        <div class="card-body">
            <div class="ka-hrd-card-list">
                @forelse($items as $row)
                    @php($attendance = $row['attendance'])
                    @php($href = $attendance ? route('hrd.attendances.show', $attendance->id) : null)
                    @php([$label, $class] = $states[$row['state']])
                    <{{ $href ? 'a' : 'div' }} @if($href) href="{{ $href }}" @endif class="ka-hrd-item">
                        <div class="d-flex justify-content-between gap-2">
                            <div><div class="ka-hrd-item-title">{{ $row['employee']->full_name }}</div><div class="ka-hrd-meta">{{ $row['employee']->department?->name ?? '-' }}</div></div>
                            <span class="badge align-self-start {{ $class }}">{{ $label }}</span>
                        </div>
                        <div class="ka-hrd-meta mt-2">{{ $row['location']?->name ?? '-' }} · {{ $row['shift']?->name ?? '-' }}</div>
                        <div class="ka-hrd-meta mt-1">Masuk {{ $clock($attendance?->check_in_at) }} · Pulang {{ $clock($attendance?->check_out_at) }} · Telat {{ $attendance?->late_minutes ?? 0 }} menit</div>
                    </{{ $href ? 'a' : 'div' }}>
                @empty
                    <div class="text-center text-muted py-4">Tidak ada karyawan yang cocok dengan filter.</div>
                @endforelse
            </div>
            <div class="table-responsive ka-hrd-table">
                <table class="table ka-table">
                    <thead><tr><th>Karyawan</th><th>Departemen</th><th>Lokasi</th><th>Shift</th><th>Masuk</th><th>Pulang</th><th>Telat</th><th>Status</th><th>Luar radius</th><th>Review</th><th></th></tr></thead>
                    <tbody>
                        @forelse($items as $row)
                            @php($attendance = $row['attendance'])
                            @php([$label, $class] = $states[$row['state']])
                            <tr class="{{ $row['review'] === 'pending' ? 'table-warning' : '' }}" data-state="{{ $row['state'] }}">
                                <td>{{ $row['employee']->full_name }}</td>
                                <td>{{ $row['employee']->department?->name ?? '-' }}</td>
                                <td>{{ $row['location']?->name ?? '-' }}</td>
                                <td>{{ $row['shift']?->name ?? '-' }}</td>
                                <td>{{ $clock($attendance?->check_in_at) }}</td>
                                <td>{{ $clock($attendance?->check_out_at) }}</td>
                                <td>{{ $attendance?->check_in_at ? $attendance->late_minutes.' menit' : '-' }}</td>
                                <td><span class="badge {{ $class }}">{{ $label }}</span></td>
                                <td>{{ $attendance ? ($row['outside'] ? 'Ya' : 'Tidak') : '-' }}</td>
                                <td>@if($row['review'] === 'none')-@else<span class="badge {{ $reviews[$row['review']][1] }}">{{ $reviews[$row['review']][0] }}</span>@endif</td>
                                <td>@if($attendance)<a href="{{ route('hrd.attendances.show', $attendance->id) }}" class="btn btn-sm {{ $row['review'] === 'pending' ? 'btn-warning' : 'btn-primary' }}">Detail</a>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="11" class="text-center text-muted py-4">Tidak ada karyawan yang cocok dengan filter.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card-footer bg-transparent">{{ $items->links() }}</div>
    </div>
</div>
@endsection
