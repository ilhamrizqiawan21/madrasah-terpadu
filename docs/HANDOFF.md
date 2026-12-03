# HANDOFF — Serah Terima Antar-Sesi Agen

Dokumen hidup. **Dibaca pertama** di awal setiap sesi agen (Claude, Gemini, Codex, ...) dan **diperbarui terakhir** sebelum sesi berakhir.
Isinya hanya keadaan kerja yang tidak tercatat di tempat lain. Rincian tugas di `docs/TODO.md`, keputusan di `docs/DECISIONS.md`, riwayat di `git log`.
Catatan sesi sebelum 2026-12-02 (audit, demo, inspeksi UI, ADR lama) ada di [`docs/archive/HANDOFF-sampai-2026-12-02.md`](archive/HANDOFF-sampai-2026-12-02.md).

## Cara memakai

**Awal sesi:** baca "Keadaan sekarang" dan "Langkah berikutnya"; cocokkan dengan `git status`, `git log --oneline -10`, dan `docs/TODO.md`. Bila berbeda, **kenyataan menang**; perbaiki dokumen ini. Jangan mengulang pekerjaan yang sudah ber-commit.

**Akhir sesi:** perbarui bagian di bawah, tulis tanggal + agen di "Terakhir diperbarui", commit (`docs(handoff): ...`). Singkat dan faktual; tautkan, jangan menyalin isi TODO/ADR; hapus butir yang sudah selesai (pindahkan yang masih berguna sebagai sejarah ke `docs/archive/`).

## Terakhir diperbarui

2026-12-03 · Gemini. T-2007 (Data Transaksi selain SPP + keterangan baku) selesai; menunggu eksekusi Pest/Pint/PHPStan di mesin dev (server ini memakai `vendor --no-dev`). Berikutnya: T-2008 (Laporan per jenjang).

## Keadaan sekarang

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
5. **Daftar tunggu: menu Remedial** (permintaan pemilik 2026-12-03; belum ada di aplikasi lama maupun di sini). Bentuk belum diputuskan: remedial nilai rapor di bawah KKTP, ujian remedial lewat CBT, atau keduanya + jadwal untuk wali. Dasar yang sudah ada: KKTP per mapel, nilai sumatif per TP/STS/SAS (E-Rapor RDM), CBT. Jalur akademik = Gemini; Claude menulis usulan ADR saat diangkat.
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
