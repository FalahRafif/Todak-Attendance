@if (auth()->user()?->isDemo())
    <div class="alert alert-warning mt-3 mb-0" role="alert">
        <strong>Akun demo.</strong> Data akun demo dihapus setiap hari, dan foto serta lokasi Anda tidak disimpan.
        Jangan memasukkan data pribadi.
    </div>
@endif
