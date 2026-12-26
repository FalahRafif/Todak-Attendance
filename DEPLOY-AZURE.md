# Deploy di VM Linux (contoh: Azure Virtual Machine)

Panduan memasang aplikasi di satu mesin virtual Ubuntu dengan Docker Compose dan HTTPS otomatis. Ditulis untuk
Azure Virtual Machine, tetapi berlaku untuk VM Ubuntu mana pun yang punya IP publik.

```
Internet --80/443--> Caddy (HTTPS otomatis) --> app (nginx + php-fpm, 127.0.0.1:8080) --> MySQL (hanya jaringan Docker)
```

Mengapa HTTPS wajib: kamera dan lokasi di halaman absen hanya diizinkan peramban pada alamat HTTPS.

## 0. Prasyarat
- VM Ubuntu 22.04 LTS, minimal 2 GB RAM (mis. Azure `Standard_B1ms`), disk 30 GB, IP publik **statis**.
- Nama DNS untuk IP itu. Di Azure, label DNS pada IP publik memberi nama gratis berbentuk
  `<label>.<wilayah>.cloudapp.azure.com`.
- Firewall (Azure: Network Security Group): port **80 dan 443 terbuka untuk semua**, port **22 hanya dari IP Anda**.
  Port 8080 dan 3306 tidak dibuka.
- Kode ada di repositori Git yang bisa di-clone dari server.

## 1. Buat VM (contoh Azure CLI)
Ganti nilai dalam `<...>`. Wilayah harus yang diizinkan oleh langganan Anda.
```bash
az group create -n rg-toktok -l <wilayah>
az vm create -n vm-toktok -g rg-toktok --image Ubuntu2204 --size Standard_B1ms --generate-ssh-keys \
  --public-ip-sku Standard --public-ip-address-dns-name <label-unik>
az vm open-port -g rg-toktok -n vm-toktok --port 80,443 --priority 100
```
Lalu batasi aturan SSH (port 22) ke IP Anda di portal (VM, Networking). Nama DNS yang terbentuk:
`<label-unik>.<wilayah>.cloudapp.azure.com`. Lewat portal, hasilnya sama: Virtual machines, Create, Azure virtual machine.

## 2. Siapkan server
Masuk lewat SSH (`ssh <pengguna>@<nama-dns>`), lalu:
```bash
sudo apt update && sudo apt -y upgrade

# Swap 2 GB supaya composer dan migrasi tidak kehabisan memori pada VM 2 GB.
sudo fallocate -l 2G /swapfile && sudo chmod 600 /swapfile && sudo mkswap /swapfile && sudo swapon /swapfile
echo '/swapfile none swap sw 0 0' | sudo tee -a /etc/fstab
```
Pasang Docker Engine dan plugin Compose dari repositori resmi Docker
(https://docs.docker.com/engine/install/ubuntu/), lalu izinkan pengguna Anda memakai Docker:
```bash
sudo apt install ca-certificates curl git
sudo install -m 0755 -d /etc/apt/keyrings
sudo curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
sudo chmod a+r /etc/apt/keyrings/docker.asc
sudo tee /etc/apt/sources.list.d/docker.sources <<EOF
Types: deb
URIs: https://download.docker.com/linux/ubuntu
Suites: $(. /etc/os-release && echo "${UBUNTU_CODENAME:-$VERSION_CODENAME}")
Components: stable
Architectures: $(dpkg --print-architecture)
Signed-By: /etc/apt/keyrings/docker.asc
EOF
sudo apt update
sudo apt install docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
sudo usermod -aG docker $USER      # keluar lalu masuk SSH lagi agar berlaku
docker compose version
```

## 3. Ambil kode
```bash
git clone --branch <cabang> https://github.com/FalahRafif/Todak-Attendance.git klik-absen
cd klik-absen
```

## 4. Isi `.env`
```bash
cp .env.production.example .env
nano .env
```
| Variabel | Nilai |
|---|---|
| `APP_NAME` | `toktok` untuk merek Toktok Attendance; nilai lain (bawaan `"Todak Attendance"`) memakai merek Todak |
| `APP_URL` | `https://<nama-dns>` |
| `SITE_ADDRESS` | `<nama-dns>` (tanpa `https://`, sama dengan host di `APP_URL`) |
| `APP_BIND`, `APP_PORT` | biarkan `127.0.0.1` dan `8080` |
| `DB_PASSWORD`, `DB_ROOT_PASSWORD` | kata sandi acak yang kuat dan berbeda |
| `INITIAL_ADMIN_PASSWORD`, `INITIAL_HRD_PASSWORD` | minimal 12 karakter, tidak sama; dipakai akun `admin@klikabsen.local` dan `hrd@klikabsen.local` |

Kata sandi acak: `openssl rand -hex 16`. Biarkan `APP_KEY` kosong; dibuat otomatis saat pertama jalan.
**Jangan commit atau membagikan `.env`.**

## 5. Jalankan
```bash
docker compose -f docker-compose.yml -f docker-compose.azure.yml up -d --build
docker compose logs -f app
```
Pertama kali: pemasangan paket composer dan migrasi memakan sekitar 3-5 menit (data wilayah 91.599 baris). Selesai bila
muncul `KlikAbsen ready.`. Tekan `Ctrl+C` untuk berhenti melihat log (aplikasi tetap jalan).

Periksa:
```bash
docker compose -f docker-compose.yml -f docker-compose.azure.yml ps
curl -I https://<nama-dns>/up        # HTTP 200
```
Buka `https://<nama-dns>/login`. Masuk sebagai Admin dengan `INITIAL_ADMIN_PASSWORD`.

## 6. Isi data
Masuk sebagai Admin: isi departemen, posisi, shift, hari libur, dan lokasi kerja. Lalu impor absensi lewat fitur impor
dan jalankan penilaian SAW. Hanya muat data yang sudah dianonimkan bila server terbuka untuk umum, dan beri akun demo
kata sandi yang unik.

## 7. Cadangan
```bash
bash docker/backup-db.sh
```
Berkas: `/var/backups/klikabsen/klikabsen_<tanggal>.sql.gz` (14 hari terakhir disimpan). Jadwal harian lewat `crontab -e`:
```
15 2 * * * cd /home/<pengguna>/klik-absen && bash docker/backup-db.sh >> /home/<pengguna>/backup.log 2>&1
```
Salin cadangan ke luar server secara berkala (mis. `scp`). Cara memulihkan ada di kepala `docker/backup-db.sh`.

## 8. Memperbarui
```bash
cd ~/klik-absen && git pull
docker compose -f docker-compose.yml -f docker-compose.azure.yml up -d --build
```
Migrasi baru dijalankan otomatis saat container app mulai.

## 9. Menghentikan
- Berhenti sementara (biaya komputasi berhenti, disk dan IP tetap ditagih): `az vm deallocate -g rg-toktok -n vm-toktok`.
- Hapus semuanya: `az group delete -n rg-toktok`. Unduh cadangan lebih dulu.

## 10. Mode demo (akun publik untuk mencoba)
Untuk server yang dibuka ke umum (dosen, juri, pengunjung) tersedia akun demo yang dibatasi, tanpa membuka akun Admin.

**Yang didapat pengunjung**
- **HRD demo** (`hrd-demo@demo.toktok`): dasbor, absensi, laporan, peringkat SAW, dan persetujuan. **Tidak bisa**: Impor Absensi Fingerprint, mengubah kriteria dan bobot SAW, saldo cuti, dan jadwal karyawan (menu disembunyikan, permintaan ditolak).
- **Karyawan demo** (`demo-01@demo.toktok` sampai `demo-20@demo.toktok`, jumlah bisa diatur): absen masuk dan pulang, riwayat, pengajuan. Tombol **Reset absen hari ini** menghapus absensi hari itu supaya bisa dicoba lagi.
- Lokasi demo berradius sangat besar, jadi absen diterima dari mana saja tanpa mode kerja dan catatan.

**Privasi dan data**
- Absen demo **tidak menyimpan** foto pengunjung (diganti satu gambar pengganti), koordinat asli (diganti titik Lokasi Demo), alamat IP, dan perangkat. Tampilan foto langsung lewat `/storage/attendance/` diblokir di nginx.
- Karyawan demo **tidak ikut** penilaian SAW, ringkasan bulanan, dan saldo cuti, sehingga hasil karyawan lain tidak berubah. HRD biasa tidak melihat karyawan demo di Absensi Harian dan dasbor; HRD demo melihat semuanya.
- Data aktivitas demo dihapus berkala oleh `php artisan demo:bersihkan` (akun dan karyawan demo tetap ada).

**Mengaktifkan**
1. Tambahkan di `.env` (kata sandi acak minimal 12 karakter, berbeda satu sama lain dan dari kata sandi Admin dan HRD):
   ```
   DEMO_MODE=true
   DEMO_SHOW_CREDENTIALS=true
   DEMO_HRD_PASSWORD=<kata-sandi-hrd-demo>
   DEMO_EMPLOYEE_PASSWORD=<kata-sandi-karyawan-demo>
   ```
   `DEMO_SHOW_CREDENTIALS=true` menampilkan kata sandi demo di halaman login (disengaja: akunnya publik dan terbatas); `false` menyembunyikannya.
2. Perbarui kode dan nyalakan ulang: `git pull`, lalu `docker compose -f docker-compose.yml -f docker-compose.azure.yml up -d --build` (migrasi `0.0.9` menambah kolom `users.is_demo`).
3. Buat akun demo (aman diulang; mengganti kata sandi demo mengikuti `.env` setelah aplikasi dinyalakan ulang):
   ```
   docker compose -f docker-compose.yml -f docker-compose.azure.yml exec -T app php artisan demo:siapkan
   ```
4. Jadwalkan pembersihan harian (`crontab -e`):
   ```
   0 3 * * * cd /home/<pengguna>/klik-absen && docker compose -f docker-compose.yml -f docker-compose.azure.yml exec -T app php artisan demo:bersihkan >> /home/<pengguna>/demo-bersih.log 2>&1
   ```
5. Uji: buka halaman login (kartu "Coba demo" tampil), masuk sebagai HRD demo (menu impor tidak ada) dan sebagai karyawan demo (absen, reset, absen lagi).

Mengganti kata sandi demo: ubah nilai di `.env`, nyalakan ulang aplikasi, lalu jalankan `demo:siapkan` lagi.

## Pemecahan masalah
| Gejala | Penyebab dan tindakan |
|---|---|
| `port is already allocated` saat `up` | `APP_BIND` dan `APP_PORT` di `.env` belum `127.0.0.1` dan `8080`, jadi app merebut port 80 milik Caddy |
| Peramban menolak sertifikat atau Caddy gagal | DNS belum mengarah ke IP server, atau port 80 dan 443 belum terbuka. Lihat `docker compose logs caddy` |
| 502 Bad Gateway sesaat setelah mulai | App masih memasang paket dan migrasi; tunggu `KlikAbsen ready.` di `docker compose logs app` |
| Migrasi berhenti dengan pesan `INITIAL_...` | `INITIAL_ADMIN_PASSWORD` atau `INITIAL_HRD_PASSWORD` kosong, kurang dari 12 karakter, atau sama |
| Server hang atau proses `killed` saat pertama jalan | Memori habis; pastikan swap aktif (`swapon --show`) atau naikkan ukuran VM |
| Kamera atau lokasi tidak muncul permintaan izin | Halaman dibuka lewat HTTP, atau izin situs diblokir di peramban |

## Catatan keamanan
- Akun contoh bawaan (`karyawan@`, `employee@`, dan sejenisnya) otomatis diberi kata sandi acak oleh migrasi 0.0.8 di
  luar mode `local`; hanya Admin dan HRD yang bisa masuk dengan kata sandi awal Anda.
- Percobaan login gagal dibatasi 5 kali per menit per email dan IP.
- Foto selfie absensi disimpan di storage publik; pada server terbuka, hindari foto wajah asli.
- Pasang pembaruan keamanan Ubuntu secara berkala (`sudo apt update && sudo apt upgrade`), dan jalankan
  `composer audit` di cabang yang dipasang sebelum memperbarui.
