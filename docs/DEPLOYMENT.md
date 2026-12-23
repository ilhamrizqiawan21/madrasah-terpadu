# DEPLOYMENT — Panduan Server

Target: satu VPS Linux (Ubuntu 24.04 LTS / Debian 12), 2 vCPU, 2–4 GB RAM, SSD, lokasi Indonesia. Aplikasi lain di server yang sama harus terisolasi (user, database, dan direktori terpisah).

## 1. Kebutuhan

- Nginx, PHP-FPM 8.4+ (`bcmath intl gd zip pdo_mysql mbstring xml curl openssl`), Composer 2, Node 24 (hanya untuk build; boleh build di CI lalu unggah `public/build`).
- MariaDB 10.11+ / MySQL 8: database dan user khusus aplikasi ini, hanya hak atas database itu.
- Supervisor (worker antrean), cron (scheduler), Certbot (HTTPS), `unzip`, `git`.

## 2. Langkah pertama kali

```bash
git clone <repo> /var/www/madrasah-terpadu && cd /var/www/madrasah-terpadu
composer install --no-dev --optimize-autoloader
cp .env.example .env && php artisan key:generate
# isi .env sesuai §2a, lalu:
php artisan webpush:vapid                             # membuat VAPID_PUBLIC_KEY/PRIVATE_KEY (salin ke .env bila belum otomatis)
php artisan migrate --force
php artisan db:seed --class=ProductionSeeder --force   # peran, izin, unit, pembiasaan, aturan poin contoh, surah. TANPA akun/data palsu
php artisan app:create-admin                          # interaktif
npm ci && npm run build                               # rute Wayfinder memakai APP_URL: build ulang bila APP_URL berubah
php artisan storage:link
php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan event:cache
php artisan payments:check-config                     # menolak konfigurasi Midtrans yang tidak konsisten
```

**Jangan** menjalankan seeder demo (`DemoSeeder`, `ModulesDemoSeeder`, `*DemoSeeder`) di produksi: akun `*.uji` memakai sandi `password-uji-lokal`. Seeder demo menolak jalan bila `APP_ENV=production`; tetap jangan dicoba.

Hak akses: pemilik berkas user deploy; `storage/` dan `bootstrap/cache/` dapat ditulis oleh user PHP-FPM.

### 2a. `.env` produksi (selisih terhadap `.env.example`)

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://<domain-atau-domain/subpath>   # persis, tanpa garis miring akhir
LOG_STACK=daily
LOG_LEVEL=warning
SESSION_SECURE_COOKIE=true
DB_CONNECTION=mariadb                          # + DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD (user khusus aplikasi)
QUEUE_CONNECTION=database
CACHE_STORE=database
MAIL_MAILER=log                                # ganti bila kirim surel dipakai
MIDTRANS_IS_PRODUCTION=false                   # true hanya setelah §7
MIDTRANS_SERVER_KEY= / MIDTRANS_SIGNATURE_KEY= / MIDTRANS_CLIENT_KEY= / MIDTRANS_MERCHANT_ID=
TWO_FACTOR_ENABLED=true                        # ADR-025/026; wajib untuk Admin & Bendahara bila REQUIRE_TWO_FACTOR=true
REQUIRE_TWO_FACTOR=true
```

Kunci Midtrans, VAPID privat, dan sandi basis data **tidak boleh** masuk Git atau chat. Bila aplikasi berjalan di subpath (mis. `https://domain/madrasah-terpadu`), `APP_URL` harus memuat subpath itu dan aset harus di-build setelah `APP_URL` final.

## 3. Nginx (inti)

- Root `public/`, `try_files $uri $uri/ /index.php?$query_string;`
- HTTPS wajib (Certbot) + redirect HTTP → HTTPS. Web Push dan kamera **hanya** jalan di HTTPS.
- `client_max_body_size 32M;` (formulir PPDB online: pas foto 3 MB + 5 berkas persyaratan × 5 MB, ADR-040). Sejalan dengan itu, PHP: `upload_max_filesize = 5M`, `post_max_size = 32M`.
- `public/sw.js` disajikan dengan `Cache-Control: no-cache` dan `Service-Worker-Allowed: /`.
- Blokir akses ke berkas tersembunyi (`location ~ /\.(?!well-known) { deny all; }`).

## 4. Proses latar

Supervisor `/etc/supervisor/conf.d/madrasah-terpadu-worker.conf`:

```
[program:madrasah-terpadu-worker]
command=php /var/www/madrasah-terpadu/artisan queue:work --queue=payments,notifications,default --tries=3 --backoff=10 --max-time=3600
user=www-data
numprocs=2
autostart=true
autorestart=true
stopwaitsecs=60
stdout_logfile=/var/www/madrasah-terpadu/storage/logs/worker.log
```

Cron (user deploy, **wajib** bahkan bila memakai Supervisor): `* * * * * cd /var/www/madrasah-terpadu && php8.4 artisan schedule:run >> /dev/null 2>&1`. Jadwal berisi: tutup sesi ujian kedaluwarsa (tiap menit), penandaan alpa harian dan kedaluwarsa order bayar (tiap 15 menit), pengingat tagihan dan kelayakan ujian (pagi), serta verifikasi saldo dompet dan rekonsiliasi pembayaran (01.00).

**Tanpa Supervisor** (mis. server bersama tanpa root): pakai cron saja, dengan PHP ≥ 8.4 eksplisit dan `flock` agar tidak bertumpuk: `* * * * * cd <app> && /usr/bin/flock -n /tmp/madrasah-queue.lock /usr/bin/php8.4 artisan queue:work --queue=payments,default,notifications --stop-when-empty --max-time=55 --tries=3`. **Tanpa worker, webhook Midtrans tidak melunasi apa pun** (job konfirmasi menunggu di antrean).

## 5. Deploy berikutnya

```bash
php artisan down --retry=30
git pull --ff-only
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan optimize
php artisan queue:restart
php artisan up
```

Catatan: bila `APP_URL` berubah atau rute ditambah, `npm run build` wajib diulang (rute Wayfinder dibangkitkan saat build). Selalu `php artisan migrate --force` sebelum `optimize`; rilis 2026-12-02 menambah migrasi tingkat keparahan aturan poin (`2026_12_02_200001–200002`).

## 6. Backup & pemulihan

- **Status: belum terpasang** (T-1402 masih terbuka). Sampai paket terpasang, lakukan cadangan manual terjadwal: `mysqldump --single-transaction` + salinan `storage/app/private` ke penyimpanan di luar server. Rancangan akhir: `spatie/laravel-backup`: database + `storage/app/private`, terenkripsi (`BACKUP_ARCHIVE_PASSWORD`), harian 02.00 WITA, simpan 14 harian + 8 mingguan, salinan ke penyimpanan di luar server.
- Uji pemulihan wajib sebelum serah terima dan setiap 3 bulan (T-1403). Catat tanggal uji di sini.

## 7. Midtrans produksi

1. Klien mengaktifkan akun production Midtrans atas nama yayasan.
2. Isi `MIDTRANS_IS_PRODUCTION=true`, Server/Client Key production.
3. URL notifikasi di dashboard Midtrans production: `https://<domain>/webhooks/midtrans`.
4. `php artisan payments:check-config` harus lulus.
5. Uji satu transaksi nominal kecil sungguhan bersama bendahara, lalu cek rekonsiliasi.

## 8. Pemantauan

- `storage/logs/laravel.log` harian (`LOG_STACK=daily`), simpan 14 hari.
- Endpoint `/up` untuk uptime check.
- Perintah `app:health` (T-1405) **belum ada**; sementara cek manual: antrean macet, scheduler tidak berjalan, backup gagal, order pending lama → notifikasi ke admin.

## 9. Daftar periksa pasca-instal

Jalankan berurutan; satu galat = berhenti dan perbaiki.

1. `php artisan payments:check-config` → "konsisten" (mode sesuai `MIDTRANS_IS_PRODUCTION`).
2. `curl -I https://<domain>/up` → 200; HTTP otomatis dialihkan ke HTTPS.
3. Masuk sebagai admin yang dibuat `app:create-admin`; 2FA aktif bila dinyalakan. Akun `*.uji` **tidak boleh ada** (`php artisan tinker --execute 'echo App\Models\User::where("username","like","%.uji")->count();'` → 0).
4. `php artisan schedule:list` tampil; cron berjalan (cek `storage/logs/laravel.log` setelah satu menit tanpa galat).
5. Worker hidup: `supervisorctl status` (atau cron `queue:work`); `php artisan queue:monitor payments,notifications,default` tidak melaporkan antrean menumpuk.
6. Unggah berkas uji (pas foto di PPDB) lalu buka lewat admin: berkas tersimpan di disk privat, bukan `public/`.
7. `.env` tidak bisa diunduh: `curl -I https://<domain>/.env` → 403/404.
8. Midtrans sandbox: buat tagihan, bayar lewat simulator, pastikan order `paid`, kuitansi terbit, dan Buku Kas tercatat. Cek di dasbor Midtrans bahwa Notification URL mengarah ke `https://<domain>/webhooks/midtrans`.
9. Halaman publik `/`, `/ppdb`, dan `/ppdb/cek` terbuka; formulir PPDB menerima berkas ≤ 5 MB.
10. Catat tanggal instal dan versi (`git rev-parse --short HEAD`) di `docs/HANDOFF.md`.

## 10. Database uji vs database asli (resep kembali ke DB asli)

Aplikasi selalu memakai **database asli `madrasah_terpadu`** dari `.env`. Tes MySQL memakai database terpisah `madrasah_terpadu_testing` dengan user `madrasah_test` (dibuat 2026-12-04, hanya berhak atas DB uji). Tes **mengosongkan** DB uji setiap kali jalan, jadi DB asli tidak boleh dipakai untuk tes.

**Menjalankan tes MySQL** (sandi diketik di terminal, tidak disimpan di `.env` atau Git):

```bash
DB_USERNAME=madrasah_test DB_PASSWORD='…' composer check:mysql
```

**Sesudah tes, kembali/memastikan ke DB asli:**

1. Jangan pernah mengubah `DB_DATABASE`/`DB_USERNAME` di `.env` ke DB uji. Variabel di atas hanya berlaku untuk satu perintah itu.
2. Pastikan aplikasi tetap membaca DB asli:
   `php artisan tinker --execute='echo DB::connection()->getDatabaseName(), PHP_EOL;'` → harus `madrasah_terpadu`.
3. `composer check`/`check:mysql` menjalankan `config:clear`. Bila server memakai cache konfigurasi, pulihkan dengan `php artisan optimize`.
4. Buka situs (beranda + login admin) dan pastikan worker antrean berjalan (`ps aux | grep queue:work`).

**Bila DB asli ternyata ikut berubah** (mis. salah koneksi):

1. `php artisan down`
2. Pulihkan dari backup terbaru di `storage/app/backups/` (cek dulu `gzip -t berkas.sql.gz`):
   `gunzip -c storage/app/backups/<berkas>.sql.gz | mysql -u <user_aplikasi> -p madrasah_terpadu`
3. `php artisan migrate --force` (bila backup lebih tua dari migrasi terakhir), lalu `php artisan up`.

**Membersihkan DB uji bila tidak dipakai lagi** (tidak menyentuh DB asli):

```bash
sudo mysql -e "DROP DATABASE madrasah_terpadu_testing; DROP USER 'madrasah_test'@'localhost';"
```
