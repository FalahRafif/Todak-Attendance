@php
    $app = \App\Support\Branding::name();
    $demo = (bool) config('demo.enabled');
    $youtube = 'oGnJtGyIijQ';
    $asset = fn (string $file): string => asset('assets/landing/'.$file);
    $title = $app.' - Absensi kerja lebih presisi';
    $description = 'Absensi karyawan dengan swafoto dan GPS, pengajuan cuti dan izin, laporan, serta penilaian kedisiplinan yang dapat dijelaskan.';
    $menus = ['home' => 'Home', 'fitur' => 'Fitur', 'tampilan' => 'Tampilan', 'cara-pakai' => 'Cara Pakai', 'faq' => 'FAQ'];

    $before = ['Absen hanya di mesin kantor, WFH dilaporkan lewat grup pesan', 'Kehadiran tidak terpantau langsung', 'Cuti, izin, dan koreksi diurus manual', 'Penilaian kedisiplinan tanpa skor baku'];
    $after = ['Absen dari ponsel dengan swafoto dan GPS', 'HRD memantau kehadiran harian dalam satu layar', 'Pengajuan dan persetujuan di aplikasi', 'Nilai per kriteria yang bisa ditelusuri'];

    $phones = [
        ['karyawan-dasbor.webp', 'Absen dari dasbor', 'Dasbor karyawan di ponsel'],
        ['karyawan-kalender.webp', 'Lihat riwayat kehadiran', 'Daftar kehadiran satu minggu di ponsel'],
        ['karyawan-pengajuan.webp', 'Ajukan cuti dan izin', 'Formulir pengajuan cuti di ponsel'],
    ];
    $screens = [
        'dasbor' => ['hrd-dasbor.webp', 'Dasbor', 'Ringkasan kehadiran dalam satu periode', 1440, 900],
        'absensi' => ['hrd-absensi.webp', 'Absensi harian', 'Saring yang terlambat, belum pulang, atau di luar radius', 1440, 900],
        'peringkat' => ['hrd-peringkat.webp', 'Peringkat', 'Tiga teratas beserta nilai tiap kriteria', 1165, 346],
    ];
    $criteria = [['K1', 'Alpa', 30], ['K2', 'Frekuensi terlambat', 25], ['K3', 'Lama terlambat', 20], ['K4', 'Hutang jam kerja', 15], ['K5', 'Absen tidak lengkap', 10]];
    $top = [['1', 'Karyawan D', '1,0000'], ['2', 'Karyawan G', '0,9709'], ['3', 'Karyawan E', '0,9491']];
    $stats = [
        [5, '', 'kriteria penilaian kedisiplinan'],
        [11, '', 'bulan data absensi diolah'],
        [2142, '', 'baris data fingerprint diimpor tanpa ada yang ditolak'],
        [99, '/99', 'hitungan bulanan sama dengan hitung ulang terpisah'],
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
    if ($demo) {
        $faqs[] = ['Bisakah dicoba dulu?', 'Bisa. Buka halaman Masuk lalu pilih salah satu akun demo. Foto dan lokasi pengguna demo tidak disimpan.'];
    }
    $check = 'M20 6 9 17l-5-5';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0a1a3f">
    <meta name="description" content="{{ $description }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $title }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ route('home') }}">
    <meta property="og:image" content="{{ $asset('og.jpg') }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:card" content="summary_large_image">
    <link rel="icon" href="{{ \App\Support\Branding::favicon() }}" type="image/png">
    <title>{{ $title }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="{{ asset('assets/libs/glightbox/css/glightbox.min.css') }}">
    <link rel="stylesheet" href="{{ $asset('landing.css') }}">
    <script>document.documentElement.classList.add('js');</script>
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
        <nav id="menu" class="menu" aria-label="Menu utama">
            @foreach ($menus as $anchor => $label)
                <a class="menu-link" href="#{{ $anchor }}">{{ $label }}</a>
            @endforeach
            <a class="btn btn-small" href="{{ route('login') }}">Masuk</a>
        </nav>
    </div>
</header>

<main>
    <section id="home" class="hero">
        <div class="blob blob-a" aria-hidden="true"></div>
        <div class="blob blob-b" aria-hidden="true"></div>
        <div class="wrap hero-grid">
            <div class="hero-copy">
                <p class="pill" data-hero><i aria-hidden="true"></i> Absensi digital berbasis web</p>
                <h1 data-hero>Absensi kerja <span>lebih presisi.</span></h1>
                <p class="lead" data-hero>Catat kehadiran dari kantor maupun luar kantor, proses cuti dan izin, lalu lihat penilaian kedisiplinan dari data yang sama.</p>
                <div class="actions" data-hero>
                    @if ($demo)
                        <a class="btn" href="{{ route('login') }}#demo">Coba demo</a>
                    @else
                        <a class="btn" href="{{ route('login') }}">Masuk ke aplikasi</a>
                    @endif
                    <a class="btn btn-ghost" href="#video">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5v14l11-7L8 5Z"/></svg>
                        Tonton video
                    </a>
                </div>
                <ul class="ticks" data-hero>
                    @foreach (['Tanpa pasang aplikasi', 'Lokasi diperiksa', 'Nilai per kriteria'] as $tick)
                        <li><svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $check }}"/></svg>{{ $tick }}</li>
                    @endforeach
                </ul>
            </div>

            <div class="stage">
                <div class="browser stage-browser">
                    <div class="browser-bar" aria-hidden="true"><i></i><i></i><i></i></div>
                    <img src="{{ $asset('hrd-dasbor.webp') }}" alt="Dasbor HRD berisi ringkasan absensi" width="1440" height="900">
                </div>
                <div class="phone stage-phone">
                    <img src="{{ $asset('karyawan-dasbor.webp') }}" alt="Dasbor karyawan di ponsel" width="780" height="1600">
                </div>
                <div class="chip chip-a">
                    <span aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 21s-7-6.1-7-11a7 7 0 0 1 14 0c0 4.9-7 11-7 11Zm0-8.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5Z"/></svg></span>
                    Lokasi tervalidasi
                </div>
                <div class="chip chip-b">
                    <span aria-hidden="true"><svg viewBox="0 0 24 24"><path d="{{ $check }}"/></svg></span>
                    Absen masuk tercatat
                </div>
            </div>
        </div>
    </section>

    <section class="section" aria-labelledby="judul-alur">
        <div class="wrap">
            <header class="heading" data-reveal>
                <p class="eyebrow">Kenapa perlu</p>
                <h2 id="judul-alur">Dari mesin absen dan rekap manual, ke satu alur</h2>
            </header>
            <div class="compare">
                <div class="compare-card compare-old" data-reveal>
                    <h3>Cara lama</h3>
                    <ul>
                        @foreach ($before as $item)
                            <li><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>{{ $item }}</li>
                        @endforeach
                    </ul>
                </div>
                <div class="compare-card compare-new" data-reveal>
                    <h3>Dengan {{ $app }}</h3>
                    <ul>
                        @foreach ($after as $item)
                            <li><svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $check }}"/></svg>{{ $item }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    </section>

    <section id="fitur" class="section section-soft">
        <div class="wrap">
            <header class="heading" data-reveal>
                <p class="eyebrow">Fitur</p>
                <h2>Satu aplikasi untuk seluruh alur kehadiran</h2>
            </header>
            <div class="bento" data-reveal-group>
                <article class="card card-big">
                    <h3>Absen dengan swafoto dan GPS</h3>
                    <p>Absen masuk dan pulang lewat peramban ponsel. Lokasi diperiksa terhadap radius tempat kerja; absen di luar radius ditandai untuk ditinjau HRD.</p>
                    <div class="radar" aria-hidden="true">
                        <span class="radar-ring"></span>
                        <span class="radar-ring"></span>
                        <span class="radar-pin"><svg viewBox="0 0 24 24"><path d="M12 21s-7-6.1-7-11a7 7 0 0 1 14 0c0 4.9-7 11-7 11Zm0-8.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5Z"/></svg></span>
                        <span class="radar-label">Dalam radius</span>
                    </div>
                </article>
                <article class="card card-wide">
                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3v3M17 3v3M4 9h16M5 5h14a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1Zm4 10 2 2 4-4"/></svg>
                    <h3>Izin, cuti, dan koreksi</h3>
                    <p>Karyawan mengajukan dari aplikasi, HRD menyetujui atau menolak, dan saldo cuti ikut terhitung.</p>
                    <div class="flow" aria-hidden="true"><span>Diajukan</span><span>Ditinjau HRD</span><span class="ok">Disetujui</span></div>
                </article>
                <article class="card card-wide">
                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Zm10 3a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z"/></svg>
                    <h3>Pantauan harian</h3>
                    <p>HRD melihat siapa yang hadir, terlambat, belum pulang, atau di luar radius, lengkap dengan kalender aktivitas.</p>
                </article>
                <article class="card">
                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 3h10l4 4v14H5V3Zm4 14v-3m3 3v-6m3 6v-4"/></svg>
                    <h3>Laporan</h3>
                    <p>Laporan kehadiran harian dan bulanan, serta ekspor peringkat ke CSV.</p>
                </article>
                <article class="card">
                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 15V4m0 0L8 8m4-4 4 4M4 15v4a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-4"/></svg>
                    <h3>Impor fingerprint</h3>
                    <p>Data lama dari mesin fingerprint masuk lewat CSV, dengan uji coba sebelum disimpan.</p>
                </article>
                <article class="card">
                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 21h8M12 17v4M7 4h10v5a5 5 0 0 1-10 0V4Zm0 2H4v1a3 3 0 0 0 3 3m10-4h3v1a3 3 0 0 1-3 3"/></svg>
                    <h3>Peringkat kedisiplinan</h3>
                    <p>Bulanan, semester, dan tahunan, dengan alasan nilai per kriteria.</p>
                </article>
            </div>
        </div>
    </section>

    <section id="tampilan" class="section section-dark">
        <div class="wrap">
            <header class="heading" data-reveal>
                <p class="eyebrow">Tampilan</p>
                <h2>Lihat aplikasinya</h2>
                <p>Data pada gambar sudah dianonimkan. Ketuk gambar untuk memperbesar.</p>
            </header>
            <div data-tabs>
                <div class="tabs" role="tablist" aria-label="Tampilan menurut peran">
                    <button type="button" role="tab" id="tab-tampil-karyawan" aria-controls="tampil-karyawan" aria-selected="true">Karyawan</button>
                    <button type="button" role="tab" id="tab-tampil-hrd" aria-controls="tampil-hrd" aria-selected="false">HRD</button>
                </div>
                <div id="tampil-karyawan" role="tabpanel" aria-labelledby="tab-tampil-karyawan" class="panel is-active">
                    <div class="phones">
                        @foreach ($phones as [$file, $caption, $alt])
                            <figure>
                                <a class="phone zoom" href="{{ $asset($file) }}" data-gallery="karyawan">
                                    <img src="{{ $asset($file) }}" alt="{{ $alt }}" width="780" height="1600" loading="lazy">
                                </a>
                                <figcaption>{{ $caption }}</figcaption>
                            </figure>
                        @endforeach
                    </div>
                </div>
                <div id="tampil-hrd" role="tabpanel" aria-labelledby="tab-tampil-hrd" class="panel">
                    <div data-tabs>
                        <div class="tabs tabs-small" role="tablist" aria-label="Halaman HRD">
                            @foreach ($screens as $key => [, $label])
                                <button type="button" role="tab" id="tab-layar-{{ $key }}" aria-controls="layar-{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">{{ $label }}</button>
                            @endforeach
                        </div>
                        @foreach ($screens as $key => [$file, $label, $caption, $width, $height])
                            <figure id="layar-{{ $key }}" role="tabpanel" aria-labelledby="tab-layar-{{ $key }}" class="panel screen {{ $loop->first ? 'is-active' : '' }}">
                                <a class="browser zoom" href="{{ $asset($file) }}" data-gallery="hrd">
                                    <span class="browser-bar" aria-hidden="true"><i></i><i></i><i></i></span>
                                    <img src="{{ $asset($file) }}" alt="{{ $label }}: {{ $caption }}" width="{{ $width }}" height="{{ $height }}" loading="lazy">
                                </a>
                                <figcaption>{{ $caption }}</figcaption>
                            </figure>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="section" aria-labelledby="judul-saw">
        <div class="wrap saw">
            <div data-reveal>
                <p class="eyebrow">Penilaian kedisiplinan</p>
                <h2 id="judul-saw">Nilai yang bisa dijelaskan, bukan sekadar angka</h2>
                <p>Metode Simple Additive Weighting (SAW) menghitung lima kriteria dari data absensi. HRD dapat mengubah poin dan batas rating tanpa mengubah kode program.</p>
                <p class="note">Peringkat adalah bahan pertimbangan HRD, bukan keputusan otomatis.</p>
                <div class="podium">
                    <p class="podium-title">Tiga teratas 2026 (data anonim)</p>
                    <ol>
                        @foreach ($top as [$rank, $name, $value])
                            <li><b>{{ $rank }}</b><span>{{ $name }}</span><em>{{ $value }}</em></li>
                        @endforeach
                    </ol>
                </div>
            </div>
            <div class="weights" data-reveal>
                <h3>Bobot kriteria bawaan</h3>
                <ul>
                    @foreach ($criteria as [$code, $name, $points])
                        <li>
                            <div><span><b>{{ $code }}</b> {{ $name }}</span><span>{{ $points }} poin</span></div>
                            <span class="bar"><i style="width: {{ round($points / 30 * 100, 1) }}%"></i></span>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </section>

    <section class="section section-blue" aria-labelledby="judul-angka">
        <div class="wrap">
            <header class="heading" data-reveal>
                <p class="eyebrow">Angka nyata</p>
                <h2 id="judul-angka">Sudah dicoba dengan data absensi sungguhan</h2>
            </header>
            <dl class="stats">
                @foreach ($stats as [$value, $suffix, $label])
                    <div>
                        <dt>{{ $label }}</dt>
                        <dd><span data-count="{{ $value }}">{{ number_format($value, 0, ',', '.') }}</span>{{ $suffix }}</dd>
                    </div>
                @endforeach
            </dl>
            <p class="footnote">Studi kasus 9 karyawan, Januari–November 2026. Data dianonimkan.</p>
        </div>
    </section>

    <section id="video" class="section">
        <div class="wrap narrow">
            <header class="heading" data-reveal>
                <p class="eyebrow">Video</p>
                <h2>Kenali dalam 32 detik</h2>
            </header>
            <a class="video" href="https://youtu.be/{{ $youtube }}" data-youtube="{{ $youtube }}" target="_blank" rel="noopener" data-reveal>
                <img src="{{ $asset('video-poster.webp') }}" alt="Putar video perkenalan {{ $app }}" width="960" height="540" loading="lazy">
                <span class="play" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M8 5v14l11-7L8 5Z"/></svg></span>
            </a>
        </div>
    </section>

    <section id="cara-pakai" class="section section-soft">
        <div class="wrap">
            <header class="heading" data-reveal>
                <p class="eyebrow">Cara pakai</p>
                <h2>Cara pakai aplikasi</h2>
            </header>
            <div data-tabs>
                <div class="tabs tabs-light" role="tablist" aria-label="Langkah menurut peran">
                    @foreach ($steps as $role => $list)
                        <button type="button" role="tab" id="tab-pakai-{{ $loop->index }}" aria-controls="pakai-{{ $loop->index }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">Untuk {{ $role }}</button>
                    @endforeach
                </div>
                @foreach ($steps as $role => $list)
                    <div id="pakai-{{ $loop->index }}" role="tabpanel" aria-labelledby="tab-pakai-{{ $loop->index }}" class="panel {{ $loop->first ? 'is-active' : '' }}">
                        <ol class="timeline">
                            @foreach ($list as [$stepTitle, $stepText])
                                <li><strong>{{ $stepTitle }}</strong><p>{{ $stepText }}</p></li>
                            @endforeach
                        </ol>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <section id="faq" class="section">
        <div class="wrap narrow">
            <header class="heading" data-reveal>
                <p class="eyebrow">FAQ</p>
                <h2>Pertanyaan yang sering diajukan</h2>
            </header>
            <div data-reveal-group>
                @foreach ($faqs as [$question, $answer])
                    <details>
                        <summary>{{ $question }}</summary>
                        <p>{{ $answer }}</p>
                    </details>
                @endforeach
            </div>
        </div>
    </section>

    <section class="cta">
        <div class="wrap" data-reveal>
            <h2>Siap mencatat kehadiran hari ini?</h2>
            <p>Buka {{ $app }} dari ponsel atau komputer.</p>
            <div class="actions">
                <a class="btn btn-light" href="{{ route('login') }}">Masuk</a>
                @if ($demo)
                    <a class="btn btn-outline-light" href="{{ route('login') }}#demo">Coba demo</a>
                @endif
            </div>
        </div>
    </section>
</main>

<footer>
    <div class="wrap footer-inner">
        <div class="brand">
            <img src="{{ \App\Support\Branding::logo() }}" alt="" width="32" height="32">
            <span>{{ $app }}</span>
        </div>
        <p>Karya Tim Toktok, Sistem Informasi, Universitas Bina Sarana Informatika · 2026</p>
        <p class="links">
            <a href="https://youtu.be/{{ $youtube }}" target="_blank" rel="noopener">YouTube</a>
            <a href="https://www.instagram.com/p/DhEcjRghRGq/" target="_blank" rel="noopener">Instagram</a>
        </p>
    </div>
</footer>

<script src="{{ asset('assets/libs/glightbox/js/glightbox.min.js') }}" defer></script>
<script src="{{ asset('assets/libs/gsap/gsap.min.js') }}" defer></script>
<script src="{{ asset('assets/libs/gsap/ScrollTrigger.min.js') }}" defer></script>
<script src="{{ $asset('landing.js') }}" defer></script>
</body>
</html>
