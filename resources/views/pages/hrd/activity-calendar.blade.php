@extends('layouts.admin.admin')
@section('title', $title)
@include('pages.hrd.partials.mobile-styles')
@push('styles')
<link rel="stylesheet" href="{{ asset('assets/libs/fullcalendar/main.min.css') }}">
<style>
    .ka-activity-shell{max-width:1100px;margin:0 auto}.ka-activity-legend{display:flex;gap:.75rem;flex-wrap:wrap}.ka-activity-legend span{display:inline-flex;align-items:center;gap:.4rem;color:#64748b;font-size:.85rem}.ka-dot{width:10px;height:10px;border-radius:999px;display:inline-block}.ka-calendar-card{border-radius:22px;overflow:hidden}#activity-calendar .fc-listYear-view .fc-scroller{max-height:640px;overflow-y:auto!important}.fc .fc-toolbar-title{font-size:1.25rem;font-weight:800;color:#0f172a}.fc .fc-button-primary{background:#0f4c81;border-color:#0f4c81}.fc .fc-daygrid-event{border-radius:999px;padding:.12rem .45rem;font-size:.75rem}@media(max-width:576px){.fc .fc-toolbar{flex-direction:column;gap:.75rem;align-items:stretch}.fc .fc-toolbar-chunk{display:flex;justify-content:center}.fc .fc-toolbar-title{font-size:1.05rem}.fc .fc-button{padding:.35rem .55rem;font-size:.78rem}}
</style>
@endpush
@section('content')
@include('pages.admin.modules.partials.flash')
<div class="ka-activity-shell">
    <div class="ka-hrd-toolbar"><div><h2 class="ka-page-title">{{ $title }}</h2><p class="ka-page-subtitle">{{ $range->label() }} · cuti, sakit, izin, dan hari libur; bawaan tahun ini, paling panjang satu tahun.</p></div></div>
    <div class="card custom-card ka-card mb-3"><div class="card-body"><form method="GET"><div class="row g-2"><div class="col-12 col-md-7 col-lg-6"><x-date-range-filter :range="$range" /></div></div></form></div></div>
    @php($totals = array_count_values(array_column($events->all(), 'backgroundColor')))
    <div class="ka-activity-legend mb-3">
        @foreach(['#8b5cf6' => 'Cuti Tahunan', '#ef4444' => 'Sakit', '#f59e0b' => 'Izin', '#0f4c81' => 'Libur'] as $color => $label)
            <span><i class="ka-dot" style="background:{{ $color }}"></i>{{ $label }} <strong>{{ $totals[$color] ?? 0 }}</strong></span>
        @endforeach
    </div>
    <div class="card custom-card ka-card ka-calendar-card"><div class="card-body"><div id="activity-calendar"></div></div></div>
    <div class="card custom-card ka-card mt-3 d-none" id="activity-day-panel"><div class="card-body"><h5 class="mb-1" id="activity-day-title"></h5><div class="text-muted small mb-3" id="activity-day-count"></div><div id="activity-day-list" class="d-grid gap-2"></div></div></div>
</div>
@endsection
@push('scripts')
<script src="{{ asset('assets/libs/fullcalendar/main.min.js') }}"></script>
<script src="{{ asset('assets/libs/fullcalendar/locales-all.min.js') }}"></script>
<script>
function initActivityCalendar(){
    var el=document.getElementById('activity-calendar');
    if(!el||typeof FullCalendar==='undefined')return;
    var rangeStart='{{ $startDate->format('Y-m-d') }}';
    var rangeEnd='{{ $endDate->copy()->addDay()->format('Y-m-d') }}'; // batas akhir FullCalendar bersifat eksklusif
    var today='{{ now()->format('Y-m-d') }}';
    var multiMonth=rangeStart.slice(0,7)!=='{{ $endDate->format('Y-m') }}';
    var activityEvents=@json($events);
    var dayPanel=document.getElementById('activity-day-panel');
    var dayTitle=document.getElementById('activity-day-title');
    var dayCount=document.getElementById('activity-day-count');
    var dayList=document.getElementById('activity-day-list');
    function showDay(dateStr){
        var items=activityEvents.filter(function(e){return String(e.start).slice(0,10)===dateStr;});
        dayTitle.textContent=new Date(dateStr+'T00:00:00').toLocaleDateString('id-ID',{weekday:'long',day:'numeric',month:'long',year:'numeric'});
        dayCount.textContent=items.length?items.length+' kejadian':'Tidak ada kejadian pada tanggal ini.';
        dayList.textContent='';
        items.forEach(function(e){
            var p=e.extendedProps||{};
            var row=document.createElement('div');
            row.className='ka-hrd-item';
            var head=document.createElement('div');
            head.className='d-flex justify-content-between gap-2';
            var name=document.createElement('div');
            name.className='ka-hrd-item-title';
            name.textContent=p.employee||e.title;
            var badge=document.createElement('span');
            badge.className='ka-hrd-pill';
            badge.style.background=e.backgroundColor;
            badge.style.color='#fff';
            badge.textContent=p.leaveType||'-';
            head.appendChild(name);
            head.appendChild(badge);
            row.appendChild(head);
            var meta=document.createElement('div');
            meta.className='ka-hrd-meta mt-2';
            meta.textContent=[p.department,p.reason].filter(Boolean).join(' · ')||'-';
            row.appendChild(meta);
            dayList.appendChild(row);
        });
        dayPanel.classList.remove('d-none');
        dayPanel.scrollIntoView({behavior:'smooth',block:'nearest'});
    }
    var calendar=new FullCalendar.Calendar(el,{locale:'id',initialDate:today>=rangeStart&&today<rangeEnd?today:rangeStart,validRange:{start:rangeStart,end:rangeEnd},initialView:multiMonth?'listYear':(window.innerWidth<576?'listWeek':'dayGridMonth'),height:'auto',dayMaxEvents:true,headerToolbar:{left:'prev,next today',center:'title',right:'dayGridMonth,listWeek,listYear'},buttonText:{today:'Hari ini',month:'Bulan'},views:{listWeek:{buttonText:'Daftar'},listYear:{buttonText:'Setahun'}},events:activityEvents,dateClick:function(info){showDay(info.dateStr);},eventClick:function(info){info.jsEvent.preventDefault();showDay(info.event.startStr.slice(0,10));}});
    calendar.render();
}
if(document.readyState==='loading'){document.addEventListener('DOMContentLoaded',initActivityCalendar)}else{initActivityCalendar()}
</script>
@endpush
