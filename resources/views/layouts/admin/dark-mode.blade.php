{{--
    Penyesuaian mode gelap untuk kartu dan komponen buatan aplikasi (kelas ka-*). Gaya halaman memakai warna terang tetap,
    jadi di sini ditimpa dengan variabel warna templat. Dimuat paling akhir di kepala halaman.
--}}
<style>
    [data-theme-mode="dark"] {
        /* :root aplikasi memberi garis terang; kembalikan garis redup untuk mode gelap */
        --default-border: rgba(255, 255, 255, .1);
        --ka-surface: var(--custom-white, #1f2937);
        --ka-line: rgba(255, 255, 255, .1);
        --ka-text: var(--default-text-color, #e5e7eb);
        --ka-muted: var(--text-muted, #9ca3af);
    }

    /* Teks di kartu bergradasi biru selalu putih. Templat memetakan .text-white ke --custom-white, yang di mode gelap
       berwarna gelap, sehingga judul kartu jadi tidak terbaca. */
    .ka-hero-card :is(h1, h2, h3, h4, h5, h6),
    .ka-today-card :is(h1, h2, h3, h4, h5, h6),
    .ka-profile-hero :is(h1, h2, h3, h4, h5, h6) { color: #fff; }
    :is(.ka-hero-card, .ka-today-card, .ka-profile-hero) .text-white { color: #fff !important; }

    [data-theme-mode="dark"] :is(.ka-action-tile, .ka-history-card, .ka-request-card, .ka-step-card, .ka-insight-card,
        .ka-form-panel, .ka-progress-step, .ka-event-panel) {
        background: var(--ka-surface);
        border-color: var(--ka-line);
        color: var(--ka-text);
        box-shadow: none;
    }
    [data-theme-mode="dark"] .ka-action-tile strong,
    [data-theme-mode="dark"] :is(.ka-history-card, .ka-request-card):hover { color: var(--ka-text); }
    [data-theme-mode="dark"] :is(.ka-action-tile span, .ka-insight-card span, .ka-map-legend span) { color: var(--ka-muted); }
    [data-theme-mode="dark"] .ka-action-tile.is-disabled { background: var(--ka-surface); }
    [data-theme-mode="dark"] .ka-progress-step.is-done { background: rgba(16, 185, 129, .14); border-color: rgba(16, 185, 129, .4); }
    [data-theme-mode="dark"] .ka-step-icon { background: rgba(255, 255, 255, .12); color: var(--ka-text); }
    [data-theme-mode="dark"] .ka-progress-step.is-done .ka-step-icon { background: #10b981; color: #fff; }
    [data-theme-mode="dark"] .ka-timeline-item { border-color: var(--ka-line); }
    [data-theme-mode="dark"] .ka-history-card.is-leave { border-color: rgba(248, 113, 113, .45); }
    [data-theme-mode="dark"] .ka-history-date { background: rgba(96, 165, 250, .16); color: #bfdbfe; }
    [data-theme-mode="dark"] .ka-history-date.is-leave { background: rgba(248, 113, 113, .18); color: #fecaca; }
    [data-theme-mode="dark"] .ka-total-days { background: rgba(96, 165, 250, .16); color: #bfdbfe; }
    [data-theme-mode="dark"] :is(.ka-status-badge, .ka-badge-muted) { background: rgba(255, 255, 255, .09); color: #cbd5e1; }
    [data-theme-mode="dark"] .ka-badge-primary { background: rgba(96, 165, 250, .18); color: #bfdbfe; }
    [data-theme-mode="dark"] .ka-badge-success { color: #6ee7b7; }
    [data-theme-mode="dark"] :is(.ka-map-box, .ka-photo-box img, .ka-location-map) { border-color: var(--ka-line); background-color: var(--ka-surface); }

    [data-theme-mode="dark"] .ka-card { border-color: var(--ka-line); box-shadow: none; }
    [data-theme-mode="dark"] .ka-card-header { border-color: var(--ka-line); background: rgba(255, 255, 255, .03); }
    [data-theme-mode="dark"] .ka-table thead th { background-color: rgba(255, 255, 255, .05); color: var(--ka-muted); border-color: var(--ka-line); }
    [data-theme-mode="dark"] .ka-table tbody td { color: var(--ka-text); border-color: var(--ka-line); }

    /* halaman HRD */
    [data-theme-mode="dark"] :is(.ka-hrd-item, .ka-hrd-stat, .ka-detail-box) { background: var(--ka-surface); border-color: var(--ka-line); color: var(--ka-text); box-shadow: none; }
    [data-theme-mode="dark"] .ka-hrd-item-title { color: var(--ka-text); }
    [data-theme-mode="dark"] :is(.ka-hrd-meta, .ka-hrd-stat span, .ka-detail-box b, .ka-activity-legend span, .ka-calendar-legend span) { color: var(--ka-muted); }
    [data-theme-mode="dark"] .ka-hrd-pill { background: rgba(96, 165, 250, .18); color: #bfdbfe; }

    /* biru tua aplikasi (dipaksa !important) tidak terbaca di latar gelap */
    [data-theme-mode="dark"] .text-primary { color: #93c5fd !important; }
    [data-theme-mode="dark"] .bg-primary-transparent { background-color: rgba(96, 165, 250, .18) !important; }
    [data-theme-mode="dark"] .btn-outline-primary { color: #93c5fd; border-color: #3b82f6; }
    [data-theme-mode="dark"] .btn-outline-primary:is(:hover, .show, :active) { color: #fff; }
    [data-theme-mode="dark"] .side-menu__item.active,
    [data-theme-mode="dark"] .side-menu__item.active .side-menu__label { color: #93c5fd !important; }

    /* kalender absensi (FullCalendar) */
    [data-theme-mode="dark"] .fc { --fc-border-color: rgba(255, 255, 255, .1); --fc-page-bg-color: var(--ka-surface);
        --fc-neutral-bg-color: rgba(255, 255, 255, .05); --fc-list-event-hover-bg-color: rgba(255, 255, 255, .07);
        --fc-today-bg-color: rgba(96, 165, 250, .12); color: var(--ka-text); }
    [data-theme-mode="dark"] .fc .fc-toolbar-title { color: var(--ka-text); }
    [data-theme-mode="dark"] .fc .fc-list-day-cushion { background-color: #273449; }
    [data-theme-mode="dark"] .fc :is(.fc-col-header-cell-cushion, .fc-daygrid-day-number, .fc-list-day-text, .fc-list-day-side-text,
        .fc-list-event-title, .fc-list-event-time, .fc-timegrid-axis-cushion, .fc-timegrid-slot-label-cushion) { color: var(--ka-text); }

    /* pemilih tanggal flatpickr */
    [data-theme-mode="dark"] .flatpickr-calendar { background: #1f2937; box-shadow: 0 8px 24px rgba(0, 0, 0, .55); border: 1px solid var(--ka-line); }
    [data-theme-mode="dark"] .flatpickr-calendar::before, [data-theme-mode="dark"] .flatpickr-calendar::after { display: none; }
    [data-theme-mode="dark"] :is(.flatpickr-months .flatpickr-month, .flatpickr-current-month .flatpickr-monthDropdown-months,
        .flatpickr-current-month input.cur-year, span.flatpickr-weekday, .flatpickr-weekdays) { background: #1f2937; color: #e5e7eb !important; fill: #e5e7eb; }
    [data-theme-mode="dark"] :is(.flatpickr-prev-month, .flatpickr-next-month) { color: #e5e7eb !important; fill: #e5e7eb !important; }
    [data-theme-mode="dark"] .flatpickr-day { color: #e5e7eb; }
    [data-theme-mode="dark"] .flatpickr-day:is(.prevMonthDay, .nextMonthDay) { color: #6b7280; }
    [data-theme-mode="dark"] .flatpickr-day:hover { background: #374151; border-color: #374151; }
    [data-theme-mode="dark"] .flatpickr-day.inRange { background: #1e3a5f; border-color: #1e3a5f; box-shadow: -5px 0 0 #1e3a5f, 5px 0 0 #1e3a5f; }
    [data-theme-mode="dark"] .flatpickr-day:is(.selected, .startRange, .endRange) { background: #3b82f6; border-color: #3b82f6; color: #fff; }
</style>
