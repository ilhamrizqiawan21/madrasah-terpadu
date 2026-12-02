# HANDOFF — Serah Terima Antar-Sesi Agen

Dokumen hidup. **Dibaca pertama** di awal setiap sesi agen (Claude, Gemini, Codex, ...) dan **diperbarui terakhir** sebelum sesi berakhir.
Isinya hanya keadaan kerja yang tidak tercatat di tempat lain. Rincian tugas tetap di `docs/TODO.md`, keputusan di `docs/DECISIONS.md`, dan riwayat di `git log`.

## Cara memakai

**Awal sesi**

1. Baca bagian "Keadaan sekarang" dan "Langkah berikutnya" di bawah.
2. Cocokkan dengan kenyataan: `git status`, `git log --oneline -10`, dan baris tugas di `docs/TODO.md`. Bila berbeda, **kenyataan menang**; perbaiki dokumen ini.
3. Lanjutkan dari "Langkah berikutnya". Jangan mengulang pekerjaan yang sudah ber-commit.

**Akhir sesi** (atau saat konteks hampir penuh, atau setelah setiap tugas selesai)

1. Perbarui "Keadaan sekarang", "Sedang dikerjakan", "Langkah berikutnya", dan "Temuan terbuka".
2. Tulis tanggal + agen di "Terakhir diperbarui".
3. Commit bersama tugas terakhir, atau sendiri: `docs(handoff): update session state`.

Aturan: singkat dan faktual. Jangan menyalin isi TODO/ADR; tautkan saja. Hapus butir yang sudah selesai.

---

## Terakhir diperbarui

2026-12-02 · Claude (+ Gemini via `agy`) — **PPDB: slot berkas per persyaratan, akun wali otomatis, bayar formulir via Midtrans (ADR-045, ADR-041 diterima)**, permintaan klien (contoh aplikasi lama: akun otomatis + payment gateway):

- **Slot berkas**: tiap baris `ppdb_waves.requirements` = satu kotak unggah di `/ppdb/daftar` (akhiri `*` = wajib, divalidasi server). Kolom baru `ppdb_applicant_documents.requirement` (migrasi `2026_12_02_100000`); panitia melihat berkas dengan nama persyaratannya (Pendaftar PPDB › ubah). `PpdbWave::requirementSlots()`.
- **Akun wali otomatis** (`PpdbService::createGuardianAccount`): saat daftar online dibuat akun wali (login = nomor HP orang tua, sandi acak tampil SEKALI di halaman "Pendaftaran terkirim"). Nomor HP yang sudah punya akun dipakai ulang (sandi tidak tampil). Akun siswa **tidak** dibuat; anak ditautkan saat konversi (`convert` memakai wali yang sama). **Belum**: kirim sandi lewat WhatsApp (kanal WA masih no-op), wajib ganti sandi login pertama, kartu status PPDB di portal wali, pembersihan akun wali bila pendaftar dihapus.
- **Bayar via Midtrans (ADR-041, kode oleh Gemini, ditinjau Claude)**: `purpose=ppdb_fee`, order `PPD-`+ULID, `payment_orders.ppdb_applicant_id` (migrasi `2026_12_02_100001`), rute publik `POST /ppdb/bayar` + `GET /ppdb/bayar/{order}` (otorisasi sesi nomor+tgl lahir), `PaymentOrderService::createForPpdb`, `MidtransNotificationProcessor::settlePpdbFee`, `PpdbService::payByGateway` (Buku Kas pos "Pendaftaran PPDB", bank; tunai lebih dulu → `overpaid`; batal kasir ditolak). Tombol "Bayar sekarang" muncul hanya bila kunci terpasang. Tes: `tests/Feature/Payments/PpdbOnlinePaymentTest.php` (9) + Payments/Website/Admin PPDB 98 hijau, PHPStan 0, Pint hijau. **Belum diuji di sandbox sungguhan (T-708)**.
- **Kunci sandbox sudah dipasang di `.env` LOKAL** (akun Midtrans sandbox pribadi pengembang, bukan akun klien); `payments:check-config` konsisten. Webhook butuh alamat publik, jadi uji sandbox dilanjutkan di **server `ilham.didzacorp.com`**.
- **LANJUTKAN DI SERVER** (folder salinan di `/var/www/html/ilham.didzacorp.com/...`, path URL diminta pemilik: `/madrasah-terpadu`; salinan demo lama ada di `/madrasah-demo`, `.env` terpisah): (1) `git pull`; `composer install --no-dev`; (2) isi `.env` server: `MIDTRANS_IS_PRODUCTION=false`, `MIDTRANS_SERVER_KEY=SB-Mid-server-...`, `MIDTRANS_CLIENT_KEY=SB-Mid-client-...` (kunci sandbox sendiri, jangan di Git/chat), `APP_URL=https://ilham.didzacorp.com/<path>`; (3) `npx vp build` (rute Wayfinder memakai APP_URL, **build ulang bila APP_URL berubah**); (4) `php artisan migrate --force`; `config:cache route:cache`; `php artisan payments:check-config` (harus "konsisten, mode sandbox"); (5) `db:seed --class=RolesAndPermissionsSeeder --force` bila perlu; (6) pastikan ada gelombang PPDB terbuka berbiaya > 0 (seeder demo `ModulesDemoSeeder`/`PpdbDemoSeeder` atau Pengaturan PPDB). Header `X-Override-Notification` mengirim webhook ke `<APP_URL>/webhooks/midtrans`; **verifikasi di sandbox bahwa notifikasi benar datang** (PAYMENTS §2a). **Jangan ubah Notification URL di dasbor Midtrans milik klien.**
- **Demo live untuk pemilik** (permintaan: browser, gerakan pelan seperti manusia): `/ppdb` → pilih gelombang → isi formulir + unggah per slot → catat akun wali → "Bayar sekarang" (simulator sandbox Midtrans) → cek status → buka Pendaftar PPDB & Kasir PPDB di admin (penerima "Midtrans", kuitansi).
- Git identitas repo lokal diset ke pemilik; semua dikerjakan satu sesi.

2026-12-01 · Gemini — **Audit keamanan backend putaran 2 (siap tinjau Claude)**:

- Ditutup celah **Stored XSS via spoofing ekstensi berkas klien** (`TransferProofService::submit`, `BehaviorRecordService::storeEvidence`, `ExamQuestionService::storeImage`): ekstensi berkas kini diturunkan dari MIME tervalidasi (`$file->extension()` + whitelist `jpg/jpeg/png/webp`), bukan `getClientOriginalExtension()` yang bisa menyimpan berkas ber-MIME gambar sebagai `.html`.
- Ditambah header eksplisit `X-Content-Type-Options: nosniff` + `Cache-Control` (`private, no-store` / `private, max-age=300`) pada 6 endpoint saji berkas privat (`Guardian\TransferProofController::file`, `Admin\TransferProofController::file`, `Admin\BehaviorRecordController::evidence`, `Admin\CbtQuestionController::image`, `Admin\GuestBookController::photo`, `Admin\StaffUserController::photo`).
- Catatan arsitektur untuk Claude (`docs/security-review.md` §6.B): area kiosk `/kantin/*` (`routes/web.php`) belum memakai `feature:wallet` (berbeda dengan `/admin/kantin/*` & `/wali/.../dompet/*`); dibiarkan agar tidak memutus alur `CanteenCashier` sebelum diputuskan Claude.
- **Pengecekan N+1**: Dipindai seluruh controller & service. Ditemukan dan diperbaiki N+1 nyata di `PpdbController::report` (`8 × N` query `PpdbApplicant` per gelombang diganti menjadi 1 query agregat `GROUP BY ppdb_wave_id`).
- Verifikasi: `tests/Feature/Security/` 8/8 lulus (118 asersi), `PpdbTest` + `PpdbSiteTest` 12/12 lulus (161 asersi), Pint & PHPStan (0 galat) pada seluruh berkas yang diubah.

2026-12-01 · Gemini — **Perbaikan duplikasi logika berbahaya (A, B, C — siap tinjau Claude)**:

- **A (Top-up dibatalkan)**: Ditambah `WalletEntry::excludeCancelledTopups()` sebagai sumber tunggal pengecualian `topup-cancel:*`, dipakai di `FoundationDashboardService` (`topupsQuery` + `recentCash`), `StaffDashboardService::financeWallet`, dan `CanteenReportService::build` (sebelumnya `StaffDashboardService`, `CanteenReportService`, dan `recentCash` tetap menghitung isi saldo tunai yang dibatalkan).
- **B (Rentang kolom `date` di SQLite)**: Diperbaiki 6 query `whereBetween`/`<=` yang memotong hari terakhir periode menjadi `>= start` dan `< end+1 hari`: `HomeroomReportService::attendanceCounts` (S/I/A rapor), `FoundationDashboardService::receivables`, `SubjectAttendanceController` (ekspor bulanan), `CleanlinessService::ranking`, dan `HabitRecapService` (`recap` & `countEffectiveDays`).
- **C (Siswa soft-delete di agregat aktif)**: Ditambah `whereNull('students.deleted_at')` (plus `students.status = active` untuk presensi hari ini) pada agregat saldo dompet, piutang berjalan, `topArrears`, dan presensi hari ini di `StaffDashboardService`, `FoundationDashboardService`, dan `CanteenReportService`. Riwayat kas masuk/omzet (`payments`, `wallet_entries`, `canteen_transactions`) sengaja tidak difilter `deleted_at` agar tetap sinkron dengan Buku Kas.
- **Tes & cek**: Tes regresi baru `tests/Feature/Reports/DuplicateLogicRegressionTest.php` + tes terkait, Pint & PHPStan (0 error) pada berkas diubah. Belum di-commit (menunggu tinjauan Claude).
- **Tinjauan Claude (2026-12-01): diterima & di-commit** (perbaikan `$period` sudah dicek ulang; Pest paralel 1043 hijau, PHPStan/Pint/tsc/vp hijau). Catatan awal: Pest paralel 1043 hijau; 3 tes regresi gagal di kode lama (terbukti menangkap bug); Pint/PHPStan app bersih. Perbaikan sebelum commit: (1) `FoundationDashboardService::receivables` — filter `students.deleted_at` dipindah ke `$open` saja, `$period` tetap menyertakan riwayat tagihan siswa terhapus (**selesai diperbaiki + tes regresi ditambah**, 19/19 tes `DuplicateLogicRegressionTest` + `FoundationDashboardTest` + `AdminDashboardTest`, Pint & PHPStan hijau). Tindak lanjut (boleh terpisah): satu helper rentang tanggal (saat ini 3 gaya: `< akhir+1`, `.' 23:59:59'`, `whereDate`); konstanta awalan `topup-cancel:`/`topup-cash:` (tersalin di `WalletService`, `WalletTopupHistoryController`, `WalletEntry`, `CanteenReportService`); pakai `->tap(...)` agar rantai kueri tidak dipecah; tes untuk `HomeroomReportService::attendanceCounts` dan ekspor bulanan `SubjectAttendanceController`.

2026-12-01 · Gemini — **Audit keamanan backend & hardening**:

- Ditutup celah IDOR gambar soal CBT (`ExamQuestionImageController`: wajib punya `ExamSession` `InProgress` untuk `$exam` + `X-Content-Type-Options: nosniff` + `Cache-Control: private, no-store`).
- Ditambah IP rate-limit longgar (`throttle:300,1`, aman untuk lab NAT 30–40 siswa bersamaan; limiter per NIS 5/menit tetap aktif) di `POST /ujian/masuk` (`routes/exam.php`), serta throttle di endpoint sesi ujian, koreksi transaksi kantin (`canteen.reverse`), dan unggah berkas wali (`izin`, `bukti-transfer`).
- Diperkuat `SiteContent::siteUrl()` agar menolak skema berbahaya (`javascript:`, `data:`, `vbscript:`) dan hanya mengizinkan `http`/`https`/`mailto`/`tel`.
- Ditambah `X-Content-Type-Options: nosniff` di `Admin\PpdbController::photo`, `Guardian\LeaveRequestController::attachment`, dan `Admin\LeaveRequestController::attachment`.
- **Tinjauan Claude (2026-12-01): diterima & di-commit.** Batas IP `POST /ujian/masuk` dilonggarkan ke 300/menit (lab di balik NAT tidak kena 429; batas 5/menit per NIS tetap di `ExamAuthController`), `package-lock.json` dikembalikan. Pest paralel 1044 hijau, PHPStan/Pint/tsc/vp hijau. Sisa kecil: gambar soal masih bisa diambil setelah `deadline_at` selama sesi belum ditutup.
- Tes regresi baru: `tests/Feature/Security/BackendHardeningTest.php` (4 tes). Catatan produksi: `SESSION_SECURE_COOKIE=true`, `APP_DEBUG=false`, `LOG_LEVEL=warning/error`, serta nyalakan 2FA (`REQUIRE_TWO_FACTOR=true`, `TWO_FACTOR_ENABLED=true`) sebelum produksi.

2026-12-01 · Claude — **Celah penggajian ditutup (amandemen ADR-044)**: JP dari semua unit ke slip unit profil, kolom `payroll_slips.teaching_hours_source` (migrasi `2026_12_01_100004`, sudah dijalankan lokal), guru dicabut dari jadwal → 0 JP, kolom JP/minggu + peringatan di Penggajian (tarif 0, selisih jadwal, salinan bulan lalu). Slip lama sebelum migrasi tanpa asal JP (tidak diberi label). Data lokal: draf Nov Guru Uji 30 JP vs jadwal 21. Tes `Accounting/TeachingLoadPayrollTest` (6). Pest 1036 hijau.

2026-12-01 · Claude — **Inspeksi UI vs `standar-ui-project` (clone 2026-12-01)**. Sapuan otomatis seluruh `resources/js` + tangkapan layar headless (skrip CDP `shot.mjs` di scratchpad sesi, login `admin.uji`). Diperbaiki: ikon Lucide 1.75 global (`app.css`), format angka/uang/bulan lewat `lib/format.ts` (`formatNumber` maks. 2 desimal, `todayIso`, `formatMonthYear`; ±60 format manual diganti, "sisa" Buku Kas kini ber-`Rp`), input sandi staf & wali pakai `PasswordInput` (tombol mata kini bisa difokus keyboard + tooltip), `Button size="icon"` otomatis bertooltip dari `aria-label`, `DateTimeInput` gantikan `datetime-local` (form ujian CBT), `MonthInput` gantikan 10 `type="month"`, konfirmasi "Keluarkan peserta" di Rute Antar-Jemput, perataan sel `DataTable` mengikuti standar (lihat DESIGN §8), placeholder "Contoh:" dibuang, pemeriksa kontras Tampilan tidak lagi membandingkan dengan latar krem lama, sisa starter (`pages/dashboard.tsx`, `app-header*`, `placeholder-pattern`) dihapus. Sengaja tidak diikuti (DESIGN §8): header sticky, sakelar mode gelap, kiosk, pratinjau kop/Google. Lanjutan (pemilik setuju 2026-12-01: perataan standar dipakai, catatan krem di repo standar diabaikan): ±45 tabel buatan sendiri diseragamkan (bawaan sel rata tengah di `app.css`, 44 sel nama → kiri, 48 sel uang → kanan), jam presensi pegawai & log sidik jari kini `07.25` (`formatClock`).

2026-12-01 · Claude — **Inspeksi keterkaitan data & backend**. Skema model ↔ tabel (fillable, cast, 342 relasi) cocok; DB lokal 0 pelanggaran FK, 0 baris yatim. Sapuan semua rute GET semua peran pada **salinan** DB dengan ±20 siswa ber-riwayat dihapus (skrip di scratchpad sesi): **21 halaman 500** (kasir, tagihan, kuitansi, konseling + surat, izin, prestasi, asrama, ekskul, perpustakaan, koperasi, beranda admin, ...) karena 47 model menyalin `student()` yang menyembunyikan siswa terhapus. Perbaikan: trait `App\Models\Concerns\BelongsToStudent` (riwayat, `withTrashed`) dan `BelongsToExistingStudent` (keanggotaan: rombel, ekskul, asrama, antar-jemput, kartu; global scope `existing_student`, dulu hanya di Enrollment); sapuan ulang 0 galat 500. **Konsekuensi**: `whereHas('student')` pada model riwayat kini ikut siswa terhapus; saring `students.deleted_at` bila perlu (sudah di daftar Dompet & Laporan Mutabaah). Scope baru `Enrollment::activeStudents()` menggantikan 16 salinan filter siswa aktif dan dipasang di 12 daftar isian yang tadinya memuat siswa nonaktif/lulus/pindah (jumlah siswa Penilaian Karakter dulu beda dengan halaman isiannya). Tes arsitektur menolak `function student()` baru di model. `SppCardTest` (bergantung tanggal) diperbaiki. Pest 1032 + PHPStan/Pint/tsc/vp hijau. **Temuan data**: akun demo wali `081200000001` **nonaktif** di DB lokal (tidak diubah; aktifkan bila masih dipakai demo klien). Sisa kecil: beranda menghitung presensi hari ini dari semua siswa, penyebutnya hanya siswa aktif.

2026-12-01 · Claude — **Menu kosong & 500 karena siswa terhapus**: `Enrollment` diberi global scope `existing_student` (keanggotaan siswa soft-deleted disembunyikan, ADR-042); 7 halaman yang tadinya 500 (Buku Saku BK, Prestasi, Hafalan, PIB, Mutabaah, Leger, Keputusan Kenaikan) kini 200, tes `Admin/DeletedStudentRosterTest`. Proyeksi Pemasukan "bulan ini" kini sampai akhir bulan (dulu s.d. hari ini). Data demo siswa aktif: `ActiveStudentsDemoSeeder` (+ `Demo\StudentAffairsAndDormitoryDemoSeeder`, `Demo\ElearningAndAttendanceDemoSeeder` dijalankan ulang; yang terakhir gagal di absensi pegawai karena format tanggal SQLite, bagian awal sudah masuk). Cadangan DB sebelum pengisian di scratchpad sesi. Laporan Poin BK & rekap absensi bulanan tidak menghitung hari terakhir periode/bulan (`whereBetween` dengan batas tanggal tanpa jam pada kolom bertanggal-jam di SQLite) — diperbaiki (`whereDate` / `23:59:59`), tes `Reports/BehaviorReportTest` & `Reports/AttendanceMonthEndTest`. Penjelajahan ulang semua peran: tidak ada menu kosong selain Tampilan (logo) & Cadangan Data yang memang perlu aksi manual.

2026-12-01 · Claude — **Data demo beban mengajar**: `php artisan db:seed --class=TeachingLoadDemoSeeder` (setelah `ReportCardsDemoSeeder`). MI semester aktif: JP 6–8 + istirahat zuhur (8 JP/hari), target JP/minggu tiap mapel (36 JP/kelas), guru kelas (PP, BIN, MTK, IPA, SBdP) + guru mapel (PAI 3 guru, Arab+B. Daerah, PJOK), 8 guru contoh baru `guru2.uji`…`guru9.uji`, jadwal penuh tanpa bentrok (penempatan + tukar), gaji pokok/tarif per JP terisi. Penugasan MI dibagi ulang, jadi pemilik mapel di rapor demo ikut berubah (guru.uji kini guru kelas 1-A).

2026-12-01 · Claude — **Beban Mengajar Guru + honor di penggajian (ADR-044)**, permintaan klien: menu Akademik › Beban Mengajar Guru (filter guru, mapel × kelas, JP/minggu, Excel), draf gaji mengambil JP/minggu dari jadwal, tombol "Ambil JP dari jadwal" di Penggajian. Rumus dipilih pemilik: honor = JP/minggu × tarif. Tes `Accounting/TeachingLoadPayrollTest` (3). Di data lokal banyak penugasan belum dijadwalkan & tanpa target JP (tampil "belum diatur").

2026-12-01 · Claude — **Sisa inspeksi rapor selesai**: unggah Excel nilai sumatif/tes & kehadiran (T-1808, `GradeImportService`), cetak Sampul & Identitas (T-1809, `pdf.report-card-identity`), rombel tanpa wali & mapel disembunyikan di Pemantauan; tombol Upload/Tambah Sumatif disembunyikan saat kelas dikunci. Tes `ReportExcelImportTest` (6). Demo `/madrasah-demo` belum diperbarui.

2026-12-01 · Claude — **Inspeksi menu rapor** (backend, alur, UI; tangkapan layar headless Chrome 1366/820/390 px untuk guru, wali kelas, kepala, admin; skrip di scratchpad sesi, tidak di repo). Diperbaiki (`c6f3613`): NaN di leger web, huruf kapital TP di kalimat capaian, kolom capaian tidak melipat, Pemantauan menghitung nilai belum dikirim, bobot rapor akhir terkunci setelah STS dikirim, terbit rapor membangun ulang nilai per siswa, menu wali kelas muncul untuk wali kelas semester lama. **Sisa**: rombel tanpa wali/mapel (2-B) tetap tampil 0/0 di Pemantauan; tabel lebar di HP digeser di dalam kotaknya; unggah Excel (T-1808), Sampul & Identitas (T-1809).

2026-12-01 · Claude — **Demo semester genap (SAT + kenaikan kelas)**: `php artisan db:seed --class=ReportCardsEvenSemesterDemoSeeder` (setelah `ReportCardsDemoSeeder`). Membuat semester **2026/2027 Genap tidak aktif** (id lokal 3) dengan rombel MI yang sama + siswanya, rapor STS & **SAT**, keputusan kenaikan (1-A, 3-A, 4-A naik; 6-A lulus; satu siswa tinggal/tidak lulus dengan catatan di 3-A, 4-A, 6-A), 1-A dikunci + rapor SAT terbit (PDF memuat Keputusan). Buka lewat pemilih semester. `PromotionDecisionController` kini memakai semester dari pemilih sekolah (bawaan semester aktif), sama dengan e-rapor dan Kenaikan Kelas. `ReportCardsDemoSeeder` digeneralisasi (`seedSemester`), tanggal cetak demo mengikuti semester.

2026-12-01 · Claude — **Salinan demo publik** di `https://ilham.didzacorp.com/madrasah-demo` (folder `/var/www/html/ilham.didzacorp.com/madrasah-demo`, hasil `git clone` commit `32f6d3c`, tanpa remote). SQLite sendiri, `.env` baru (APP_ENV=demo, APP_KEY baru, tanpa kunci Midtrans/WA, mail=log, queue=sync, cookie & path sesi terpisah dari aplikasi klien). Data dari seeder demo; identitas klien diganti identitas contoh ("Yayasan Pendidikan Islam Nusantara", Sukamaju, Jawa Barat). Apache: `conf-available/madrasah-demo-alias.conf` di-include di `sites-enabled/ilham.didzacorp.com-le-ssl.conf`. Aset di-build dengan URL demo (rute Wayfinder memakai path APP_URL, jadi **build ulang bila APP_URL berubah**). `TeacherMenusDemoSeeder` dilewati (1-A tanpa jadwal). Memperbarui demo: `git pull` dari repo klien, `composer install --no-dev`, `npx vp build`, `php artisan migrate --force`, `config:cache route:cache`.

2026-12-01 · Claude — **Data demo e-rapor**: `php artisan db:seed --class=ReportCardsDemoSeeder` (idempoten, menolak produksi; jalankan setelah langkah 1–3 data dummy). Kelas MI semester aktif: 12 mapel (PAI = QH/AQD/FQH/SKI sebagai sub-mapel, mulok Bahasa Daerah), KKTP bawaan, pengaturan cetak STS, LM dari TP (LM terakhir khusus SAS), nilai sumatif + tes STS, kehadiran & catatan (sebagian kosong untuk coba catatan massal). Skenario: 1-A semua terkirim + dikunci + rapor STS terbit ke wali; 3-A, 4-A terkirim belum dikunci; 1-B, 2-A, 5-A sebagian belum kirim; 6-A baru sebagian diisi. **Temuan data lokal**: siswa aktif di kelas MI hampir semua terhapus (soft delete) atau nonaktif; seeder menambah siswa demo aktif (NIS `9xxxxxx`) sampai 15 per kelas, tidak memulihkan yang terhapus.

2026-12-01 · Claude — **E-Rapor mengikuti alur & menu rapor-sts (T-1807, amandemen ADR-043)**, arahan pemilik ("flow dan fitur dimiripkan dengan rapor-sts, bukan UI; hapus unggah PDF; menu role disesuaikan; boleh ubah DB"). Rujukan dibaca dari clone `rapor-sts` (`gh` sudah login). **Menu unggah PDF E-Rapor admin dihapus** (controller, halaman, rute, tes; tes portal wali dipindah ke `tests/Feature/Guardian/GuardianReportCardTest.php`); rapor SAS/SAT kini juga diterbitkan dari Cetak Rapor. Guru: Penilaian Rapor (mapel → kelas ✓/✕) → Penilaian · Bobot · Sumatif (modal LM + nilai) · Tes. Wali kelas: Kehadiran & Catatan (+ massal), Status Nilai (batal kirim, kunci/buka), Cetak Rapor. Operator: Nilai KKTP (tabel baru `report_kktp_defaults`), Pengaturan Cetak (kolom baru bagian yang tampil). Kepala: izin baru `grades.monitor` (migrasi `2026_12_01_100003` mencabut `grades.manage` dari kepala_unit) → Pemantauan Nilai, Rekap Nilai (Leger), Kinerja Input Guru, Lihat Rapor. `GradeSheetBuilder::buildMany` (kueri tetap). Migrasi sudah dijalankan + seeder izin di DB lokal; aset sudah di-build. Suite penuh: 1012/1014, sisa gagal = `SppCardTest` lama (di luar perubahan) + arch test yang sudah diperbaiki; PHPStan/Pint/tsc/vp hijau. **Belum**: dilihat di browser; unggah Excel nilai/kehadiran (T-1808), Sampul & Identitas (T-1809), QR verifikasi.

2026-12-01 · Claude — **Perbaikan 500 Rapor (unggah PDF)**: `ReportCardController@index` dan `GraduationController` join `students` tanpa `whereNull(students.deleted_at)`, sehingga siswa yang sudah dihapus (soft delete) tetap terbawa tetapi relasi `student` null → `Attempt to read property "nis" on null`. Ditambah filter + tes regresi di `ReportCardTest`. Pint/PHPStan berkas terkait hijau; `composer check` penuh melewati batas 10 menit sesi (belum dijalankan utuh). Join serupa di layanan dasbor/laporan kantin hanya agregat (tidak membaca relasi) — dibiarkan, tetapi ikut menghitung siswa terhapus.

2026-12-01 · Claude — **P-23 E-Rapor format RDM selesai (ADR-043, T-1801–T-1806)**, atas arahan pemilik (format diambil dari repo `rapor-sts`, rekayasa ulang RDM; fokus **rapor STS**, SAS/SAT juga bisa dicetak). Menu E-Learning › Rapor: **Penilaian Rapor** (guru: LM dari TP, nilai sumatif + tes STS/SAS-SAT, KKTP & bobot, deskripsi gaya RDM, kirim; unduh **Format RDM** = tata letak template RDM v3.1 untuk disalin ke template dari RDM) dan **Rapor Kelas** (wali kelas: S/I/A dari presensi harian, catatan, kunci, cetak PDF 2 halaman A4/F4, leger PDF/Excel, terbitkan STS ke portal wali sebagai `report_cards` `sts-odd/sts-even`). Izin baru `grades.view/input/manage` (seeder memberi guru view+input, kepala unit view+manage). **Belum**: migrasi `2026_12_01_100001` belum dijalankan di DB lokal (perintah ditolak mode izin; jalankan `php artisan migrate` + `db:seed --class=RolesAndPermissionsSeeder`), halaman web belum dilihat di browser (PDF rapor & leger sudah diperiksa sebagai gambar). **Temuan terbuka**: `tests/Feature/Billing/SppCardTest` "daftar kartu SPP ... belum lunas" gagal juga saat dijalankan sendiri, di luar perubahan ini (kemungkinan bergantung tanggal). Tanyakan ke klien (ADR-043 Terbuka): cara RDM membagi interval predikat, STS ikut dihitung di nilai akhir atau tidak, contoh rapor cetak RDM.

2026-11-30 · Claude — **Sidebar disusun ulang** (arahan pemilik): urutan grup & item mengikuti alur kerja, bukan salinan aplikasi lama; grup panjang diberi subjudul (`section` di `Navigation::catalog()`, tampil di sidebar terbuka & menu ikon). Rincian di `docs/legacy/admin-sidebar.md`. Pest paralel 961 lulus, PHPStan/Pint/tsc/vp hijau. Belum dilihat di browser.

2026-11-30 · Claude — **PPDB di situs publik selesai (ADR-039, ADR-040)**: `/ppdb` (info gelombang tanpa kuota, syarat per baris jadi daftar, alur, kontak), `/ppdb/daftar` (honeypot, persetujuan, `throttle:5,1`, tolak nama+tgl lahir ganda, pas foto + **≤5 berkas persyaratan PDF/JPG/PNG ≤5 MB** di disk privat, cek ukuran di browser), `/ppdb/cek` (nomor + tgl lahir, `throttle:10,1`), bagian beranda + tautan menu PPDB hanya saat ada gelombang terbuka, dialog **Kontak panitia**, berkas bisa dibuka panitia di ubah pendaftar. Seeder demo memberi gelombang masa daftar relatif (awal bulan ini s.d. +4 bulan); data SQLite lokal sudah disesuaikan. Fixture `.docx` di `CbtQuestionBankTest` diperbaiki (dulu terdeteksi `application/zip`). Seluruh Pest 934 lulus, PHPStan 0, Pint/tsc/vp hijau. **Menunggu pemilik**: ADR-041 (Usulan bayar formulir via Midtrans). **Untuk server produksi**: Nginx `client_max_body_size 32M`, PHP `post_max_size 32M` (DEPLOYMENT §3). `php artisan serve` sebagai user biasa 500 karena `storage/inertia-devtools` milik www-data (0700); uji lewat Apache.

2026-11-30 · Claude — **P-22 selesai (T-1701–T-1708, U-16)**: fitur aplikasi `jadwal-sekolah` dibawa ke jadwal pelajaran. Jam per hari + jenis slot + preset jenjang; hari sekolah diambil dari akhir pekan Kalender Sekolah (bawaan Sabtu–Minggu libur, jadi kolom Sabtu hilang sampai diatur). Ketersediaan guru (peringatan), target jam di penugasan, team teaching (`lesson_schedule_teachers`; `teacher_id` = guru utama), bentrok ruang ditolak, `LessonScheduleChecker`, editor matriks **Susun Jadwal** (urungkan/ulangi, warna mapel), cetak induk + rekap beban bertanda tangan kepala sekolah (NIP dari profil staf). Migrasi Claude `2026_11_30_100001–100003` diuji up/down di MySQL lokal. **Belum**: tata letak PDF induk belum dilihat di penampil PDF; alur urungkan belum dicoba di browser (data lokal tanpa mapel); portal wali masih menampilkan guru utama saja; skill `antislop-ui` tidak tersedia di sesi Claude. Seluruh suite tidak dijalankan sekaligus (per folder: Admin, Guardian, Navigation, Seeders, Attendance, Exam, Reports hijau).

2026-11-30 · Claude — Inspeksi UI vs `standar-ui-project` (di `C:\laragon\www\standar-ui-project`, bukan `~/Projects`): token `--table-header` + satu aturan global header tabel di `app.css` (tint, 600, tengah; berlaku juga untuk 33 tabel buatan sendiri), `DateInput` menggantikan 3 `type="date"`, huruf di luar skala (10/11/15 px) dibereskan, warna mentah di kantin/wali/layout auth diganti token, Pengaturan jadi satu tautan sidebar. `DESIGN.md` §2/§8 disinkronkan (latar ber-tint, override mode gelap, kiosk, baris 53 px). **Belum**: repo standar (`projects/madrasah-terpadu/theme.md` & `routes.md` masih usang, butuh izin pemilik repo itu), Dasbor Yayasan `Rp 0` → `—`/sembunyi, urutan beranda wali (Hari ini dulu), header sticky tabel, tinggi baris 40 px.

2026-11-30 · Claude — Audit menu keuangan + pembersihan: tes keuangan hijau, sapuan HTTP 140 halaman/ekspor semua 200 (admin); bendahara hanya 403 di Jejak Audit & Payment Gateway (sesuai rancangan). Seluruh suite Pest hijau (jalankan per folder; `memory_limit` phpunit kini 1G), PHPStan 0 galat, Pint hijau. Perbaikan: 4 izin yang tidak tampil di katalog Hak Akses (`PermissionCatalog`), `GuardianSummonsService` (controller tanpa `DB`), env demo seeder dipindah ke `config/sekolah.php` (`demo.*`), 8 tes usang disesuaikan (guru dibatasi rombelnya, kop surat menggeser baris Excel, logo/favicon via `asset()`). Tidak ada temuan terbuka.

2026-11-29 · Gemini — Perbaikan tautan menu & blok landing page (`SiteContent::siteUrl`, `layout.blade.php`, `post.blade.php`, `site/partials/*`, `ModulesDemoSeeder::websiteMenus`, plus data `website_menus` di SQLite lokal): tautan internal kini mengikuti awalan subdirektori (`url('/')`) dan menu bawaan seeder tidak lagi mengarah ke `/profil`, `/profil/*`, atau `/ppdb` yang 404. Tes Website 12 lulus, Pint & PHPStan `SiteContent` bersih.

2026-11-29 · Copilot — Pemeriksaan rute publik: seluruh 605 rute terdaftar dan handler-nya valid; tes Website 11 lulus. Domain `ilham.didzacorp.com` masih menyajikan portofolio pribadi dari DocumentRoot induk, bukan `madrasah-terpadu/public`; `/agenda` dan rute publik sejenis menghasilkan 404 Apache. Jangan ubah vhost sebelum pemilik menentukan host/path tujuan karena akan mengganti situs portofolio.

2026-11-29 · Gemini — Semua halaman "Segera" (selain **PPDB**, **Website Sekolah**, dan **Koperasi**) selesai: **Jam Absensi** (`a58c5c8`), **Kartu RFID & Cetak Kartu Siswa** (`1491c70`), **Daftar Surat, Hafalan Hadits & Doa** (`f4a50d2`), **Izin Pulang Asrama** (`a05e2ad`), **Pengaduan** (`d3aeda2`), **Inventaris & Perpustakaan** (`5bef0be`), **Antar-Jemput** (`b957d66`), **Laporan Operasional Non-Keuangan** (`7598244`), serta **Pengaturan Midtrans, WhatsApp, Cadangan Data & Impor Data**. Phase 7 Midtrans tetap seperti tercatat di bawah (T-708 dilewati).

## Data BK & akun demo klien (Claude, 2026-11-29)

- `CounselingDemoSeeder` (bawaan akun `bk.uji`) kini juga mengisi **Prestasi Siswa** (6, lewat `AchievementService` → poin PRS-*) dan **Kebersihan Kelas** (hari sekolah bulan lalu + bulan ini, kelas MI, plus poin KBR top/low bulan lalu). Urutan: jalankan setelah langkah 1–3 data dummy. Idempoten.
- Lokal: `RolesAndPermissionsSeeder` harus diulang agar BK punya `counseling.manage` (sebelumnya menu Catatan Konseling hilang untuk BK).
- Perbaikan: beranda wali 500 (`GuardianHomeSummaryService::money` tidak memilih kolom `status`).
- Akun demo klien = akun `*.uji` + wali `081200000001`, sandi `password-uji-lokal`. **Ganti sandi bila server dibuka lebih luas.**
- Temuan terbuka: `composer check` merah oleh 43 galat PHPStan lama di controller lain + tes `BehaviorRecordTest` "records behavior for multiple students" 403 (sudah gagal sebelum sesi ini). `CleanlinessService::saveDay` `updateOrCreate` per tanggal gagal unik di SQLite bila diulang (format date) — aman di MariaDB.

## Data dummy semua menu (Claude, 2026-11-29)

`.env` lokal sekarang memakai **SQLite** (`database/database.sqlite`), bukan MariaDB. Semua tabel bisnis sudah berisi. Urutan seeder (semua menolak jalan di produksi, aman diulang):

1. `DemoSeeder` (akun `*.uji`, sandi `password-uji-lokal`) → 2. `LegacyMenusDemoSeeder` → 3. **`ModulesDemoSeeder`** (baru) → 4. `DEMO_TEACHER=guru.uji php artisan db:seed --class=TeacherMenusDemoSeeder` (butuh jadwal dari langkah 3) → 5. `WebsiteDemoSeeder` → 6. `php artisan queue:work --queue=notifications --stop-when-empty` (isi lonceng notifikasi).

- `ModulesDemoSeeder` menyalakan semua kunci fitur dan mengisi: jadwal pelajaran MI, anggota/presensi ekskul, TP, kelulusan 6-A, jenis tagihan + penerbitan Jul–Des + keringanan + pembayaran (pola lunas/menunggak), bukti transfer menunggu, periode ujian + syarat + dispensasi, saldo & jajan kantin, Buku Kas (pemasukan/pengeluaran + alokasi dana), BOS 2 tahap + RKAS + BKU, ZIS, gaji Sep–Okt dibayar (dari pos "Subsidi yayasan") + Nov draf, koperasi, pesanan Midtrans (tanpa memanggil Midtrans), presensi/izin/denda pegawai + log biometrik, asrama + izin pulang, buku tamu, pengaduan, inventaris, perpustakaan, antar-jemput, PPDB 2027/2028, menu website, keputusan kenaikan kelas 2-A.
- Transaksi uang lewat service dengan `Carbon::setTestNow` (waktu dimundurkan) agar kuitansi, saldo, dan Buku Kas konsisten.
- Perbaikan: halaman Asrama putih (rooms tanpa `meta` → `Paginated::props`); Laporan Hafalan 500 karena target hafalan lokal id 1 berformat `surah_from/surah_to` (format sah: `surah, ayah_from, ayah_to`), datanya dibetulkan langsung di SQLite.
- `TeacherMenusDemoSeeder`: kunci pencarian kolom `date` memakai format `Y-m-d 00:00:00` (SQLite menyimpan date sebagai datetime; sebelumnya gagal unik saat diulang). PHPStan seeder ini masih 3 galat lama (`env()`, `list<int>`, perbandingan selalu benar), bukan dari perubahan ini.

## Keadaan sekarang

- **Layar interaktif gerbang & kantin (Claude, 2026-11-29, permintaan klien)**: Scan Gerbang = panggung ilustrasi SVG (`components/gate/gate-scenery.tsx`: masjid, gedung madrasah, awan bergerak), panel hadis, kutipan kiri-kanan, pita nilai, panel petugas di bawah (`KioskLayout fullWidth`); salam memakai Pengaturan Identitas "Nama sekolah / aplikasi" (server masih "Madrasah Terpadu", minta admin isi mis. MI Darul Istiqomah); jam WITA + logo, layar sambutan (foto/inisial besar, salam dengan nama, hitung mundur 6 dtk), **suara sambutan menyebut nama siswa** (Web Speech `id-ID`, tombol Suara aktif/mati, `speakIndonesian` di `lib/scanner.ts`), hitungan hari ini (tepat waktu/terlambat/pulang), riwayat ber-avatar. Rute baru `gate.photo` (`/gerbang/foto/{student}`): foto hanya untuk siswa yang scan hari ini (petugas gerbang tak punya `students.view`). Kasir Kantin: petak menu berwarna per kategori, animasi ketuk, layar tempel kartu beranimasi, salam + bilah limit jajan, centang berhasil + ucapan "Terima kasih, {nama}". Belum ada tes fitur untuk `gate.photo`/`todayStats`; suara butuh suara Indonesia terpasang di perangkat kiosk (Chrome Android/Windows punya).

- **Reward & punishment dari SIPESAN (ADR-036, `e413388`)**: menu Kesiswaan → _Prestasi Siswa_ (prestasi = poin `PRS-{tingkat}-{peringkat}`, hapus = batalkan poin) dan _Kebersihan Kelas_ (nilai 4 aspek 0–25, peringkat bulanan, tombol poin kelompok `KBR-KELAS-TOP/LOW` sekali per kelas/bulan). Tugas terlambat memotong poin bertingkat `TGS-TELAT(-2/-3)`. Belum ada tes fitur.

- **Portal wali dilengkapi (2026-11-29, Claude)**: Beranda punya ringkasan tagihan/saldo + kotak pintasan ke semua halaman anak (`75de469`); halaman baru Jadwal pelajaran & Agenda/Pengumuman (`a9692f6`), Layanan (antar-jemput, perpustakaan, izin pulang asrama) & Pengaduan via helpdesk (`1f1d41f`), Surat panggilan BK + pengingat di beranda (`f5acf75`). Akun uji wali: `081200000001` / `password-uji-lokal`. Belum ada tes fitur untuk halaman baru ini.

- **Fase 0 & 1**: semua tugas `[x]`, plus perbaikan temuan cek UI (ADR-024, commit `1cfd189`): hapus akun sendiri dihapus, passkey dimatikan, UI auth/2FA berbahasa Indonesia, tautan & logo Laravel dibuang.
- **2FA dimatikan seluruhnya** (ADR-025 + ADR-026, commit `b17e2c7`): `REQUIRE_TWO_FACTOR` dan `TWO_FACTOR_ENABLED` bawaan `false` — tanpa tantangan kode saat login dan tanpa menu 2FA. Nyalakan keduanya sebelum produksi (DEPLOYMENT §2).
- **Tema dikunci ke mode terang (light-only, commit `fe67ce8`)**: `HandleAppearance`, `app.blade.php`, `use-appearance.tsx`, dan `SettingsLayout` tidak lagi mengaktifkan mode gelap.
- **Fase 2 (Data induk) SELESAI SELURUHNYA (T-201 s.d. T-212)**: T-201 ✔ (`dce871b`), T-202 ✔ (`f48e553`), T-203 ✔ (`2ee9ff7`), T-204 ✔ (`7c001c4`), T-211 ✔ (`f9f1a96`), T-205 ✔ (`d34f185`), T-206 ✔ (`805bffb`), T-207 ✔ (`1acc6cc`), T-212 ✔ (`066f693`), T-210 ✔ (`b1e8422`), T-208 ✔ (`4334a1c`), T-209 ✔ (`7893df5`).
- **Peningkatan visual Tingkat 2 (ADR-027, commit `1c5e693`)**: topbar `--primary` hijau madrasah, latar hangat `oklch(0.96 0.006 85)` + `shadow-xs`, motif geometris Islami SVG lokal halus, tabel & tombol interaktif, serta Beranda Staf interaktif dengan data nyata.
- **Fase 3 & 4 (Portal wali, PWA, Notifikasi) SELESAI SELURUHNYA**: T-301 ✔ (`eac3672`), T-302 ✔ (`f5727e3`), T-303 ✔ (`ddd01b4`), T-304 ✔ (`ef8ef1b`), T-305 ✔ (`78f4f3d`), T-401 ✔ (`c1a3744`), T-402 ✔ (`43e0d43`), T-403 ✔ (`e8beee1`), T-404 ✔ (`f3f259e`), T-405 ✔ (`5ac2cce`).
- **Paket P-07 — Fase 5 (Presensi gerbang + RFID) SELESAI SELURUHNYA**: T-501 ✔ (`bd611b4`), T-502 ✔ (`7c2fb93`), T-503 ✔ (`417469c`), T-504 ✔ (`2f351d2`), T-505 ✔ (`4398cab`), T-506 ✔ (`65babf7`), T-507 ✔ (`9ac58ea`), T-508 ✔ (`68fde07`), T-509 ✔ (portal presensi wali).
- **Paket P-16 — Fase 15 (CBT inti) SELESAI SELURUHNYA**: T-1501 ✔ (`0ca124c`), T-1502 ✔ (`1c6392d`), T-1503 ✔ (`34d7f89`), T-1504 ✔ (`5fdde57`), T-1505 ✔ (`6d8250e`), T-1506 ✔ (`4cdd1e3`).
- **Paket P-17 — Fase 15 (CBT pengawasan & hasil) SELESAI SELURUHNYA**: T-1507 ✔ (`8c521f9`), T-1508 ✔ (`f9cfd61`), T-1509 ✔ (`2e77412`), T-1510 ✔ (`b9353ec`), T-1511 ✔ (`docs/handover/ujian-cbt.md` panduan hari-H CBT).
- **Perbaikan setelah review** (`855c151`): `schoolContext` hanya dibagikan ke peran area `/admin` (`Role::adminArea()`), cache pengaturan TTL 10 menit + ditulis ulang setelah commit, pembersihan logo/favicon memakai nilai lama dari baris terkunci, tahun ajaran terpilih di luar 6 terbaru tetap dipakai, `activate` mengunci semua tahun ajaran urut id.
- **Keputusan pemilik diterapkan** (`1e223e7`): `/` dialihkan ke `dashboard` (tamu → login, pengguna → beranda sesuai peran), halaman `welcome` dihapus; semua input jam memakai `TimeInput` 24 jam `HH.MM`.
- `composer check` hijau setelah T-509. CI GitHub hijau sejak ADR-023 (PHP ≥ 8.4); commit setelah `59a0ff1` belum di-push.
- Lingkungan lokal: `.env` memakai **MariaDB** `madrasah_terpadu` (sudah `migrate` sampai `leave_requests` + `ProductionSeeder`). Tes tetap SQLite in-memory (`phpunit.xml` memakai `memory_limit=512M`).
- Akun uji lokal: username `admin.uji` (Admin, 2FA dimatikan 2026-11-27). Kata sandi dan rahasia TOTP **tidak** dicatat di repo; buat ulang lewat resep "Cek UI lokal".

## Sesi Claude 2026-11-27 (beranda, navigasi, Fase 12, polesan CRUD) — semua sudah di-push

- **Beranda per peran** (`28a3dfe`, `92de690`, `4238b7b`): staf = presensi hari ini + tren 7 hari, izin, ujian, data perlu dilengkapi, mutasi; admin juga perbandingan unit, status sistem, keamanan akun, dan baris "Keuangan & layanan yayasan" (susunan dasbor lama, isi jujur: modul uang "masih di aplikasi lama"; tautan opsional `LEGACY_FINANCE_URL`). Wali = kartu Hari ini (mockup 19), izin, ujian, buku saku. Angka keuangan nyata menyusul di **T-617**.
- **Navigasi staf (ADR-028)**: sidebar kiri berkelompok (akordeon, animasi, mode ikon, sheet ponsel) + topbar ramping (hamburger, breadcrumb, lonceng "Perlu tindakan", pemilih unit/tahun, pita tahun ajaran lama). Katalog menu tunggal di `App\Support\Navigation`; modul belum jadi = label "Segera" → `admin.soon`. **Saat membangun modul, ganti item "Segera"-nya** (tes `ComingSoonTest` menolak label ganda).
- **Fase 12 Penilaian karakter (ADR-029) T-1201–T-1204 selesai** — lihat TODO untuk sisa: `check:mysql` belum dijalankan, komponen hafalan belum tersambung, kolom ekspor RDM menunggu contoh klien, nama dimensi/skala Merdeka wajib dicocokkan KMA 1503.
- **Polesan CRUD** (`1539563`, `362e9d0`, `712b778`): halaman galat Indonesia (`pages/error.tsx`, `bootstrap/app.php`), `FormDialog noValidate`, `DateInput` dd/mm/yyyy (ganti semua `type="date"`, jangan pakai lagi), kolom `actions` `DataTable` lengket kanan, **Profil siswa** `admin.students.show` (mockup 03; tombol Cetak kartu belum), `StudentSearch` di Izin/Tindak lanjut/Reward, jumlah siswa per rombel, bar komposisi di Rekap presensi.
- **Deploy**: setiap rilis jalankan `php artisan migrate --force` **dan** `php artisan db:seed --class=RolesAndPermissionsSeeder --force` (izin baru tidak otomatis masuk peran; tanpa ini admin 403).
- **Data pratinjau lokal** (MariaDB, bukan seeder): user `pratinjau.admin` / `pratinjau.guru` / `pratinjau.wali` (sandi lokal `pratinjau-lokal-123`), rombel MI id > 12, siswa id > 65, ujian/aturan poin berawalan "Pratinjau", konfigurasi karakter unit MI. Hapus dengan skrip `preview_cleanup.php` di scratchpad sesi Claude, atau minta Claude.
- Belum dicek: tampilan ponsel 360 px (browser otomasi tidak bisa < ±700 px), halaman wali penilaian karakter & isi PDF, panel Ujian beranda.
- Sisa usulan polesan: strip ringkasan yang bisa diklik di atas daftar utama, aksi massal (pindah rombel, cetak kartu terpilih, setujui izin), Cetak kartu di profil siswa, filter status yang tidak menghapus kata kunci cari.

## Duplikasi alur aplikasi lama (2026-11-28)

Pemilik memandu menu demi menu; nama menu dibuat ramah. Yang disamakan **alur**, tampilan dipoles nanti.

- **Aplikasi lama (amaljayaberkah.id) = produksi, HANYA BACA.** Buka lewat tautan sidebar, baca teks/atribut DOM saja; jangan klik tombol aksi baris. 2026-11-28 tombol "Ubah Status" di Kelulusan langsung membalik status satu siswa tanpa konfirmasi; sudah dikembalikan ke "Lulus" dan dicek ulang.
- Selesai: sidebar 15 grup, Dasbor, grup Pengguna (Peran & Hak Akses, Guru & Staf, Undangan Rapat, Siswa, Orang Tua, Mutasi, Alumni), perbaikan zona waktu WITA.
- **Akademik** (semua di `routes/academic.php`): Gedung, Ruangan & Lab, Tingkat Kelas/Rombel/Jurusan (master), Kelas & Wali Kelas (jurusan+kuota), Jam Pelajaran & Jadwal mingguan (cek bentrok guru, kelas paralel), Ekstrakurikuler + Anggota & Nilai (presensi, predikat A–D), Tujuan Pembelajaran (per mapel + **tingkat**, bukan rombel — perlu konfirmasi pemilik), Kelulusan & SKL (konfirmasi sebelum ubah status, nomor SKL `001/SKL/MI/2026`, kota dari Pengaturan Identitas), Supervisi Modul Ajar (unggah PDF/DOCX → review/revisi), Peminjaman Ruangan (cek jam beririsan).
- Izin baru: `teaching_modules.upload` (guru), `teaching_modules.review` (kepala unit), `rooms.book` (guru, kepala unit). Item menu boleh berisi beberapa izin dipisah `|` (cukup salah satu).
- Migrasi baru `2026_11_28_000015`–`000028`. Deploy: `migrate --force` + `db:seed --class=RolesAndPermissionsSeeder --force`.
- Data dummy lokal: `LegacyMenusDemoSeeder` (menolak jalan di produksi). Kota sekolah lokal belum diisi.
- Pola: halaman master sederhana pakai `MasterCrudPage` (field `text|number|time|select|textarea`); layout halaman Inertia wajib fungsi panah (`Page.layout = (page) => page`).
- PPDB dilewati atas arahan pemilik. `app/Services/Quran/MemorizationProgressService.php` punya perubahan Pint yang belum di-commit (bukan dari tugas ini).
- **Sesi Gemini 2026-11-28 (lanjutan):**
    - **E-Learning > Tugas & PR (`T-1603`)**, **E-Learning > E-Rapor (`T-1604`)**, **Absensi > Presensi & Izin Pegawai (`T-1601`)**: sudah di-commit & push (`b7ba3d4`). Catatan: integrasi kartu gerbang pegawai (`GateScanController`) belum dihubungkan.
    - **Jadwal Pelajaran (`T-1602`, `05f45bd`)**: admin sudah ada sebelumnya (`LessonPeriod`, `LessonSchedule`); ditambahkan kartu **"Jadwal pelajaran hari ini"** di beranda wali (`GuardianHomeSummaryService`, `GuardianHomeResource`, `guardian/home.tsx`) saat `Feature::LessonSchedule` aktif.
    - **Kamar Asrama (`T-1606`, `77a7820`)**: migrasi `000033`, `DormitoryRoom`, `DormitoryPlacement`, `DormitoryService` (kunci kamar, cek gender & kapasitas), `Admin\DormitoryController`, `routes/dormitory.php`, `admin/dormitory/index.tsx`, `DormitoryTest.php`. Kunci `dormitory` tetap bawaan nonaktif.
    - **Absensi > Buku Tamu (`6dce2bf`)**: migrasi `000034`, `GuestBookEntry`, `GuestBookService`, `Admin\GuestBookController`, rute `absensi/buku-tamu` di `routes/attendance.php`, `admin/attendance/guest-book.tsx`, `GuestBookTest.php`.
    - **Absensi > Absensi per Mapel (`c1fe320`)**: migrasi `000035`, `SubjectAttendance`, `SubjectAttendanceService`, `Admin\SubjectAttendanceController`, rute `absensi/per-mapel` di `routes/attendance.php`, `admin/attendance/subject.tsx`, `SubjectAttendanceTest.php`.
    - **Absensi > Denda & Potongan (`dd438fc`)**: migrasi `000036`, `StaffAttendancePenalty`, `StaffAttendancePenaltyService`, `Admin\StaffAttendancePenaltyController`, rute `absensi/denda-potongan` di `routes/attendance.php`, `admin/attendance/penalties.tsx` (`MasterCrudPage`), `StaffAttendancePenaltyTest.php`.
    - **Absensi > Mesin Sidik Jari (`1820c99`)**: migrasi `000037`, `BiometricLog`, `BiometricLogService`, `Admin\BiometricLogController`, rute `absensi/log-biometrik` di `routes/attendance.php`, `admin/attendance/biometric-logs.tsx`, `BiometricLogTest.php`.
    - **E-Learning > Bank Soal, Pantau Ujian, Hasil Ujian (`160a225`)**: `CbtOverviewController` (`questionBank`, `monitor`, `results`), rute `ujian/bank-soal`, `ujian/pantau`, `ujian/hasil` di `routes/cbt.php`, `admin/cbt/overview.tsx`, `CbtOverviewTest.php` (memakai `Exam::visibleTo`, tautan langsung ke detail soal/monitor/essay/hasil/ekspor Excel).
    - **Sesi Gemini 2026-11-29 (lanjutan — penutupan semua "Segera" non-PPDB/CMS/Koperasi):**
        - **Absensi > Jam Absensi (`a58c5c8`)**: `UnitService::updateAttendanceHours`, `AttendanceHoursRequest`, `AttendanceHoursController`, rute `absensi/jam-absensi`, `admin/attendance/hours.tsx`, `AttendanceHoursTest.php`.
        - **Absensi > Kartu RFID & Cetak Kartu Siswa (`1491c70`)**: `AttendanceCardController`, rute `absensi/kartu-rfid` & `absensi/cetak-kartu`, `admin/attendance/rfid-cards.tsx` & `student-cards.tsx`, `AttendanceCardsTest.php`.
        - **Kesiswaan > Daftar Surat, Hafalan Hadits & Doa (`f4a50d2`)**: `SurahController` (`hafalan/surat`), `MemorizationController` menerima `?kind=hadith|prayer`, `admin/quran/surahs.tsx`, `QuranMenusTest.php`.
        - **Kesiswaan > Izin Pulang Asrama (`a05e2ad`)**: migrasi `000038`, `BoardingPass`, `BoardingPassService`, `BoardingPassController`, rute `kesiswaan/izin-pulang`, `admin/dormitory/boarding-passes.tsx`, `BoardingPassTest.php`.
        - **Pengaduan (`d3aeda2`)**: migrasi `000039`, `HelpdeskTicket`, `HelpdeskService`, `HelpdeskController`, `routes/helpdesk.php`, `admin/helpdesk/create.tsx` & `index.tsx`, `HelpdeskTest.php`.
        - **Fasilitas > Inventaris & Perpustakaan (`5bef0be`)**: migrasi `000040`, `InventoryAsset`, `BookCategory`, `Book`, `BookLoan`, `InventoryAssetService`, `LibraryService`, 4 controller, `routes/facilities.php`, 4 halaman `admin/facilities/*`, `LibraryAndInventoryTest.php`.
        - **Fasilitas > Antar-Jemput (`b957d66`)**: migrasi `000041`, `TransportVehicle`, `TransportRoute`, `TransportRouteStudent`, `TransportService`, `TransportVehicleController`, `TransportRouteController`, `admin/facilities/vehicles.tsx` & `routes.tsx`, `TransportTest.php`.
        - **Laporan Operasional (`7598244`)**: `OperationalReportController` (`ledger`, `staffAttendance`, `studentLeaves`, `dormitory`, `library`), `routes/reports.php`, 5 halaman `admin/reports/*`, `OperationalReportsTest.php`.
        - **Pengaturan (`SystemSettingController`)**: `SettingKey` (WhatsApp), rute `pengaturan/payment-gateway`, `pengaturan/whatsapp`, `pengaturan/cadangan`, `pengaturan/impor-data`, 4 halaman `admin/settings/*`, `SystemSettingsTest.php`.
    - **Ditunda (arahan pemilik 2026-11-29)**: **PPDB** dan **Website Sekolah**. Saat verifikasi akhir di lokal: jalankan `php artisan migrate --force` di MariaDB lokal (migrasi `000033`–`000041`) dan cek visual di browser.

## Keuangan, Kantin, Akuntansi & Kas — milik Claude (2026-11-28)

Pembagian kerja (playbook `docs/LEGACY_DUPLICATION.md`): **Claude = Keuangan Siswa, Pembayaran online, Kantin, Akuntansi & Kas**; Gemini = grup menu lainnya. Arahan pemilik: modul uang adalah titik berat klien, hasilnya harus **lebih baik** dari aplikasi lama (bukan sekadar meniru).

**Kantin (selesai):**

- Kategori Menu + Daftar Menu (`3c4c8c6`): kategori dipakai bersama Koperasi (kolom `module`), menu punya harga, stok porsi opsional, status dijual/disembunyikan.
- Kasir Kantin berbasis menu (`05fc4a4`): keranjang → tempel kartu → konfirmasi (saldo, voucher, sisa limit, pembagian bayar) → struk 58 mm. Total dihitung server, stok dikunci & dikurangi dalam transaksi yang sama, klik ganda aman, koreksi mengembalikan stok, notifikasi wali menyebut menu yang dibeli.
- Riwayat Isi Saldo (`7cfce87`): periode, unit, rombel, metode; setor tunai; batal setoran tunai (alasan wajib, sekali, tidak boleh membuat saldo minus, wali diberi tahu); ekspor PDF/Excel.
- Perbaikan halaman Saldo Siswa putih (`9d29747`): paginasi dikirim `{data, meta}`.

**Akuntansi & Kas — Tahap 1 selesai (`95b44ed`, ADR-030 `419cba6`):**

- Satu buku besar `cash_entries` append-only per unit; koreksi = entri pembalik (`reverses_entry_id`, alasan). Semua tulis lewat `App\Services\Accounting\CashLedgerService`.
- Kategori Akun (COA, `cash_accounts` in/out), Alokasi Dana (`cash_account_allocations`), Buku Kas Umum (saldo awal/akhir, saldo berjalan, saldo per sumber dana, tunai/bank, PDF/Excel), Pemasukan Lain.
- Pengeluaran wajib menyebut sumber dana; ditolak bila melebihi saldo sumbernya atau dilarang Alokasi Dana. Pemasukan yang dananya sudah terpakai tidak bisa dikoreksi.
- Izin baru `cash_book.manage`, `payroll.manage` (bendahara + admin). Kunci fitur `cash_book` (lokal sudah dinyalakan). `App\Support\PeriodRange` + komponen `PeriodFilter` = pilihan periode bersama halaman keuangan.
- Migrasi Claude memakai nomor `2026_11_28_1000NN` (Gemini `0000NN`).

**BOS — selesai (`5dca8ad`):** Dana BOS Masuk (termin → entri masuk pos sistem `bos_income`), RKAS BOS (pagu per kegiatan, total ≤ dana termin, pagu ≥ realisasi, PDF realisasi), BKU BOS (belanja per kegiatan ≤ sisa pagu → entri keluar pos sistem `bos_expense`, saldo berjalan per tahun anggaran, PDF/Excel). Batal termin hanya bila belum ada kegiatan; batal belanja = entri pembalik. Buku Kas Umum tidak bisa membelanjakan atau mengoreksi entri BOS (`CashAccount::RESTRICTED_FUNDING`, `CashEntry::LOCKED_SOURCES`). Migrasi `2026_11_28_100002`. Tes `tests/Feature/Accounting/BosTest.php` hijau; `composer check` penuh belum dijalankan. Laporan "Kas BOS" masih "Segera" (tautan ganda ditolak `ComingSoonTest`).

**ZIS — selesai (`50f3218`):** satu halaman Zakat & Infak: terima dana (asal: siswa/wali/pegawai/umum) dan salurkan (8 asnaf + kegiatan sosial) per kategori infaq/shodaqoh/zakat mal/zakat fitrah. Tiap kategori = pos sistem `zis_<kategori>`, jadi saldo per kategori dijaga ledger. Batal = entri pembalik; penerimaan yang sudah disalurkan tidak bisa dibatalkan. Dana ZIS terkunci dari BKU umum. Migrasi `2026_11_28_100003`. Laporan "Kas ZIS" masih "Segera".

**Perbaikan bersama (`24055ce`):** halaman BOS tidak 404 tanpa unit aktif; berkas BOS diformat ulang dengan `npx vp fmt` (**jangan pakai `npx prettier`**, repo tidak punya konfigurasi prettier sehingga kutip berubah jadi `"`); dasbor yayasan menautkan modul yang sudah dibangun lewat `Navigation::routeItem()`.

**Catatan untuk Gemini (2026-11-28):** commit `77a7820` (asrama) ikut menyapu baris menu ZIS Claude dari index bersama; selalu `git commit --only -- <path>`. `resources/js/pages/admin/dormitory/index.tsx` punya ±27 galat `tsc` (`header` bukan properti `DataTableColumn`, varian badge `neutral` tidak ada, `RowActions items`). Tes dasbor yayasan sudah disesuaikan untuk asrama.

**Penggajian — selesai (`f0a6cc8`):** draf slip per pegawai per bulan (tombol "Buat draf semua pegawai" mengambil gaji pokok/tunjangan/tarif JP dari profil pegawai, jumlah JP dari slip bulan lalu), ubah honor & potongan, bayar satuan/massal dari satu sumber dana (semua atau tidak sama sekali, satu entri BKU per slip, pos sistem `payroll`), batal slip dibayar = entri pembalik lalu boleh draf baru, slip A4 (`pdf.payroll-slip`), rekap PDF/Excel. Izin `payroll.manage`. Migrasi `2026_11_28_100004`. Catatan: kolom `date` dibandingkan dengan `whereDate` (SQLite menyimpan `Y-m-d H:i:s`). Potongan absensi masih diisi manual (belum ditarik dari presensi pegawai Gemini).

**Permintaan klien 2026-11-28:**

- "Setiap transaksi ada slip": selesai (`2524611`). Satu **Bukti Kas Masuk/Keluar** A5 (`admin.cash-book.voucher`, nomor `BKM|BKK/YYYY/MM/id`, terbilang `App\Support\Terbilang`) dengan tombol cetak di Buku Kas Umum, Pemasukan Lain, Dana BOS Masuk, BKU BOS, dan ZIS. Kuitansi SPP, struk isi saldo, struk kantin, dan slip gaji sudah ada sebelumnya.
- "Tukar poin sikap baik jadi jajan kantin": **selesai (`e1fd46a`, ADR-031)**. Klien memutuskan tanpa persetujuan BK. Admin/BK menandai penawaran "Bisa ditukar langsung di kasir kantin" + "Minimal saldo poin agar layak" di Reward & Voucher; Kasir Kantin menampilkan poin & penawaran setelah kartu ditempel, tombol Tukar memotong poin dan menerbitkan voucher yang langsung dipakai belanja. Migrasi `2026_11_28_100006`. Belum dicek di browser (alur kasir lengkap butuh kartu + poin di data lokal).

**Posting otomatis — selesai (`a83eba6`):** `CashPostingService` dipanggil di `ManualPaymentService`, `MidtransNotificationProcessor`, `PaymentReversalService`, dan `WalletService::topUp/cancelCashTopUp` (transaksi yang sama, idempoten). Pembayaran → satu entri masuk per jenis tagihan (pos sistem `fee_<id>` "Tagihan · <nama>"), pembatalan membalik walau dana sudah terpakai (saldo boleh minus). Isi saldo → pos terikat "Titipan Saldo Kantin" (`wallet_deposit`). `cash_entries.recorded_by` boleh kosong (= "Sistem", migrasi `100005`). **Deploy: jalankan sekali `php artisan accounting:post-history`** (ada `--dry-run`).

**Kartu SPP — selesai (`b178b4e`):** menu Kartu SPP (cari siswa, unit, hanya belum lunas, ringkasan per siswa), kartu per siswa + riwayat pembayaran + tautan kuitansi, cetak PDF A4.

**Grup Keuangan/Akuntansi milik Claude selesai seluruhnya.**

**Audit keuangan & paritas aplikasi lama (2026-11-29, sebelum review klien):** halaman keuangan aplikasi lama dibaca hanya-baca (judul, kolom, label form, tombol) lalu dibandingkan. Ditambahkan:

- Laporan baru: Kas BOS, Kas ZIS (+ mutasi), Rekap Penggajian (+ tampilan bulanan dengan hari terlambat dari presensi pegawai), Tunggakan, Proyeksi Pemasukan (murni / + tunggakan lalu), Arus Kas. Semua `?export=pdf|excel`. Grup Laporan keuangan tidak ada lagi yang "Segera" kecuali Koperasi.
- BOS: jenis dana (Reguler/Kinerja/Afirmasi/BPOPP, migrasi `100007`), PDF daftar termin, cetak SPJ K7 per mata anggaran (juga per triwulan/bulan di laporan).
- ZIS: golongan penerima "Bantuan siswa dhuafa/yatim".
- Kasir Sekolah: isian uang tunai diterima + kembalian.
- Kartu SPP: tab Menunggak/Belum jatuh tempo/Lunas, saringan rombel, Cetak Rekap, **Bayar Cepat Massal** (`BulkPaymentService`, satu kuitansi per siswa lewat kasir biasa).
- Kualitas: PHPStan 0 error (kode keuangan), aturan arsitektur "controller tanpa DB facade" dipenuhi (`CashAccountService`), 846 tes lulus, `vp check` hijau.

**Ditunda pemilik (2026-11-29, "cukup dulu"), belum dikerjakan:** honor mengajar dari Dana BOS. Aplikasi lama memisah gaji yayasan (kas SPP) dan honor JP (BOS, dicatat ke RKAS/K7) dengan tipe bayar gaji saja / honor saja / gabungan. Penggajian baru membayar satu gaji bersih dari satu sumber dana (dana BOS terkunci dari payroll). Usulan bila dilanjutkan: slip dibayar dua bagian, bagian honor memotong pagu kegiatan RKAS (± setengah hari, tanpa mengubah data lama). Semua pekerjaan audit sudah di-commit, belum di-push.

Sisa ide (belum diminta): posting penjualan kantin dari Titipan Saldo Kantin ke pendapatan kantin; potongan absensi gaji otomatis dari presensi pegawai.

**UI warna & grafik (2026-11-29, `76713d6`, ADR-032):** palet aksen 6 warna + `StatTile` + ikon modul di `PageHeader` + komponen grafik (`resources/js/components/charts/`) terpasang di semua halaman keuangan dan laporan keuangan. Makna warna: masuk teal, keluar oranye, saldo biru, jumlah/sisa kuning tua, saldo awal/dibatalkan magenta, target ungu. Berikutnya (Prioritas 2, belum dikerjakan): grafik untuk Laporan Absensi Siswa, Poin BK, Mutabaah, Hafalan & PIB, Hasil CBT (grup Gemini; pakai komponen yang sama). Masih banyak halaman non-keuangan dengan kartu buatan tangan yang bisa diganti `StatTile`.

- **Data pratinjau grafik di MariaDB lokal:** pos akun "Pratinjau grafik · Hibah/Operasional" + ±88 entri kas Jan–Nov di unit 1 (dibuat untuk cek visual). Hapus sebelum demo bila tidak diinginkan: hapus `cash_entries` dengan `description LIKE 'Pratinjau grafik%'` (entri pembalik dulu), lalu kedua pos akunnya.

**Catatan lagi untuk Gemini:** commit `6dce2bf` (buku tamu) ikut menyapu baris menu Kartu SPP Claude dari index bersama. Pakai `git commit --only -- <path>`.

**Audit kesiapan keuangan (2026-11-29, sore):** 31 menu keuangan (Keuangan Siswa 10, Akuntansi 9, Kantin 5, Laporan keuangan 7) dicek dengan data MariaDB lokal: semua 200 (< 0,3 dtk) dan ter-render tanpa galat konsol, kecuali Syarat Ujian (404 karena kunci `exam_eligibility` mati di lokal, sesuai bawaan). 31 ekspor PDF/Excel berhasil. Tes Accounting/Billing/Payments/Wallet/Reports/Navigation/Exam: 163 lulus; PHPStan seluruh kode 0 galat. Izin peran: Bendahara & Admin lengkap, Kasir Kantin hanya kasir + isi saldo. Perbaikan: `config/dompdf.php` dipublikasikan dengan `enable_font_subsetting` = true, PDF turun dari ±890 KB ke ±23 KB. **Sebelum demo/produksi:** hapus data "Pratinjau grafik" (88 entri kas + 2 pos), nyalakan kunci `billing`/`wallet`/`midtrans`/`exam_eligibility` saat peralihan (bawaan mati, ADR-021), jalankan `accounting:post-history` sekali, dan `RolesAndPermissionsSeeder`.

**Koperasi — selesai (`e6f5189`, 2026-11-29):** alur aplikasi lama dibaca hanya-baca (Atribut Koperasi, Input Penjualan Koperasi, Laporan Penjualan Koperasi & Seragam). Fasilitas › Produk Koperasi (`cooperative_products`: kategori ber-peruntukan Koperasi dari Kantin › Kategori Menu, nama + ukuran unik per unit, harga, stok gudang, cetak PDF daftar barang), Fasilitas › Penjualan Koperasi (siswa → barang unit siswa → qty → **potong saldo** atau **jadi tagihan** jenis sistem "Koperasi & Seragam", jatuh tempo 30 hari; stok dikunci & dikurangi; batal dengan alasan = saldo dibalik / tagihan belum dibayar dibatalkan + stok kembali), Laporan › Penjualan Koperasi & Seragam (periode, unit, rombel, jalur bayar, cari; omzet/qty/transaksi, barang terlaris; PDF/Excel via `?export=`). Potong saldo koperasi lewat `WalletService::cooperativePurchase` (saldo cukup + dompet tidak beku, **tidak** memakai batas jajan harian; `spentTodayWita` mengabaikan pembelian koperasi & pembaliknya). Izin baru `cooperative.manage` (bendahara + admin), kunci fitur `billing`. Migrasi `2026_11_28_100008`. Tes `tests/Feature/Admin/CooperativeTest.php` 3 lulus; Wallet/Billing/Navigation/Settings 79 lulus; dicek di browser (catat → tagihan terbit → laporan). Deploy: `migrate --force` + `RolesAndPermissionsSeeder`. Penjualan koperasi belum diposting ke Buku Kas (sama seperti kantin; uangnya masuk kas saat tagihan dibayar atau sudah tercatat sebagai titipan saldo).

**Catatan untuk Gemini (2026-11-29):** commit `1491c70` (kartu RFID) ikut menyapu baris menu Koperasi Claude dari `Navigation.php`, sehingga sesaat `HEAD` merujuk `Permission::CooperativeManage` yang belum ada (sudah beres di `e6f5189`). Mohon `git commit --only -- <path>` dan cek `git diff <berkas bersama>` sebelum commit.

**Website Sekolah — selesai (2026-11-29, ADR-033):** fitur 7 menu aplikasi lama (`/cms/*`, dibaca hanya-baca) disamakan, tampilan baru. Situs publik Blade di `/` (`SiteController`, `resources/views/site`, `resources/css/site.css`): beranda (blok halaman `beranda` + strip "Hari ini di Kolaka" jadwal salat & Hijriah + berita/agenda/galeri/unduhan otomatis bila berisi), `/{slug}` halaman, `/berita`, `/agenda`, `/galeri`, `/unduhan`, `/sitemap.xml`. Panel admin grup Website Sekolah (izin baru `website.manage`, admin): Menu Website (1 tingkat sub-menu; kosong = menu otomatis), Halaman (editor 12 blok + pratinjau desktop/tablet/ponsel, unggah foto → WebP ≤1920 px tanpa EXIF), Agenda, Berita & Artikel (draf/terbit/terjadwal, sampul, Markdown), Galeri (foto/YouTube), Unduhan (≤10 MB), SEO (judul, deskripsi, WA, verifikasi Google/Bing, GA4). `MasterCrudPage` kini punya tipe isian `date`. Konten & foto contoh: `php artisan db:seed --class=WebsiteDemoSeeder` (foto AI di `database/seeders/website-samples`, ganti sebelum terbit). Tes `tests/Feature/Website` 9 lulus. Deploy: `migrate`, `RolesAndPermissionsSeeder`, `storage:link`, ekstensi PHP `intl`. Isi 5 halaman lama sudah disalin: `php artisan db:seed --class=WebsiteLegacyPagesSeeder --force` saat peralihan (slug lama dipertahankan, tidak menimpa suntingan). Desain direvisi (ADR-033 butir 8): hero penuh + penunjuk waktu salat, blok baru Jenjang & Jadwal harian, baris fakta data nyata. Dicek di 1440, 960, dan 420 px. **Isi kebijakan perlu ditinjau pemilik/klien:** Kebijakan Pembayaran belum punya bagian pengembalian dana walau judulnya menyebut refund; kebijakan menyebut kuitansi via WhatsApp, kuitansi ber-barcode, dan presensi biometrik, padahal di aplikasi baru WhatsApp nonaktif dan presensi memakai kartu RFID; nama "Yayasan Darul Istiqamah Kolaka" berbeda dengan "Yayasan Amal Jaya Berkah".

**Belum dicek di browser:** simpan form Pemasukan Lain & Catat Pengeluaran (logika sudah dites). Struktur halaman aplikasi lama untuk BOS/ZIS/Penggajian sudah dibaca (hanya-baca) — rinciannya di ADR-030.

## Audit paritas semua menu vs salinan HTML aplikasi lama (Claude, mulai 2026-11-29)

Arahan pemilik 2026-11-29: **semua grup menu kini dipegang Claude** (tugas Gemini selesai). Rujukan: folder lokal `amaljayaberkah(aplikasiasli)/` (di-.gitignore, berisi data pribadi) → syarat minimal per menu di `docs/legacy/requirements.md`. Aturan: minimal setara, boleh lebih baik; menu yang sudah cocok dilewati. **PPDB dikerjakan paling akhir.** Urutan mengikuti sidebar.

- Pengguna ✔: Hak Akses (Lihat/Kelola = keputusan pemilik, cocok), Guru & Staf (cocok), Rapat → undangan + notulen tampil di beranda pegawai sesuai sasaran (`898310b`, pengganti siaran WA), Siswa → ekspor buku induk PDF/Excel, tab Tagihan, panel Keluarga & Saudara di profil (`d8816c7`), Orang Tua/Mutasi/Alumni cocok.
- Akademik ✔: Mapel dapat kategori nasional/muatan lokal + saringan (`f228549`, migrasi `2026_11_29_100002`), rekap ekskul PDF/Excel (`75a8deb`); lainnya cocok.
- E-Learning ✔: Tugas & PR → pengumpulan jawaban oleh wali + nilai 0–100 & catatan guru (`ff6de0f`, migrasi `100003`); Bank Soal → impor Word .docx (`3e628be`); Jadwal/Pantau/Hasil CBT sudah lebih lengkap dari lama. **E-Rapor menunggu keputusan pemilik**: lama membuat rapor di aplikasi (nilai+TP, P5, ekskul, ketidakhadiran), baru = unggah PDF dari RDM (DECISIONS U-12 g).
- Absensi ✔: jam absensi per hari (`860817d`, dipakai scan gerbang, alpa otomatis, beranda), potongan absensi otomatis di draf gaji + jenis izin/sakit di Denda & Potongan (`5d85670`), foto wajah tamu dari kamera (`da40eef`, migrasi `100004`, komponen `CameraCapture`). Lainnya cocok.
- Kesiswaan ✔: BK massal + foto bukti sudah ada; Izin Pulang Asrama → PDF surat izin A5 + kode IZN (HMAC) yang bisa dicari (`2082ee5`). Lainnya cocok.
- Fasilitas ✔: peminjaman buku scan barcode/ISBN + saran denda otomatis `LIBRARY_FINE_PER_DAY` (bawaan Rp 2.000, `8684239`); rute antar-jemput daftar massal dengan cek kapasitas & unit (`99f7007`).
- Pengaduan, Website, Laporan, Pengaturan: sudah setara.
- PPDB ✔ (`6f91aad`, ADR-034, migrasi `100005`): Pengaturan gelombang, Data Pendaftar (form 6 bagian + foto kamera), Hasil Seleksi (nilai, kuota, konversi massal → siswa + akun wali), Kasir PPDB (posting Buku Kas pos `ppdb_fee`, kuitansi A5, batal = entri pembalik), laporan Konversi & Demografi (PDF/Excel). Sidebar tidak punya item "Segera" lagi.
- Dasbor Yayasan kini membaca Buku Kas & modul (`7118b3c`): kas masuk/keluar per sumber, surplus, saldo kumulatif, ketahanan kas, kartu BOS/ZIS/PPDB/asrama/aset, grafik masuk vs keluar. Lokal: `accounting:post-history` sudah dijalankan (78 transaksi).
- **Seeder demo belum di-commit milik agen lain** (`database/seeders/SuperDemoSeeder.php`, `database/seeders/Demo/*`, dibuat 2026-11-29 ±11.10): bagian PPDB menulis status `verified`/`accepted`, yang benar `paid`/`passed` (keputusan `failed`, bukan `rejected`). Data lokal sudah diselaraskan; seedernya perlu diperbaiki pemiliknya sebelum di-commit.
- **E-Rapor ditunda pemilik (2026-11-29)** sampai klien mengirim contoh format rapor.
- Belum dicek di browser: semua halaman PPDB dan fitur audit hari ini (tes fitur lulus).
- Deploy batch ini: `migrate --force` (migrasi `2026_11_29_100002`–`100005`), tambahkan `LIBRARY_FINE_PER_DAY` bila tarif berbeda.
- Perbaikan ikut: tautan modul "Aset & perpustakaan" di dasbor yayasan menunjuk slug Segera yang sudah dihapus.
- Catatan tes: halaman Inertia baru butuh `npm run build` sebelum tes fitur (manifest Vite).

## Audit peran Guru (2026-11-29, disetujui pemilik)

- Bug umum yang ditemukan & diperbaiki: halaman kosong karena paginator mentah (`Paginated::props`, `a1019ec`), logout/logo membuka situs publik sebagai modal (`09bb5fa`), URL tujuan sesi lain → 403 (`cf77803`), guru melihat tombol tambah/ubah siswa (`f840b7b`, `3a3e4d4`).
- Ujian: kolom `exams.teacher_id` (guru pengampu, migrasi `2026_11_29_100006`). Guru membuat → otomatis miliknya; admin memilih guru pengampu atau "dijalankan admin". Guru hanya melihat ujian buatannya/yang ditetapkan kepadanya (`ea16a5f`).
- B ✔ Buku Tamu & Mesin Sidik Jari → izin baru `front_desk.manage` (admin, petugas gerbang; petugas gerbang kini area staf). C ✔ Kalender: ubah → `calendar.manage` (admin), guru lihat saja (`168e1d4`). Deploy: `RolesAndPermissionsSeeder`.
- D1 ✔ "Jadwal Mengajar Saya" (`037ee49`). D2–D4 ✔ (`88d675f`): Tujuan Pembelajaran hanya mapel yang diampu (rute `classrooms.manage|cbt.teach`); Anggota & Nilai Ekskul hanya pembina (`coach_only` di Navigation); Laporan Absensi Siswa untuk wali kelas, dikunci ke rombel perwalian (`homeroom_only`). Demo: `pratinjau.guru` pembina ekskul Tahfidz. **Audit guru selesai; berikutnya audit menu Kepala Unit (`demo.kepala`).**
- Akun demo per peran: berkas lokal `.demo-accounts.local.md` (di-.gitignore).
- Tinjauan visual menu guru oleh pemilik selesai 2026-11-29 ("sudah cukup"). Perbaikan ikut: kolom Aksi menempel (tint header + bayangan), Berkas modul ajar dilipat di layar sempit, tombol pengumpulan 2 baris, unggah E-Rapor magenta, input file berpemisah (global), kolom Aksi kosong disembunyikan di Buku Saku BK, panah atas/bawah di penghitung kesalahan, select Keterlambatan tidak menimpa, **semua tabel rata tengah kecuali isi kolom nama siswa (header tetap tengah)**.
- Dummy menu guru: `php artisan db:seed --class=TeacherMenusDemoSeeder` (`96595ee`, env `DEMO_TEACHER`, bawaan `pratinjau.guru`, rombel = perwaliannya). Sudah dijalankan di MariaDB lokal; 27 halaman menu guru 200 + berisi. Cakupan data guru ✔ (`ClassroomScope`: rombel diajar + perwalian; admin/kepala/BK semua) di BK, Keterlambatan, riwayat hafalan, PIB, Tugas, Kehadiran, Absensi per Mapel; simpan di luar cakupan → 403/validasi. Izin Pegawai & Jadwal Ujian ternyata sudah benar. **Tes fitur belum dijalankan** (arahan pemilik).

## Audit peran Kepala Unit (2026-11-29, disetujui pemilik)

- Fokus laporan + persetujuan (commit "feat(principal)"). Menu harian guru/bendahara disembunyikan lewat `not_for` di Navigation (alat tetap bisa dibuka via URL, hanya-lihat). Laporan Kantin & Koperasi tetap untuk kepala (keputusan pemilik).
- Izin baru: `helpdesk.respond` (Tanggapi Pengaduan unitnya, unit dari `staff_profiles.unit_id`), `students.review` (Kenaikan Kelas & Kelulusan hanya lihat; prop `canManage`). `rooms.book` dicabut dari kepala. Deploy: `RolesAndPermissionsSeeder`.
- Lonceng: modul ajar pending, izin pegawai pending, penilaian karakter diajukan, pengaduan terbuka.
- U-15 ✔ (diputuskan: admin tidak mengubah langsung, periode dibuka admin per tahun ajaran, kepala hanya meninjau): menu wali kelas **Keputusan Kenaikan Kelas** (`admin.students.promotion-decisions.*`), tabel `promotion_rounds/submissions/decisions` (migrasi `100007`), Kenaikan Kelas hanya memproses rombel yang diajukan + rekap per rombel (admin: Buka periode / Buka kembali), tingkat akhir → status Kelulusan otomatis dan terkunci. Demo: periode 2026/2027 dibuka, `pratinjau.guru` wali 2-A. **Tes `PromotionDecisionTest` + penyesuaian `StudentPromotionAndMutationTest` belum dijalankan.** Deploy: `migrate --force`.

## Dokumen, kop surat & ekspor (2026-11-29, arahan pemilik)

- **Kop Surat** (Pengaturan > Kop Surat, `LetterheadSettingController`): mode `manual` (baris 1–3, alamat, kontak, logo kiri = logo Tampilan, logo kanan opsional, `{unit}` diganti nama unit) atau `image` (gambar kop diunggah). Jabatan penanda tangan bawaan "Kepala {unit}", nama dari `units.head_user_id` lalu akun Kepala Unit. Contoh PDF: `admin.settings.letterhead.sample`.
- Inti: `App\Services\Documents\Letterhead` (data kop), `PdfRenderer` (nomor halaman nyata), layout `pdf/layouts/document` + partial `letterhead`, `signature`, `styles`. View composer memberi `$kop` ke semua view `pdf.*`.
- `ReportExportService`: PDF berkop + ringkasan + baris total + tanda tangan; Excel berkop teks, judul, header bergaya, border, lebar kolom, nominal "Rp" jadi angka. Semua ekspor lama otomatis ikut.
- Template lama dirapikan (kuitansi, voucher kas, slip gaji, kuitansi PPDB/isi saldo, izin asrama, kartu SPP, lampiran karakter, kartu siswa). SKL kini PDF (`pdf/graduation-letter`), halaman `graduation-letter.tsx` dihapus.
- Ekspor baru (24 halaman) lewat `App\Support\TableExport` + `<ExportButtons current />`; jadwal rombel & jadwal mengajar = grid PDF `pdf/timetable`. Semua 48 tautan (PDF+Excel) diuji 200.
- **Belum**: tes fitur belum dijalankan (`GraduationTest` disesuaikan ke PDF). Kop gambar belum diuji dengan unggahan nyata.

## Payment Gateway & Pembayaran online (2026-11-29)

- `710da6e`: halaman Payment Gateway (status siap/tidak, Tes koneksi `admin.settings.payment-gateway.test`, kesehatan webhook, metode, aturan, panduan dasbor) lewat `GatewayHealthService`; **web tidak boleh menyebut lokasi kunci** (PAYMENTS §2, arahan pemilik). Pembayaran online: kartu angka, filter jenis/metode, ekspor PDF/Excel, tautan kuitansi & profil siswa.
- Uji Midtrans asli (T-708) ditunda pemilik: belum bisa mencoba Midtrans sungguhan. Header override Snap tetap belum terbukti.

## Audit peran Guru BK (2026-11-29, disetujui pemilik)

- Menu BK: 12 menu tak relevan disembunyikan (`not_for` Counselor), Penilaian Karakter (lihat) ditambah. Menu baru **Catatan Konseling** (`admin.counseling.*`, tab Konseling & Surat panggilan, ekspor) + tab **BK & Konseling** di profil siswa. Rahasia: `counseling.manage` (BK), `counseling.view` (kepala); wali kelas boleh LIHAT siswa rombel perwaliannya (keputusan pemilik).
- Surat panggilan orang tua: PDF `pdf/guardian-summons`, nomor `001/BK/<unit>/<tahun>`.
- Catatan seeder izin: peran lama hanya menerima izin BARU; perubahan izin lama butuh migrasi data (`2026_11_29_100009`). Demo: `CounselingDemoSeeder`.

## Pembukuan berpasangan (Claude/Antigravity, 2026-11-29, ADR-037)

Permintaan klien dari rekaman menu "Keuangan (Akuntansi)": grup Akuntansi & Kas kini punya **Akun Rekening, Pemetaan Akun Biaya, Jurnal Pembukuan, Laporan Akuntansi (neraca saldo + buku besar), Laporan Laba Rugi, Neraca**. Lapisan di atas Buku Kas: jurnal transaksi kas diturunkan saat laporan dibuat (`LedgerReportService`), jurnal manual di `journals`/`journal_lines` (seimbang, koreksi = pembalik). Migrasi `2026_11_29_100013`; tes `tests/Feature/Accounting/LedgerTest.php` (5 lulus), Larastan 0 di kode baru. **Dicek di browser (2026-11-29, `bendahara.uji`):** 6 halaman tampil; neraca saldo & neraca seimbang, laba bersih sama di Laba Rugi dan Neraca; jurnal baru + Koreksi (pembalik) berjalan; simpan pemetaan berjalan; ekspor PDF/Excel 5 halaman OK (Pemetaan tanpa ekspor, sama seperti aplikasi lama). Data uji sudah dihapus. Catatan data lokal: Kas Bendahara saldo -Rp 103 jt karena data pratinjau mencatat keluar tunai > masuk tunai (bukan bug ledger). Deploy: `migrate --force` (akun bawaan dibuat otomatis saat halaman dibuka). Belum: tutup buku tahunan, penyusutan.

## Sedang dikerjakan

Audit paritas menu selesai termasuk PPDB. Investigasi route `/agenda` menemukan mismatch host deployment, bukan route Laravel yang hilang; menunggu pemilik menentukan host/path situs publik sebelum konfigurasi server diubah.

## Langkah berikutnya

**Blocker:** tentukan apakah situs Madrasah Terpadu akan menggantikan portofolio di `ilham.didzacorp.com`, atau memakai subdomain/path lain. Vhost saat ini menunjuk ke `/var/www/html/ilham.didzacorp.com`; Laravel berada di `madrasah-terpadu/public`. Jangan ubah DocumentRoot sebelum keputusan ini.

- **Sebelum penyerahan (arahan pemilik 2026-11-29):** kerjakan daftar kesiapan produksi di `docs/TODO.md` Fase 14, terutama T-1415 (tes fitur baru + `composer check`), T-1416 (mode keamanan produksi), T-1417 (uji nyata HP/RFID/Midtrans), T-1420 (pilot), bersama T-1402–T-1414 yang masih terbuka.

0. **Sesi berikutnya (arahan pemilik 2026-11-29): grafik & warna aksen untuk menu non-keuangan** (ADR-032, komponen sudah ada: `StatTile`, `PageHeader icon/accent`, `ChartCard`, `ColumnChart`, `LineChart`, `ProgressBars`):
    - ~~Laporan Absensi Siswa~~ selesai: `StatTile` per status, tren % hadir harian (`LineChart format="percent"`), komposisi per rombel (`StackedBars` baru), input tanggal kini `DateInput`. Data dari `AttendanceReportService::charts()`. Dicek di browser lokal; tes ditambah asersi tapi belum dijalankan.
    - ~~Laporan Poin BK~~ selesai: `StatTile`, kolom poin kebaikan vs pelanggaran (per hari ≤ 31 hari, selain itu per bulan), 5 pelanggaran terbanyak; tanggal kini `DateInput`. Data dari `BehaviorReportService::charts()`. Dicek di browser lokal; asersi tes ditambah, belum dijalankan.
    - ~~Laporan Mutabaah Ibadah~~ selesai: `StatTile` (rata-rata kepatuhan, % terverifikasi), tren kepatuhan harian, kepatuhan per item; tanggal kini `DateInput`; ujung periode kini ikut terhitung di SQLite. Data dari `HabitReportService::charts()`. Dicek di browser dengan data uji sementara (sudah dihapus); asersi tes ditambah, belum dijalankan.
    - ~~Laporan Hafalan & PIB~~ selesai: `StatTile`, capaian target hafalan per rombel (hitung sekaligus, bukan per siswa), setoran lulus/belum lulus per hari/bulan; tanggal kini `DateInput`. Data dari `QuranReportService::charts()`. Dicek di browser dengan data uji sementara (sudah dihapus); tes ditambah fixture target + ayat, belum dijalankan.
    - ~~CBT > Hasil Ujian~~ selesai (disetujui pemilik): halaman hasil per ujian `admin/cbt/results/index.tsx` punya `StatTile` (sudah dinilai, rata-rata, tertinggi, terendah), sebaran nilai, rata-rata per rombel. Tanpa ubahan backend. Grafik belum dicek dengan data bernilai (ujian lokal belum ada nilai akhir).
    - ~~Kartu ringkasan & ikon judul non-keuangan~~ selesai: `PageHeader` otomatis berikon sesuai grup menu (ADR-032); `StatTile` di Pantau Ujian dan Data Alumni; Absensi Pegawai, Izin & Cuti Pegawai, E-Rapor kini memakai `PageHeader` (sebelumnya `<h1>` polos). Sengaja tidak disentuh: beranda (`dashboard.tsx`, desain mockup sendiri), profil siswa, surat SKL, halaman Segera.
1. **Poles UI (fase terpisah, arahan pemilik 2026-11-28)**: antislop + cek 360/768 px untuk halaman pembayaran, antrean Pembayaran online, dan form isi saldo. Fungsi sudah dicek di desktop dengan DB SQLite terpisah (MariaDB lokal tidak disentuh).
2. **T-708 uji sandbox**: pemilik mengisi `MIDTRANS_SERVER_KEY`/`MIDTRANS_CLIENT_KEY` sandbox di `.env` + tunnel (`cloudflared tunnel --url http://localhost:8000`), `APP_URL` = URL tunnel (header `X-Override-Notification` memakai `APP_URL`). Verifikasi khusus: header override berlaku untuk Snap (PAYMENTS §2a).
3. `composer check:mysql` dengan user DB khusus (tes grup `mysql` baru: `PaymentOrderTest`, `MidtransWebhookTest`).
4. Diputuskan pemilik 2026-11-28: **U-14** ikuti PAYMENTS (tagihan `partial` di kasir); **U-05** kelebihan bayar ke saldo kantin dimatikan dulu (`PAYMENTS_OVERPAYMENT_TO_WALLET=false`). **T-708 dilewati dulu** atas arahan pemilik.
5. Deploy: migrasi `2026_11_28_000013`–`000014`; worker sudah mendengar antrean `payments`; jadwal baru `ExpirePaymentOrders` (15 menit) dan `payments:reconcile` (01.00 WITA).

## Arahan pemilik yang berlaku

- **Berikutnya (2026-11-28): duplikasi FITUR & ALUR dari web asli (aplikasi lama) sama persis** — permintaan klien. Yang disamakan alurnya, bukan tampilannya; tampilan dipoles terpisah (antislop, modern). Butuh dari pemilik: akses/URL aplikasi lama atau rekaman/tangkapan layar per alur, dan urutan modul.

- **Desain wajib sesuai mockup** di `docs/mockup/menu.html` (SVG per layar, mis. "12 · Pola pengaturan"). Sebelum membangun layar, render mockup terkait:
  ekstrak `<svg aria-label="...">` dari `menu.html`, lalu `magick -density 96 file.svg file.png` di direktori scratchpad. Bila mockup bertentangan dengan keamanan (mis. logo SVG), ikuti keamanan dan sebutkan di laporan.
- Pemilik memantau progres lewat `docs/TODO.md`: centang + bukti segera setelah tiap tugas.
- Deadline klien ketat: kerjakan berurutan, satu tugas satu commit, jangan menunggu laporan akhir paket untuk commit.

## Keputusan T-204 yang perlu dikonfirmasi pemilik

1. Unit dan tahun ajaran rombel tetap setelah dibuat (tidak bisa diubah).
2. Salin rombel per unit, hanya rombel aktif; wali kelas ikut disalin hanya bila masih guru aktif.
3. Tingkat (`grade`) teks bebas ≤ 10 karakter.
4. Seorang guru boleh menjadi wali kelas beberapa rombel.
5. Saringan hanya menampilkan unit aktif.

## Keputusan T-205 yang perlu dikonfirmasi pemilik

1. Kolom Rombel mengikuti tahun ajaran di topbar, tetapi form hanya mengatur rombel tahun ajaran aktif.
2. Unit siswa tetap setelah dibuat.
3. Rombel tidak bisa dikosongkan lagi setelah terisi di tahun ajaran aktif.
4. NISN tepat 10 digit; NIS huruf/angka/`.-/` ≤ 20 karakter.
5. Nonaktifkan = status `inactive`; saringan bawaan menampilkan siswa aktif.
6. Audit siswa tidak menyimpan alamat dan jalur foto.

## Keputusan T-206 yang perlu dikonfirmasi pemilik

1. Nomor HP sudah dipakai akun wali → anak ditautkan ke wali itu (nama/hubungan yang diketik diabaikan, tanpa kata sandi baru). Dipakai akun staf → akun itu diberi peran `wali`, tetap memakai username & kata sandinya; reset kata sandi dan nonaktifkan akun bersama hanya lewat Pengguna staf.
2. Surat akun wali dicetak dari browser (A5, `window.print`), bukan PDF server; kata sandi hanya ada di dialog sekali tampil, cetak ulang = reset kata sandi.
3. Hubungan (`ayah|ibu|wali`) satu per wali, disalin ke setiap baris `guardian_student`.
4. Wali wajib terhubung minimal 1, maksimal 10 anak. Anak baru tanpa tanda "Wali utama" otomatis menjadi utama bila siswa belum punya wali utama; mencabut tanda utama menyerahkannya ke wali lain tertua.
5. Saringan unit = wali yang punya anak di unit itu (bawaan unit topbar); status bawaan "Akun aktif". Pemilih anak mencari siswa aktif semua unit.
6. Foto anak untuk wali lewat `/wali/anak/{student}/foto` (`StudentPolicy::view`, wali lain 404); rute staf tidak berubah.
7. Migration memakai timestamp `2026_11_27_100004/100005` (bukan `000005/000006`) agar berjalan setelah `students`.

## Keputusan T-211 yang perlu dikonfirmasi pemilik

1. `dormitory` (asrama) bawaan nonaktif.
2. `exam_eligibility` dikelompokkan bersama modul uang (bawaan nonaktif).
3. Rute kiosk `gerbang`/`kantin` belum memakai middleware `feature:` (area per peran). Perlu keputusan: dikunci per fitur atau tidak.

## Temuan terbuka (belum ada tugasnya)

- Route publik di kode (`/`, `/berita`, `/agenda`, `/galeri`, `/unduhan`, `/sitemap.xml`) sudah terdaftar, tetapi domain produksi yang dicek masih menyajikan portofolio pribadi; semua path tersebut selain `/` memberi 404 Apache. Tes `tests/Feature/Website` lulus (11); audit `route:list` menemukan 605 route, 0 nama duplikat, 0 handler hilang. `composer check` berhenti di Larastan (42 galat lama); Pest penuh keluar 255 tanpa output. Perlu keputusan host/path deployment dan investigasi terpisah untuk kegagalan Pest penuh.
- Sisa starter yang tidak terpakai: `components/app-header.tsx` + `layouts/app/app-header-layout.tsx` (tidak dirender di mana pun).
- Halaman **Pengguna staf** belum memakai `SettingsShell`, padahal ada di sub-navigasi Pengaturan (mockup menaruhnya di sana sebagai "Pengguna & peran").
- Topbar staf masih memakai inisial "MT", belum logo unggahan (masuk sisa T-208).
- `npx shadcn@latest add` gagal karena mencoba `pnpm`; proyek memakai npm. Komponen `textarea` belum ada.
- `composer check:mysql` lokal: `root` MariaDB memakai `unix_socket`. Jalankan dengan `DB_USERNAME`/`DB_PASSWORD` user khusus ber-DB `madrasah_terpadu_testing`.

## Cek UI lokal (resep singkat)

```bash
npm run build && php artisan serve --host=127.0.0.1 --port=8000
# Hanya bila TWO_FACTOR_ENABLED=true: admin uji dengan 2FA yang bisa dipakai (rahasia TOTP valid):
php artisan tinker --execute '$g=app(PragmaRX\Google2FA\Google2FA::class); $u=App\Models\User::where("username","admin.uji")->first(); $s=$g->generateSecretKey(); $u->forceFill(["two_factor_secret"=>encrypt($s),"password"=>"<kata-sandi-lokal>"])->save(); echo $g->getCurrentOtp($s);'
```

Periksa 1280 / 768 / 360 px, terang & gelap, keyboard saja, empat keadaan, lalu jalankan skill `antislop-ui`. Bersihkan data uji yang diketik ke DB lokal sebelum selesai.

## Data demo pembukuan + perbaikan logo (Claude, 2026-11-29)

- `ModulesDemoSeeder::ledger()`: per unit 15 akun tambahan (piutang, perlengkapan, peralatan + akumulasi penyusutan, gedung, utang usaha, pendapatan hibah/sewa/subsidi, beban operasional/utilitas/program/penyusutan/ATK), pemetaan 10 pos kas MI, jurnal saldo awal 1 Juli, penyusutan bulanan, pemakaian ATK, pelunasan utang, setor kas ke bank, piutang SPP + satu koreksi (pembalik). Neraca ketiga unit seimbang (selisih 0); saldo Kas Bendahara MI kini positif.
- Logo/favicon gagal dimuat karena aplikasi berjalan di subpath `/madrasah-terpadu` sedangkan path ditulis absolut `/logo.png`. Kini `asset()` di `app.blade.php` dan situs, dan `branding.logoUrl` selalu berisi URL (fallback `asset('logo.png')`).
- Catatan: `composer check` merah karena 62 galat Larastan lama di controller lain (bukan dari perubahan ini). Tes Accounting+Website 37/37 lulus (jalankan dengan `VIEW_COMPILED_PATH` terpisah bila view cache milik www-data).
- Gerbang (2026-11-29): hasil scan kini tampil sebagai pop-up besar di tengah layar (`ScanResultPopup` di `pages/gate/index.tsx`): berhasil/terlambat/tidak dicatat/gagal, nama, kelas, NIS, jam, tutup otomatis 6 dtk. Sapaan khusus untuk `holiday` dan `outside_hours`. Laporan "gagal scan" ternyata kartu terbaca tetapi hari Minggu = libur.
- **ADR-038 dikerjakan (2026-11-29):** kartu QR stabil (cetak ulang = QR sama), QR + RFID boleh aktif bersamaan, RFID belum terdaftar bisa dihubungkan langsung dari layar Scan Kartu (admin/`students.manage`), pesan "kartu sudah tidak berlaku" vs "belum terdaftar", spanduk + pop-up khusus hari libur. Halaman Cetak Kartu: tombol "Terbitkan QR" diganti "Kartu hilang" (dengan konfirmasi). Kartu yang tercetak sebelum ADR-038 belum punya token terenkripsi, jadi cetak ulang pertama masih mengganti QR (sekali saja). QR di PDF diperbesar dan diberi margin putih karena kamera sering gagal membaca QR 21 mm tanpa margin. Tes: `StudentCardTest`, `GateScanTest`, `GateKioskTest`.
- Diagnosis "selalu gagal scan kamera" (Claude, 2026-11-29): sebelum ADR-038, setiap cetak/unduh PDF kartu memanggil `issueQr` dan mencabut kartu yang sudah tercetak. Migrasi `token_encrypted` sudah jalan di lokal, tes Attendance 28/28 lulus, PHPStan file terkait bersih. Kartu siswa perlu **dicetak ulang sekali**. Ingat juga: hari Minggu = libur, jadi presensi tidak tercatat.
- Kamera gerbang masih gagal (Claude, 2026-11-29): `startQrCameraScanner` kini hanya memakai `qr-scanner`. Jalur `BarcodeDetector` buatan sendiri dibuang karena di Chrome desktop `detect()` gagal diam-diam dan fallback tidak pernah jalan. Ditambah penjaga `busyRef` (seperti kiosk e-absensi) dan cek HTTPS. Bila masih gagal, rencana B: `html5-qrcode` seperti repo e-absensi (memasang paket butuh izin pemilik).
- **Akar masalah kamera gerbang (Claude, 2026-11-29):** CSP tidak punya `worker-src`, jadi worker `blob:` milik `qr-scanner` diblokir diam-diam (kamera menyala, QR tak pernah didekode, tidak ada respons). Ditambah `worker-src 'self' blob:` di `SecurityHeaders`, plus asersi di `SecurityMiddlewareTest`.
