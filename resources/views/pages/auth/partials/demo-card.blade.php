@if (config('demo.enabled'))
    @php
        $count = (int) config('demo.employee_count');
        $employeePattern = (string) config('demo.employee_email_pattern');
    @endphp
    <div id="demo" style="margin-top:1.25rem;padding:1rem;border:1px dashed #94a3b8;border-radius:14px;font-size:.9rem;line-height:1.5">
        <strong>Coba demo</strong>
        <div style="margin-top:.4rem">Pilih salah satu akun demo. Data demo dihapus setiap hari dan foto serta lokasi Anda tidak disimpan.</div>
        <ul style="margin:.6rem 0 0 1.1rem;padding:0">
            <li>
                <strong>HRD demo</strong> (lihat dasbor, absensi, laporan, peringkat SAW):<br>
                <code>{{ config('demo.hrd_email') }}</code>
                @if (config('demo.show_credentials'))
                    &nbsp;/&nbsp; <code>{{ config('demo.hrd_password') }}</code>
                @endif
            </li>
            <li style="margin-top:.4rem">
                <strong>Karyawan demo</strong> (absen masuk dan pulang; ada tombol reset):<br>
                <code>{{ sprintf($employeePattern, 1) }}</code> sampai <code>{{ sprintf($employeePattern, $count) }}</code>
                @if (config('demo.show_credentials'))
                    &nbsp;/&nbsp; <code>{{ config('demo.employee_password') }}</code>
                @endif
                <br><span style="color:#64748b">Bila akun sedang dipakai orang lain, coba nomor lain.</span>
            </li>
        </ul>
    </div>
@endif
