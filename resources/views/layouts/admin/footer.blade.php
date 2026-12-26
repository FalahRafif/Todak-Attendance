<footer class="footer mt-auto py-3 bg-white text-center">
            <div class="container">
                <span>&copy; <span id="year">{{ date('Y') }}</span> {{ \App\Support\Branding::name() }}. Crafted with ❤️ by mahasiswa Bina Sarana Informatika. Seluruh hak dilindungi.</span>
            </div>
        </footer>

{{-- Dropdown notifikasi dan keranjang pada header dinonaktifkan, tetapi custom.js (tema) tetap mencari elemen ini untuk
     inisialisasi SimpleBar. Penampung tersembunyi mencegah galat JavaScript; tidak tampil di halaman. --}}
<div id="header-notification-scroll" style="display:none"></div>
<div id="header-cart-items-scroll" style="display:none"></div>
