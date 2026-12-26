@push('styles')
<style>
    /* warna rating: hijau = baik, merah = perlu perhatian (sudah memperhitungkan kriteria rating 1 = terbaik) */
    .saw-r1, .saw-r2, .saw-r3, .saw-r4, .saw-r5, .saw-r-none { display: inline-flex; align-items: center; justify-content: center; min-width: 1.9rem; border-radius: 999px; padding: .1rem .45rem; font-size: .78rem; font-weight: 700; }
    .saw-r5 { background: rgba(16, 185, 129, .16); color: #047857; }
    .saw-r4 { background: rgba(132, 204, 22, .2); color: #3f6212; }
    .saw-r3 { background: rgba(245, 158, 11, .2); color: #92400e; }
    .saw-r2 { background: rgba(249, 115, 22, .2); color: #9a3412; }
    .saw-r1 { background: rgba(239, 68, 68, .16); color: #b91c1c; }
    .saw-r-none { background: rgba(100, 116, 139, .14); color: #64748b; }
    [data-theme-mode="dark"] .saw-r5 { color: #6ee7b7; }
    [data-theme-mode="dark"] .saw-r4 { color: #bef264; }
    [data-theme-mode="dark"] .saw-r3 { color: #fcd34d; }
    [data-theme-mode="dark"] .saw-r2 { color: #fdba74; }
    [data-theme-mode="dark"] .saw-r1 { color: #fca5a5; }
    [data-theme-mode="dark"] .saw-r-none { color: #94a3b8; }

    .saw-tile { border: 1px solid #e5edf7; border-radius: 16px; padding: .7rem 1rem; background: #fff; height: 100%; }
    .saw-tile span { display: block; color: #64748b; font-size: .8rem; }
    .saw-tile strong { display: block; font-size: 1.05rem; color: #0f172a; }
    [data-theme-mode="dark"] .saw-tile { background: var(--ka-surface, #1f2937); border-color: var(--ka-line, rgba(255, 255, 255, .1)); }
    [data-theme-mode="dark"] .saw-tile strong { color: var(--ka-text, #e5e7eb); }

    .saw-podium { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: .75rem; }
    .saw-podium-card { border: 1px solid #e5edf7; border-top-width: 4px; border-radius: 18px; padding: 1rem 1.1rem; background: #fff; }
    .saw-podium-card.is-first { border-top-color: #f59e0b; }
    .saw-podium-card.is-second { border-top-color: #94a3b8; }
    .saw-podium-card.is-third { border-top-color: #b45309; }
    .saw-podium-rank { font-size: 1.75rem; font-weight: 800; line-height: 1; color: #0f4c81; }
    [data-theme-mode="dark"] .saw-podium-card { background: var(--ka-surface, #1f2937); border-color: var(--ka-line, rgba(255, 255, 255, .1)); }
    [data-theme-mode="dark"] .saw-podium-rank { color: #93c5fd; }

    .saw-table thead th { white-space: normal; vertical-align: bottom; min-width: 5rem; }
    .saw-table thead .saw-th-name { display: block; font-weight: 500; text-transform: none; letter-spacing: 0; font-size: .78rem; color: #64748b; }
    .saw-table td { vertical-align: middle; }
    .saw-legend { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; font-size: .85rem; color: #64748b; }
</style>
@endpush
