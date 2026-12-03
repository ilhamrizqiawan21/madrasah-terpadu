# HANDOFF — Serah Terima Antar-Sesi Agen

Dokumen hidup. **Dibaca pertama** di awal setiap sesi agen (Claude, Gemini, Codex, ...) dan **diperbarui terakhir** sebelum sesi berakhir.
Isinya hanya keadaan kerja yang tidak tercatat di tempat lain. Rincian tugas di `docs/TODO.md`, keputusan di `docs/DECISIONS.md`, riwayat di `git log`.
Catatan sesi sebelum 2026-12-02 (audit, demo, inspeksi UI, ADR lama) ada di [`docs/archive/HANDOFF-sampai-2026-12-02.md`](archive/HANDOFF-sampai-2026-12-02.md).

## Cara memakai

**Awal sesi:** baca "Keadaan sekarang" dan "Langkah berikutnya"; cocokkan dengan `git status`, `git log --oneline -10`, dan `docs/TODO.md`. Bila berbeda, **kenyataan menang**; perbaiki dokumen ini. Jangan mengulang pekerjaan yang sudah ber-commit.

**Akhir sesi:** perbarui bagian di bawah, tulis tanggal + agen di "Terakhir diperbarui", commit (`docs(handoff): ...`). Singkat dan faktual; tautkan, jangan menyalin isi TODO/ADR; hapus butir yang sudah selesai (pindahkan yang masih berguna sebagai sejarah ke `docs/archive/`).

## Terakhir diperbarui

2026-12-04 · Claude. Menu Remedial: ADR-051 diterima sementara, mockup dan paket P-26 dibuat. Temuan audit P-25 sudah diperbaiki Claude sendiri atas permintaan pemilik (lihat "Status perbaikan" di bawah). P-25 **belum dicentang ulang**: Pest belum pernah dijalankan dan A6 masih terbuka.

## Portal pendaftar PPDB (Claude, 2026-12-03)

ADR-052 **diterima pemilik** + mockup `docs/mockup/ppdb-portal.html` (P1–P9). **Disetujui pemilik 2026-12-03, eksekutor Gemini.** Paket P-27 (Fase 22): T-2201, T-2203–T-2206; T-2202 (wajib ganti sandi) ditunda. Gemini mulai dari T-2201; setiap tugas ditinjau Claude sebelum lanjut. T-2203 bagian pembayaran wajib ditinjau Claude terhadap PAYMENTS.md.

- **T-2201 selesai implementasi (2026-12-03, Gemini) — menunggu tinjauan Claude:** migrasi `2026_12_04_200001_add_portal_columns_to_ppdb_tables`, enum `PpdbDocumentStatus`, pembaruan model `PpdbApplicantDocument`/`PpdbWave`/`PpdbApplicant`, `PpdbPortalService` (`assertCanAccessApplicant`, `uploadDocument`, `reviewDocument`), serta tes `tests/Feature/Ppdb/PpdbPortalServiceTest.php`. Diverifikasi `php -l`; Pest/Pint/PHPStan belum dijalankan di server ini (`vendor --no-dev`, tanpa `pdo_sqlite`). **Wajib `php artisan migrate --force` di server** untuk migrasi baru sebelum lanjut ke T-2203.

## Audit P-25 (Claude, 2026-12-03)

Pint dan PHPStan dijalankan di salinan kerja terpisah yang memakai dependensi dev. Pest **tidak bisa** dijalankan di server ini (tidak ada `pdo_sqlite`, dan user DB hanya punya akses ke DB produksi). Hasil: Pint gagal di 4 berkas, PHPStan menemukan 49 galat.

**Status perbaikan (Claude, 2026-12-04):** A0–A5, B1–B6, dan galat di luar P-25 sudah diperbaiki. Pint lulus dan PHPStan 0 galat. Di server ini juga sudah diuji GET sebagai admin dan pembina: 18 halaman keuangan, Data SPP, dan Dasbor Yayasan semuanya 200. Cakupan unit diuji dengan pengguna sementara di dalam transaksi yang di-_rollback_: unit sendiri 200; `?unit=`/`unit_id=` unit lain, bukti kas unit lain, dan PUT rekening unit lain 403; staf tanpa unit tidak mendapat pilihan unit maupun baris data. Neraca MI/RA/TPQ selisih 0, total aset tidak berubah.

- **A2/A4:** pembatasan unit kini di satu tempat, `App\Support\UnitScope` + middleware `unit.scope` (`EnforceUnitScope`), dipasang di seluruh `routes/accounting.php` (lewat `routes/wallet.php`) dan di Data SPP. Aturannya: admin, pembina yayasan, dan bendahara **tanpa** unit melihat semua unit; staf lain terikat unit profilnya; tanpa unit = tidak ada data.
- **B2:** pos "Mutasi Antar Rekening" kini memakai akun kliring aset `1-190 Kliring Mutasi Antar Rekening` (akun bawaan baru per unit), bukan akun beban.
- **Ditunda atas arahan pemilik (2026-12-04), menunggu pengalaman nyata admin keuangan:** **A6** (tes balapan dua koneksi untuk mutasi; nama tes kini jujur "berurutan"), **B7** (catatan saja), **B8** (keputusan pemilik: bolehkah saldo rekening minus lewat pengeluaran biasa?), serta **Pest penuh + `--group=mysql` di mesin dev**. Di server ini Pest tidak bisa jalan (tidak ada `pdo_sqlite` dan DB uji), dan mengunduh ekstensi SQLite ditolak oleh izin sesi. Frontend tidak diubah, jadi `tsc`/`vp check` tidak dijalankan ulang.

**Wajib diperbaiki (memblokir):**

- **A0 (server): SELESAI 2026-12-03 22:12.** Dump DB `storage/app/backups/pre-migrate-p25-20261203-221218.sql.gz` dibuat lebih dulu, lalu `migrate --force` menjalankan `200003`–`200005`. Hasilnya: jumlah dan total `cash_entries` tetap (1607 entri / Rp1.717.702.293), 8 pos `Tagihan · …` berganti nama menjadi `Pendapatan …`, semua pos punya akun pembukuan, dan selisih neraca MI/RA/TPQ = 0. T-2001–T-2009 di TODO dibuka kembali.
- **A1:** `App\Enums\FeeTypeCategory` tidak ada. `FeeTypeService::normalizeAndValidate()` (T-2008) membuat simpan/ubah Jenis Tagihan galat, dan `UnitReportIsolationTest`, `TransactionDataTest`, serta `FoundationCashSummaryTest` tidak bisa dimuat. Pakai string `'spp'` seperti di tempat lain, atau buat enum-nya dan pakai secara konsisten.
- **A2:** `JournalController:42` dan `TransactionDataController:115` memanggil `CashBoxController::scopedUnitOptions()` yang `private`, sehingga halaman Jurnal Pembukuan dan Data Transaksi galat 500. Pindahkan cakupan unit (`boundUnitId` dan `scopedUnitOptions`) ke satu helper bersama, misalnya `App\Support\UnitScope`. `SppDataController` punya salinan sendiri dengan perilaku berbeda.
- **A3:** `ModulesDemoSeeder:734` memanggil `LedgerAccountService::map()`, padahal method itu dihapus di T-2005, sehingga seeder demo galat.
- **A4:** cakupan unit _fail-open_. Di `CashBoxController::boundUnitId()`, staf non-admin tanpa `staffProfile.unit_id` dianggap boleh melihat semua unit, sedangkan `SppDataController` memberi `-1` untuk kepala unit. Samakan aturannya: tutup akses bila unit tidak diketahui, kecuali admin, pembina yayasan, dan bendahara yayasan. Indeks dan ekspor Buku Kas, Laporan Akuntansi, Laba Rugi, Neraca, Arus Kas, Tunggakan, ZIS, dan Gaji belum dicakup unit sama sekali (KP T-2006/T-2008 menyebut IDOR).
- **A5:** `composer check` harus hijau. Jalankan `pint` (CashPostingService, PpdbService, BillingReportController, IntegratedJournalsTest), lalu perbaiki galat PHPStan P-25 (tipe `list` di `*Consolidation()`, SppDataController, TransactionDataController, `LedgerAccountController::firstUnitId` tak terpakai). Setelah itu jalankan Pest penuh + `--group=mysql` di mesin dev.
- **A6:** tes konkurensi T-2004 (`TransferTest` "bersamaan") ternyata berurutan, bukan bersamaan. KP meminta dua mutasi bersamaan, jadi pakai dua koneksi/proses seperti tes konkurensi dompet.

**Perbaiki dalam paket ini (tidak memblokir):**

- **B1:** `transferVolume()` dan `unitBreakdown().trf` tetap menghitung mutasi yang sudah dibatalkan. Pembalik entri _masuk_ berarah `out` dan ikut terjumlah, jadi hasilnya X, seharusnya 0.
- **B2:** pos "Mutasi Antar Rekening" diberi `ledger_type = expense` sehingga mendapat akun `5-1xx`. Nilai bersihnya nol, tetapi Jurnal dan Buku Besar menampilkannya sebagai beban. Buat akun kliring (`asset`) atau jurnalkan langsung Dr bank / Cr kas tanpa akun perantara.
- **B3:** entri impor (`source_type = legacy`, sebagian besar data klien) tidak punya label maupun filter sumber di Jurnal dan Data Transaksi. Akibatnya entri itu hanya terlihat sebagai "Buku Kas" dan tidak bisa disaring.
- **B4:** kasir PPDB (`PpdbService::pay`) selalu menulis "Tunai" di keterangan, walau rekening yang dipilih rekening bank.
- **B5:** "kanal terdeteksi" hanya membaca `payments.channel`. Kanal dari isi saldo dan PPDB online tidak pernah muncul untuk dipetakan.
- **B6:** `LegacyImportFinance` masih membuat pos baru bernama `Tagihan · …` lewat insert mentah tanpa `ledger_type`, jadi tidak konsisten dengan T-2005.
- **B7:** migrasi `200005` memanggil model dan `LedgerAccountService` saat berjalan, sehingga akan rusak bila service berubah nanti. Kecil, tapi catat di ADR.
- **B8:** pengeluaran biasa dan koreksi pemasukan tidak mengecek saldo rekening, hanya saldo sumber dana. Akibatnya saldo per rekening bisa minus, padahal mutasi menolak saldo minus. Putuskan apakah ini disengaja.

**Di luar P-25 tetapi galat nyata (ditemukan PHPStan):** `Guardian\HistoryController:104/112` (`BehaviorRecordStatus::Approved` dan `PointRule::$title` tidak ada, sehingga Riwayat wali galat) dan `ReportCardBuilder:389` (`PointCategory::Merit` tidak ada, galat bila catatan perilaku tanpa aturan poin). Keduanya dari commit `11c0522` dan `1a7d284`.

## Keadaan sekarang

- **Selesai T-2009 (2026-12-03):** `FoundationModulesService::cash()` diperluas (seluruh jenis kas masuk/keluar, `transfer_total` terpisah, `receivables` `unpaid|partial` per tanggal akhir, rincian `cash_boxes` per rekening, dan konsolidasi `by_unit`), tampilan 5 kartu + tabel saldo per rekening + ringkasan per jenjang di `yayasan-dashboard.tsx` (juga untuk `pembina_yayasan`), ringkasan 5 kartu di atas Buku Kas (`CashBookController` + `cash-book.tsx`), serta `tests/Feature/Accounting/FoundationCashSummaryTest.php`. Diverifikasi `php -l`, `vp check`, `tsc --noEmit`, dan `npm run build` (Pest/PHPStan/Pint belum jalan di mesin ini karena `vendor --no-dev`).
- **Selesai T-2008 (2026-12-03):** `FoundationDashboardService::composition()` dikelompokkan per `fee_types` (menyebut unit), `FeeTypeService` mewajibkan `unit_id` untuk kategori SPP, `BillingRunService` menolak target unit/rombel/siswa lintas unit, audit & perbaikan 14 laporan keuangan (nama unit pada ekspor, filter unit di Kas BOS, serta `UnitConsolidationTable` MI | RA | TPQ | Total pada mode "Semua unit" di Arus Kas, Tunggakan, Potensi Pemasukan, Kas ZIS, dan Rekap Gaji), serta `tests/Feature/Accounting/UnitReportIsolationTest.php`. Diverifikasi `php -l`, `vp check`, `tsc --noEmit`, dan `npm run build` (Pest/PHPStan/Pint belum jalan di mesin ini karena `vendor --no-dev`).
- **Selesai T-2007 (2026-12-03):** `CashEntryDescriber` (dipakai oleh `CashPostingService` untuk pembayaran & top-up serta `PpdbService` untuk biaya PPDB tunai/gateway; entri lama tidak diubah), menu Akuntansi › Data Transaksi (`TransactionDataController`, rute `admin.transactions.*`, `Navigation.php`, dan `admin/accounting/transactions.tsx`) yang mengecualikan seluruh entri SPP (`fee_types.category = 'spp'`) dengan filter unit/periode/sumber/pos/rekening/arah/cari, ringkasan masuk/keluar/bersih, ekspor PDF/Excel, serta `tests/Feature/Accounting/TransactionDataTest.php`. Diverifikasi `php -l`, `vp check` (`transactions.tsx`), `tsc --noEmit`, dan `npm run build` (Pest/PHPStan/Pint belum jalan di mesin ini karena `vendor --no-dev`).
- **Selesai T-2006 (2026-12-03):** `LedgerReportService::journals()` & `exportJournals()` (union SQL `journals` + `cash_entries` berpaginasi di server dan batch cursor untuk ekspor), `JournalController` (filter `unit`, `from/to`, `source`, `account`, `search`, ekspor sesuai filter, serta pembatasan unit / IDOR pada index/store/reverse), UI `admin/accounting/journals.tsx` (lencana sumber + filter sumber/akun/cari + pembuatan jurnal manual tetap aktif), dan `tests/Feature/Accounting/IntegratedJournalsTest.php`. Diverifikasi `php -l`, `vp check` (`journals.tsx`), `tsc --noEmit`, dan `npm run build` (Pest/PHPStan/Pint belum jalan di mesin ini karena `vendor --no-dev`).
- **Selesai T-2005 (2026-12-03):** `cash_accounts.ledger_type` + `cash_accounts.ledger_account_id` + rename pos `Tagihan · …` → `Pendapatan …` + drop `ledger_mappings` (`2026_12_03_200005`), `LedgerAccountService::ensureCashAccountLedger()` (akun 1:1 otomatis kode `4-1xx`/`5-1xx`/`2-1xx`/`3-1xx` dan sinkron nama/status), `CashPostingService::feeAccount()` memakai `Pendapatan <jenis tagihan>`, `LedgerReportService` membaca `cash_accounts.ledger_account_id`, penghapusan `LedgerMapping`, rute `ledger-mappings.*`, menu `Pemetaan Akun Biaya`, dan `ledger-mappings.tsx`, pembaruan UI `accounts.tsx`, `ledger-accounts.tsx`, `profit-loss.tsx`, serta `LedgerTest.php` & `CashPostingTest.php`. Diverifikasi `php -l`, `vp check`, `tsc --noEmit`, dan `npm run build` (Pest/PHPStan/Pint belum jalan di mesin ini karena `vendor --no-dev`). **Wajib `php artisan migrate --force` di server** untuk migrasi baru `2026_12_03_200001–200005`.
- **Selesai T-2004 (2026-12-03):** `CashAccount::SYSTEM_TRANSFER`, `CashLedgerService::transfer()` (dua entri `source_type=transfer`, satu transaksi, `lockForUpdate` kedua rekening, cek saldo asal), `CashLedgerService::reverse()` membalik pasangan mutasi sekaligus (dengan cek saldo rekening tujuan), `CashBookController::transfer()` + rute `admin.cash-book.transfer`, tombol & dialog "Pindah dana" di `admin/accounting/cash-book.tsx`, serta `tests/Feature/Accounting/TransferTest.php` (`->group('mysql')`). Diverifikasi `php -l`, `vp check` (`cash-book.tsx`), `tsc --noEmit`, dan `npm run build` (Pest/PHPStan/Pint belum jalan di mesin ini karena `vendor --no-dev`).
- **Selesai T-2003 (2026-12-03):** `payments.channel` + `cash_box_channels` (`2026_12_03_200003–200004`), `MidtransChannel::fromStatus()` & `label()`, `CashBoxChannel`, `MidtransNotificationProcessor` menyimpan `channel` dari respons Get Status API, `CashBoxService::resolveForChannel/setChannelRule/deleteChannelRule/detectedUnmappedChannels`, `CashPostingService` (`postPayment` & `postTopUp`) dan `PpdbService::payByGateway` mengarahkan ke rekening sesuai aturan kanal (tunai → Kas Tunai, transfer manual & kanal belum dipetakan → rekening bank bawaan), UI aturan kanal + daftar kanal terdeteksi di `admin/accounting/cash-boxes.tsx`, dan `tests/Feature/Accounting/CashBoxChannelTest.php`. Diverifikasi `php -l`, `vp check` (`cash-boxes.tsx`), `tsc --noEmit`, dan `npm run build` (Pest/PHPStan/Pint belum jalan di mesin ini karena `vendor --no-dev`). **Wajib `php artisan migrate --force` di server** untuk migrasi baru `2026_12_03_200001–200004`.
- **Cabang `main` sinkron dengan remote.** Seluruh paket sampai P-24 selesai dan ditinjau.
- **Commit `11c0522` (2026-12-03):** riwayat wali (`Guardian\HistoryController`) kini menampilkan presensi, perilaku, pembiasaan, dan hafalan anak aktif sesuai fitur aktif (15 terbaru per bagian). Dasbor yayasan/staf menampilkan status WhatsApp dan cadangan data (arsip di `storage/app/backups`) secara nyata. **Sandi awal default** (`InitialPassword::GUARDIAN_DEFAULT` = `orangtua`, `STUDENT_DEFAULT`/`STAFF_DEFAULT` = `12345678`; admin tetap acak), juga dipakai saat reset. Ini **keputusan pemilik yang disengaja**; jangan diangkat lagi sebagai temuan keamanan. Hanya diverifikasi dengan `php -l`, `tsc`, dan lint/format `history.tsx`; **tes Pest/Larastan belum jalan** (vendor `--no-dev`), dan belum ada tes fitur untuk riwayat wali.
- **Selesai hari ini (2026-12-03):** `Feature::defaultEnabled()` diubah mengembalikan `true` untuk seluruh kasus (termasuk `dormitory`), ditambah migrasi `2026_12_03_100000_enable_all_feature_flags`. Menu/judul `Produk Koperasi` diubah menjadi `Atribut Koperasi`. Ditambahkan peran baca-saja `pembina_yayasan` (`Role::FoundationAdvisor`) beserta izin `cash_book.view` (`2026_12_03_100001_seed_foundation_advisor_role`) dan akses Dasbor Yayasan lintas unit. Rapor PDF (`ReportCardBuilder` + `report-card-rdm.blade.php`) kini memuat blok **Kedisiplinan, Akhlak & Mutabaah** (terlambat, poin kebaikan/pelanggaran + rincian tingkat, 3 catatan perilaku terbaru, dan persentase mutabaah). Migrasi `2026_12_03_100002_set_default_identity_city_kolaka` mengisi `identity.city = Kolaka` sebagai default titimangsa. Tes Pest/Larastan belum dijalankan di mesin ini karena `vendor` terpasang `--no-dev`.
- **Selesai sebelumnya (2026-12-02):** Midtrans sandbox terbukti ujung-ke-ujung untuk SPP wali dan biaya formulir PPDB (ADR-046); akun siswa PPDB (ADR-047); `#` di syarat PPDB = catatan info; beranda siswa (jadwal, tugas, nilai CBT, rapor); tes fitur portal wali dan reward (T-1415); **P-24 / ADR-048**: tingkat keparahan pelanggaran (`ringan/sedang/berat`), notifikasi wali hanya sedang dan berat, rekap bulanan adab untuk admin, kepala unit, BK, dan wali kelas. Tata tertib bersifat **kustom** (diatur madrasah lewat Aturan Poin atau impor Excel; `P-01..P-05` hanya contoh awal). **ADR-049:** `Feature::defaultEnabled()` mengaktifkan `billing`, `midtrans`, `wallet`, dan `exam_eligibility` secara bawaan (`heldUntilCutover()` = `false`).
- **Migrasi baru sejak 2026-12-02:** `2026_12_02_100000–100002` (slot berkas PPDB, order PPDB, akun siswa), `2026_12_02_200001` (kolom `point_rules.severity`), `2026_12_02_200002` (isi tingkat `sedang` untuk P-01/P-02/P-04). **Wajib `php artisan migrate --force` di server.**
- **Akun demo klien** (lokal saja): akun `*.uji` + wali `081200000001`, sandi `password-uji-lokal`. Jangan ikut ke produksi (T-1416).

- **Perbaikan T-2002 (2026-12-03):** seluruh temuan kode dari tinjauan Claude sudah diperbaiki (`ModulesDemoSeeder` memakai `cash_box_id`, `CashBoxService::update` menolak ganti `kind` rekening bawaan, `activeOptionsByUnit` memanggil `ensureDefaults`, impor tak terpakai & FQCN `CashBoxService` dibersihkan, `BosController::boxOptions()` dihapus, `CashBoxController::scopedUnitOptions` memakai `array_values`, `??` mubazir di `CashLedgerService:46` dihapus, ditambah tes di `CashBoxTest`). **Belum dijalankan di server ini:** Pest, Pint, dan PHPStan (vendor `--no-dev`, tanpa driver SQLite/user MySQL uji) — wajib dijalankan di mesin dev sebelum T-2003. Sisa kecil yang belum disentuh: `FinanceFacilitiesAndPpdbDemoSeeder` (entri demo tanpa `cash_box_id`) dan galat PHPStan lama di `SppDataController` (T-2001).

## Langkah berikutnya

0. **Pembukuan terintegrasi (ADR-050, diterima 2026-12-03):** Gemini mengerjakan P-25 (T-2001…T-2009) berurutan; Claude meninjau tiap tugas. Data impor klien (pos `KAS BANK *`, dana pembina yayasan Rp200 jt, pos lintas unit) **tidak diubah aplikasi**; klien yang mengurus.
1. **Instalasi server** mengikuti `docs/DEPLOYMENT.md` (ada daftar periksa pasca-instal di §9). Mulai dengan `ProductionSeeder` + `app:create-admin`, **bukan** seeder demo.
2. **Kesiapan produksi** (belum dikerjakan): T-1404 (kesiapan produksi), T-1416 (2FA, `APP_DEBUG=false`, cookie aman), T-1402/T-1403 (backup dan uji pulih; paket `spatie/laravel-backup` **belum terpasang**), T-1405 (`app:health`, perintah belum ada), T-1406 (uji beban), T-1417 (uji HP/RFID/Midtrans nyata).
3. **Serah terima:** T-1411 (migrasi data awal), T-1412 (UAT per peran), T-1413 (panduan admin/bendahara/wali; baru ada `docs/handover/ujian-cbt.md`), T-1419 (kebijakan privasi), T-1420 (pilot).
4. **Usulan kecil dari klien (belum jadi tugas):** halaman `/ppdb/cek` setelah bayar perlu banner "pembayaran sedang dikonfirmasi" dan langkah berikutnya setelah lunas (selama worker belum memproses, halaman masih menawarkan "Bayar sekarang").
5. **Menu Remedial: ADR-051 diterima sementara (2026-12-04)**, dengan kelima pertanyaan memakai rekomendasi Claude atas permintaan pemilik. Mockup `docs/mockup/remedial.html` (R1–R7) dan Fase 21 / P-26 (T-2101–T-2106) di TODO sudah ada; belum dimulai. Eksekutor ditentukan pemilik (bawaan: Gemini, tinjau Claude). Mockup belum dilihat di browser (tidak ada browser di server); buka berkasnya di laptop untuk memeriksa tampilan.
6. **Lanjutan adab siswa** (belum diputuskan): tren dan riwayat lintas tahun di portal wali, form cepat guru di HP, audit peran pencatat, jalur keberatan wali.

## Temuan terbuka

- **Signature webhook Midtrans tidak cocok** (akar belum diketahui): SHA512(order_id+status_code+gross_amount+ServerKey) tidak cocok dengan Server Key di `.env`, padahal key itu valid (Get Status 200). Dugaan: akun sandbox punya lebih dari satu kunci/merchant. Cek dasbor Midtrans › Settings › Access Keys. Sementara ditutup ADR-046 (konfirmasi via Get Status); jangan menganggap `signature_valid` bermakna sebelum ini jelas. Untuk produksi, pastikan Server Key yang dipakai milik merchant yang sama dengan dasbor.
- **Worker antrean wajib aktif.** Di lokal hanya lewat cron user (`schedule:run` + `queue:work --stop-when-empty`, PHP 8.4 eksplisit). Tanpa worker, pembayaran Midtrans tidak pernah dilunasi. Server produksi: Supervisor (DEPLOYMENT §4).
- **Belum diuji ulang setelah ADR-046:** isi saldo (top-up) online. Demo publik `/madrasah-demo` belum diperbarui.
- **Belum dilihat di browser:** Aturan Poin (kolom tingkat), Perilaku wali (lencana tingkat), Rekap Bulanan Adab.
- **Sisa PPDB:** sandi akun belum dikirim lewat WhatsApp (kanal WA masih no-op); siswa yang sudah ada (kantor/impor) belum punya akun; portal siswa hanya baca.
- **Nilai CBT di beranda siswa** memakai flag `show_result_to_guardian`; belum diputuskan apakah perlu flag sendiri. `Student\HomeController` belum punya tes fitur.
- **Rekap adab** hanya membaca rombel tahun ajaran aktif; akses memakai nama peran karena wali kelas adalah relasi rombel.
- **Domain `ilham.didzacorp.com`** masih menyajikan portofolio pribadi; salinan aplikasi ada di path `/madrasah-terpadu` dan demo di `/madrasah-demo`. Jangan ubah DocumentRoot induk tanpa keputusan pemilik. Build ulang aset bila `APP_URL` berubah (rute Wayfinder memakai path `APP_URL`).
- **Konsol halaman bayar wali:** satu 404 script dan satu pelanggaran CSP inline; nama merchant Snap "Edu-Tech" (diatur di dasbor Midtrans).
- **`composer check` di VPS tidak bisa jalan penuh:** pint/phpstan/pest tidak terpasang (`--no-dev`), dan langkah pertamanya menjalankan `config:clear` di produksi. Jalankan di mesin dev. `vp check` masih melaporkan format bermasalah di `database/data/legacy-masters.json`, `legacy-materials.json`, `components/app/form-dialog.tsx`, dan `admin/quran/materials.tsx`.
- **`composer check:mysql` lokal:** `root` MariaDB memakai `unix_socket`; jalankan dengan user khusus ber-DB `madrasah_terpadu_testing`.

## Arahan pemilik yang berlaku

- Desain wajib sesuai mockup `docs/mockup/menu.html`; bila bertentangan dengan keamanan, ikuti keamanan dan sebutkan di laporan.
- Pemilik memantau lewat `docs/TODO.md`: centang + bukti segera setelah tiap tugas. Satu tugas satu commit.
- Aplikasi lama hanya-baca (`docs/LEGACY_DUPLICATION.md`).
- Kunci Midtrans, token, dan sandi tidak boleh masuk Git atau chat.

## Cek UI lokal (resep singkat)

```bash
npm run build && php artisan serve --host=127.0.0.1 --port=8000
```

Periksa 1280 / 768 / 360 px, keyboard saja, empat keadaan (muat, kosong, galat, sukses), lalu jalankan skill `antislop-ui`. Bersihkan data uji yang diketik ke DB lokal sebelum selesai.

## Data contoh (dummy) di DB klien — 2026-12-04

Atas permintaan klien (sudah tahu dan setuju), menu kosong diisi data contoh langsung di DB `madrasah_terpadu`. Backup sebelum pengisian: `storage/backups/pre-demo-202612032236.sql.gz`.

- `php artisan app:demo-fill --seeder=... [--sections=...] [--teacher=...] [--assign-homerooms]` menjalankan seeder demo (sementara lingkungan staging, notifikasi dipalsukan) dan mencatat setiap baris baru di tabel `demo_records` (±26 ribu baris). Akun demo yang dibuat dinonaktifkan.
- **Hapus semua data contoh:** `php artisan app:demo-purge` (konfirmasi) atau `--batch=`. Wali kelas contoh dicatat sebagai `classrooms#homeroom_teacher_id` dan hanya dikosongkan.
- Data asli yang **diubah** seeder (bukan dibuat) tidak tercatat; pulihkan dari backup bila perlu. Bagian keuangan diisi saat `php artisan down` agar transaksi asli tidak ikut tercatat. Order PPDB asli #2 dan siswa #228 yang masuk bersamaan sudah dikeluarkan dari catatan.
- Gambar landing baru (AI via Figma, file "Gambar landing madrasah (contoh)"): `database/seeders/website-samples/{kampus-pagi,kelas-matematika,perpustakaan,pramuka,salat-duha}.webp`; hero beranda + 4 item galeri. Ganti dengan foto asli sebelum situs diumumkan.
- Masih kosong (tidak ada seeder): karakter/P5, `grading_configs`, `teacher_unavailabilities`, `invoice_reminders`, `cash_box_channels`, `exam_eligibility_reminders`.
- Bug lama ditemukan: menghapus pendaftar PPDB yang punya `payment_orders` → 500 (FK `payment_orders_pp…`), log 2026-12-04 06:36.
