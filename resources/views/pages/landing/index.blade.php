@php
    $app = \App\Support\Branding::name();
    $features = [
        ['Absen dengan swafoto dan GPS', 'Absen masuk dan pulang lewat peramban ponsel. Lokasi diperiksa terhadap radius tempat kerja; absen di luar radius ditandai untuk ditinjau HRD.', 'M12 21s-7-6.1-7-11a7 7 0 0 1 14 0c0 4.900-7 11-7 11Zm0-8.500a2.500 2.500 0 1 0 0-5 2.500 2.500 0 0 0 0 5Z'],
        ['Izin, cuti, dan koreksi', 'Karyawan mengajukan dari aplikasi, HRD menyetujui atau menolak, dan saldo cuti ikut terhitung.', 'M7 3v3M17 3v3M4 9h16M5 5h14a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1Zm4 10 2 2 4-4'],
        ['Pantauan dan laporan', 'HRD melihat kehadiran harian, kalender aktivitas, serta laporan harian dan bulanan.', 'M5 3h10l4 4v14H5V3Zm4 14v-3m3 3v-6m3 6v-4'],
        ['Peringkat kedisiplinan', 'Metode Simple Additive Weighting (SAW) dengan lima kriteria. Alasan nilai terlihat per kriteria.', 'M8 21h8M12 17v4M7 4h10v5a5 5 0 0 1-10 0V4Zm0 2H4v1a3 3 0 0 0 3 3m10-4h3v1a3 3 0 0 1-3 3'],
    ];
    $steps = [
        'karyawan' => [
            ['Masuk', 'Buka menu Masuk, lalu gunakan email dan kata sandi dari perusahaan.'],
            ['Absen masuk', 'Di dasbor, pilih absen masuk. Izinkan akses lokasi dan kamera, ambil swafoto, lalu kirim.'],
            ['Absen pulang', 'Selesai bekerja, lakukan absen pulang dengan cara yang sama.'],
            ['Cek dan ajukan', 'Lihat kalender absensi, lalu ajukan izin, cuti, sakit, atau koreksi bila perlu.'],
        ],
        'HRD' => [
            ['Pantau', 'Buka dasbor dan absensi harian, lalu saring yang terlambat, belum pulang, atau di luar radius.'],
            ['Proses pengajuan', 'Setujui atau tolak pengajuan karyawan dan koreksi absensi.'],
            ['Atur', 'Kelola jadwal, saldo cuti, serta poin dan batas kriteria penilaian.'],
            ['Laporkan', 'Buka laporan bulanan dan peringkat kedisiplinan, lalu ekspor bila diperlukan.'],
        ],
    ];
    $faqs = [
        ['Apakah perlu memasang aplikasi di ponsel?', 'Tidak. Cukup buka lewat peramban di ponsel atau komputer.'],
        ['Mengapa diminta izin lokasi dan kamera?', 'Lokasi dipakai untuk memeriksa radius tempat kerja, dan kamera untuk swafoto bukti absen.'],
        ['Bagaimana kalau absen di luar radius kantor?', 'Absen ditandai di luar radius untuk ditinjau HRD, misalnya saat dinas luar.'],
        ['Apakah swafoto dicocokkan dengan pengenalan wajah?', 'Belum. Swafoto disimpan sebagai bukti, tanpa pencocokan wajah otomatis.'],
        ['Apakah data dari mesin fingerprint bisa dipakai?', 'Bisa. HRD dapat mengimpor berkas CSV dari mesin fingerprint, dengan uji coba sebelum disimpan.'],
        ['Apakah peringkat menentukan sanksi atau bonus?', 'Tidak otomatis. Peringkat adalah bahan pertimbangan HRD.'],
        ['Bagaimana cara mendapatkan akun?', 'Akun dibuat oleh admin perusahaan. Tidak ada pendaftaran mandiri.'],
    ];
    $menus = ['home' => 'Home', 'faq' => 'FAQ', 'cara-pakai' => 'Cara Pakai'];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="{{ $app }}: absensi karyawan dengan swafoto dan GPS, pengajuan cuti, laporan, dan penilaian kedisiplinan.">
    <link rel="icon" href="{{ \App\Support\Branding::favicon() }}" type="image/png">
    <title>{{ $app }} - Absensi kerja lebih presisi</title>
    <link rel="stylesheet" href="{{ asset('assets/landing/landing.css') }}">
</head>
<body>
<a class="skip" href="#home">Lewati ke isi</a>
<header class="nav">
    <div class="wrap nav-inner">
        <a class="brand" href="#home">
            <img src="{{ \App\Support\Branding::logo() }}" alt="" width="40" height="40">
            <span>{{ $app }}</span>
        </a>
        <button class="burger" type="button" aria-expanded="false" aria-controls="menu" aria-label="Buka menu">
            <span></span><span></span><span></span>
        </button>
        <nav id="menu" aria-label="Menu utama">
            @foreach ($menus as $anchor => $label)
                <a href="#{{ $anchor }}">{{ $label }}</a>
            @endforeach
            <a class="btn btn-small" href="{{ route('login') }}">Masuk</a>
        </nav>
    </div>
</header>

<main>
    <section id="home" class="hero">
        <div class="wrap hero-grid">
            <div>
                <p class="eyebrow">Absensi digital berbasis web</p>
                <h1>Absensi kerja <span>lebih presisi.</span></h1>
                <p class="lead">Catat kehadiran dari kantor maupun luar kantor, proses cuti dan izin, lalu lihat penilaian kedisiplinan dari data yang sama.</p>
                <div class="actions">
                    <a class="btn" href="{{ route('login') }}">Masuk ke aplikasi</a>
                    <a class="btn btn-ghost" href="https://youtu.be/oGnJtGyIijQ" target="_blank" rel="noopener">Tonton video</a>
                </div>
            </div>
            <div class="phone">
                <img src="{{ asset('assets/landing/karyawan-mobile.png') }}" alt="Dasbor karyawan di ponsel" width="390" height="737">
            </div>
        </div>
    </section>

    <section class="section" aria-labelledby="fitur">
        <div class="wrap">
            <h2 id="fitur">Satu aplikasi untuk seluruh alur kehadiran</h2>
            <div class="cards">
                @foreach ($features as [$title, $text, $path])
                    <article class="card">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $path }}"/></svg>
                        <h3>{{ $title }}</h3>
                        <p>{{ $text }}</p>
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    <section class="section section-blue" aria-labelledby="tampilan">
        <div class="wrap">
            <h2 id="tampilan">Yang dilihat HRD</h2>
            <p class="sub">Data pada gambar sudah dianonimkan.</p>
            <div class="shots">
                <figure>
                    <img src="{{ asset('assets/landing/hrd-dasbor.png') }}" alt="Dasbor HRD berisi ringkasan absensi" loading="lazy">
                    <figcaption>Dasbor kehadiran</figcaption>
                </figure>
                <figure>
                    <img src="{{ asset('assets/landing/peringkat.png') }}" alt="Tabel peringkat kedisiplinan per kriteria" loading="lazy">
                    <figcaption>Peringkat kedisiplinan</figcaption>
                </figure>
            </div>
        </div>
    </section>

    <section id="cara-pakai" class="section">
        <div class="wrap">
            <h2>Cara pakai aplikasi</h2>
            @foreach ($steps as $role => $list)
                <h3 class="role">Untuk {{ $role }}</h3>
                <ol class="steps">
                    @foreach ($list as [$title, $text])
                        <li><strong>{{ $title }}</strong><p>{{ $text }}</p></li>
                    @endforeach
                </ol>
            @endforeach
        </div>
    </section>

    <section id="faq" class="section section-soft">
        <div class="wrap narrow">
            <h2>Pertanyaan yang sering diajukan</h2>
            @foreach ($faqs as [$question, $answer])
                <details>
                    <summary>{{ $question }}</summary>
                    <p>{{ $answer }}</p>
                </details>
            @endforeach
        </div>
    </section>

    <section class="cta">
        <div class="wrap">
            <h2>Siap mencatat kehadiran hari ini?</h2>
            <a class="btn btn-light" href="{{ route('login') }}">Masuk</a>
        </div>
    </section>
</main>

<footer>
    <div class="wrap">
        <p>{{ $app }} · Karya Tim Toktok, Sistem Informasi UBSI</p>
    </div>
</footer>

<script>
    (function () {
        var button = document.querySelector('.burger');
        var menu = document.getElementById('menu');
        function set(open) {
            menu.classList.toggle('open', open);
            button.setAttribute('aria-expanded', open ? 'true' : 'false');
            button.setAttribute('aria-label', open ? 'Tutup menu' : 'Buka menu');
        }
        button.addEventListener('click', function () { set(!menu.classList.contains('open')); });
        menu.addEventListener('click', function (event) { if (event.target.closest('a')) { set(false); } });
        document.addEventListener('keydown', function (event) { if (event.key === 'Escape') { set(false); } });
    })();
</script>
</body>
</html>
