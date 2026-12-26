{{--
    Filter rentang tanggal: pilihan cepat (hari, minggu, bulan, tahun) dan kalender flatpickr untuk rentang bebas.
    Dipakai di dalam <form method="GET">; mengirim start_date dan end_date lalu langsung mengirim formulirnya.
--}}
@props(['range', 'allowAll' => false])
@php
    $presets = [
        'today' => 'Hari ini', 'yesterday' => 'Kemarin',
        'this_week' => 'Minggu ini', 'last_week' => 'Minggu lalu',
        'this_month' => 'Bulan ini', 'last_month' => 'Bulan lalu',
        'this_year' => 'Tahun ini', 'last_year' => 'Tahun lalu',
    ] + ($allowAll ? ['all' => 'Semua tanggal'] : []);
    $inputId = 'rentang-'.\Illuminate\Support\Str::random(6);
@endphp
<div class="ka-date-range" data-ka-date-range>
    <label class="visually-hidden" for="{{ $inputId }}">Periode</label>
    <div class="input-group">
        {{-- posisi fixed agar menu tidak terpotong oleh kartu ber-overflow hidden --}}
        <button type="button" class="btn btn-outline-primary dropdown-toggle" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" data-preset-label>Rentang</button>
        <ul class="dropdown-menu">
            @foreach($presets as $key => $label)
                <li><button type="button" class="dropdown-item" data-preset="{{ $key }}">{{ $label }}</button></li>
            @endforeach
        </ul>
        <input id="{{ $inputId }}" type="text" class="form-control" data-range-input placeholder="Semua tanggal" readonly>
    </div>
    <input type="hidden" name="start_date" value="{{ $range->start?->format('Y-m-d') }}">
    <input type="hidden" name="end_date" value="{{ $range->end?->format('Y-m-d') }}">
</div>

@once
@push('styles')
<style>
    .ka-date-range .input-group { flex-wrap: nowrap; }
    .ka-date-range [data-preset-label] { white-space: nowrap; }
    .ka-date-range [data-range-input] { min-width: 0; cursor: pointer; background-color: var(--custom-white, #fff); }
    .ka-date-range .dropdown-item.active { background: #0f4c81; color: #fff; }
</style>
@endpush
@push('scripts')
<script src="{{ asset('assets/libs/flatpickr/flatpickr.min.js') }}"></script>
<script src="{{ asset('assets/libs/flatpickr/l10n/id.js') }}"></script>
<script>
    (function () {
        function ymd(d) {
            return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        }

        function presetRange(key) {
            var t = new Date();
            var y = t.getFullYear(), m = t.getMonth(), d = t.getDate();
            var monday = d - ((t.getDay() + 6) % 7); // minggu dimulai hari Senin
            switch (key) {
                case 'today': return [new Date(y, m, d), new Date(y, m, d)];
                case 'yesterday': return [new Date(y, m, d - 1), new Date(y, m, d - 1)];
                case 'this_week': return [new Date(y, m, monday), new Date(y, m, monday + 6)];
                case 'last_week': return [new Date(y, m, monday - 7), new Date(y, m, monday - 1)];
                case 'this_month': return [new Date(y, m, 1), new Date(y, m + 1, 0)];
                case 'last_month': return [new Date(y, m - 1, 1), new Date(y, m, 0)];
                case 'this_year': return [new Date(y, 0, 1), new Date(y, 11, 31)];
                case 'last_year': return [new Date(y - 1, 0, 1), new Date(y - 1, 11, 31)];
                default: return null;
            }
        }

        function init(box) {
            var form = box.closest('form');
            var start = box.querySelector('input[name="start_date"]');
            var end = box.querySelector('input[name="end_date"]');
            var input = box.querySelector('[data-range-input]');
            var label = box.querySelector('[data-preset-label]');

            function submit(from, to) {
                start.value = from;
                end.value = to;
                form.requestSubmit ? form.requestSubmit() : form.submit();
            }

            box.querySelectorAll('[data-preset]').forEach(function (button) {
                var key = button.getAttribute('data-preset');
                var range = presetRange(key);
                var from = range ? ymd(range[0]) : '';
                var to = range ? ymd(range[1]) : '';
                if (from === start.value && to === end.value) {
                    button.classList.add('active');
                    label.textContent = button.textContent;
                }
                button.addEventListener('click', function () { submit(from, to); });
            });

            if (typeof flatpickr === 'undefined') {
                input.value = start.value ? start.value + ' – ' + end.value : '';
                return;
            }

            flatpickr(input, {
                mode: 'range',
                locale: 'id',
                dateFormat: 'j M Y',
                disableMobile: true,
                defaultDate: start.value ? [start.value, end.value].map(function (v) { return new Date(v + 'T00:00:00'); }) : null,
                onClose: function (dates) {
                    if (!dates.length) {
                        return;
                    }
                    var from = ymd(dates[0]);
                    var to = ymd(dates[dates.length - 1]);
                    if (from !== start.value || to !== end.value) {
                        submit(from, to);
                    }
                }
            });
        }

        function initAll() {
            document.querySelectorAll('[data-ka-date-range]').forEach(init);
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initAll);
        } else {
            initAll();
        }
    })();
</script>
@endpush
@endonce
