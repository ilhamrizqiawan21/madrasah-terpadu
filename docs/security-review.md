# Audit Keamanan — Madrasah Terpadu (`T-1401`)

Tanggal audit: 2026-11-27  
Acuan: `docs/AI_RULES.md` §5 · Hasil `php artisan route:list --json` (227 rute) · `composer audit` · `npm audit --omit=dev`

## 1. Ringkasan Audit Dependensi

| Alat       | Perintah                          | Hasil                                                      |
| ---------- | --------------------------------- | ---------------------------------------------------------- |
| Composer   | `composer audit --no-interaction` | ✔ `No security vulnerability advisories found.` (0 temuan) |
| NPM (prod) | `npm audit --omit=dev`            | ✔ `found 0 vulnerabilities` (0 temuan)                     |

## 2. Pemetaan Rute × Middleware

### A. Rute Publik / Non-`auth` yang Disengaja

- `GET /` — redirect ke `dashboard` (tamu ke login).
- `GET /up` — healthcheck bawaan Laravel.
- `GET /manifest.webmanifest`, `GET /offline`, `GET /sw.js` — aset PWA publik (tanpa data pengguna).
- `GET /branding/{asset}` — aset logo/favicon publik sekolah (validasi whitelist asset).
- `GET|POST /ujian/masuk` — halaman & login siswa CBT (`feature:cbt`, guard `student` terpisah, rate limit per NIS).
- `GET /storage/{path}` — penyajian berkas disk publik; berkas privat (foto siswa, lampiran izin, lampiran soal) disimpan di disk `local` dan hanya disajikan lewat controller berotorisasi.

### B. Rute Portal Wali (`/wali/*`, 20 rute)

Seluruh rute berada di grup `['web', 'auth:web', 'role:wali']`:

- **11 rute `/wali/anak/{student}/*`**: dilindungi middleware `guardian.owns-student` (404 untuk anak yang bukan milik wali).
- `GET /wali/anak/{student}/izin/{leaveRequest}/lampiran`: dilindungi `guardian.owns-student` + validasi `$leaveRequest->student_id === $student->id` (404 bila silang).
- `POST /wali/anak` (`guardian.child.update`): memvalidasi kepemilikan via `GuardianContext::select()`, mengembalikan 404 untuk siswa lain.
- `PATCH /wali/notifikasi/{notification}/baca`: query di-scope ke `$user->notifications()->whereKey(...)` (404 untuk notifikasi pengguna lain).

### C. Rute Area Staf, Gerbang, Kantin, & CBT

- Seluruh rute `/admin/*` berada di grup `['web', 'auth:web', 'role:admin|bendahara|guru|bk|kepala_unit']` dan mayoritas menggunakan middleware `permission:<izin>` + `feature:<modul>` + pengecekan policy/ownership di service/controller.
- Rute kiosk `/gerbang` & `/gerbang/scan`: `role:petugas_gerbang|admin`, `feature:attendance`, `throttle:300,1`.
- Rute kiosk `/kantin`: `role:kasir_kantin|bendahara|admin`.
- Rute `/ujian/*` (selain `/ujian/masuk`): `auth:student`, `feature:cbt`.

## 3. Checklist `AI_RULES.md` §5

- [x] Grup `auth` + `EnsureActiveUser` + middleware peran/izin aktif di rute aplikasi.
- [x] Uji IDOR menyeluruh rute `/wali/*`: `tests/Feature/Security/GuardianIdorAuditTest.php` (tamu → redirect login, non-wali → 403, wali mengakses anak/izin/notifikasi wali lain → 404).
- [x] Tidak ada `request()->all()` untuk mass assignment; seluruh mutasi domain tervalidasi dan berjalan di transaksi `app/Services/*`.
- [x] Metode tulis memakai `POST`/`PUT`/`PATCH`/`DELETE` dengan proteksi CSRF aktif.
- [x] Kolom sensitif (`password`, `token_hash`, `two_factor_*`) tidak diekspos di Inertia props maupun `audit_logs`.
- [x] Unggahan foto/lampiran/CSV/gambar CBT divalidasi MIME/ekstensi/ukuran dan disimpan di disk privat `local`.
- [x] Rate limit aktif pada login staf, login CBT, dan `gerbang/scan` (`300/menit`).

## 4. Catatan untuk Rilis Peralihan (Modul Uang)

- Rute webhook Midtrans, pembuatan order pembayaran (`throttle:10,1`), dan POS kantin akan diaudit ulang pada paket **P-08 / P-09b / P-10** saat modul pembayaran dan dompet diaktifkan.

---

## 5. Audit Backend & Hardening Lanjutan (2026-12-01 — Gemini)

Audit ulang menyeluruh pada rute, otorisasi/IDOR, validasi, upload/download berkas, konfigurasi sesi/2FA, XSS/Markdown, DomPDF/XXE, dan alur Midtrans/Kantin.

### A. Temuan & Perbaikan yang Diterapkan

1. **IDOR Gambar Soal CBT (High)** — `app/Http/Controllers/Exam/ExamQuestionImageController.php`
    - **Temuan:** Siswa aktif (`auth:student`) sebelumnya dapat mengunduh gambar soal dari ujian mana pun (termasuk draf atau ujian kelas/unit lain) hanya dengan menebak ID `{exam}/{question}`.
    - **Perbaikan:** Akses kini mewajibkan `ExamSession` berstatus `InProgress` milik siswa tersebut untuk `$exam` (mengembalikan `404` bila tidak memenuhi), disertai header `X-Content-Type-Options: nosniff` dan `Cache-Control: private, no-store`.

2. **Rate Limiting Login Ujian & Endpoint Sensitif (Medium)** — `routes/exam.php`, `routes/web.php`, `routes/guardian.php`
    - **Temuan:** `POST /ujian/masuk` sebelumnya hanya membatasi percobaan per NIS di `ExamAuthController`, tanpa pembatasan per IP (celah enumerasi NIS / _brute-force_ lintas NIS). Beberapa endpoint mutasi/unggah berkas juga belum memiliki middleware `throttle:`.
    - **Perbaikan:**
        - `POST /ujian/masuk` → `throttle:300,1` (longgar untuk 30–40 siswa satu lab di balik NAT; rate limit ketat 5/menit per NIS tetap di `ExamAuthController`)
        - `POST /ujian/{exam}/mulai`, `POST /ujian/{exam}/selesai` → `throttle:20,1`
        - `POST /ujian/{exam}/jawaban`, `POST /ujian/{exam}/pelanggaran` → `throttle:120,1`
        - `POST /kantin/transaksi/{transaction}/balik` → `throttle:30,1`
        - `POST /wali/anak/{student}/izin`, `POST /wali/anak/{student}/tagihan/{invoice}/bukti-transfer` → `throttle:10,1`

3. **Filter Skema URL Publik (Medium / Defense-in-Depth)** — `app/Services/Website/SiteContent.php` (`siteUrl`)
    - **Temuan:** `SiteContent::siteUrl()` sebelumnya meloloskan skema apa pun yang cocok dengan `[a-z][a-z0-9+.-]*:` (termasuk `javascript:`, `data:`, `vbscript:`) ke atribut `href`.
    - **Perbaikan:** Hanya skema `http`, `https`, `mailto`, dan `tel` yang diizinkan; skema berbahaya dikembalikan sebagai `#`.

4. **Header `X-Content-Type-Options: nosniff` pada Berkas Privat (Low)**
    - Ditambahkan header `X-Content-Type-Options: nosniff` pada:
        - `app/Http/Controllers/Admin/PpdbController.php` (`photo`)
        - `app/Http/Controllers/Guardian/LeaveRequestController.php` (`attachment`)
        - `app/Http/Controllers/Admin/LeaveRequestController.php` (`attachment`)

### B. Area yang Diaudit & Dinyatakan Aman

- **Dependensi:** `composer audit --no-interaction` → 0 kerentanan.
- **SQL Injection & Mass Assignment:** Tidak ada `$request->all()` maupun `$guarded = []`; seluruh `whereRaw`/`selectRaw`/`orderByRaw` menggunakan literal konstan atau _parameter binding_.
- **XSS & PDF / XML:** `Markdown::toHtml()` (`app/Support/Website/Markdown.php`) mengaktifkan `html_input => 'strip'` dan `allow_unsafe_links => false`; DomPDF menonaktifkan `enable_remote => false` (`config/dompdf.php`); `WordQuestionParser` menggunakan `LIBXML_NONET`.
- **Pembayaran Midtrans:** Verifikasi `signature_key` menggunakan `hash_equals` (`MidtransSignature.php`), dan status/nominal dikonfirmasi ulang via Get Status di dalam `DB::transaction` + `lockForUpdate` (`MidtransNotificationProcessor.php`).
- **Sesi & Header Keamanan:** `config/session.php` memakai `serialization => 'json'`, `http_only => true`, `same_site => 'lax'`; `SecurityHeaders` menerapkan `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy`, dan `CSP`.

### C. Catatan Review untuk Arsitek (Claude) & Konfigurasi Produksi

- **Pengaturan Produksi (`.env`):** Pastikan `APP_DEBUG=false`, `LOG_LEVEL=warning` (atau `error`), dan `SESSION_SECURE_COOKIE=true` saat berjalan di HTTPS.
- **2FA (ADR-025/026):** Saat ini `REQUIRE_TWO_FACTOR` dan `TWO_FACTOR_ENABLED` bernilai `false` di `config/sekolah.php`; wajib dinyalakan sebelum produksi untuk peran Admin dan Bendahara.
- **Akun Demo:** Ganti seluruh sandi demo (`password-uji-lokal`) bila server dibuka ke jaringan lebih luas.
- **Catatan Arsitektur Minor:** Sebagian kecil rute mutasi di `routes/behavior.php`, `routes/billing.php`, `routes/staff-attendance.php`, serta area kiosk `/gerbang` dan `/kantin` mengandalkan `role:` + `Gate::authorize(...)` di controller tanpa `permission:` eksplisit di definisi rute (fungsional aman karena policy terpasang, opsional diseragamkan bila diperlukan).

### D. Bukti Verifikasi

- **Tes regresi baru:** `tests/Feature/Security/BackendHardeningTest.php` (4 tes).
- **Pest:** `./vendor/bin/pest tests/Feature/Security/BackendHardeningTest.php tests/Feature/Exam/ tests/Feature/Website/` → 39 lulus (436 asersi).
- **Pint (`--test`) & PHPStan (`analyse`) pada seluruh berkas yang diubah:** lulus (0 galat).

---

## 6. Audit Keamanan Lanjutan — Putaran 2 (2026-12-01 — Gemini)

Sapuan menyeluruh pada seluruh 698 rute (`route:list --json`), sink berbahaya PHP/JS, kueri SQL mentah, unggah/saji berkas privat (`local`), serta pemeriksaan IDOR/RBAC lintas peran.

### A. Temuan & Perbaikan yang Diterapkan

1. **Stored XSS via Spoofing Ekstensi File Klien pada Berkas Privat Inline (High)**
    - **Temuan:** Validasi `mimes:jpg,jpeg,png,webp` di Laravel memeriksa tipe MIME isi berkas, bukan ekstensi nama berkas asli dari klien. Tiga layanan penyimpanan berkas privat (`TransferProofService::submit`, `BehaviorRecordService::storeEvidence`, `ExamQuestionService::storeImage`) sebelumnya memakai `$file->getClientOriginalExtension()`, sehingga berkas gambar valid bernama `xss.html` tersimpan sebagai `<uuid>.html`. Saat disajikan inline lewat `Storage::disk('local')->response(...)`, server mengirim `Content-Type: text/html` sehingga `nosniff` tidak mencegah browser mengeksekusi HTML/JS.
    - **Perbaikan:** Ketiga layanan kini menentukan ekstensi dari MIME tervalidasi (`$file->extension()`) dengan whitelist eksplisit `['jpg', 'jpeg', 'png', 'webp']`.

2. **Header `X-Content-Type-Options: nosniff` & `Cache-Control: private` pada Seluruh Endpoint Saji Berkas Privat (Low)**
    - Ditambahkan header `X-Content-Type-Options: nosniff` dan `Cache-Control` (`private, no-store` untuk bukti/soal sensitif; `private, max-age=300` untuk foto) pada:
        - `app/Http/Controllers/Guardian/TransferProofController.php` (`file`)
        - `app/Http/Controllers/Admin/TransferProofController.php` (`file`)
        - `app/Http/Controllers/Admin/BehaviorRecordController.php` (`evidence`)
        - `app/Http/Controllers/Admin/CbtQuestionController.php` (`image`)
        - `app/Http/Controllers/Admin/GuestBookController.php` (`photo`)
        - `app/Http/Controllers/Admin/StaffUserController.php` (`photo`)

### B. Catatan Review untuk Arsitek (Claude)

- **Middleware `feature:wallet` pada Area Kiosk `/kantin/*` (`routes/web.php`):** Seluruh rute `/admin/kantin/*` dan `/wali/anak/{student}/dompet/*` mewajibkan `feature:wallet`, sedangkan `/kantin/*` (`CanteenPosController`) saat ini hanya memeriksa `role:kasir_kantin|bendahara|admin`. Tidak langsung diubah karena `CanteenPosTest`/`CanteenCartTest` dan alur redirect `CanteenCashier` berjalan tanpa mengaktifkan flag `Feature::Wallet`; perlu keputusan Claude apakah `/kantin/*` ikut dikunci dengan `feature:wallet`.

### C. Bukti Verifikasi Putaran 2

- **Pest (`tests/Feature/Security/`):** 8/8 lulus (118 asersi), termasuk regresi unggah gambar bernama `.html` pada bukti transfer, bukti perilaku, dan gambar soal CBT.
- **Pint (`--test`) & PHPStan (`analyse --memory-limit=1G`) pada 9 berkas `app/` + tes yang diubah:** lulus (0 galat).
