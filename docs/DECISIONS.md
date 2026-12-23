# DECISIONS — Catatan Keputusan Arsitektur (ADR)

Status: **Diterima** (mengikat, jangan dibalik tanpa ADR baru dari pemilik) · **Usulan** (menunggu keputusan) · **Ditolak**.
Agen yang menemukan kebutuhan keputusan baru menulis di bagian _Usulan_ lalu berhenti (AI_RULES §9).

## ADR-086 — Laporan Arus Kas menurut aktivitas operasi, investasi, dan pendanaan (Permintaan klien 2026-12-23)

**Status:** format diminta klien lewat contoh Excel berisi lembar MI, RA, dan TPQ yang diteruskan pemilik 2026-12-23. Akun yang tidak ada di contoh (Inventaris MI) dikelompokkan Claude ke investasi, menunggu konfirmasi klien.

**Keputusan:**

1. Susunan: A operasi (penerimaan, pengeluaran, kas neto), B investasi, C pendanaan, D kenaikan/penurunan kas beserta saldo awal dan akhir. Sama di layar, PDF, dan Excel; pengeluaran ditulis dalam kurung. Bawaan periode menjadi "Tahun ini".
2. Buku Kas dan jurnal manual pada akun yang sama menjadi satu baris. Urutan mengikuti contoh: belanja BOS pertama, lain-lain di akhir, lalu piutang; selebihnya menurut kode akun. Akun tanpa mutasi tidak ditampilkan.
3. Beban bernama "pembangunan"/"peralatan" dan pembelian aset masuk investasi. Kewajiban dan ekuitas masuk pendanaan. Akun aset bernama "piutang"/"pinjaman" masuk pengeluaran operasi sesuai contoh klien. Titipan sistem (saldo kantin, ZIS) dan lainnya masuk operasi.
4. Uang kembali atas beban mengurangi beban itu, bukan menjadi penerimaan.
5. Tanda tangan: kepala unit dan bendahara; "Semua unit" memakai Ketua Yayasan.

**Dampak:** saldo akhir tidak berubah dan tetap sama dengan Neraca (ADR-084).

## ADR-085 — Laporan Laba Rugi bernama Laporan Penghasilan Komprehensif (Diterima 2026-12-23; permintaan klien)

**Status:** Diterima, permintaan klien yang diteruskan pemilik 2026-12-23: yayasan adalah usaha nirlaba.

**Keputusan:** nama "Laporan Laba Rugi" menjadi "Laporan Penghasilan Komprehensif" di menu, judul halaman, breadcrumb, serta judul dan nama berkas ekspor PDF/Excel. Perhitungan, izin akses, dan alamat halaman (`/admin/akuntansi/laba-rugi`) tidak berubah. ADR lama tetap memakai nama lama.

**Belum diputuskan:** label "Laba bersih"/"Rugi bersih" di laporan ini dan "Laba (rugi) berjalan" di Neraca tidak termasuk permintaan, jadi tetap.

## ADR-084 — Saldo kas = Buku Kas + jurnal manual (Diterima pemilik 2026-12-23; klien: saldo beranda Rp500 jt, seharusnya ±Rp300 jt; usulan Claude)

**Status:** Diterima pemilik 2026-12-23 ("oke perbaiki dengan hati2"). Melaksanakan ADR-050 butir 9 ("semua jenis transaksi") untuk jurnal manual; ADR-037 (sumber jurnal) tidak berubah. Tanpa migrasi dan tanpa mengubah data.

**Konteks:** klien mencatat biaya, pembelian aset, piutang antar unit, dan pinjaman lewat Jurnal Pembukuan. Beranda, Buku Kas, Rekening Kas, dan Laporan Arus Kas hanya menjumlahkan `cash_entries`, sehingga saldo berbeda dari Neraca (selisih Rp192.772.931 per 2026-12-23).

**Keputusan:**

1. Jurnal manual yang mendebit/mengkredit akun rekening kas (`cash_boxes.ledger_account_id`) dihitung sebagai arus kas lewat satu layanan, `ManualJournalCashService`. Dipakai beranda yayasan, Buku Kas Umum (baris, saldo berjalan, ekspor), Rekening Kas, pengaman saldo Pindah Dana, dan Laporan Arus Kas.
2. Kelompok ditentukan akun lawan: beban/pendapatan → biaya operasional/pemasukan lain (atau gaji, BOS, ZIS, tagihan bila akunnya terkait pos sistem); kewajiban → pinjaman diterima/pembayaran hutang; aset → pembelian aset, atau piutang bila nama akunnya memuat "piutang"/"pinjaman"; ekuitas → modal & saldo awal.
3. Jurnal pembalik mengurangi arus jurnal asalnya. Perpindahan antar rekening adalah mutasi. Jurnal campuran hanya menghitung uang yang bergerak di rekening.
4. Jurnal bertanggal masa depan belum dihitung, dan tanggal masa depan ditolak saat mencatat atau mengedit jurnal. Pembalik untuk jurnal lama bertanggal masa depan memakai tanggal jurnal itu, agar keduanya saling meniadakan.
5. Rata-rata pengeluaran bulanan (ketahanan kas) tidak memasukkan pembelian aset, piutang, dan pembayaran hutang dari jurnal.
6. Rekening yang sudah dipakai jurnal tidak bisa dihapus.

**Batas:** saldo per sumber dana, laporan BOS, dan laporan ZIS tetap dari Buku Kas saja karena jurnal manual tidak menyebut sumber dana.

## ADR-083 — Tombol Hapus untuk data master: hapus bila belum dipakai, nonaktifkan bila sudah dipakai (Diterima pemilik 2026-12-16; permintaan klien "fitur hapus belum dimunculkan" di Aturan Poin, lalu sisir menu lain; usulan Claude)

**Status:** Diterima pemilik 2026-12-16 ("oke tambahkan semuanya", "yang anda usulkan"). Mengubah KP T-901 ("nonaktifkan bukan hapus") menjadi pola yang sudah dipakai Jenis Tagihan (T-601), Tahun Ajaran (T-203), Pos Akun (ADR-030), dan Materi Hafalan.

### Konteks

Sisir rute 2026-12-16: sepuluh menu data master punya tambah/ubah tetapi tidak punya Hapus, sehingga salah ketik atau data uji tidak bisa dibuang. PIB bahkan tidak punya Ubah. Catatan transaksi (perilaku, kas, jurnal, ZIS, kasir, dompet) sengaja dikoreksi lewat void/reverse/batalkan dan **tidak** termasuk ADR ini. Unit (MI/RA/TPQ) tetap tanpa Hapus. Diskon siswa (keuangan) tetap nonaktifkan saja, mengikuti keputusan yang ada.

### Keputusan

1. **Aturan umum.** Tombol **Hapus** muncul di menu aksi baris. Server menolak bila data sudah dipakai; pesan menyebut alasannya dan menyarankan **Nonaktifkan** (atau ubah status). Penjaga ada di Service + Policy (`delete`, izin sama dengan izin kelola menu itu), bukan hanya disembunyikan di UI. Hapus permanen (bukan soft delete), konfirmasi dialog, tercatat di audit (`<entitas>.deleted`, berisi kode/nama). Baris yang sudah dipakai: tombol tetap tampil tetapi nonaktif dengan alasan terbaca (tooltip + aria), sama dengan pola T-2403.
2. **Jangan andalkan FK.** Beberapa tabel anak memakai `cascadeOnDelete` (rombel, mapel, dimensi karakter, periode ujian, bab PIB), jadi pemeriksaan "sudah dipakai" wajib eksplisit di Service sebelum `delete()`, dalam transaksi dengan kunci baris.
3. **Arti "sudah dipakai" per menu:**

| Menu              | Boleh dihapus bila                                                                                                                                     |
| ----------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Aturan Poin       | belum ada `behavior_records` / `point_entries` yang menautkannya, dan bukan aturan sistem prestasi `PRS-*` (dipakai otomatis oleh Prestasi Siswa)      |
| PIB: materi       | belum ada `pib_scores`                                                                                                                                 |
| PIB: subbab / bab | tidak ada materi di bawahnya yang punya nilai; materi/subbab kosong ikut terhapus (cascade yang sudah ada)                                             |
| Rombel            | tidak ada enrollment, penugasan mengajar, jadwal/JP, tugas, nilai (sumatif, tes, karakter, rapor), kunci rapor, catatan wali kelas, atau sesi mengajar |
| Mapel             | tidak ada penugasan mengajar, jadwal, ujian CBT, tugas, tujuan pembelajaran, atau sesi mengajar                                                        |
| Periode Ujian     | belum pernah diaktifkan (status draf) dan belum ada dispensasi/override kelayakan                                                                      |
| Dimensi Karakter  | belum ada `character_assessments` / `character_reviews` / profil yang memakainya; komponennya ikut terhapus                                            |
| Target Hafalan    | selalu boleh (tidak ada tabel yang menautkan; capaian siswa dihitung dari setoran, bukan dari target)                                                  |
| Penawaran Hadiah  | belum ada penukaran (`reward_redemptions`) atau voucher kantin yang menautkannya                                                                       |
| Ambang Disiplin   | belum ada tindak lanjut (`discipline_followups`) yang menautkannya                                                                                     |
| Sesi Seleksi PPDB | belum ada pendaftar yang ditempatkan (`ppdb_applicants.selection_session_id`)                                                                          |

4. **PIB ditambah Ubah** (nama bab/subbab/materi, urutan bila ada) sekalian, karena tanpa Ubah salah ketik tidak bisa diperbaiki.
5. Catatan harian tanpa pembatalan (setoran hafalan, catatan kebersihan kelas) **di luar** ADR ini; alur koreksinya diperiksa terpisah.

**Catatan pelaksanaan 2026-12-16 (Claude):** baris **Sesi Seleksi PPDB gugur**. Sejak ADR-057/058 sesi dibuat otomatis per jam wawancara saat pendaftar memilih jadwal, dan tidak ada layar daftar sesi untuk panitia, jadi tidak ada tempat untuk tombol Hapus. Sesi kosong tidak tampil di mana pun dan tidak mengurangi kuota. Periode Ujian juga ditolak bila sudah ditautkan ujian CBT (`exams.exam_period_id`, tanpa FK). Penawaran Hadiah: penanda pemberitahuan `reward_offer_notices` ikut terhapus.

### Dampak

Tanpa migrasi dan tanpa izin baru. Rute `DELETE` baru per menu di berkas rute yang sudah ada. Tes per menu: hapus data belum dipakai berhasil + audit; data dipakai ditolak (422) dan tidak ada baris anak yang hilang; pengguna tanpa izin 403; lintas unit (UnitScope) ditolak. UI mengikuti mockup menu terkait dan diverifikasi antislop-ui + Playwright 360/1280.

## ADR-082 — Beranda guru berisi keputusan harian guru, dan panel rombel disembunyikan bila tidak berlaku (Usulan Claude 2026-12-10; pemilik: "dashboard guru masih jelek, hanya ujian saja"; periksa juga beranda kepala unit, bendahara, ketua yayasan)

**Status:** Usulan, dieksekusi di cabang `wip/dashboard-guru`. Mengikuti DESIGN §Beranda staf (disusun dari keputusan, bukan kartu statistik). Tanpa migrasi.

### Keputusan

1. Prop baru `teacher` (hanya peran Guru; `TeacherDashboardService`) dengan tiga blok: **Mengajar hari ini** (JP dari jadwal guru + JP pengganti, JP yang diserahkan ke pengganti tidak tampil, penanda "Sedang berlangsung/Berikutnya"), **Tugas perlu dinilai** (kiriman terkumpul belum bernilai per tugas, tautan ke halaman pengumpulan; blok null bila fitur Tugas mati), **Nilai rapor STS/SAS-SAT** (mapel-kelas yang belum dikirim + jumlah siswa belum bernilai; jenis rapor: STS di paruh pertama tahun ajaran, selebihnya SAS/SAT; null bila fitur Rapor mati atau tanpa izin input nilai).
2. Tiga angka pita sapaan untuk guru (tanpa izin kelola siswa) diganti angka kerja: JP hari ini, perlu dinilai, belum dikirim rapor. Pengelola data induk tetap melihat angka siswa/rombel.
3. Panel **Perlu tindakan** (butir yang sama dengan lonceng topbar, hanya yang > 0) tampil di badan beranda semua peran staf selain dasbor yayasan, agar keputusan terbaca tanpa membuka lonceng.
4. **Presensi dan izin rombel disembunyikan** bagi pengguna yang hanya-wali-kelas tetapi tidak mewalikan rombel aktif (ketua yayasan, bendahara, guru biasa) alih-alih tampil kosong ("Anda belum tercatat sebagai wali kelas…").
5. **Guru BK** mendapat butir perhatian "tindak lanjut konseling jatuh tempo" (miliknya sendiri; admin/kepala unit melihat seluruh unit). Petugas gerbang dan kasir kantin memakai layar kiosk sendiri, bukan beranda staf.
6. Ujian, presensi rombel perwalian, dan izin tetap dari `StaffDashboardService`. Beranda kepala unit, bendahara, dan ketua yayasan diperiksa lewat tangkapan layar 1280/390 tanpa luapan horizontal; tidak ada perubahan selain butir 3-4.

## ADR-081 — Nilai tugas e-learning menjadi sumatif e-rapor, berdampingan dengan nilai manual (Usulan Claude 2026-12-10; klien: tugas otomatis dihitung sumatif, ditambah nilai manual tanpa mengesampingkan tugas; pemilik memerintahkan eksekusi)

**Status:** Usulan, dieksekusi di cabang `wip/nilai-tugas`. **Melengkapi** ADR-043 dan ADR-080. Sebelumnya tugas **tidak** terhubung ke rapor sama sekali (hanya ujian CBT yang menyalin skor ke nilai tes STS/SAS).

### Keputusan

1. Tugas punya pilihan **Hitung ke nilai rapor (sumatif)** (`assignments.count_in_report`). Bawaan kotak **menyala** untuk tugas baru di formulir; **tugas lama tetap tidak dihitung** (bawaan kolom `false`) supaya rapor yang sudah dikerjakan tidak berubah sendiri. Guru bisa menyalakannya per tugas; nilai yang sudah ada langsung disalin.
2. **Satu tugas = satu SUM** pada penugasan mengajar yang cocok (mapel + rombel + tahun ajaran aktif rombel). SUM dibuat saat nilai pertama masuk (bukan saat tugas dibuat), ringkasannya = judul tugas, KKTP = KKTP penugasan, ikut STS bila nilai STS belum dikirim. Tautan di `assignments.report_scope_id`.
3. **Nilai kosong tetap kosong**, bukan 0: hanya siswa yang dinilai guru yang punya nilai di SUM itu. Menilai ulang memperbarui SUM; mengganti judul memperbarui ringkasan. Siswa di luar rombel aktif diabaikan.
4. **Nilai manual berdampingan:** SUM manual, SUM dari impor RDM (ADR-080), dan SUM dari tugas semuanya masuk rata-rata sumatif dengan rumus dan bobot yang sama; tidak ada yang mengesampingkan yang lain.
5. **SUM dari tugas hanya-baca di halaman Sumatif** (penanda "Dari tugas"); mengubah nilainya lewat penilaian tugas. Server menolak penyimpanan manual ke SUM itu; impor RDM melewatinya dengan catatan.
6. **Pengaman:** bila nilai rapor mapel itu sudah dikirim (atau SUM ikut STS yang sudah dikirim), nilai tugas tidak menyentuh rapor dan guru diberi peringatan. Bila mapel belum punya penugasan mengajar di rombel itu, nilai tugas tersimpan tetapi rapor tidak berubah, dengan peringatan.
7. **Mematikan hitungan** menghapus SUM-nya (nomor SUM sesudahnya dirapatkan) selama belum terkirim; bila sudah terkirim, SUM tetap ada sebagai SUM biasa. Menghapus SUM dari halaman Sumatif mematikan hitungan tugasnya. Menghapus tugas membiarkan SUM-nya sebagai SUM biasa (riwayat nilai tidak hilang).
8. Audit `grades.task_synced` (jumlah sel yang disalin).

### Dampak

Satu migrasi aditif `2026_12_10_000002` (dua kolom pada `assignments`; kode lama tidak terganggu, jalankan sebelum kode digabung). Tanpa izin baru. CBT tidak berubah (tetap ke nilai tes). Kelas 1–3 yang tidak memakai tugas digital tetap memakai input manual atau impor RDM.

## ADR-080 — Impor nilai dari berkas template RDM yang sudah diisi (Usulan Claude 2026-12-10; klien ingin nilai e-rapor dan RDM sinkron, pemilik memerintahkan eksekusi)

**Status:** Usulan, dieksekusi di cabang `wip/impor-rdm`. **Melengkapi** ADR-043 (ekspor ke RDM sudah ada; kini arah sebaliknya).

### Konteks

Guru mengisi nilai di template RDM (`Template Nilai Sumatif`, sheet `SUM 1…n`; `Template STS/SAS`, sheet `STS 1`/`SAS 1`/`SAT 1`) dan klien ingin nilai yang sama langsung masuk e-rapor, termasuk kelas yang belum punya nilai. Tata letak diverifikasi dari dua berkas contoh RDM asli (2026-12-10): judul baris 1, `Kelas/Mapel:` di E2, Materi baris 3 (B3), KKTP baris 5 (hanya sumatif), header baris 6, data mulai baris 7, kolom No | ID Siswa (token, tersembunyi) | NIS | Nisn | Nama | Nilai. Ini sama dengan `config/rdm.php`, jadi ekspor tidak berubah.

### Keputusan

1. Tombol **Impor dari RDM** di Penilaian Rapor (guru penugasan yang berhak mengubah nilai; ditolak setelah nilai dikirim). Satu berkas dibaca semua sheet-nya: `SUM n` sebagai sumatif, `STS` sebagai tes tengah semester, `SAS`/`SAT` sebagai tes akhir; sheet lain dilewati dengan catatan.
2. **Siswa dicocokkan lewat NISN, cadangan NIS** (hanya angka, nol di depan diabaikan karena Excel sering membuangnya). Token ID RDM tidak dipakai. Label `Kelas/Mapel` yang berbeda dari penugasan hanya menjadi peringatan; pengaman utamanya: bila lebih dari 20% baris tidak cocok atau salah angka, seluruh berkas ditolak.
3. **Sel Nilai kosong tidak menghapus** nilai yang sudah ada. Sheet tanpa nilai dilewati.
4. `SUM n` yang sudah ada diperbarui nilainya (ringkasan dan KKTP dibiarkan); `SUM n` yang belum ada dibuat dengan ringkasan dari sel Materi (bawaan "Sumatif n (impor RDM)"), KKTP dari sel KKTP (bawaan KKTP penugasan), dan ikut STS bila impor dilakukan dari tab STS.
5. **Periksa dulu, baru simpan:** unggahan pertama menjalankan seluruh proses di dalam transaksi lalu membatalkannya dan menampilkan ringkasan per sheet; unggahan kedua menyimpan. Penyimpanan lewat `GradeEntryService`, sehingga aturan kirim/kunci dan audit (`grades.saved`) tetap berlaku.

### Dampak

Tanpa migrasi dan tanpa izin baru. Rute `POST /e-learning/penilaian-rapor/{assignment}/impor-rdm` (`admin.report-grades.rdm.import`). Nilai tugas e-learning tetap **tidak** masuk sumatif (butir B, belum diputuskan).

## ADR-079 — Pindah unit jurnal manual lewat balik-dan-catat-ulang (Usulan Claude 2026-12-10; klien salah memilih unit saat menjurnal, pemilik menyetujui Opsi 2 dan memerintahkan eksekusi)

**Status:** Usulan, dieksekusi di cabang `wip/pindah-unit-jurnal`. **Melengkapi** ADR-037 dan ADR-078; jurnal tetap append-only. Permintaan "hapus jurnal tanpa jurnal pembalik" **ditolak**: jurnal akuntansi tidak punya soft delete karena menghapus baris mengubah saldo laporan tanpa jejak.

### Keputusan

1. Jurnal manual yang belum dikoreksi punya tombol **Pindah unit** (hanya pengguna tanpa ikatan unit: admin dan bendahara yayasan). Pengguna terikat satu unit ditolak (403).
2. Satu transaksi: jurnal asal dibalik di unit asal (alasan `Pindah unit: <alasan>`), lalu jurnal baru dicatat di unit tujuan dengan **tanggal, keterangan, nominal, dan memo yang sama**. Alasan wajib; audit `journal.moved_unit` menautkan jurnal asal, pembalik, unit asal, dan unit tujuan.
3. Akun dipadankan ke unit tujuan: kunci sistem yang sama (kas, ekuitas, dst.), atau kode + jenis yang sama untuk akun buatan sendiri. Akun unit tujuan harus aktif. Bila ada akun tanpa padanan, **seluruh pemindahan ditolak** dengan daftar akunnya; tidak ada pemindahan sebagian.
4. Jurnal pembalik dan jurnal yang sudah dikoreksi tidak bisa dipindah. Jurnal turunan Buku Kas tidak bisa dipindah di sini (koreksi lewat Buku Kas).

### Dampak

Tanpa migrasi dan tanpa izin baru. Rute `POST /admin/akuntansi/jurnal/{journal}/pindah-unit` (`admin.journals.move-unit`). Saldo unit asal kembali seperti sebelum jurnal; saldo unit tujuan bertambah pada tanggal jurnal asli.

## ADR-078 — Edit jurnal manual lewat balik-dan-ganti (Usulan Claude 2026-12-10; klien meminta edit akun dan angka jurnal, pemilik memilih Opsi A dan memerintahkan eksekusi)

**Status:** Usulan, dieksekusi di cabang `wip/edit-jurnal`. **Melengkapi** ADR-037 (jurnal tetap append-only), tidak membaliknya.

### Keputusan

1. Jurnal manual yang belum dikoreksi punya tombol **Edit** (tanggal, keterangan, akun, debit/kredit, memo). Aturan sama dengan jurnal baru: minimal dua baris, seimbang, akun aktif milik unit.
2. Di balik layar, satu transaksi: jurnal lama **dibalik** (jurnal pembalik, alasan `Diedit: <alasan>`) lalu jurnal baru dicatat. Tidak ada baris yang diubah atau dihapus; alasan perubahan wajib; audit `journal.amended` menautkan jurnal lama, pembalik, dan alasan.
3. Jurnal pembalik dan jurnal yang sudah dikoreksi atau diedit tidak bisa diedit lagi (jurnal hasil edit bisa). Cakupan unit sama dengan koreksi (`UnitScope`).
4. Jurnal turunan Buku Kas **tidak** bisa diedit di sini; dikoreksi lewat Buku Kas (entri pembalik).

### Dampak

Tanpa migrasi dan tanpa izin baru. Rute `PUT /admin/akuntansi/jurnal/{journal}` (`admin.journals.update`).

## ADR-077 — Penggajian tahap 2: draf mengikuti master, tarif JP menurut aturan, JP presensi otomatis dari jadwal (Usulan Claude 2026-12-10; pemilik menyetujui dan memerintahkan eksekusi)

**Status:** Usulan, dieksekusi di cabang `wip/otomatis-gaji` (bertumpuk di atas ADR-076). **Mengubah** satu aturan ADR-074: JP yang tidak dicatat kini **dibayar** pada dasar presensi (default hadir, koreksi oleh admin), bukan tidak dibayar.

### Keputusan

1. **Draf mengikuti master:** setiap perubahan Master Tunjangan (jenis, penugasan, ceklis jabatan) dan Master Tarif JP (simpan, hapus, terapkan) memicu `PayrollMasterChanged`; pendengarnya menyegarkan rincian tunjangan semua draf bulan ini dan mengisi tarif draf yang masih Rp 0. Slip dibayar atau dibatalkan tidak pernah berubah. "Terapkan ke pegawai" juga menimpa tarif draf pegawai itu. Tombol "Siapkan gaji" tetap ada untuk jadwal dan JP.
2. **Tarif JP menurut aturan:** kolom baru `jp_rates.employment_status` (kosong = semua status). Tarif berlaku otomatis: tarif di profil pegawai (bila > 0) didahulukan; selain itu master aktif yang cocok unit dan status, yang paling spesifik menang (unit bernilai 2, status bernilai 1; seri: terbaru). Guru baru langsung bertarif tanpa "Terapkan" manual.
3. **JP presensi otomatis:** `TeachingSessionService::autoRecord` mencatat hadir untuk setiap JP terjadwal pada hari sekolah yang sudah lewat (kemarin ke belakang) dalam rentang tahun ajaran aktif, melewati hari libur sekolah (`school_holidays.is_day_off`, per unit atau semua unit), tidak menyentuh JP yang sudah punya catatan (absen, pengganti, dilepas), dan idempoten (`insertOrIgnore` pada kunci unik). Dipanggil lazy setiap kali honor presensi dihitung, dan harian lewat `teaching-sessions:auto-record` (01:30 Makassar). Admin atau guru mengoreksi JP yang tidak diajar; catatan otomatis ditandai "Otomatis dari jadwal".
4. Dasar honor bawaan tetap `schedule`; admin boleh memilih presensi kapan saja.

### Dampak

Satu migrasi aditif (`2026_12_10_000001`, kolom nullable). Tanpa izin baru. Tarif yang sudah terlanjur disalin ke profil pegawai tetap berlaku sebagai tarif khusus dan tidak ikut berubah bila master berubah (kecuali diterapkan ulang).

## ADR-076 — Penggajian tahap 1: panel kesiapan, satu tombol "Siapkan gaji", dialog slip terisi benar (Usulan Claude 2026-12-10; pemilik menyetujui tahap 1)

**Status:** Usulan, dieksekusi di cabang `wip/siap-gaji`.

### Konteks

Admin bingung karena sumber angka tersebar (jadwal, presensi, profil, master) dan urutan tombol harus diketahui sendiri. Temuan produksi: dasar honor "presensi per JP" aktif tanpa satu pun JP tercatat, sehingga draf semua guru berisi 0 JP; dialog "Buat slip" per pegawai hanya membaca profil (JP 0, tunjangan master tidak tampil).

### Keputusan

1. **Panel kesiapan** di atas tabel Penggajian: daftar cek dengan angka dan satu aksi per butir (pegawai belum bersip, guru mengajar bertarif Rp 0, presensi aktif tanpa JP tercatat, pegawai aktif tanpa unit, draf yang belum memuat tunjangan/JP terbaru).
2. **Satu tombol "Siapkan gaji bulan ini"**: membuat draf yang belum ada, memperbarui JP semua draf, lalu memperbarui tunjangan, dalam urutan itu. Tombol lepas masuk menu "Lainnya".
3. **Dialog "Buat slip" terisi**: Jumlah JP sesuai dasar honor aktif (dengan keterangan sumber), tunjangan master sebagai rincian, dan rincian itu ikut tersimpan. Rincian dihitung server, bukan dari kiriman klien.
4. **Dasar honor** tampil sebagai keterangan tetap ("Honor dihitung dari: jadwal mengajar / presensi per JP") dengan tombol ubah, bukan tombol berlabel ambigu.
5. Aturan honor tidak berubah (ADR-044, ADR-074). Tanpa migrasi dan tanpa izin baru. Tahap 2 (draf otomatis mengikuti master, tarif berdasarkan aturan, JP presensi otomatis dari jadwal) belum termasuk.

## ADR-075 — Ceklis jabatan & tunjangan di form pegawai (Usulan Claude 2026-12-09, jawaban klien lewat WhatsApp; pemilik memerintahkan eksekusi)

**Status:** Usulan, dieksekusi di cabang `wip/ceklis-jabatan`.

### Konteks

Klien: tunjangan jabatan tetap per bulan; nilainya diatur di Master Tunjangan, lalu di akun tiap orang tersedia pilihan jabatan model ceklis (satu orang boleh lebih dari satu). Mengubah nilai di master harus otomatis mengubah nilai di semua akun. Bendahara dan admin sama-sama boleh menetapkan. Cakupan jabatan termasuk kepala sekolah, ketua yayasan, dan perangkat lain.

### Keputusan

1. Form Guru & Staf mendapat bagian "Jabatan & tunjangan": ceklis jenis tunjangan manual yang aktif dan berlaku untuk unit pegawai. Bagian ini hanya muncul dan hanya diproses untuk pengguna berizin `payroll.manage`; server hanya menyinkronkan bila penanda `allowance_checklist` dikirim.
2. Mencentang membuat penugasan `staff_allowances` mulai hari ini tanpa nominal khusus (mengikuti master, jadi perubahan master otomatis berlaku). Mencabut centang menghapus penugasan yang baru mulai hari ini dan belum tercatat di slip dibayar; selain itu mengakhirinya (riwayat tetap). Penugasan bernominal khusus, bertanggal mendatang, atau jenis wali kelas otomatis tidak disentuh.
3. Kolom angka "Tunjangan" lama diberi nama "Tunjangan tetap lainnya" dan tetap berlaku (data lama aman).
4. Pegawai tanpa unit belum bisa diberi jabatan (penggajian memang per unit). Mereka diminta mengisi unit di Guru & Staf. **Terbuka:** bila ketua yayasan atau bendahara yayasan perlu digaji tanpa unit, pemilik menentukan unit pembebanan; belum diputuskan.

### Dampak

Tanpa migrasi dan tanpa izin baru. Dialog "Tugaskan" di Master Tunjangan tetap ada untuk penugasan massal.

## ADR-074 — Honor JP berdasarkan JP yang benar-benar diajar: presensi per JP, guru pengganti, cek bentrok, lepas/ambil JP, master tarif (Usulan Claude 2026-12-09, permintaan klien lima butir; pemilik memerintahkan eksekusi)

**Status:** Usulan, dieksekusi di cabang `wip/honor-jp` atas perintah pemilik. Tidak membalik ADR-044: dasar honor lama (JP/minggu dari jadwal × tarif) tetap bawaan.

### Konteks

Honor bulanan sekarang = JP/minggu (jadwal) × tarif per JP (ADR-044). Klien ingin honor mengikuti siapa yang benar-benar mengajar, guru pengganti menerima honor JP yang diisinya, guru bisa melepas JP, dan tarif ditetapkan lewat master. Lima butir yang disepakati: (1) pengalihan honor ke pengganti, dihitung satu kali; (2) cek bentrok jadwal; (3) lepas JP + notifikasi + "war JP"; (4) master tarif + penerapan massal; (5) presensi guru per JP sebagai dasar honor.

### Keputusan yang diusulkan

1. **Sesi JP** (`teaching_sessions`): satu baris = satu sel jadwal untuk satu tanggal dan satu guru asal. Baris dibuat hanya saat ada tindakan (catat hadir/tidak hadir, lepas, ganti), tidak untuk semua tanggal. Status: `taught` (guru asal mengajar), `substituted` (diajar guru pengganti), `absent` (tidak ada yang mengajar), `open` (dilepas, menunggu pengambil). Unik per (sel, tanggal, guru asal).
2. **Dasar honor** (pengaturan `payroll.honor_basis`): `schedule` (bawaan, ADR-044) atau `presence`. Pada `presence`, Jumlah JP slip = banyaknya sesi bulan itu yang diajar guru tersebut (`taught` oleh guru asal + `substituted` oleh pengganti) × tarif per JP. Sesi tanpa catatan tidak dibayar; admin memakai "Tandai semua hadir" untuk tanggal tertentu agar tidak mengetik satu per satu. Pada `schedule`, pengalihan honor tidak berlaku karena JP/minggu tidak mengenal tanggal.
3. **Pengalihan honor (butir 1):** JP yang diisi pengganti dihitung sekali untuk pengganti dan tidak untuk guru asal. Admin dapat menetapkan pengganti langsung; guru dapat mengambil JP yang dilepas.
4. **Cek bentrok (butir 2):** sebelum menetapkan atau mengambil JP, sistem menolak bila guru itu pada tanggal tersebut punya sel jadwal sendiri yang jamnya beririsan (semua unit; jam dibandingkan, bukan id slot) dan JP itu tidak sedang dilepas/diganti, atau sudah menjadi pengganti pada JP lain yang beririsan.
5. **Lepas JP & war JP (butir 3):** guru melepas JP miliknya untuk hari ini atau mendatang; sistem mengirim notifikasi (database + web push mengikuti kategori Presensi) ke guru lain yang tidak bentrok pada jam itu. Pengambilan memakai transaksi dengan kunci baris; bila beberapa guru mengambil bersamaan, hanya satu berhasil dan yang lain mendapat pesan "sudah diambil". Pelepas dapat menarik kembali selama belum diambil, dan diberi tahu saat JP diambil.
6. **Master tarif (butir 4):** `jp_rates` (nama, nominal, unit atau semua unit, aktif). "Terapkan" mengisi `staff_profiles.hourly_rate` pegawai terpilih sekaligus (diaudit); slip yang sudah ada tidak berubah.
7. **Izin:** `teaching_sessions.manage` (admin, bendahara: presensi per JP, pengganti, ubah dasar honor via `payroll.manage`), `teaching_sessions.claim` (guru dan kepala unit: lepas dan ambil JP). Master tarif memakai `payroll.manage`.

### Dampak

Dua tabel baru (`jp_rates`, `teaching_sessions`) dan dua izin baru: setelah dipasang jalankan `RolesAndPermissionsSeeder`. Data lama tidak berubah; dasar honor tetap `schedule` sampai admin mengubahnya.

## ADR-073 — Master tunjangan pegawai dengan rincian di slip gaji (Usulan Claude 2026-12-09, permintaan klien; pemilik memerintahkan eksekusi, jawaban pemilik: riwayat ya, rincian di slip ya, bendahara dan admin boleh menetapkan)

**Status:** Usulan, dieksekusi di cabang `wip/master-tunjangan` atas perintah pemilik.

### Konteks

Tunjangan sekarang satu angka tetap per pegawai (`staff_profiles.allowance`) yang disalin ke `payroll_slips.allowance`. Klien meminta master tunjangan agar guru yang mendapat tugas tambahan (wali kelas, merangkap bendahara, dan seterusnya) menerima tunjangannya.

### Keputusan yang diusulkan

1. **Jenis tunjangan** (`allowance_types`): nama, nominal bawaan, unit (kosong = semua unit), aktif/nonaktif, dan cara pemberian: `manual` (ditugaskan satu per satu) atau `homeroom` (otomatis untuk guru yang menjadi wali kelas rombel aktif di tahun ajaran aktif; satu kali per orang walau memegang beberapa rombel).
2. **Penugasan** (`staff_allowances`): pegawai, jenis, nominal khusus (kosong = nominal bawaan), `starts_on`, `ends_on` (kosong = berjalan). Penugasan tidak dihapus: diakhiri lewat `ends_on` supaya **riwayat** tetap ada. Penugasan massal ke banyak pegawai sekaligus. Sebuah penugasan berlaku untuk bulan gaji bila rentangnya menyentuh bulan itu (granularitas bulan penuh).
3. **Rincian di slip** (`payroll_slip_allowances`): saat draf dibuat atau diambil ulang, tunjangan yang berlaku disalin sebagai baris (nama + nominal) sehingga slip lama tidak berubah bila master diubah. `payroll_slips.allowance` tetap menjadi **total tunjangan** = tunjangan tetap profil + jumlah rincian, jadi rumus gaji, laporan, dan ekspor lama tidak berubah. Slip PDF dan layar Penggajian menampilkan rincian; draf boleh diedit total tunjangannya tetapi tidak boleh kurang dari jumlah rincian.
4. **Wewenang:** izin `payroll.manage` (bendahara dan admin). Tanpa izin baru. Setiap perubahan master/penugasan dicatat di audit log.
5. Tunjangan bernominal tetap per bulan. Tunjangan berbasis kehadiran **belum** termasuk; bila klien membutuhkannya, dibuat ADR terpisah.

### Dampak

Tiga tabel baru (migrasi baru, tanpa mengubah migrasi lama); `PayrollService` memanggil `AllowanceService`; menu Akuntansi & Kas › Master Tunjangan. Data lama tidak terpengaruh: slip yang sudah ada tidak memiliki rincian dan tampil seperti semula.

## ADR-072 — Penyederhanaan alur kartu RFID siswa & pegawai: satu menu per kelompok, daftar-cetak-cabut-hapus (Diterima pemilik 2026-12-08)

**Konteks:** Klien menguji halaman `Absensi › Kartu RFID` dan menilai alurnya terlalu terpecah dan membingungkan bagi pengguna awam: (a) menu kartu siswa terpisah antara `Kartu RFID` dan `Cetak Kartu Siswa`; (b) tombol `Cabut` hanya muncul saat kartu aktif dan tidak ada aksi `Hapus` permanen; (c) dialog pendaftaran terlalu menonjolkan istilah teknis `UID`. Pemilik memutuskan penyederhanaan alur menjadi **daftar/cetak → absen → cabut (nonaktif) / hapus (hard delete)** dengan tetap memisahkan **Kartu Siswa** dan **Kartu Pegawai**.

**Keputusan:**

1. **Pisahkan Siswa dan Guru/Staf dalam dua menu lengkap:**
    - **Absensi › Kartu Siswa** (`admin.student-cards.index`): menggabungkan aksi daftar/ganti/cabut/hapus RFID, ganti QR hilang, dan cetak PDF (satuan & massal per rombel) dalam satu layar. Item menu lama `Kartu RFID` dihapus dari sidebar; rute `GET absensi/kartu-rfid` (`admin.rfid-cards.index`) dialihkan ke `admin.student-cards.index` agar tautan lama tetap berjalan.
    - **Absensi › Kartu Pegawai** (`admin.staff-cards.index`): khusus guru dan staf, dilengkapi status _Dicabut_ serta aksi `Hapus` permanen.
2. **Dua aksi terpisah: `Cabut` (nonaktif) dan `Hapus` (hard delete):**
    - **Cabut** (`revoked_at = now()`): menonaktifkan kartu RFID aktif. Status di daftar menjadi _Dicabut_, scan gerbang menolak dengan kode `revoked_card`, dan kartu fisik masih dapat didaftarkan ulang (ADR-071). Untuk siswa, cabut RFID tidak menyentuh kartu QR.
    - **Hapus** (hard delete): menghapus permanen seluruh baris kartu RFID milik siswa (`student_cards` dengan `kind = rfid`) atau pegawai (`staff_cards`) setelah konfirmasi dialog, disertai pencatatan di `audit_logs` (`student_card_deleted` / `staff_card_deleted`). Riwayat presensi (`gate_scans`, `attendance_days`, `staff_attendances`) tidak terpengaruh karena tidak memiliki foreign key ke tabel kartu. Untuk siswa, kartu QR tetap aman dan tidak ikut terhapus. Sesudah dihapus, status kembali bersih ke _Belum ada_, dan kartu fisik terbaca di gerbang sebagai `unregistered_card`.
3. **Bahasa dan alur daftar kartu yang sederhana:** Dialog pendaftaran memakai instruksi _"Tempelkan kartu pada alat pembaca"_ (kolom `autoFocus`, langsung tersimpan saat pembaca mengirim Enter; input manual tetap bisa dilakukan tanpa menonjolkan istilah teknis `UID`). Alur cepat hubungkan kartu langsung dari layar Scan Kartu / Gerbang tetap dipertahankan.

**Pelaksana:** Paket P-39 (`T-2442` backend + `T-2443` UI) di worktree `P-39`.

## ADR-071 — Kartu RFID pegawai, kartu dicabut bisa didaftarkan ulang, dan presensi gerbang pegawai yang dicek admin (Diterima pemilik 2026-12-08, permintaan klien)

**Konteks:** Klien menguji absensi kartu dan menemukan tiga hal. (a) Kartu RFID yang sudah dicabut tidak bisa didaftarkan lagi. Penyebabnya, `student_cards.token_hash` unik untuk semua baris, termasuk yang sudah dicabut, dan `StudentCardService::registerRfid` juga menolaknya. (b) Belum ada kartu untuk guru dan staf; Absensi Pegawai hanya bisa diisi manual (catatan T-1601). (c) Klien menanyakan cara menghapus kartu. Jawabannya: tombol **Cabut** di Absensi › Kartu RFID.

**Keputusan:**

1. **Kartu dicabut bisa didaftarkan ulang.** Keunikan UID hanya berlaku untuk kartu **aktif**. Polanya sama dengan ADR-070: kolom virtual `active_token_hash = CASE WHEN revoked_at IS NULL THEN token_hash END` diberi indeks unik, sedangkan `token_hash` cukup diberi indeks biasa. Riwayat kartu lama tetap tersimpan. UID yang masih aktif di kartu lain tetap ditolak, dan pesannya menyebut nama pemegangnya. Gerbang boleh menghubungkan kartu yang sudah dicabut ke siswa.
2. **Kartu pegawai disimpan di tabel sendiri** (`staff_cards`: `user_id`, `token_hash`, `issued_at`, `revoked_at`, `issued_by`, dengan aturan unik aktif yang sama), terpisah dari `student_cards`. Pertimbangannya, `student_cards` juga dipakai kantin dan dompet, sedangkan pegawai tidak memakai kantin. Kartu pegawai hanya berjenis **RFID**. Satu UID tidak boleh aktif sekaligus di kartu siswa dan kartu pegawai; aturan ini dicek di kedua layanan pendaftaran.
3. **Tempat mengelola kartu:** menu **Absensi › Pegawai › Kartu Pegawai** untuk mendaftar, mengganti, dan mencabut kartu (izin `users.manage`, fitur `staff_attendance`). Kartu yang belum terdaftar juga bisa dihubungkan ke pegawai langsung dari gerbang.
4. **Cetak kartu pegawai:** PDF ukuran ID-1 berisi foto, nama, NIP, jabatan, dan unit, **tanpa QR**. Kartu cetak ini hanya untuk identitas; absen tetap memakai RFID.
5. **Scan pegawai di gerbang:** alat scan sama dengan siswa. Sistem mencari kartu siswa dulu, lalu kartu pegawai.
    - Scan pertama hari itu mencatat `check_in_at` dengan status `present`, atau `late` bila melewati `late_after`.
    - Scan sesudah `check_out_opens_at` mencatat `check_out_at`.
    - Scan ulang dalam jendela duplikat diabaikan.
    - Jam memakai **pengaturan presensi unit** pegawai (`staff_profiles.unit_id` → `AttendanceHours::forDate`). Pegawai **tanpa unit** memakai jam bawaan `config('sekolah.attendance.defaults')`.
    - Baris yang sudah berstatus `leave`, `sick`, atau `absent` hasil isian admin **tidak ditimpa**; gerbang menampilkan pesan.
    - Baris hasil scan memakai `source = 'gate'`.
6. **Potongan gaji hanya dari catatan yang sudah dicek admin.** `staff_attendances` mendapat kolom `verified_at` dan `verified_by`.
    - Isian manual admin langsung dianggap sudah dicek. Saat migrasi, baris lama diisi `verified_at = updated_at`.
    - Baris dari gerbang berstatus **belum dicek** dan **tidak dihitung** oleh `AttendanceDeductionCalculator`.
    - Di Absensi Pegawai, admin mengecek baris gerbang per baris atau beberapa sekaligus, dan boleh mengoreksi status atau jam. Koreksi juga menandai baris sudah dicek. Setiap pengecekan tercatat di audit.

**Konsekuensi:** Bila admin lupa mengecek, keterlambatan dari gerbang tidak memotong gaji bulan itu. Ini disengaja pemilik. Rekap Absensi Pegawai tetap menampilkan semua catatan dengan penanda "belum dicek".

**Pelaksana:** butir 1 dikerjakan Claude (T-2437). Butir 2–6 dikerjakan Gemini (P-38, T-2438–T-2441) dan ditinjau Claude per tugas.

## ADR-070 — Soft delete & Recycle Bin tagihan siswa (Diterima pemilik 2026-12-07, permintaan klien)

**Konteks:** Klien ingin menghapus tagihan SPP yang salah nominal lalu menerbitkan ulang periode yang sama dengan tarif baru. Sebelumnya `invoices` tidak memiliki soft delete dan indeks unik `(student_id, fee_type_id, period)` mengunci periode termasuk untuk tagihan yang sudah berstatus `Dibatalkan`.

**Keputusan:**

1. Tambah `SoftDeletes` pada `invoices` (`deleted_at`, `deleted_by`, `delete_reason`, serta kolom virtual generated `active_period = CASE WHEN deleted_at IS NULL THEN period ELSE NULL END`). Indeks unik diganti ke `(student_id, fee_type_id, active_period)` agar tagihan terhapus membebaskan periode untuk diterbitkan ulang lewat `BillingRunService`, sementara jejak audit tetap tersimpan.
2. **Syarat hapus (`InvoiceDeletionService::softDelete`):** hanya untuk tagihan yang belum memiliki pembayaran (`paid_total === 0`, bukan `paid`/`partial`, tidak ada `payment_allocations`), tidak punya `payment_orders` `pending`/`paid`, tidak punya `transfer_proofs` `pending`/`approved`, dan bukan tagihan `cooperative_sales`. Baik status `unpaid` maupun `cancelled` boleh dihapus ke recycle bin bila memenuhi syarat di atas. Wajib alasan dan tercatat di `AuditLogger` (`invoice.soft_deleted`).
3. **Pulihkan (`restore`):** hanya bila untuk `(student_id, fee_type_id, period)` belum ada tagihan aktif lain; jika periode sudah diterbitkan ulang, restore ditolak. Dicatat di `AuditLogger` (`invoice.restored`).
4. **UI & izin:** memakai izin `invoices.adjust`; aksi hapus tersedia pada Daftar Tagihan, Detail Tagihan, dan Kartu SPP dengan alasan wajib + penjelasan alasan terblokir bila tidak memenuhi syarat; tab **Tempat Sampah** di Daftar Tagihan menampilkan tagihan terhapus beserta aksi Pulihkan.

## ADR-069 — Sifat jenis tagihan "Tahunan" (Diterima pemilik 2026-12-07, masukan guru lewat klien)

**Konteks:** Guru menyatakan Montesori RA dan Outing Class RA dibayar setiap tahun, tetapi berlabel "(Sekali)" di Jenis Tagihan dan menu Terbitkan Tagihan. Di kode, sifat `once` sudah ditagih per tahun ajaran aktif (periode = `starts_on` tahun ajaran, deskripsi memakai nama tahun ajaran, unik per siswa + jenis + periode), jadi hitungannya benar; yang menyesatkan adalah namanya.

**Keputusan:**

1. Tambah nilai `yearly` ("Tahunan") pada `FeeRecurrence`. Perilakunya **identik** dengan `once` yang berlaku sekarang (`usesAcademicYearPeriod()`): satu tagihan per siswa per tahun ajaran aktif, tahun ajaran baru boleh terbit lagi. Tanpa migrasi (kolom `recurrence` string); tagihan yang sudah terbit tidak berubah.
2. `once` ("Sekali") tidak diubah perilakunya. Catatan terbuka, **tidak dikerjakan**: `once` juga ditagih ulang bila tahun ajaran berganti (mis. Uang Pangkal), kecuali sudah lunas lewat PPDB; menguncinya "sekali seumur siswa" butuh keputusan pemilik tersendiri.
3. Data: ubah sifat Montesori RA dan Outing Class RA menjadi Tahunan lewat menu Jenis Tagihan (aman, tanpa dampak ke tagihan lama).

## ADR-068 — Riwayat pembayaran PPDB tampil di Kartu SPP siswa (Diterima pemilik 2026-12-07, permintaan klien)

**Konteks:** Klien menguji alur PPDB RA 2027/2028 sampai siswa masuk kelas, lalu membuka Kartu SPP siswa (andi, RA-0002): biaya pendaftaran dan uang pangkal tidak tampil, sehingga riwayat terasa terpotong. Penyebab: biaya formulir tersimpan di `ppdb_applicants` (`fee_amount`, `fee_paid_at`) dan uang pangkal di `ppdb_entrance_bills` (rincian `entrance_lines`), keduanya sudah tercatat di Buku Kas. Kartu SPP hanya membaca `invoices`/`payments`. Konversi hanya membuat invoice SPP bulan pertama (dilewati bila gelombang memilih "Tanpa SPP bulan pertama").

**Keputusan (saran Claude, disetujui pemilik):**

1. Kartu SPP (halaman `InvoiceController::studentCard` dan PDF `SppCardController::pdf`) menampilkan bagian **"Pembayaran saat pendaftaran (PPDB)"**: biaya formulir (nominal, tanggal, cara bayar, nomor order Midtrans bila online) dan tiap tagihan uang pangkal per komponen (rincian beku ADR-059, termasuk tagihan yang dibatalkan ADR-067 dengan tanda "Dibatalkan").
2. **Hanya membaca** (`PpdbStudentPaymentHistory`), dicari lewat `ppdb_applicants.student_id`. Tidak membuat invoice/payment baru, tanpa migrasi, sehingga Buku Kas tidak terhitung ganda.
3. **Ringkasan kartu (Total tagihan / Terbayar / Sisa) tidak ikut menghitung** pembayaran PPDB, agar tetap cocok dengan Daftar Tagihan dan Data SPP (T-2001). Bagian PPDB diberi keterangan bahwa nominalnya di luar total tersebut.
4. Pembayaran PPDB tidak punya nomor kuitansi; acuan yang ditampilkan adalah nomor pendaftaran, plus nomor order Midtrans bila dibayar online.

## ADR-067 — Koreksi pendaftar PPDB setelah diluluskan: batalkan tagihan daftar ulang, terbit ulang, dan hapus pendaftar uji (Diterima pemilik 2026-12-06 sebagai arahan; rincian teknis menunggu tinjauan Claude)

### Konteks (pemeriksaan Claude pada RA-0001, produksi, hanya-baca)

Pendaftar yang sudah diluluskan lalu ditagih daftar ulang tidak punya jalur koreksi:

- Nominal SPP/uang pangkal **dibekukan ke `ppdb_entrance_bills`** saat terbit (ADR-059). Mengubah pengaturan gelombang tidak mengubah tagihan yang sudah ada (tagihan SPP 500.000, gelombang kini 250.000). Tidak ada aksi batalkan/terbit ulang.
- `PpdbService::deleteApplicant` menolak bila pendaftar punya `payment_orders` (riwayat order harus tersimpan) dan tidak memeriksa tagihan; FK `ppdb_entrance_bills.ppdb_applicant_id` bersifat `restrictOnDelete`. Pendaftar uji dengan satu order pending tidak bisa dihapus walau biaya formulir sudah dibatalkan.
- ADR-060 melarang keputusan kembali ke "Belum dinilai" setelah diumumkan; `score()` juga menolak ubah keputusan bila ada order uang pangkal.
- `PpdbApplicant` belum memakai SoftDeletes.

### Keputusan

1. **Batalkan tagihan daftar ulang** (`PpdbEntranceBillService::voidBill`): hanya bila `paid_at` kosong **dan** tidak ada pembayaran/entri kas aktif terkait (`ppdb_entrance_payments`, order berstatus `paid`). Alasan wajib. Order `ppdb_entrance_fee` berstatus pending dibatalkan (`cancelled`) di transaksi yang sama. Baris tagihan **tidak dihapus**: tambah kolom `voided_at`, `voided_by`, `void_reason`; tagihan batal tidak dihitung sebagai tagihan aktif (relasi `entranceBill` dan `whereDoesntHave('entranceBill')` memakai cakupan "tidak batal"), dan batas unik satu-tagihan-aktif-per-pendaftar dijaga. Audit `ppdb.entrance_bill_voided`. Order pending yang sudah dikirim ke Midtrans: ikuti urutan kunci `wave → applicant → bill → order` dan aturan webhook di `docs/PAYMENTS.md`; dana yang sempat masuk tetap diperlakukan sebagai overpaid/ditinjau, tidak diabaikan.
2. **Terbitkan ulang tagihan** (`reissueBill`): batalkan lalu terbitkan lagi memakai pengaturan gelombang saat ini (SPP, rincian uang pangkal per kelamin), tenggat baru = tenggat tagihan lama (bukan reset). Tampilkan pratinjau selisih nominal sebelum konfirmasi. Hanya untuk tagihan belum dibayar. Hanya satu transaksi; pada gagal, tagihan lama tetap utuh.
3. **Kembalikan keputusan ke "Belum dinilai"** (`PpdbService::resetDecision`, pengecualian terbatas ADR-060): hanya bila pendaftar tidak punya tagihan aktif, tidak ada order uang pangkal pending/paid, dan tidak ada pembayaran. Alasan wajib. Mengosongkan `decision` dan `result_announced_at`; pendaftar tidak lagi terlihat lulus di portal. Audit `ppdb.decision_reset`. Bila belum diumumkan, perilaku lama tidak berubah.
4. **Hapus pendaftar = arsip (soft delete), bukan hapus permanen.** Tambah `SoftDeletes` pada `PpdbApplicant` (migrasi `deleted_at`, `deleted_by`, `delete_reason`). `deleteApplicant` diganti: izinkan bila belum jadi siswa (`CONVERTED` ditolak) dan **tidak ada uang yang benar-benar diterima**: tidak ada tagihan daftar ulang terbayar, tidak ada order `paid`, dan biaya formulir sudah dibatalkan (kas sudah dibalik) atau memang tidak pernah dibayar. Tagihan aktif dan order pending dibatalkan otomatis di transaksi yang sama (butir 1), alasan wajib, riwayat order/tagihan tetap tersimpan. Akun login pendaftar/wali dari pendaftaran dinonaktifkan (bukan `forceDelete` bila akun itu dipakai tautan lain; tetap hapus bila yatim seperti sekarang). Setelah diarsipkan: tidak muncul di daftar, kuota, jadwal seleksi, laporan; nomor pendaftaran tidak dipakai ulang. Pendaftar dengan uang diterima tetap tidak bisa dihapus: pesan menunjuk "Gugurkan" atau tinjauan keuangan.
5. **UI** (Data Pendaftar › menu aksi per baris, dan halaman pendaftar): aksi "Batalkan tagihan daftar ulang", "Terbitkan ulang tagihan", "Kembalikan ke Belum dinilai", "Hapus pendaftar", masing-masing dialog konfirmasi dengan alasan wajib, tampil hanya bila syarat server terpenuhi; bila tidak, tampilkan **alasan** kenapa tidak bisa (bukan tombol mati tanpa penjelasan). Izin: `ppdb.manage` dan `UnitScope` seperti aksi pendaftar lain. Tidak memakai peringatan merah berlebihan; teks konfirmasi menyebut dampaknya.
6. **Tidak berlaku** untuk pendaftar yang sudah dikonversi menjadi siswa, dan tidak mengubah alur pendaftar normal.

### Dampak

- Migrasi aditif (`ppdb_entrance_bills`: `voided_at`, `voided_by`, `void_reason`; `ppdb_applicants`: `deleted_at`, `deleted_by`, `delete_reason`). Backup sebelum pasang (aturan produksi).
- Menyentuh uang dan data keuangan: risiko T; **Claude meninjau setiap tugas**; baca `docs/PAYMENTS.md` penuh.
- Uji wajib: tagihan batal tidak terhitung di `whereDoesntHave`; terbit ulang idempoten dan tidak ganda; webhook untuk order yang sudah dibatalkan; order paid menolak batal/hapus; hapus lalu daftar ulang nomor HP yang sama; kuota gelombang tidak menghitung arsip; lintas unit (`UnitScope`); portal wali/siswa tidak lagi menampilkan pendaftar arsip.

## ADR-066 — Siswa Bersaudara: daftar keluarga dan diskon saudara otomatis (Usulan, 2026-12-06, permintaan klien)

**Status:** Usulan (menunggu keputusan pemilik; besaran diskon menunggu yayasan). Pelaksana kode: **Gemini**; tinjau wajib Claude (menyentuh uang). Mockup: `docs/mockup/siswa-bersaudara.html`.

### Konteks (hasil pemeriksaan Claude 2026-12-06, produksi, hanya-baca)

- Saudara sudah **terhubung lewat wali yang sama** (`guardian_student`; satu nomor HP = satu akun wali = banyak anak). 179 wali, 238 siswa; 43 keluarga ≥2 anak (33 dua, 3 tiga, 7 empat). 15 siswa belum punya wali; 16 wali belum punya anak.
- Profil siswa menampilkan panel "Saudara di yayasan" (`StudentProfileService::siblings`, maks 10). Isian PPDB `sibling_student_ids` hanya catatan, tidak dipakai di mana pun.
- Diskon hanya `student_discounts` (manual per siswa per jenis tagihan, persen/nominal, masa berlaku; diterapkan `BillingRunService` sebagai `InvoiceAdjustment` saat terbit tagihan). Produksi: 0 diskon. Tidak ada aturan otomatis dan tidak ada menu daftar keluarga.
- Klien meminta: (1) cara menghubungkan saudara untuk fasilitas diskon, (2) menu daftar siswa bersaudara untuk pelacakan (sampai 4 anak), (3) kejelasan dashboard wali dan nomor HP.

### Usulan keputusan

1. **Definisi keluarga = siswa yang berbagi wali.** Tidak ada tabel "keluarga" baru dan tidak ada isian manual saudara. Bila satu siswa tertaut ke dua wali (ayah, ibu), keluarga digabung (komponen terhubung) agar tidak terpecah dua. Hanya siswa berstatus **aktif** dihitung; mutasi/DO/lulus tidak ikut dan tidak menggeser urutan.
2. **Urutan anak** dihitung server, bukan diisi manual: tertua = anak ke-1 menurut `birth_date` (seri: `id` terkecil). Siswa tanpa tanggal lahir ditandai "perlu dilengkapi" dan **tidak** mendapat diskon otomatis sampai dilengkapi. _(Alternatif untuk pemilik: urutan menurut masuk yayasan; lihat pertanyaan terbuka.)_
3. **Menu baru "Siswa Bersaudara"** di grup Keuangan Siswa (izin baru `siblings.view`, baca-saja untuk Kepala Unit dan Bendahara dalam cakupan unitnya; `UnitScope`): satu baris per keluarga (wali, HP, jumlah anak aktif, anak-anaknya: nama, unit, kelas, urutan, status diskon). Pencarian, saringan (jumlah anak, unit, diskon belum terpasang, data tidak lengkap), paginasi, ekspor. Wali tanpa anak tidak tampil; kartu ringkasan menunjuk "siswa belum punya wali" (tautan ke perbaikan data).
4. **Aturan diskon saudara otomatis** (tabel baru `sibling_discount_rules`): per jenis tagihan, mulai dari anak ke-N, jenis `percent|fixed`, nilai, masa berlaku, aktif/nonaktif, alasan. Dihitung **saat tagihan terbit** (`BillingRunService`), tidak menyalin baris ke `student_discounts` (agar ikut berubah bila saudara keluar). Dicatat sebagai `InvoiceAdjustment` bertipe diskon dengan alasan "Potongan saudara (anak ke-N)". Bergabung dengan diskon manual di bawah batas nilai tagihan yang sudah ada (tidak pernah melebihi 100%); diskon manual tidak diubah.
5. **Tidak berlaku mundur.** Tagihan yang sudah terbit (±2.758 SPP belum lunas hasil migrasi ADR-064) **tidak diubah otomatis**. Bila yayasan ingin, tersedia aksi terpisah "Terapkan ke tagihan belum lunas" dengan pratinjau jumlah/nominal dan konfirmasi, hanya untuk tagihan **tanpa pembayaran**, idempoten (tidak menambah potongan dua kali), diaudit. Aksi ini baru dibuat setelah pemilik menyetujui.
6. **Halaman aturan** di Diskon & Beasiswa (tab baru "Aturan Saudara"), izin `fee_types.manage` seperti halaman diskon. Tampilkan pratinjau dampak (berapa siswa terkena, total potongan per bulan) sebelum aturan diaktifkan.
7. **Wali dan nomor HP: tidak ada perubahan perilaku.** Satu HP = satu akun wali = banyak anak, pindah anak lewat pemilih anak. Tambahan kecil: portal wali menampilkan potongan saudara pada rincian tagihan lewat alasan penyesuaian yang sudah ada (tanpa menu baru).

### Dampak data dan risiko

- Migrasi aditif: `sibling_discount_rules`, izin baru (`siblings.view`) lewat `RolesAndPermissionsSeeder` + `permission:cache-reset` saat dipasang. Tanpa perubahan tabel siswa/wali.
- **Menyentuh uang (risiko T).** Wajib baca `docs/PAYMENTS.md` penuh sebelum kode. Uji: urutan anak (kembar/seri), saudara keluar, tanpa tanggal lahir, aturan + diskon manual bersamaan (batas 100%), penerbitan ulang idempoten, lintas unit, cakupan unit pada menu, ekspor.
- Aturan nonaktif secara bawaan; tidak ada diskon berlaku sampai pemilik/yayasan mengisinya.

### Pertanyaan terbuka (perlu jawaban yayasan/pemilik sebelum T-2429)

1. Besaran: anak ke-2, ke-3, ke-4 dapat berapa (persen atau nominal)? Anak ke-1 tanpa potongan?
2. Berlaku untuk jenis tagihan apa saja (SPP saja, atau Uang Pangkal/lainnya)?
3. Urutan anak menurut tanggal lahir (usulan) atau menurut urutan masuk yayasan?
4. Saudara yang bersekolah lintas unit (MI + MTs + pesantren) dihitung satu keluarga untuk diskon?
5. Aksi "terapkan ke tagihan belum lunas" (butir 5): perlu atau cukup berlaku untuk tagihan baru?
6. Wali tidak punya anak (16) dan siswa tanpa wali (15): dibersihkan oleh admin sebelum aturan diaktifkan?

## ADR-064 — Reset data contoh dan migrasi data dari aplikasi lama (amaljayaberkah.id) ke produksi (Diterima pemilik 2026-12-06, permintaan klien)

**Konteks.** Klien (via WhatsApp 2026-12-06) meminta: hapus semua data contoh di dikolaka.com; migrasi data dari amaljayaberkah.id **kecuali keuangan**; data SPP ikut tetapi **belum lunas**; data lama yang keliru bukan tanggung jawab kita (sekolah yang mengoreksi); landing page dikosongkan, klien mengisi sendiri. Pemilik menetapkan: akun `dikolaka`, `andihendra`, `akmal`, `admin.uji` dipertahankan; SPP "sampai input terakhir"; semua akun lain dan pendaftar PPDB dihapus. Aplikasi lama tetap **hanya baca** (LEGACY_DUPLICATION §2).

**Temuan (2026-12-06, hanya GET).**

1. `app:demo-purge` **tidak cukup**: `demo_records` hanya mencatat 9 dari 238 siswa, 25 dari 247 pengguna, 130 dari 2.934 tagihan. Reset harus berdaftar tabel eksplisit.
2. Aplikasi lama menyajikan hampir semua menu sebagai JSON lewat `GET <path>?ajax=1` (108 dari 118 halaman). Potret segar disimpan di `~/legacy-import/segar-<tanggal>/` (izin 700, luar repo, di-`shred` setelah selesai). Berkas 2 Des lama dan tidak lengkap; tidak dipakai lagi.
3. Importer yang ada (`legacy:import`, `-private`, `-finance`) tidak mencakup siswa, wali, riwayat rombel, tahfidz, dan lainnya; `-finance` memasukkan pembayaran dan buku kas sehingga **dilarang dijalankan** untuk tugas ini.
4. Tagihan lama: 2.969 baris (1.902 belum, 36 sebagian, 1.031 lunas), jatuh tempo 2026-07-10 s.d. 2027-06-10, dibuat s.d. 2026-12-02. Jenis: SPP MI/RA/TPQ 2.800, Uang Pangkal 110, Formulir PPDB 18, sisanya tanpa master biaya.

**Keputusan yang diusulkan.**

1. **Reset** lewat perintah baru `app:reset-for-migration` (bukan `demo-purge`): daftar tabel hapus dan daftar tabel **dipertahankan** ditulis eksplisit; tes memastikan setiap tabel di skema masuk salah satu daftar. Dipertahankan: 4 akun di atas (+ peran/izin), `roles`, `permissions`, `units`, `surahs`, aturan poin, habit, fitur/pengaturan (Identitas, pembayaran, Midtrans), migrasi. Dikosongkan: siswa, wali, pegawai, akun lain, PPDB, akademik transaksi, absensi, hafalan, nilai, asrama, keuangan, dompet, kantin, konten website (halaman, berita, galeri, unduhan, menu, agenda). Wajib `--dry-run` dulu, konfirmasi ketik nama database, dan backup `pre-reset-*.sql.gz` terverifikasi.
2. **Impor** lewat satu perintah `legacy:migrate` memakai potret JSON, berurutan dan idempoten (kunci = id/NIS lama), dalam satu transaksi per tahap, dengan `--dry-run` dan laporan rekonsiliasi (jumlah per tabel vs sumber). Tahap: master → pegawai → siswa + rombel + wali → akademik/tahfidz/absensi/asrama/ekskul → tagihan SPP.
3. **Keuangan tidak diimpor**: tanpa pembayaran, buku kas, akun kas, saldo dompet, payroll, BOS, zakat, top-up, penjualan. **SPP** masuk sebagai tagihan `unpaid` bernominal penuh, `paid_amount = 0`, tanpa alokasi pembayaran, tanpa entri kas; tagihan lama yang lunas/sebagian ikut sebagai belum lunas (perintah klien). Rentang: seluruh SPP yang ada di aplikasi lama (s.d. input terakhir). Uang Pangkal dan Formulir PPDB **tidak** diimpor (bukan SPP) kecuali pemilik minta.
4. **Tanpa efek samping**: selama impor antrean dan notifikasi (WhatsApp/email) dimatikan, penjadwal penerbitan SPP otomatis tidak boleh membuat tagihan ganda untuk periode yang sudah diimpor.
5. **Akun baru** (pegawai, siswa, wali) memakai kata sandi awal bawaan (`InitialPassword`, sengaja tetap); daftar kredensial hanya ke berkas di luar repo.
6. **Cut-off**: potret diambil sekali tepat sebelum impor; setelah itu aplikasi lama tidak dipakai menginput. Data yang keliru di sumber tidak dikoreksi oleh kita; catatan ini dikirim ke klien.
7. Pelaksana: Codex di worktree (importer + reset + tes), Claude meninjau; pemasangan dan eksekusi di produksi lewat skrip yang dijalankan pemilik, urutan: backup → reset (dry-run lalu nyata) → impor (dry-run lalu nyata) → rekonsiliasi → cek halaman.

**Diputuskan pemilik 2026-12-06.** (a) Uang Pangkal dan Formulir PPDB **tidak** diimpor. (b) Akun admin yang dipertahankan hanya `dikolaka`, `andihendra`, `akmal`, `admin.uji`; `audit.claude` dan lainnya dihapus. (c) Foto siswa/pegawai **dikosongkan** (tidak diunduh). (d) Kata sandi aplikasi lama (`amaljayaberkah.id`) adalah urusan sekolah, di luar lingkup kita. Identitas/Pengaturan sekolah tidak dikosongkan (hanya konten landing page). ADR berikutnya: ADR-065.

## ADR-063 — Merapikan akun siswa dan wali di setiap tahap, tanpa mengubah alur (Diterima pemilik 2026-12-05, dengan mockup `akun-siswa-wali.html`)

**Konteks.** Pemilik menilai akun siswa dan wali "masih mentah". Claude meninjau 16 layar di HP 390 px dan desktop 1280 px memakai salinan data contoh (calon siswa belum bayar, terjadwal, lulus, daftar ulang lunas, siswa resmi, wali). Tidak ada galat, overflow, atau error konsol. **Pemilik menegaskan alur PPDB tidak boleh diubah** karena sudah sesuai keinginan klien; usulan ini hanya menyangkut tampilan dan menu.

**Temuan.**

1. Portal calon siswa sudah layak (menu bawah dengan gembok, 8 tahapan, aksi utama menonjol). Masalahnya, setelah hasil diumumkan **ada dua tahap yang sama-sama berstatus "sekarang"**: tahap 3 "Pilih jadwal seleksi" tetap aktif bila pendaftar diluluskan tanpa memilih jadwal (ADR-060), dan kartu jadwal masih bertuliskan "Belum dipilih".
2. Beranda wali untuk calon siswa memakai tahap aktif pertama, sehingga anak yang sudah lulus tertulis **"Tahap sekarang: Pilih jadwal seleksi"** dan tombol bayar daftar ulang tidak ada di beranda.
3. Judul atas wali calon siswa dobel ("Madrasah Terpadu / Madrasah Terpadu"); judul gelombang di portal calon siswa terpotong.
4. **Akun siswa resmi paling mentah**: halaman `student/home` memakai kartu tata letak login ("Kembali ke situs sekolah"), tanpa navigasi. Isinya hanya NIS, unit, kelas, poin, dan Keluar, padahal deskripsinya menjanjikan jadwal, tugas, dan nilai. `/siswa/tugas` dan `/ujian` (CBT) ada tetapi tidak ditautkan. `/siswa/tagihan` dan `/siswa/akun` adalah halaman portal pendaftar. Peralihan dari pendaftar ke siswa resmi tidak disertai sapaan.
5. Akun wali siswa resmi sudah baik (kartu identitas, ringkasan tagihan dan dompet, 13 menu, hari ini, presensi minggu ini). Kekurangannya: desktop hanya kolom sempit, dan "Agenda" muncul di kisi menu sekaligus di menu bawah.

**Usulan keputusan.**

1. **Tahapan (tampilan saja):** bila hasil sudah diumumkan, tahap 3–4 yang belum selesai tampil "dilewati" (abu-abu, keterangan "Diputuskan panitia tanpa jadwal"), sehingga hanya ada satu tahap "sekarang". Kartu jadwal disembunyikan setelah hasil diumumkan. Satu sumber, `PpdbPortalService` timeline, dipakai oleh portal calon siswa dan wali.
2. **Beranda wali calon siswa:** "Tahap sekarang" memakai tahap aktif yang sama dengan butir 1. Bila ada tagihan daftar ulang terbuka, kartu menampilkan nominal, tenggat, dan tombol **Bayar** (bayar online bila tersedia, bila tidak keterangan kasir). Judul atas memakai nama anak atau "Pendaftaran PPDB", bukan nama sekolah dua kali.
3. **Akun siswa resmi dibangun ulang** dengan cangkang yang sama seperti akun wali (tata letak aplikasi, kartu identitas, menu bawah **Beranda · Tugas · Jadwal · Poin · Akun**). Beranda berisi jadwal pelajaran hari ini, tugas mendekati tenggat, ujian online yang sedang dibuka, poin, dan pintasan ke Hafalan serta Presensi (baca-saja, data yang sama dengan wali). Halaman Akun siswa sendiri (ubah sandi, foto/biodata baca-saja). Sapaan satu kali "Selamat, kamu resmi menjadi siswa" setelah konversi. Siswa **tidak** melihat tagihan; tagihan tetap urusan wali.
4. **Akun wali:** desktop memakai kisi dua kolom (ringkasan di kiri, menu di kanan) tanpa mengubah HP. Kisi menu tidak mengulang menu bawah. Menu baru, masing-masing hanya tampil bila datanya ada untuk anak itu dan semuanya baca-saja:
    - **Ekstrakurikuler**: kegiatan yang diikuti dan jadwalnya (`admin/extracurriculars`).
    - **Asrama**: izin pulang dan kunjungan, khusus siswa berasrama (`admin/dormitory`, `admin/boarding-passes`).
    - **Perpustakaan**: buku yang sedang dipinjam dan tenggat kembali (`admin/book-loans`).
    - **Profil anak**: biodata dan kartu pelajar (`admin/students`, `admin/student-cards`).
    - **Kontak wali kelas**: nama dan tombol WhatsApp ke nomor sekolah atau wali kelas yang diizinkan admin.
5. Semua pekerjaan mengikuti `docs/DESIGN.md` dan mockup **`docs/mockup/akun-siswa-wali.html`** (A1–A9, dibuat Claude 2026-12-05; `menu.html` adalah ekspor SVG yang tidak disunting tangan).

**Keputusan pemilik (2026-12-05).** Mockup A1–A9 disetujui. (a) **Kontak wali kelas:** tombol WhatsApp memakai nomor HP wali kelas bila admin mengizinkan untuk guru itu; bila tidak, nomor sekolah per unit dari Pengaturan; jam layanan dari pengaturan yang sama. (b) **Dompet** keluar dari kisi menu wali karena sudah ditautkan dari kartu ringkasan saldo. (c) Kisi menu wali di HP dikelompokkan Belajar · Kehadiran & adab · Sekolah. (d) Pelaksana P-33: Codex, tinjau Claude tiap tugas.

**Akibat.** Tidak ada perubahan alur, kebijakan uang, atau migrasi untuk butir 1–3. Butir 4 bisa butuh pengaturan admin untuk nomor kontak wali kelas (diputuskan saat tugasnya dikerjakan). Tugas: P-33 di `docs/TODO.md`.

## ADR-062 — Arsip perilaku: pilihan tahun ajaran, riwayat per siswa, dan "arsipkan" pengganti "hapus" (Diterima pemilik 2026-12-05)

**Konteks.** Klien bertanya bagaimana kasus kedisiplinan dan prestasi tetap tersimpan sebagai arsip. Catatan perilaku sudah tidak pernah dihapus (dibatalkan saja, ADR-006), tetapi layar BK hanya menampilkan tahun ajaran aktif, profil siswa hanya tahun ini, dan Prestasi Siswa serta Catatan Konseling masih bisa dihapus permanen.

**Keputusan.**

1. Buku Saku BK, Tindak Lanjut BK, Prestasi Siswa, dan Catatan Konseling punya pilihan **Tahun ajaran** (`?year=`, `App\Support\AcademicYearFilter`; kosong = tahun aktif; id tak dikenal 404). Melihat tahun lalu tidak mengubah tempat catatan baru: tetap masuk tahun aktif, dan Buku Saku menampilkan keterangan itu.
2. Profil siswa (tab Perilaku) menampilkan **Riwayat dari tahun ke tahun**: poin kebaikan/pelanggaran, jumlah catatan dan yang dibatalkan, prestasi lomba, serta tindak lanjut BK beserta status dan catatannya, dengan tautan ke Buku Saku tahun itu.
3. Prestasi Siswa dan Catatan Konseling **diarsipkan, tidak dihapus**: soft delete dengan kolom `archived_at`, `archived_by`, `archive_reason` (alasan wajib). Mengarsipkan prestasi membatalkan catatan perilakunya (poin dikembalikan lewat buku besar). Saringan **Arsip** menampilkan data yang diarsipkan beserta alasan dan pengarsip. Catatan konseling bisa dikembalikan dari arsip; prestasi tidak (poinnya sudah dibatalkan, catat ulang bila keliru). Semua tindakan tercatat di audit.

**Akibat.** Migrasi `2026_12_05_140001`. Tidak ada lagi jalan menghapus permanen data BK dari aplikasi.

## ADR-061 — Poin terlihat oleh siswa, perkembangan bulanan, dan kelayakan kantin yang konsisten (Diterima pemilik 2026-12-05)

**Konteks:** tinjauan fitur reward & punishment menemukan siswa belum bisa melihat poinnya sendiri, wali hanya melihat saldo tanpa perkembangan, dan portal wali menampilkan penawaran kantin dengan tombol "Ajukan tukar" (lewat BK) serta kelayakan yang tidak menghitung minimal saldo kantin (ADR-031).

**Keputusan:**

1. `StudentPointSummaryService` menjadi satu sumber ringkasan poin untuk portal siswa dan wali: saldo, poin per bulan sejak awal tahun ajaran sampai bulan ini (dari catatan perilaku aktif menurut tanggal kejadian; penukaran tidak dihitung), penawaran, dan voucher aktif.
2. Portal siswa mendapat halaman **Poin saya** (`/siswa/poin`, fitur `behavior`, baca-saja) dan kartu poin di beranda. Siswa tidak mengajukan penukaran; penawaran kantin ditukar di kasir dengan kartu siswa.
3. Kelayakan penawaran kantin = `max(biaya, minimal saldo)`, sama dengan `redeemAtCanteen`. Siswa dan wali melihat sisa poin yang kurang.
4. Penawaran bertanda kantin tidak bisa diajukan wali ke BK (server menolak); penawaran lain tetap lewat persetujuan BK.

## ADR-060 — Hasil seleksi diumumkan per pendaftar pada gelombang bertahap (Diterima pemilik 2026-12-05, permintaan klien; mengubah ADR-053/055/057 tentang pengumuman per gelombang)

**Konteks:** Panitia meluluskan MI-0010 "baru2" (Gelombang 1 MI, bertahap) sebelum tanggal wawancara, tetapi akun orang tua dan riwayat tahapan tetap di "Seleksi & Wawancara". Penyebabnya, hasil alur bertahap hanya terlihat setelah **Umumkan hasil** satu gelombang, dan tombol itu menunggu semua pendaftar dinilai. Gelombang 1 MI dibuka 1 Des 2026–30 Jun 2027 dengan wawancara bergulir, sehingga yang lulus harus menunggu sampai gelombang tutup. Jawaban pemilik: hasil **per pendaftar**, panitia bisa **mencentang beberapa pendaftar sekaligus**, dan keputusan **boleh kapan saja** tanpa menunggu wawancara.

**Keputusan:**

1. **Hanya gelombang bertahap.** Gelombang legacy tetap memakai pengumuman per gelombang (`announceWave`), tanpa perubahan.
2. **Kolom baru `ppdb_applicants.result_announced_at`** (datetime, null). Satu sumber kebenaran lewat `PpdbApplicant::isResultAnnounced()`: legacy → `wave->isAnnounced()`; bertahap → `result_announced_at !== null`. Semua pemeriksaan "hasil sudah diumumkan" yang sekarang memakai `wave->isAnnounced()`/`announced_at` untuk hal yang menyangkut **satu pendaftar** (portal, riwayat tahapan, pengumuman, tagihan/pembayaran uang pangkal, persyaratan, konfirmasi daftar ulang, kebijakan kuota/gugur daftar ulang, ubah keputusan) beralih ke helper ini.
3. **Keputusan = pengumuman.** Pada gelombang bertahap, menyimpan keputusan Lulus/Tidak lulus (satu pendaftar atau massal) langsung mengisi `result_announced_at`, menerbitkan tagihan daftar ulang bagi yang lulus, dan mengirim notifikasi ke pendaftar + wali. Dialog konfirmasi menyebut jumlah dan efeknya ("Hasil langsung terlihat di akun pendaftar dan orang tua; tagihan daftar ulang terbit"). Keputusan boleh diambil kapan saja setelah formulir lunas, tanpa syarat kehadiran wawancara. Mengembalikan ke "Belum dinilai" setelah diumumkan tidak diizinkan; mengubah Lulus ↔ Tidak lulus memakai aturan `decision_changed` yang ada (alasan wajib, ditolak bila sudah ada order/pelunasan uang pangkal).
4. **Aksi massal** di Seleksi & Penerimaan: centang beberapa pendaftar → Luluskan / Tidak luluskan, satu transaksi di bawah kunci gelombang (semua atau tidak sama sekali; pesan galat menyebut nama). Kuota gelombang (`quota`) diperiksa untuk seluruh pilihan sekaligus.
5. **Tagihan per pendaftar.** Penerbitan diubah dari `issueForWave` ke per pendaftar (rincian ADR-059 dibekukan saat itu). Tenggat standar 1 bulan dihitung dari `result_announced_at` pendaftar dan disimpan di `ppdb_entrance_bills.due_at`; batas akhir mutlak (`reregistration_final_on`) dan aturan kuota terlambat ADR-057 butir 10–11 tetap. Kebijakan kursi (`PpdbReregistrationPolicy`) menghitung dari tagihan per pendaftar, bukan dari `announced_at` gelombang.
6. **Pengaturan gelombang tidak lagi terkunci oleh pengumuman per pendaftar.** Uang pangkal (ADR-059), jenis/nominal SPP, dan pengaturan wawancara (ADR-058) tetap bisa diubah selama gelombang bertahap belum ditutup panitia; perubahan hanya berlaku untuk tagihan/pemesanan berikutnya (tagihan yang sudah terbit tetap beku). Jadwal wawancara pendaftar yang sudah diputuskan tidak bisa dipilih/dipindah lagi.
7. **Tombol "Umumkan hasil" per gelombang** pada alur bertahap diganti ringkasan (sudah diumumkan / belum dinilai). `announced_at` gelombang bertahap tidak lagi diisi oleh alur ini; data lama yang sudah terisi tetap dihormati (gelombang tersebut dianggap semua pendaftar sudah diumumkan: helper mengembalikan true bila `wave->announced_at` terisi).
8. **Data produksi:** pendaftar bertahap yang sudah berkeputusan tetapi belum diumumkan (Gelombang 1 MI: 2 lulus per 2026-12-05) **tidak** diumumkan otomatis oleh migrasi; panitia mencentang lalu mengumumkan dari layar baru.

## ADR-059 — Rincian komponen uang pangkal per kelamin dan nominal SPP daftar ulang yang diketik panitia (Diterima pemilik 2026-12-05, permintaan klien)

**Konteks:** klien meminta tab uang pangkal berbentuk daftar komponen (Uang Pembangunan, Seragam, Bangku, …) yang bisa ditambah, diubah, dan dihapus, dengan pilihan putra/putri dan total termasuk SPP bulan pertama (gambar WhatsApp 2026-12-05 12.11.50). Sebelumnya hanya satu nominal (opsional per kelamin) dan SPP mengikuti tarif jenis SPP.

**Keputusan (jawaban pemilik):**

1. Komponen disimpan per gelombang dan per kelamin di `ppdb_waves.entrance_components` (`{L: [...], P: [...]}`, nama + nominal positif, 1–20 baris per kelamin). Total per kelamin disalin ke `entrance_fee`/`entrance_fee_male`/`entrance_fee_female` sehingga penerbitan, cek siap, kuota, dan Midtrans tetap memakai jalur lama.
2. **Satu pos kas** Uang Pangkal PPDB untuk semua komponen. Pencatatan kas, kunci, dan Midtrans (satu baris uang pangkal + satu baris SPP) tidak berubah.
3. SPP bulan pertama tetap wajib terhubung ke jenis SPP unit (diperlukan untuk invoice SPP lunas saat konversi), tetapi nominalnya boleh diketik (`ppdb_waves.spp_amount`; kosong = tarif jenis SPP).
4. Rincian komponen dibekukan ke `ppdb_entrance_bills.entrance_lines` saat tagihan terbit dan tampil per baris di tagihan siswa/wali. Tagihan lama tanpa rincian tampil sebagai satu baris "Uang pangkal".
5. Pengaturan terkunci setelah pengumuman (sama seperti sebelumnya). `configureFee` nominal tunggal tetap ada dan menghapus rincian.

## ADR-058 — Dashboard PPDB dan pengaturan wawancara per gelombang (Diterima pemilik 2026-12-05, permintaan klien; mengubah ADR-057 butir 3)

**Konteks:** Klien meminta satu layar ringkasan PPDB (gambar WhatsApp 12.17.57): angka pendaftar, kalender jadwal wawancara per minggu dengan kuota per jam, daftar peserta hari terpilih, dan menu cepat. Klien juga ingin jam, kuota, dan lama waktu memilih wawancara bisa diatur panitia, tidak terpaku pada angka di `config/ppdb.php` (ADR-057 butir 3). Dikerjakan pemilik bersama Claude di mesin lokal (`ce282b4`), ditinjau dan dipasang Claude di server.

**Keputusan:**

1. **Menu Dashboard PPDB** (`admin.ppdb.dashboard`, izin `students.manage`) menjadi menu pertama grup Penerimaan Siswa. Cakupan: **satu tahun ajaran**, semua gelombang dan unit dalam cakupan pengguna (`UnitScope`); unit dan gelombang hanya saringan opsional. Tahun bawaan: tahun gelombang yang masih berjalan, selain itu yang terbaru.
2. **Isi:** lima kartu angka (pendaftar, lulus, sudah terjadwal, belum memilih jadwal, sudah diwawancarai), strip minggu Senin–Jumat dengan kuota per jam, daftar peserta hari terpilih (No. daftar, Nama, L/P, Jam, Status, Aksi pindah jadwal), menu cepat, dan pengaturan wawancara. Ekspor jadwal wawancara memakai `TableExport`. "Belum memilih" hanya dihitung pada alur bertahap (formulir lunas, keputusan pending, tanpa jadwal, tidak gugur).
3. **Tanpa gelombang/jadwal (arahan pemilik):** halaman tidak diganti ajakan "Buka Pengaturan PPDB". Tata letak tetap tampil dengan angka 0 dan jam/kuota bawaan konfigurasi; tanggal awal hari kerja terdekat.
4. **Pengaturan wawancara per gelombang** (`ppdb_waves.interview_hours` JSON, `interview_capacity`, `interview_window_days`; null = bawaan `config/ppdb.php`, dibaca lewat `PpdbWave::interviewSettings()`). Jam bulat 06.00–16.00 per hari Senin–Jumat (minimal satu jam), kuota 1–50 per jam, jendela 1–15 hari kerja. Durasi tetap dari konfigurasi. Hanya untuk gelombang bertahap yang **belum diumumkan**; disimpan di bawah kunci gelombang, audit `ppdb.interview_configured`. Diubah dari tab jadwal detail gelombang dan dari Dashboard.
5. **Berlaku untuk pilihan berikutnya.** Peserta yang sudah terjadwal tidak dipindah. Kuota sesi **mendatang** pada jam tetap ikut disamakan saat pengaturan disimpan, agar layar panitia dan portal sama. Gelombang tanpa jam sama sekali tidak menawarkan jendela pilih.
6. **Kuota saat menempatkan** (tinjauan Claude): pemesanan lewat tanggal+jam memakai kuota gelombang (slot jam tetap disamakan oleh `findOrCreateSlot`, seperti ADR-057). Penempatan panitia lewat ID sesi jam tetap dibatasi `min(kuota sesi, kuota gelombang)`, sehingga kuota sesi yang diturunkan panitia tetap dihormati.

## ADR-057 — Jadwal wawancara otomatis dan aturan daftar ulang PPDB (Diterima pemilik 2026-12-05, permintaan klien; revisi 1 menggantikan versi pagi)

**Konteks:** Klien merinci alur PPDB bertahap: jadwal wawancara muncul otomatis setelah formulir lunas, berupa 5 hari kerja efektif dengan jam tetap dan kuota 2 per slot; daftar ulang (uang pangkal + SPP bulan pertama) terbit saat pengumuman, dengan tenggat 1 bulan, batas akhir mutlak, dan aturan kuota bagi yang terlambat. Pemilik memilih jawaban untuk empat hal yang tidak dirinci klien (butir 5, 9, 10, 11). Pelaksana ditunjuk pemilik: Codex (5.6 Luna high). Claude meninjau tiap tugas; tugas uang (risiko T) wajib memperbarui `docs/PAYMENTS.md`.

### A. Jadwal wawancara

1. **Muncul otomatis** di akun orang tua dan akun pendaftar begitu biaya formulir lunas (kasir atau Midtrans). Panitia tidak lagi membuat sesi manual untuk alur ini.
2. **Jendela 5 hari kerja efektif**, mulai H+1 dari tanggal lunas formulir (`fee_paid_at`, tanggal WITA). Sabtu, Ahad, dan tanggal libur di **Kalender Sekolah** (`school_holidays`, `is_day_off`, unit pendaftar atau semua unit) dilewati. Contoh klien: bayar Sab 5 Des → 7–11 Des; bayar Rab 9 Des → 10, 11, 14, 15, 16 Des; bayar Rab 23 Des dengan libur 25 Des → 24, 28, 29, 30, 31 Des. Jendela dihitung di server dari data terkini (libur yang ditambahkan belakangan ikut menggeser).
3. **Jam tetap, durasi 60 menit:** Senin–Kamis 08.00, 09.00, 10.00, 11.00; Jumat 08.00, 09.00, 10.00. **Kuota 2 pendaftar per slot.** Disimpan sebagai konfigurasi satu pintu (mis. `config/ppdb.php`), bukan angka tersebar.
4. **Slot = `ppdb_selection_sessions`.** Sesi dibuat saat pertama kali dipesan (find-or-create per gelombang + `starts_at`, kapasitas 2) di bawah kunci gelombang. Dengan begitu yang sudah memilih otomatis tampil di menu Jadwal Seleksi admin.
5. **Tidak memilih dalam jendela** (pilihan pemilik): pendaftar tetap aktif dan ditandai "Belum memilih jadwal" di admin; panitia menempatkannya manual. Tidak ada gugur otomatis karena tidak memilih; `ppdb:disqualify-unbooked` tidak berlaku untuk alur ini.
6. **Terkunci setelah memilih:** pendaftar/wali tidak bisa mengganti; tampil "Hubungi panitia untuk mengganti jadwal" + kontak gelombang. Panitia memindahkan atau menempatkan lewat Jadwal Seleksi (alasan wajib), boleh di luar jendela, tetap hari kerja non-libur dan tidak melebihi kuota.
7. **Status slot real-time:** "Tersedia 2 slot", "Tersedia 1 slot · Sudah dipilih 1 orang", "Penuh" (penuh terkunci). Data dimuat ulang berkala selama pemilihan terbuka (polling ringan); server tetap memeriksa kuota saat menyimpan.
8. Sesi manual lama (termasuk akhir pekan) tidak ditawarkan ke pendaftar; tetap bisa dipakai panitia untuk penempatan/riwayat. Batas pilih sesi gelombang tidak dipakai pada alur ini.

### B. Daftar ulang (uang pangkal + SPP bulan pertama)

9. **Tagihan terbit saat pengumuman lulus** (mekanisme `ppdb_entrance_bills` yang ada) dan berisi dua bagian: uang pangkal (tarif gelombang, L/P) + **SPP bulan pertama** (pilihan pemilik: dari tarif SPP unit). Karena satu unit bisa punya lebih dari satu jenis SPP aktif (MI saat ini: "SPP MI" Rp350.000 dan "SPP Bulanan MI" Rp250.000), panitia **memilih jenis SPP** di pengaturan gelombang. Nominal dibekukan pada tagihan saat terbit. Kas mencatat dua bagian ke akun masing-masing. Saat dikonversi menjadi siswa, SPP bulan pertama tahun ajaran (bulan `starts_on`) tercatat **lunas** dan tidak ditagih lagi oleh penagihan massal (pola `paidPpdbEntranceStudentIds`).
10. **Tenggat standar 1 bulan** sejak pengumuman (sudah ada). Hari libur tidak menggeser tenggat. **Batas akhir mutlak diatur per gelombang** (pilihan pemilik); Gelombang 1 MI diisi 1 Juni 2027. Lewat batas akhir (akhir hari WITA), semua yang belum lunas otomatis gugur.
11. **Kuota (pilihan pemilik): kuota gelombang, yang tepat waktu dilindungi.** Kursi terpakai = lulus & tidak gugur yang sudah lunas, ditambah yang belum lunas tetapi masih dalam tenggat standar. Yang terlambat (lewat 1 bulan, sebelum batas akhir) boleh membayar **tanpa persetujuan panitia** selama kursi terpakai < kuota (dicek di bawah kunci gelombang). Begitu kursi terpakai ≥ kuota, pembayaran terlambat ditolak dan pendaftar terlambat yang belum lunas otomatis gugur ("Kuota terpenuhi"). Dana Midtrans yang tiba saat kursi sudah habis atau lewat batas akhir masuk antrean tinjauan untuk dikembalikan, tidak memberi kursi. Persetujuan terlambat panitia (`approveLate`) tidak lagi diperlukan untuk alur ini.
12. **Peringatan di halaman tagihan** (orang tua dan pendaftar) saat lewat tenggat standar dan belum lunas, teks klien: "Masa tenggat pembayaran Anda telah lewat. Anda masih dapat melakukan pembayaran, namun penetapan kursi bergantung pada sisa kuota penerimaan. Jika kuota terpenuhi oleh pendaftar lain yang membayar lebih dulu, maka status kelulusan Anda otomatis gugur."

### C. Data produksi

13. Gelombang 1 MI saat ini hanya punya sesi manual akhir pekan (#1–#3 data contoh, #7 uji pemilik); MI-0009 (uji) memesan #3. Setelah dipasang, panitia menempatkan ulang bila perlu. Perubahan data produksi hanya atas izin pemilik.

## ADR-056 — Wali boleh memilih jadwal seleksi anak dari portal wali (Diterima pemilik 2026-12-05)

**Konteks:** ADR-053 menempatkan pemilihan sesi seleksi di akun pendaftar saja. Saat uji MI-0009, wali hanya melihat "Lihat tagihan" di beranda dan tidak tahu jadwal dipilih dari akun anak; slot berkas model lama juga tampil pada gelombang bertahap sehingga unggahan wali ditolak tanpa pesan.

**Keputusan pemilik:**

1. Wali yang terhubung ke pendaftar (nomor HP wali, atau relasi siswa setelah konversi) memilih/mengganti jadwal dari kartu PPDB beranda wali. Aturan dan audit sama dengan portal pendaftar (`PpdbSelectionSessionService::book`: formulir lunas, sebelum batas pilih sesi, sesi aktif berkuota yang belum dimulai). Rute `guardian.ppdb.session.book`.
2. Payload jadwal satu sumber: `PpdbPortalService::selectionBooking`, dipakai beranda pendaftar dan beranda wali; tampilan bersama `components/ppdb/selection-schedule.tsx`.
3. Persyaratan tetap bertahap: pada gelombang bertahap kartu wali tidak menampilkan slot berkas lama; setelah tahap persyaratan terbuka, kartu memberi tahu bahwa isian dan unggah dilakukan dari akun pendaftar (menu Berkas). Lanjutan (pemilik, 2026-12-05): halaman `guardian.ppdb.requirements` (`/wali/ppdb/{id}/persyaratan`) memakai komponen bersama `components/ppdb/staged-requirements.tsx` (juga dipakai menu Berkas portal pendaftar); kartu wali menampilkan tombol **Lengkapi** saat tahap terbuka; berkas dilihat lewat `guardian.ppdb.documents.download`.
4. Notifikasi PPDB yang menautkan halaman pendaftar (`/siswa...`) diarahkan ke halaman wali setara untuk akun wali (`/siswa/tagihan` → `/wali/tagihan`, lainnya → `/wali`).

## ADR-055 — Susunan menu panitia PPDB mengikuti urutan kerja (disetujui pemilik, 2026-12-05)

**Konteks:** ADR-053 menetapkan empat menu panitia. Hasil audit ujung ke ujung 2026-12-05 menemukan dua pekerjaan harian panitia yang letaknya salah. Pertama, kehadiran seleksi dan jadwal ulang hanya bisa dicatat lewat dialog per pendaftar di Data Pendaftar, padahal satu sesi bisa berisi 15 peserta. Kedua, tombol "Umumkan hasil" ada di baris gelombang di Pengaturan PPDB, padahal mockup P8 menaruhnya di halaman Seleksi. Pengaturan bertahap (alur, uang pangkal, sesi, persyaratan) juga tersembunyi di satu dialog panjang di balik tombol "Alur". Pemilik menyetujui penyesuaian ("oke silahkan sesuaikan").

**Keputusan:** susunan sidebar Penerimaan Siswa menjadi lima menu, urut sesuai kerja panitia. Ini mengubah butir "empat menu" ADR-053.

1. **Pengaturan PPDB**: daftar gelombang. Pengaturan alur bertahap pindah ke **halaman detail gelombang** (`/admin/ppdb/pengaturan/{wave}`) dengan tab Umum, Alur & Batas, Uang Pangkal, Sesi Seleksi, dan Persyaratan. Dialog `StagedWaveDialog` dihapus setelah halaman detail siap.
2. **Data Pendaftar**: tetap. Dialog pendaftar tetap memuat kehadiran dan jadwal ulang sebagai jalan pintas.
3. **Pembayaran PPDB**: tetap (formulir, uang pangkal, persetujuan terlambat).
4. **Jadwal Seleksi** (baru, `/admin/ppdb/jadwal-seleksi`, izin `students.manage`, cakupan `UnitScope`): pilih gelombang bertahap, lalu daftar sesi (tanggal, jam, terisi/kuota, hadir/tidak hadir/belum dicatat). Daftar peserta per sesi bisa dicentang untuk **catat Hadir / Tidak hadir massal**, dan tersedia **Pindah sesi** beralasan. Semua aksi lewat service yang sudah ada: `recordAttendance` dipanggil per peserta dalam satu transaksi, dan `reschedule` dipakai untuk pindah sesi. Aturannya tidak berubah: kehadiran baru bisa dicatat setelah sesi dimulai, dan pengumuman menolak gelombang yang sudah diumumkan.
5. **Seleksi & Penerimaan**: tombol **Umumkan hasil** pindah ke sini, per gelombang yang dipilih di filter. Dialog P8 menampilkan ringkasan lulus/tidak lulus/belum dinilai, dan tombol nonaktif bila masih ada yang belum dinilai atau belum hadir. Setelah diumumkan, tombolnya menjadi "Atur hasil". Baris gelombang di Pengaturan hanya menampilkan status "Sudah diumumkan" tanpa tombol aksi.

**Akibat:** rute lama tetap (`admin.ppdb.waves.announce` dan seterusnya) supaya tes dan audit tidak berubah. Yang berubah hanya letak UI dan satu halaman baru. Mockup: `docs/mockup/ppdb-portal.html` P7 (sidebar lima menu), P7b (Jadwal Seleksi), dan P8 (letak tombol).

**Pelaksanaan butir 1 dan perapian bahasa (Claude atas perintah pemilik, 2026-12-05):** halaman detail gelombang memakai lima tab: Pendaftaran, Jadwal seleksi (batas pilih jadwal + daftar jadwal), Uang pangkal, Persyaratan, Informasi. Tab menandai bagian yang belum diatur. Gelombang baru langsung membuka tab Jadwal seleksi. Istilah layar: "jadwal" (bukan sesi), "Jadikan siswa" (bukan konversi), "Formulir lunas" (bukan lunas administrasi); kode ADR, versi, dan kunci internal tidak ditampilkan. **Aturan baru:** situs tidak menerima pendaftar untuk gelombang bertahap yang hasilnya sudah diumumkan atau yang tahun ajarannya sudah dimulai.

## ADR-054 — PPDB runtut per jenjang dan akses portal bertahap (bisnis disetujui pemilik, 2026-12-04)

Pemilik menetapkan alur pendaftaran online dengan akun otomatis atau offline dengan akun dibuat panitia, pelunasan formulir, pemilihan sesi yang disediakan sekolah, seleksi/wawancara, pengumuman, pelunasan uang pangkal sekali bayar dalam satu bulan kalender, pengisian data dan unggah berkas, verifikasi, lalu konversi dengan rombel tujuan. Akses calon siswa mengikuti tahapan tersebut pada navigasi dan server.

Biaya formulir diatur sekolah. Uang pangkal dapat berbeda menurut unit MI/RA/TPQ dan jenis kelamin. Nominal khusus laki-laki/perempuan memakai nominal umum gelombang bila belum diisi. Nilai tagihan dan tenggat dibekukan saat pengumuman melalui layanan tagihan yang sudah tersedia.

Rancangan persyaratan MI/RA dapat dimuat dan diedit sebelum disimpan sekolah. NISN dan sekolah asal mendukung kondisi belum ada. Rancangan ini membantu pendataan dan bukan sertifikasi daftar unggah wajib universal EMIS. Rujukan meliputi Kepdirjen Pendis 10041/2025 untuk PMB 2026/2027 dan penjelasan operator EMIS pada November 2026, tercatat dalam HANDOFF.

**Tambahan pemilik 2026-12-04 — pendaftar berhenti di tengah:** data dan nama pendaftar yang belum menyelesaikan tahapan tetap tercatat dan tetap bisa melanjutkan selama gelombang/sesi pendaftarannya masih berjalan. Begitu tahun pelajaran gelombang itu efektif dimulai (`academic_years.starts_on`, WITA), pendaftaran yang belum dikonversi **berakhir**: tidak bisa melanjutkan tahap apa pun dan harus mendaftar baru di tahun ajaran berikutnya. Data lama tidak dihapus (riwayat). _Usulan teknis (Claude):_ status turunan `kedaluwarsa` dihitung dari `starts_on` tanpa kolom baru bila memungkinkan; semua aksi pendaftar (bayar formulir/pangkal, pilih sesi, unggah, isian) dan konversi ditolak di server; portal menampilkan pemberitahuan "Pendaftaran berakhir, silakan daftar pada tahun ajaran berikutnya"; daftar panitia memberi filter/lencana Kedaluwarsa. Order pembayaran pending milik pendaftar kedaluwarsa tidak boleh dilunasi otomatis tanpa keputusan (perlu ditinjau terhadap PAYMENTS.md).

**Tambahan pemilik 2026-12-05 — permintaan klien PPDB:** (1) Batas usia calon siswa **diatur bebas oleh panitia per gelombang** (jadi per jenjang), tanpa angka bawaan di kode; usia dihitung per tanggal mulai tahun ajaran gelombang; pendaftaran situs maupun input panitia di luar batas **ditolak**; data lama yang tanggal lahir/gelombangnya tidak diubah tetap bisa disunting. (2) Gelombang 1 (TA 2027/2028) dialihkan dari legacy ke alur bertahap meskipun sudah berpendaftar (data uji). (3) Portal wali perlu menampilkan calon siswa (pendaftar) sebagai anak, beserta Tagihan dan Riwayat PPDB-nya.

Rincian implementasi untuk tinjauan Claude mencakup kolom tarif opsional di ppdb_waves, linimasa delapan tahap, pembacaan persyaratan secara batch, serta kewajiban rombel tujuan bagi konversi alur bertahap. Gelombang baru melalui menu memakai staged. Data historis tetap dibaca berdasarkan flow yang tersimpan, sehingga pengalihan gelombang lama memerlukan persiapan sesi dan tenggat oleh sekolah.

---

## ADR-001 — Laravel 13 + Inertia 3 + React 19 + shadcn/ui (Diterima, 2026-11-26)

**Konteks:** pemilik memakai shadcn/ui dan menginginkan hasil yang rapi dan tidak terlihat "AI slop". Repo PIB memakai Livewire; repo penilaian-tahfidz memakai Inertia.
**Keputusan:** starter kit resmi `laravel/react-starter-kit` (cabang `main`): Inertia 3, React 19, TypeScript, Tailwind 4, shadcn/ui, Fortify, Wayfinder.
**Akibat:** komponen shadcn dapat dipakai langsung; logika domain dari PIB (PHP) tetap dapat di-port; UI Livewire PIB tidak dipakai ulang. Satu bahasa frontend (TSX).
**Alternatif ditolak:** Livewire 4 + Blade (shadcn tidak tersedia resmi; menyalin gaya secara manual memperbesar risiko inkonsistensi).

## ADR-002 — Monolit dengan Service + Domain (Diterima)

Satu aplikasi Laravel. Penulisan data hanya lewat `app/Services`; perhitungan murni di `app/Domain`. Tanpa microservice, tanpa API terpisah untuk UI.

## ADR-003 — MySQL/MariaDB di produksi, SQLite untuk tes cepat (Diterima)

Tes default di SQLite in-memory. Tes yang menyangkut lock, konkurensi, dan ledger diberi `->group('mysql')` dan dijalankan terhadap MariaDB lokal di `composer check:mysql` (T-005). Dilarang SQL khusus dialek.

## ADR-004 — Multi-unit dalam satu yayasan, bukan multi-tenant (Diterima)

Tabel `units` (MI, RA, TPQ). Data milik unit difilter oleh scope dan policy. Tidak ada database per sekolah, tidak ada branding per unit.

## ADR-005 — Notifikasi wali lewat Web Push + kotak masuk; WhatsApp disiapkan, tidak aktif (Diterima)

Web Push gratis dan memberikan notifikasi melayang dengan suara. Setiap notifikasi juga disimpan di channel `database` agar tidak hilang. Channel WhatsApp dibuat sebagai antarmuka (`WhatsAppChannel` no-op) agar dapat diaktifkan nanti tanpa mengubah kelas notifikasi.

## ADR-006 — Uang dan poin memakai ledger append-only (Diterima)

`wallet_entries` dan `point_entries` tidak pernah di-update atau dihapus. Koreksi = entri pembalik. Kolom saldo hanyalah cache yang diperbarui di transaksi yang sama (dengan `lockForUpdate`) dan diverifikasi harian. Alasan: aplikasi lama menunjukkan saldo yang tidak konsisten antar-halaman; ledger membuat setiap rupiah dan poin dapat ditelusuri.

## ADR-007 — Midtrans via Laravel HTTP Client, tanpa SDK resmi (Diterima)

SDK `midtrans/midtrans-php` memakai konfigurasi statis global yang sulit dites. Endpoint yang dipakai hanya dua (Snap create, Get Status). `MidtransClient` tipis + `Http::fake()` di tes. Verifikasi signature di `App\Domain\Payments\MidtransSignature` (sudah ada, 11 tes).

## ADR-008 — Kartu QR dengan token acak + scanner barcode sebagai input utama (Diterima)

Token 32 byte acak (bukan NIS) yang disimpan sebagai hash, dapat dicabut. Scanner barcode USB/Bluetooth (bekerja sebagai keyboard) adalah jalur utama karena murah dan cepat; kamera adalah alternatif. Biometrik di luar cakupan.

## ADR-009 — Kelebihan bayar online masuk saldo kantin (Usulan — konfirmasi klien)

Bila tagihan sudah lunas lewat kasir sebelum webhook Midtrans tiba, kelebihan bayar dicatat sebagai saldo kantin siswa dan bendahara diberi tahu. Alternatif: dikembalikan manual oleh bendahara. Default sampai diputuskan: saldo kantin.

**Pembaruan 2026-11-28 (keputusan pemilik atas U-05): dimatikan dulu.** Bawaan `PAYMENTS_OVERPAYMENT_TO_WALLET=false`: kelebihan bayar hanya masuk antrean "Perlu ditinjau" (alasan Kelebihan bayar) dan bendahara diberi tahu; pengembalian diputuskan manual. Menyalakan flag mengaktifkan perilaku saldo kantin di atas tanpa perubahan kode.

## ADR-010 — Pembayaran online hanya pelunasan penuh per tagihan (Diterima)

Wali boleh memilih beberapa tagihan, tetapi tiap tagihan dibayar penuh. Cicilan hanya lewat kasir. Alasan: alokasi parsial online menambah kasus tepi tanpa manfaat besar bagi klien.

## ADR-011 — Notifikasi dikirim setelah commit lewat antrean (Diterima)

`ShouldQueueAfterCommit` untuk semua notifikasi domain. Worker antrean wajib berjalan di produksi (Supervisor, lihat DEPLOYMENT).

## ADR-012 — Zona waktu WITA (Diterima)

Kolaka, Sulawesi Tenggara = `Asia/Makassar`. Semua "hari sekolah" (`school_date`, `log_date`) dihitung dalam WITA. Sudah dikonfigurasi di fondasi.

## ADR-013 — Desain mengikuti standar-ui-project + antislop, font Plus Jakarta Sans (Diterima)

Lihat DESIGN.md. Override terhadap standar global dicatat di DESIGN.md §8 (disalin ke `standar-ui-project/projects/madrasah-terpadu/` di T-007).

## ADR-014 — Registrasi publik dimatikan; akun dibuat oleh sekolah (Diterima)

Akun wali dibuat lewat impor/data induk dengan password awal acak. Tidak ada halaman daftar publik.

## ADR-015 — Wajib ganti password saat login pertama dinonaktifkan sementara (Diterima, 2026-11-26)

**Keputusan pemilik:** fitur paksa ganti password (`must_change_password`) **tidak dibangun** untuk saat ini. Pengguna tetap dapat mengganti password sendiri di halaman Akun, dan admin dapat me-reset password.
**Akibat:** kolom `must_change_password` tidak dibuat; tidak ada middleware atau redirect paksa. Bila diaktifkan kembali nanti: migration baru + ADR baru.
**Agen:** jangan menambahkan kolom, middleware, atau alur paksa ganti password.

## ADR-016 — Syarat ujian: tagihan wajib lunas (Diterima, 2026-11-26; semula U-07)

**Jawaban klien:**

1. Ujian memakai **CBT**. Bila ujian kertas, cukup **peringatan** (bukan blokir sistem).
2. Tagihan yang wajib lunas **ditentukan bendahara/admin** per periode ujian: SPP sampai bulan tertentu, dan boleh ditambah tagihan lain sesuai kebijakan sekolah.
3. Siswa yang belum lunas dapat diberi **dispensasi oleh admin** (hak prerogatif sekolah).
4. Berlaku untuk **MI dulu**; unit lain menyusul tanpa ubah desain.

**Desain:**

- **Periode ujian** (`exam_periods`): unit, nama (mis. "PAS Ganjil"), jenis pelaksanaan `cbt` | `kertas`, tanggal mulai–selesai, status draf/aktif/selesai. Dibuat bendahara/admin.
- **Syarat tagihan** (`exam_period_requirements`): daftar aturan per periode: jenis tagihan + batas periode tagihan (mis. SPP s.d. Nov 2026), atau tagihan sekali tertentu (mis. Kegiatan). Siswa **layak** bila semua tagihan yang cocok dengan syarat berstatus lunas (sisa 0). Cicilan sebagian = belum layak.
- **Dispensasi** (`exam_eligibility_overrides`): hanya **admin**; alasan wajib, berlaku untuk satu periode, dapat dicabut; tercatat lewat `AuditLogger`. Tidak mengubah tagihan atau saldo.
- **Kelayakan dihitung saat dibaca** dari tagihan + dispensasi (tidak disimpan sebagai kolom), sehingga pembayaran Midtrans yang masuk langsung membuat siswa layak tanpa sinkronisasi.
- **CBT:** ujian CBT (ADR-020) terhubung ke periode ujian; gerbang kelayakan dijalankan di Service saat siswa memulai sesi, bukan di browser.
- **Kertas:** tidak ada blokir. Panitia/pengawas mendapat daftar siswa belum layak per rombel (cetak), dan layar daftar menampilkan peringatan; keputusan di ruang ujian tetap pada sekolah.
- **Wali:** kartu "Perlu tindakan" di beranda saat periode aktif dan anak belum layak, berisi tagihan yang harus dilunasi + tombol bayar. Notifikasi `billing` H-7 dan H-1 sebelum tanggal mulai (maks satu per hari).
- **Hak akses:** bendahara & admin membuat periode dan syarat; hanya admin memberi/mencabut dispensasi; wali kelas melihat daftar rombelnya (baca saja).

**Jawaban lanjutan (2026-11-26):** CBT dibangun **native** di aplikasi ini (ADR-020). Karena itu endpoint API dan ekspor untuk CBT luar **tidak dibuat**; kelayakan diperiksa langsung saat siswa masuk ujian CBT (siswa tidak layak melihat pesan netral "Hubungi admin sekolah" tanpa menyebut nominal). Ekspor daftar tetap ada untuk ujian kertas.

**Risiko:** menahan hak ujian karena biaya bisa berbenturan dengan kebijakan Kemenag/dinas setempat dan sering dikeluhkan wali. Yayasan perlu memastikan aturan ini sesuai ketentuan dan tertulis di tata tertib/perjanjian pembayaran. Dispensasi admin menjadi katup pengaman.

**Akibat:** PRD §4.4 + FR-FIN ditambah aturan kelayakan ujian; SCHEMA §D ditambah tiga tabel di atas; TODO Fase 6 ditambah tugas: periode & syarat, perhitungan kelayakan + dispensasi, ekspor/endpoint CBT, kartu & notifikasi wali, daftar peringatan ujian kertas; mockup ditambah layar "Kelayakan ujian" dan kartu beranda wali.

## ADR-017 — Hafalan Qur'an, Hadits, dan Do'a (Diterima, 2026-11-26; semula U-08)

**Permintaan klien:** setoran hafalan punya tiga jenis: Qur'an, Hadits, Do'a. Materi hadits dan doa diinput oleh admin.

**Desain:**

- Qur'an tetap seperti sekarang (rentang surah:ayat, `surahs`, `memorized_ayahs`, ziyadah/murajaah).
- Tabel baru `memorization_materials` (master, dikelola **admin**): `unit_id null`, `kind` (`hadith|prayer`), `title` (mis. "Doa sebelum makan"), `arabic_text text null`, `translation text null`, `source string null` (perawi/kitab untuk hadits), `sort_order`, `is_active`. Pola CRUD biasa; materi yang sudah punya setoran hanya dinonaktifkan, tidak dihapus.
- `memorization_records` ditambah `kind` (`quran|hadith|prayer`) dan `memorization_material_id null`; kolom surah/ayat hanya wajib bila `kind = quran`. Validasi di Domain, bukan di browser.
- `memorization_targets` ditambah `kind`; target hadits/doa berupa daftar materi (`material_ids json`), bukan rentang ayat. Progres = jumlah materi lulus / jumlah materi target.
- Rubrik berversi dipakai untuk ketiga jenis; tiap jenis boleh punya rubrik sendiri (mis. Qur'an: kelancaran, tajwid, makhraj; doa: kelancaran, makhraj).
- Wali melihat progres per jenis (tab Qur'an / Hadits / Do'a di Riwayat > Hafalan).

**Jawaban klien (2026-11-26):** hadits dan doa **tanpa** ziyadah/murajaah; murajaah hanya untuk Qur'an. Jadi `memorization_records.type` hanya wajib bila `kind = quran` dan bernilai null untuk hadits/doa.
**Akibat:** PRD §4.10, SCHEMA (§ setoran), TODO Fase 11 (T-1102, T-1104, T-1105 diperluas + tugas baru master hadits/doa), REUSE_MAP §3 catatan, mockup 09 dan 14 diperbarui.

## ADR-018 — Penghitung kesalahan dengan PageDown/PageUp dan tombol ± (Diterima, 2026-11-26; semula U-09)

**Permintaan klien:** menghitung kesalahan saat setoran/penilaian bisa dengan tombol Page Up/Page Down di laptop, dan tombol tambah/kurang di HP.

**Desain** (komponen `MistakeCounter` di `components/app`, dipakai untuk kriteria rubrik mode `deduction` dan nilai PIB):

- Satu kriteria **aktif** pada satu waktu (ditandai ring `--primary` + teks "aktif"); pindah kriteria dengan Tab/klik atau tombol panah kiri/kanan.
- Di halaman penilaian, **PageDown = tambah 1, PageUp = kurang 1** pada kriteria aktif, tanpa perlu fokus di input. Alasan: tombol "next" pada presenter/clicker nirkabel mengirim PageDown, sehingga guru bisa menambah kesalahan sambil menyimak tanpa melihat layar. Tombol ini tidak berlaku saat fokus di kolom teks (catatan).
- Di HP: tombol − dan + minimal 44 px di kiri-kanan angka; angka besar `tabular-nums`. Tahan untuk ulang tidak dipakai (rawan salah hitung).
- Nilai tidak bisa kurang dari 0 atau melebihi batas kriteria; perubahan diumumkan lewat `aria-live` ("Tajwid: 3 kesalahan") dan getaran pendek di HP bila didukung.
- Nilai akhir dihitung ulang langsung di layar sebagai pratinjau; nilai resmi dihitung ulang di server (`RubricScorer`/`PibScore`).

**Jawaban klien (2026-11-26):** arah tombol disetujui (PageDown = tambah, PageUp = kurang).
**Akibat:** DESIGN.md §4 ditambah `MistakeCounter`; T-1104 dan T-1106 KP ditambah perilaku keyboard + tes; mockup 09 diperbarui.

## ADR-019 — Sholat 5 waktu sebagai item pembiasaan tetap (Diterima, 2026-11-26; semula U-10)

**Permintaan klien:** admin boleh menambah atau mengurangi kegiatan pembiasaan, tetapi sholat 5 waktu harus selalu ada.
**Sudah tercakup:** item pembiasaan sudah berupa master yang dikelola admin (T-1001, `habit_items`). "Mengurangi" = menonaktifkan; item yang sudah punya catatan tidak dihapus agar riwayat dan nilai sikap tetap utuh.
**Tambahan:**

- `habit_items` ditambah `is_locked bool` (default false). Seeder membuat lima item terkunci untuk semua unit: Sholat Subuh, Dzuhur, Ashar, Maghrib, Isya (aspek `spiritual`).
- Item terkunci **tidak bisa dihapus, dinonaktifkan, atau diganti nama/aspeknya**; admin hanya boleh mengubah urutan. Dijaga di Service + Policy (bukan hanya disembunyikan di UI) dan dites.
- Di UI daftar item, item terkunci ditandai ikon gembok + tooltip "Item wajib sekolah"; tombol hapus/nonaktif tidak ditampilkan.
  **Jawaban klien (2026-11-26):** cukup nama waktunya: Subuh, Dzuhur, Ashar, Maghrib, Isya.
  **Akibat:** SCHEMA `habit_items` + kolom `is_locked`; KP T-1001 ditambah aturan item terkunci + tes; mockup 15 (centang wali) menampilkan lima waktu sholat.

## ADR-020 — CBT native di Madrasah Terpadu (Diterima, 2026-11-26; semula U-11)

**Keputusan pemilik:** CBT dibangun di dalam aplikasi ini (bukan aplikasi terpisah), merujuk repo `ilhamrizqiawan21/CBT-Sekolah` (Express + EJS + MySQL, untuk MTs Al-Ihsan) dengan penyempurnaan. **Mengubah PRD §2**: "CBT/ujian online" keluar dari daftar bukan-tujuan; unit pertama **MI**.

**Yang di-port dari CBT-Sekolah (aturan dan pelajarannya, bukan kodenya):**

| CBT-Sekolah                                                                                                      | Di sini                                                     | Catatan                                                                                          |
| ---------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------- | ------------------------------------------------------------------------------------------------ |
| Tipe soal PG, menjodohkan (all-or-nothing), essay tampil-saja dinilai guru dari kertas (D-003, D-006)            | `exam_questions.type` `mcq                                  | matching                                                                                         | essay_paper` | Bobot per tipe **dapat diatur per ujian** (aturan MTs 2/2/4 menjadi bawaan, bukan hardcode) |
| Nilai = total poin / poin maks × 100, dibulatkan (D-005); status `menunggu_essay`                                | `App\Domain\Exam\ExamScorer` (murni, dites)                 | Nilai final setelah essay dinilai                                                                |
| Timer di server (D-007), take-over perangkat dengan `device_token` (D-008)                                       | `ExamSessionService`                                        | Sisa waktu = `deadline − now()` di server; login ulang melanjutkan                               |
| Sinkron jawaban batch idempoten + grace 120 detik (D-009)                                                        | `POST .../answers` batch, unik (`session_id`,`question_id`) | Jawaban disimpan lokal di perangkat lalu dikirim ulang                                           |
| Acak soal/pilihan dengan seed tersimpan (FR-06)                                                                  | `exam_sessions.shuffle_seed`                                | Urutan sama setiap sambung ulang                                                                 |
| Teks Arab RTL + font Arab lokal + kontrol ukuran (FR-07, D-014)                                                  | Komponen `ArabicText`                                       | Font self-hosted (tanpa CDN, sesuai AI_RULES)                                                    |
| Monitor admin: online/selesai/terkunci, progres, pelanggaran; buka kunci, tambah waktu, paksa selesai (FR-11–12) | Halaman monitor                                             | Polling 5 detik dulu; WebSocket (Laravel Reverb) hanya lewat ADR terpisah karena dependensi baru |
| Log pelanggaran (pindah tab, keluar layar penuh, salin-tempel), token ujian opsional (FR-13–14)                  | `exam_violations`, `exams.access_token`                     | Tetap disebut "best-effort"; pengawasan fisik wajib                                              |
| Kunci jawaban tidak pernah dikirim ke klien (NFR-04)                                                             | Resource Inertia khusus siswa                               | Dites                                                                                            |

**Penyempurnaan (dari AUDIT_KESIAPAN §B CBT-Sekolah dan kebutuhan baru):**

1. Sesi `keluar_paksa`/terputus yang tidak ditindaklanjuti **otomatis dinilai** saat jendela ujian berakhir (job terjadwal), tidak hilang dari hasil.
2. Soal **terkunci** setelah ujian dimulai; perubahan setelahnya hanya lewat "koreksi kunci" oleh admin dengan alasan + nilai dihitung ulang + audit.
3. Ekspor Excel menetralkan awalan `= + - @` (formula injection); logout lewat POST; tanpa skrip inline (Inertia/React).
4. Gerbang kelayakan **ADR-016** saat memulai sesi; dispensasi admin langsung berlaku.
5. Data siswa, rombel, mapel guru memakai data induk yang sudah ada (tidak ada impor siswa terpisah).
6. Hasil ujian dapat dilihat wali setelah guru menyelesaikan penilaian (pengaturan per ujian; default tidak tampil, sesuai D-017 CBT-Sekolah).
7. Siswa MI masih kecil: satu soal per layar, tombol pilihan ≥ 48 px, navigasi nomor soal besar, tanda "ragu-ragu", tanpa hitung mundur yang menegangkan (sisa waktu tampil tenang, peringatan hanya 5 menit terakhir).

**Data baru (ringkas):** `subjects` (mapel per unit), `teaching_assignments` (guru × mapel × rombel), `exams` (periode ujian ADR-016 opsional, mapel, rombel/tingkat, jendela waktu, durasi, acak, bobot, token, batas pelanggaran, tampil-ke-wali), `exam_questions` (+ `exam_question_options`), `exam_sessions` (siswa, ujian, mulai, deadline, tambahan waktu, status, `device_token`, `shuffle_seed`), `exam_answers`, `exam_essay_scores`, `exam_results`, `exam_violations`.

**Login siswa (bagian yang butuh keputusan):** aplikasi ini belum punya akun siswa (PRD §3). Usulan: guard terpisah `student` khusus halaman ujian, masuk dengan **NIS + PIN ujian** (PIN di-hash, dibagikan wali kelas, bisa di-reset), sesi hanya berlaku selama jendela ujian; tidak memberi akses ke menu lain. Alternatif: scan **kartu QR presensi** (T-501) + PIN singkat. Rate limit per NIS (D-018 CBT-Sekolah).

**Jawaban pemilik (2026-11-26):**

1. **Ketiga perangkat** (lab komputer, tablet sekolah, HP orang tua) harus didukung lewat pengaturan, tanpa perubahan kode saat cara pelaksanaan berubah.
2. Login siswa: **NIS + PIN**.
3. CBT berjalan di **server yang sama** dengan aplikasi utama.
4. Kapasitas rancangan: **250 siswa serentak**.

**Skenario perangkat** (dipilih admin per ujian lewat `exams.device_mode`; satu ujian boleh mengizinkan lebih dari satu mode, mode sesi tercatat di `exam_sessions.device_type`):

| Mode                                                                                                                                         | Perangkat           | Aturan anti-curang                                                                                                                  | Catatan                                                                |
| -------------------------------------------------------------------------------------------------------------------------------------------- | ------------------- | ----------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------- |
| `lab`                                                                                                                                        | Komputer/laptop lab | Layar penuh wajib; keluar layar penuh/pindah tab dihitung pelanggaran; terkunci setelah batas pelanggaran (default 3), dibuka admin | Bisa dipadukan Safe Exam Browser (opsional, tanpa ketergantungan)      |
| `tablet`                                                                                                                                     | Tablet sekolah      | Layar penuh bila didukung; pindah aplikasi dicatat dan dihitung pelanggaran                                                         | Disarankan mode kios/Guided Access di perangkat; panduan di DEPLOYMENT |
| `phone`                                                                                                                                      | HP orang tua        | Pelanggaran **dicatat saja, tidak mengunci** (notifikasi/telepon masuk sering memicu keluar aplikasi); opsional wajib lewat Exambro | Hemat kuota: paket soal diunduh sekali, jawaban dikirim batch          |
| Semua mode memakai tampilan yang sama (responsif 360 px–1280 px); yang berbeda hanya kebijakan. Pengawas melihat mode tiap siswa di monitor. |

**Skenario 250 siswa serentak** (kriteria terima, masuk T-1406 Uji beban):

- Gelombang masuk: 250 login NIS+PIN dalam 2 menit tanpa galat; rate limit per NIS, bukan per IP (banyak siswa berbagi IP Wi-Fi sekolah).
- Paket soal: satu permintaan per siswa saat mulai (tanpa kunci jawaban, ukuran kecil, aset font di-cache).
- Sinkron jawaban: batch setiap perubahan, paling sering tiap 10 detik per siswa (≈ 25 permintaan/detik); p95 ≤ 500 ms di server target.
- Monitor admin: polling 5 detik, satu kueri agregat (tanpa N+1).
- Penutupan: 250 sesi berakhir bersamaan dinilai lewat antrean dalam ≤ 2 menit.
- Ketahanan: Wi-Fi diputus 60 detik di tengah ujian lalu disambung → tidak ada jawaban hilang; restart server/worker → siswa tidak keluar dan sisa waktu tetap.

**Akibat:** PRD §2, §3 (peran/konteks siswa ujian), §4 bagian baru "Ujian CBT", §5 FR-CBT; SCHEMA bagian baru; ARCHITECTURE (guard `student`, job penutupan sesi); REUSE_MAP §5 (CBT-Sekolah); TODO **Fase 15 — CBT** (setelah Fase 6 karena bergantung pada kelayakan U-07); DESIGN area baru `exam-layout`; mockup: bank soal, buat ujian, monitor, layar siswa ujian, input nilai essay, kelayakan ujian.

## ADR-021 — Masa paralel dengan aplikasi lama: uang tetap di aplikasi lama (Diterima, 2026-11-27; keputusan pemilik dari obrolan dengan klien)

**Konteks:** klien masih akan memakai aplikasi lama (amaljayaberkah.id) untuk sementara. Pembayaran (tagihan, cicilan, Midtrans, saldo e-wallet) di sana sudah berjalan dengan kunci Midtrans produksi.
**Keputusan:**

- Selama **masa paralel**, semua alur uang tetap di aplikasi lama: tagihan, kasir, Midtrans, dan dompet kantin. Modul keuangan, Midtrans, dan dompet di aplikasi ini tetap dibangun sesuai PRD, tetapi **dinonaktifkan lewat kunci fitur** (T-211) sampai tanggal peralihan (PAYMENTS §8). Tidak ada dua aplikasi yang menerbitkan tagihan bersamaan.
- Prioritas pengerjaan bergeser ke modul tanpa uang: data induk, portal wali, notifikasi, presensi, BK, pembiasaan, hafalan, CBT, dan kerangka paritas (ADR-022).
- Kelayakan ujian (ADR-016) membutuhkan tagihan di aplikasi ini, jadi **ditunda sampai peralihan**. Selama masa paralel, CBT berjalan tanpa periode ujian (kolom `exam_period_id` kosong).
- Data induk selama masa paralel: impor dari ekspor Excel aplikasi lama (T-207). Penyelarasan ulang dilakukan manual oleh admin sebelum peralihan; tidak ada sinkronisasi otomatis antar-aplikasi.
  **Akibat:** urutan paket di TODO berubah (P-04, P-05, P-08, P-10, P-15 pindah ke "Rilis peralihan"); jalur A (Claude) mengerjakan CBT lebih dulu.

## ADR-022 — Paritas bertahap: kerangka dulu, isi menyusul, di balik kunci fitur (Diterima, 2026-11-27; menjawab sebagian U-12)

**Konteks:** klien ingin fitur setara aplikasi lama. Untuk fitur U-12 (d)–(i), arahan pemilik: buat **kerangka yang mirip dulu, konten menyusul**.
**Keputusan:**

- **Kerangka** = tabel + model + Service + CRUD dasar memakai kit CRUD (T-112) + menu + empty state + otorisasi + tes otorisasi. **Tanpa** aturan bisnis lanjutan, laporan, atau notifikasi. Tugas bertanda **[KERANGKA]** di TODO.
- Setiap modul (termasuk modul PRD) punya **kunci fitur** di Pengaturan (T-211). Modul nonaktif tidak tampil di menu dan rutenya 404. Kerangka yang belum siap dipakai dinonaktifkan, bukan ditampilkan sebagai halaman kosong ("dead navigation").
- Kerangka yang dibangun: presensi & izin pegawai, jadwal pelajaran, tugas & PR, e-rapor (unggah PDF per siswa), buku kas sederhana, asrama (kamar + penempatan). Field minimal di SCHEMA §L.
- **Diambil penuh** (bukan kerangka): kartu **RFID** sebagai token presensi (ADR-008 diperluas: token kartu boleh UID RFID; QR tetap didukung), diskon & beasiswa berulang per siswa, unggah bukti transfer (keduanya bagian Rilis peralihan), kenaikan kelas & mutasi siswa.
- Tetap bukan tujuan: PPDB, CMS website, perpustakaan, armada, koperasi, helpdesk, payroll, dana BOS, ZIS.

## ADR-023 — Versi minimum PHP 8.4 (Diterima, 2026-11-27; keputusan pemilik)

**Konteks:** `composer.json` menyatakan `php: ^8.3`, tetapi `composer.lock` mengunci Symfony 8.1 (dependensi Laravel 13) yang butuh PHP ≥ 8.4.1. Akibatnya CI job PHP 8.3 gagal di `composer install` sejak awal, dan server PHP 8.3 tidak akan bisa memasang aplikasi.
**Keputusan:** versi minimum PHP = **8.4**. `composer.json` `php: ^8.4`; matriks CI 8.4 dan 8.5; dokumen deploy menyebut PHP-FPM 8.4+. Workflow bawaan starter kit `.github/workflows/tests.yml` dihapus karena menduplikasi `ci.yml` dengan PHP 8.3 dan Node 22.
**Akibat:** server staging/produksi klien wajib PHP 8.4+ (DEPLOYMENT §1). Tidak ada dependensi yang berubah; hanya `content-hash` di `composer.lock`.

## ADR-024 — Fitur bawaan starter kit yang dimatikan: hapus akun sendiri dan passkey (Diterima, 2026-11-27; keputusan pemilik)

**Konteks:** cek UI Fase 1 menemukan dua fitur starter kit yang aktif tanpa pernah diputuskan: (1) setiap pengguna, termasuk wali dan admin terakhir, dapat menghapus akunnya sendiri (`DELETE /settings/profile`) tanpa audit, melewati pengaman T-114; (2) login dan konfirmasi kata sandi dengan passkey, padahal PRD menetapkan login dengan username/nomor HP/NIS (T-103).
**Keputusan:** rute, request, dan komponen hapus akun sendiri dihapus; akun hanya dinonaktifkan oleh admin (T-114, T-206). `Features::passkeys` dimatikan di `config/fortify.php`; tombol dan pengelolaan passkey dihapus dari UI. Tabel `passkeys` dibiarkan (migrasi lama tidak diedit). Dua tes starter "user can delete their account" dihapus dan asersi passkey di `SecurityTest` dibalik, karena tes itu menjamin perilaku yang kini dilarang; penggantinya `tests/Feature/Auth/AccountLockdownTest.php`.
**Akibat:** menyalakan kembali passkey butuh ADR baru (perlu audit login passkey + pemeriksaan `is_active` di jalur itu).

## ADR-025 — Kewajiban 2FA Admin & Bendahara dimatikan sementara (Diterima, 2026-11-27; keputusan pemilik)

**Konteks:** T-104 mewajibkan Admin dan Bendahara mengaktifkan 2FA sebelum memakai aplikasi. Pemilik meminta verifikasi dua langkah dinonaktifkan dulu selama masa pengembangan.
**Keputusan:** kewajiban 2FA dikendalikan sakelar `sekolah.security.require_two_factor` (`REQUIRE_TWO_FACTOR` di `.env`), **bawaan `false`**. Saat `false`, `EnsureTwoFactorForPrivilegedRoles` melewatkan semua pengguna. Fitur 2FA Fortify tetap ada sebagai pilihan: akun yang mengaktifkannya tetap ditanya kode saat masuk. Tes T-104 tetap menguji jalur wajib dengan sakelar dinyalakan.
**Akibat:** sebelum produksi pemilik menyalakan `REQUIRE_TWO_FACTOR=true` (DEPLOYMENT §2), atau mencatat ADR baru bila tetap opsional.

## ADR-027 — Peningkatan identitas visual & kedalaman permukaan Tingkat 2 (Diterima, 2026-11-27; keputusan pemilik)

**Konteks:** Tampilan awal terlalu datar (latar `#FBFAF7`, kartu `#FFFFFF`, dan topbar `#FFFFFF` hampir sama-sama putih tanpa kedalaman) sehingga terasa steril.
**Keputusan:** Terapkan peningkatan visual terpusat di token dan komponen bersama tanpa melanggar antislop: (1) topbar staf memakai `bg-primary text-primary-foreground` dengan indikator unit lembut; (2) latar halaman light dihangatkan ke `oklch(0.96 0.006 85)` dengan `shadow-xs` pada kartu/tabel agar permukaan terangkat rapi; (3) motif geometris Islami SVG lokal halus (`.bg-islamic-pattern` / `.bg-islamic-pattern-subtle`) hanya di titik fokus identitas (login, banner Beranda Staf, kartu identitas anak Beranda Wali); (4) header/hover tabel ber-tint primer tipis, wadah ikon `EmptyState` memakai `bg-primary/10 text-primary`, tombol memakai `active:scale-[0.98]`; (5) Beranda Staf menampilkan ringkasan data nyata yang bisa diklik dan pintasan aksi cepat sesuai izin.
**Akibat:** `DESIGN.md` §2–3 diperbarui; perubahan berlaku serentak di seluruh layar.

## ADR-026 — Fitur 2FA dimatikan sementara (Diterima, 2026-11-27; keputusan pemilik, melengkapi ADR-025)

**Konteks:** setelah ADR-025, kewajiban 2FA sudah mati, tetapi akun yang pernah mengaktifkan 2FA tetap ditanya kode saat login. Pemilik meminta autentikasi dua faktor dinonaktifkan dulu sepenuhnya.
**Keputusan:** sakelar `sekolah.security.two_factor_enabled` (`TWO_FACTOR_ENABLED`, **bawaan `false`**). Saat `false`: pipeline login (`Fortify::authenticateThrough` di `FortifyServiceProvider`, sama dengan pipeline bawaan Fortify) tidak memasang tantangan 2FA; halaman Keamanan tidak menampilkan pengaturan 2FA; `EnsureTwoFactorForPrivilegedRoles` dilewati walau `REQUIRE_TWO_FACTOR=true`, agar admin tidak terkunci. Data 2FA yang tersimpan tidak dihapus. Rute Fortify 2FA tetap terdaftar (dibutuhkan Wayfinder) dan tes jalur 2FA tetap berjalan dengan sakelar dinyalakan.
**Akibat:** sebelum produksi pemilik menyalakan `TWO_FACTOR_ENABLED=true` (dan `REQUIRE_TWO_FACTOR=true` bila tetap wajib untuk Admin/Bendahara), DEPLOYMENT §2.

## ADR-028 — Navigasi staf: sidebar kiri + topbar ramping, katalog menu lengkap dengan label "Segera" (Diterima, 2026-11-27; keputusan pemilik)

**Konteks:** pengamatan menu admin aplikasi lama (±15 grup, ±130 item, REUSE_MAP §4) dan permintaan pemilik agar jumlah menu disempurnakan dulu, isi menyusul satu per satu. Menu topbar (DESIGN §3, mockup 01) hanya muat ±8 grup di 1280 px; katalog baru ±12 grup. Rute sementara `tagihan`/`hafalan`/`laporan` merender Beranda (menu mati).
**Keputusan:**

- Area staf memakai **sidebar kiri berkelompok** (dapat diciutkan menjadi ikon di ≥ 1024 px, diingat per perangkat; sheet kiri di < 1024 px) dan **topbar ramping** (tombol sidebar, breadcrumb, pemilih unit/tahun ajaran, akun). Override atas mockup 01 dan standar 02 (topbar menu), dicatat di DESIGN §3 dan §8.
- Katalog menu = modul yang sudah ada + modul yang direncanakan (TODO) + celah dari pengamatan aplikasi lama. Modul "bukan tujuan" PRD §2 (PPDB, CMS, perpustakaan, armada, koperasi, helpdesk, biometrik, WA API) **tidak** masuk menu.
- Item yang modulnya belum dibangun tampil dengan label **"Segera"** dan membuka halaman jujur "Modul ini sedang disiapkan" (`admin.soon`), bukan Beranda. Item tetap disaring izin; item modul uang tetap mengikuti kunci fitur (ADR-021), item lain tidak.
  **Akibat:** `App\Support\Navigation` menjadi satu-satunya katalog menu (ikon grup, item jadi/segera); `layouts/staff-layout.tsx` ditulis ulang; DESIGN §3/§8 diperbarui. Saat modul selesai, itemnya diganti dari "segera" ke rute nyata pada tugas modul tersebut.

## ADR-029 — Nilai sikap menjadi "penilaian karakter" berbasis kurikulum yang dapat dikonfigurasi (Diterima, 2026-11-27; keputusan pemilik, menutup U-01)

**Konteks:** PRD §4.11 mengusulkan predikat sikap spiritual/sosial A–D (konsep K-13). Rapor madrasah kini mengikuti Kurikulum Merdeka sesuai **KMA 1503 Tahun 2025** (perubahan KMA 450/2024): P5RA diganti kokurikuler yang dinilai di rapor utama, dan rapor resmi dibuat di **RDM** Kemenag. Klien belum punya rumus; pemilik memutuskan: (1) Kurikulum Merdeka bawaan dengan opsi kurikulum nasional lain, (2) komponen dan tingkatan dapat diatur, (3) arsitek memilih aturan kecukupan data, (4) kepala unit boleh mengubah predikat.
**Keputusan:**

- **Profil kurikulum per unit**: `merdeka` (bawaan) atau `k13`. Profil menentukan daftar **dimensi** dan **skala capaian**; keduanya data, bukan kode.
    - Merdeka (bawaan, nama dimensi dan label skala **wajib dicocokkan** dengan panduan kokurikuler KMA 1503 sebelum dipakai): dimensi awal _Keimanan & ketakwaan_, _Kedisiplinan & kemandirian_, _Akhlak sosial & kepedulian_; skala _Sangat Berkembang_ ≥ 90, _Berkembang Sesuai Harapan_ ≥ 75, _Sedang Berkembang_ ≥ 60, _Mulai Berkembang_ < 60.
    - K-13: dimensi _Spiritual_ dan _Sosial_; skala A ≥ 90 (Sangat Baik), B ≥ 80 (Baik), C ≥ 70 (Cukup), D < 70 (Perlu Bimbingan).
- **Komponen** (sumber data, masing-masing dinormalkan ke 0–100) dipasang per dimensi dengan **bobot** (jumlah 100):
    | Sumber                                                                                                                                                                                                                                                                                               | Nilai 0–100                                                                                                | Bawaan tingkatan                            |
    | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------- | ------------------------------------------- |
    | Pembiasaan per aspek (spiritual/sosial)                                                                                                                                                                                                                                                              | % centang terverifikasi terhadap hari efektif × item aktif sejak siswa masuk rombel                        | —                                           |
    | Pembiasaan item terpilih (mis. sholat 5 waktu)                                                                                                                                                                                                                                                       | sama, hanya item terpilih                                                                                  | —                                           |
    | Kehadiran tepat waktu                                                                                                                                                                                                                                                                                | hadir tepat waktu ÷ hari efektif (izin/sakit dikeluarkan dari penyebut)                                    | —                                           |
    | Poin pelanggaran semester                                                                                                                                                                                                                                                                            | tingkatan dari jumlah poin catatan aktif                                                                   | 0→100, 1–10→90, 11–25→75, 26–50→60, > 50→40 |
    | Poin kebaikan & prestasi semester                                                                                                                                                                                                                                                                    | tingkatan dari poin **yang diperoleh** (bukan saldo; penukaran reward dan poin streak U-04 tidak dihitung) | 0→70, 1–10→80, 11–25→90, ≥ 26→100           |
    | Hafalan & PIB (setelah P-14)                                                                                                                                                                                                                                                                         | % capaian target semester                                                                                  | —                                           |
    | Observasi guru                                                                                                                                                                                                                                                                                       | wali kelas memilih tingkat 1–4 → 40/60/80/100                                                              | —                                           |
    | Bawaan Merdeka: Keimanan = pembiasaan spiritual 100; Kedisiplinan = kehadiran tepat waktu 50 + pelanggaran 50; Akhlak sosial = pembiasaan sosial 50 + kebaikan 25 + pelanggaran 25. Bawaan K-13: Spiritual = pembiasaan spiritual 100; Sosial = pembiasaan sosial 50 + kebaikan 20 + pelanggaran 30. |
- **Kecukupan data (pilihan arsitek):** komponen pembiasaan dan kehadiran hanya dipakai bila data siswa itu mencakup ≥ 60% hari efektif sejak masuk rombel. Komponen yang kurang dibuang dan bobot sisanya dinormalkan ulang. Bila bobot yang tersisa < 50, dimensi ditandai **"Data kurang"** tanpa capaian hitungan; wali kelas wajib menetapkan capaian dengan alasan. Persentase cakupan selalu tampil di tabel. Alasan: anak tidak boleh dirugikan karena orang tua jarang mencentang, dan wali kelas tetap memegang keputusan.
- **Alur per rombel per semester:** Draf (hitung ulang hanya mengubah nilai hitungan, koreksi wali kelas tetap) → Diajukan & dikunci wali kelas → Disetujui kepala unit. **Kepala unit boleh mengubah capaian** sebelum menyetujui (alasan wajib, audit) dan boleh membuka kunci (alasan wajib, audit). Wali murid melihat setelah disetujui dan menerima notifikasi.
- **Deskripsi** disusun dari templat kalimat per tingkatan per dimensi (dapat diubah admin), mengambil item/komponen terkuat dan terlemah; wali kelas dan kepala unit boleh mengubah.
- **Jejak:** setiap hasil menyimpan angka sumber, cakupan, dan **salinan konfigurasi** yang dipakai; perubahan konfigurasi tidak mengubah nilai yang sudah dikunci.
- **RDM:** aplikasi ini tidak menggantikan RDM. Keluaran disediakan sebagai PDF lampiran dan ekspor Excel per rombel untuk disalin ke RDM (format kolom menunggu contoh dari klien).
  **Akibat:** PRD §4.11, SCHEMA §J, dan TODO Fase 12 ditulis ulang; menu "Nilai sikap" menjadi "Penilaian karakter". Domain `App\Domain\Attitude\CharacterScoreCalculator` murni (tanpa DB) dengan tes tabel; service mengumpulkan input dari `HabitRecapService`, catatan perilaku aktif, dan presensi.

---

## ADR-030 — Akuntansi & Kas: satu Buku Kas Umum append-only sebagai pusat (Diterima, 2026-11-28; arahan pemilik)

**Konteks:** ADR-022 dan U-12 (h) menunda akuntansi (COA, pemasukan non-siswa, buku kas, payroll, BOS, ZIS). Pada 2026-11-28 pemilik mengarahkan agar grup **Akuntansi & Kas** diduplikasi dari aplikasi lama dan **hasilnya lebih baik**, karena keuangan adalah titik berat klien. Struktur aplikasi lama (dibaca hanya-baca): Kategori Anggaran (COA), Pemasukan Non-Siswa, Penggajian, ZIS, Buku Kas Umum, BOS Termin, BOS RKAS, BOS BKU (SPJ K7), Pemetaan Alokasi Kas.

**Keputusan:**

1. **Satu buku besar kas** `cash_entries` per unit, **append-only**: tidak ada ubah/hapus; koreksi = entri pembalik (`reverses_entry_id`) dengan alasan. Semua menu lain (pemasukan non-siswa, belanja BOS, gaji, ZIS, pencairan BOS) **menulis ke buku ini lewat satu service** (`CashLedgerService`), jadi BKU selalu lengkap dan saldo tidak bisa berbeda antarmenu.
2. **Pos akun (COA)** `cash_accounts` per unit: `direction` = `in` (pendapatan) atau `out` (pengeluaran). Pos sistem (Pencairan BOS, Penerimaan ZIS, dll.) dibuat otomatis dan tidak bisa dihapus.
3. **Kotak kas** per entri: `cash` (tunai bendahara) atau `bank` (rekening unit), agar saldo tunai dan bank terlihat terpisah.
4. **Sumber dana** pada pengeluaran: setiap pengeluaran menyebut pos pendapatan yang membiayainya. **Alokasi Dana** (pemetaan) membatasi pos pendapatan mana yang boleh membiayai pos pengeluaran tertentu. Saldo per sumber dana ditampilkan; pengeluaran yang melebihi saldo sumbernya **ditolak**.
5. **BOS**: Termin (pencairan → entri masuk otomatis), RKAS (pagu kegiatan per termin; total pagu ≤ dana termin), BKU BOS/SPJ K7 (belanja per kegiatan → entri keluar otomatis; realisasi ≤ pagu).
6. **ZIS** adalah dana amanah: saldo per kategori ZIS; penyaluran tidak boleh melebihi saldo kategorinya.
7. **Penggajian**: komponen gaji per pegawai per bulan (gaji pokok, tunjangan, honor JP, bonus, potongan absensi, kasbon, potongan lain); pembayaran satuan/massal memposting entri keluar; slip dapat dicetak; pembatalan slip = entri pembalik.
8. Uang integer rupiah; tanggal entri = tanggal bisnis WITA; semua tulis dalam transaksi + `AuditLogger`; izin baru `cash_book.manage` (bendahara, admin) dan `payroll.manage` (bendahara, admin); kunci fitur `cash_book`.
9. Integrasi pembayaran SPP/isi saldo ke BKU dikerjakan sebagai tahap terpisah setelah inti selesai (pemetaan jenis tagihan → pos pendapatan).

**Urutan kerja:** (1) COA + Alokasi Dana + Buku Kas Umum + Pemasukan Non-Siswa; (2) BOS Termin, RKAS, BKU BOS; (3) ZIS; (4) Penggajian; (5) posting otomatis SPP & isi saldo.

**Akibat:** ADR-022 tidak lagi menunda akuntansi, payroll, BOS, dan ZIS. Kerangka `cash_categories` di SCHEMA (T-1605) digantikan `cash_accounts` + `cash_entries` versi lengkap.

## ADR-031 — Tukar poin kebaikan langsung di kasir kantin (Diterima, 2026-11-28; permintaan klien)

**Konteks:** penukaran poin kebaikan (ADR-006, Reward & Voucher) selama ini lewat pengajuan yang disetujui BK. Klien meminta poin bisa ditukar dengan jajan di kantin **tanpa persetujuan BK**, dengan jumlah poin yang layak diatur admin dan BK.

**Keputusan:**

1. Aturan tetap di **penawaran reward** (Kesiswaan > Reward & Voucher, izin `rewards.approve` = admin & BK). Dua kolom baru: `redeem_at_canteen` (boleh ditukar di kasir) dan `min_balance` (minimal saldo poin agar layak; 0 = cukup biaya poin).
2. Di Kasir Kantin, setelah kartu ditempel, tampil saldo poin dan penawaran kantin untuk unit siswa beserta kelayakannya. Tombol **Tukar** = pengajuan + persetujuan otomatis dalam satu transaksi (`RewardRedemptionService::redeemAtCanteen`, pemutus = kasir, catatan "Ditukar langsung di kasir kantin"): poin dipotong lewat ledger poin, voucher kantin terbit, wali diberi tahu seperti biasa.
3. Voucher dipakai otomatis oleh alur belanja yang sudah ada (voucher dulu, lalu saldo); koreksi belanja mengembalikan voucher. Penawaran tanpa tanda kantin tetap lewat persetujuan BK.

**Akibat:** migrasi `2026_11_28_100006`; rute `canteen.redeem-points`. Penukaran tidak bisa dibatalkan kasir (sama seperti persetujuan BK); voucher yang tidak terpakai hangus sesuai masa berlakunya.

## ADR-032 — Warna aksen dan grafik agar halaman tidak datar (Diterima, 2026-11-29; arahan pemilik)

**Konteks:** pemilik menilai isi menu terlalu datar dan meminta grafik di menu yang pantas serta warna tambahan, bukan hanya untuk grafik. DESIGN.md §2 sebelumnya membatasi tiap layar ke netral + primary + satu warna status, dan token `--chart-1..5` memakai ulang warna status (hijau lunas, kuning terlambat) sehingga dua kategori hampir sama.

**Keputusan:**

1. **Palet kategori enam warna** dengan urutan tetap: teal `#0f8a73`, oranye `#e8743b`, biru `#3b7dd8`, kuning tua `#b98100`, magenta `#c2558f`, ungu `#7a5bd6` (`--chart-1..6`). Divalidasi skrip dataviz: rentang terang, chroma, pemisahan buta warna (ΔE ≥ 8 untuk pasangan bersebelahan), dan kontras ≥ 3:1 di permukaan putih.
2. **Aksen lembut** per warna: `--tint-<nama>` (latar) + `--tint-<nama>-foreground` (teks, kontras ≥ 4,5:1). Kelas Tailwind `bg-tint-teal`, `text-tint-teal-foreground`, dst. Peta di `resources/js/components/app/accent.ts`.
3. **Makna tetap, sama di semua halaman:** masuk/diterima/realisasi = teal; keluar/belanja = oranye; saldo/gaji bersih = biru; jumlah/sisa = kuning tua; saldo awal/tunggakan lalu/dibatalkan = magenta; pagu/target = ungu. Judul halaman memakai ikon modul berwarna grup: Keuangan Siswa teal, Akuntansi biru, Kantin oranye, Laporan ungu.
4. **Warna status tetap khusus** (success/warning/destructive) untuk status nyata dan tidak dipakai sebagai warna seri atau aksen.
5. Komponen bersama: `StatTile` (kartu ringkasan berikon + garis aksen), `PageHeader` (`icon`, `accent`), `ChartCard`, `ColumnChart`, `LineChart`, `ProgressBars` di `resources/js/components/charts/`. SVG/CSS sendiri tanpa pustaka grafik; legenda untuk ≥ 2 seri, tooltip saat disorot/fokus, keadaan kosong.

**Akibat:** DESIGN.md §2 diperbarui (aturan "satu warna status per layar" kini berlaku untuk warna status, bukan aksen). Grafik terpasang di Buku Kas Umum, RKAS BOS, Arus Kas, Proyeksi Pemasukan, Tunggakan, Kas BOS, Kas ZIS, Rekap Penggajian, dan Transaksi Kantin. Menu non-keuangan (Absensi, Poin BK, Mutabaah, Hafalan, Hasil CBT) dapat memakai komponen yang sama. **Laporan presensi siswa** (2026-11-29): status Hadir teal, Terlambat kuning tua, Sakit biru, Izin ungu, Alpa oranye; `LineChart format="percent"` untuk tren % hadir dan `StackedBars` (batang 100% bertumpuk) untuk komposisi per rombel. **Laporan BK**: poin kebaikan teal vs pelanggaran oranye (per hari bila periode ≤ 31 hari, selain itu per bulan), 5 pelanggaran terbanyak dengan `ProgressBars unit="kali"`; tindak lanjut terbuka magenta, reward ungu. **Laporan pembiasaan (mutabaah)**: tren kepatuhan harian teal (ceklis selesai ÷ siswa aktif × item aktif yang berlaku untuk unitnya) dan kepatuhan per item (`ProgressBars` dengan target = ceklis seharusnya). **Laporan hafalan & PIB**: capaian target hafalan per rombel (ayat target yang sudah dihafal ÷ ayat target × siswa, aturan sama dengan `MemorizationProgressService`; hadits & doa sebagai sublabel) dan setoran lulus teal vs belum lulus oranye per hari/bulan. **CBT > Hasil ujian**: warna grup E-Learning = magenta (ikon judul); sebaran nilai per rentang 10 poin (biru) dan rata-rata per rombel (teal) dihitung di frontend dari baris hasil. **Ikon judul otomatis** (2026-11-29): `PageHeader` tanpa `icon` memakai ikon dan warna grup menu staf yang memuat halaman (`resources/js/lib/staff-nav.ts`: `groupIcons`, `groupAccents`, `useActiveNavGroup`), jadi semua halaman staf berikon tanpa diedit satu per satu. Warna grup: PPDB & Akademik & Fasilitas kuning tua; Pengguna, Akuntansi, Website, Pengaturan biru; E-Learning & Pengaduan magenta; Absensi & Keuangan Siswa teal; Kesiswaan & Kantin oranye; Laporan ungu. Halaman tetap boleh memberi `icon`/`accent` sendiri.

## ADR-033 — Situs publik sekolah & Website Sekolah (Diterima, 2026-11-29; arahan pemilik)

**Konteks:** PRD §2 semula menyebut CMS website bukan tujuan; pemilik meminta grup **Website Sekolah** dibangun dengan fitur setara aplikasi lama (7 menu: Menu Website, Halaman, Agenda, Berita & Artikel, Galeri, Unduhan, SEO) tetapi tampilan baru, karena situs lama penuh ciri "slop" (navy + teks gradasi, badge "SMART ISLAMIC CAMPUS", angka klaim, foto stok gedung universitas Eropa, tautan Hubungi Kami 404, blok kosong tetap tampil).

**Keputusan:**

1. **`/` = situs publik** (sebelumnya mengalihkan ke dasbor). Tombol "Masuk"/"Buka aplikasi" di header; `/login` tetap.
2. **Situs dirender server (Blade)**, terpisah dari aplikasi Inertia: cepat di HP, terbaca mesin pencari, tanpa memuat bundel React. CSS sendiri `resources/css/site.css` (Tailwind, hanya memindai `views/site`). Rute halaman bebas `/{slug}` didaftarkan paling akhir di `routes/web.php`.
3. **Halaman = daftar blok** (12 jenis, paritas "Desain Halaman" lama: pembuka, teks+foto, visi-misi, panel berlatar foto, ajakan, garis, judul, paragraf, foto, tombol, sambutan, kontak & peta) disimpan sebagai JSON dan dirender templat. **Tanpa** mode "Kode HTML", CSS, atau JS kustom (celah XSS di aplikasi lama). Teks memakai Markdown sederhana (`league/commonmark`, HTML mentah dibuang, tautan berbahaya ditolak). Halaman ber-slug `beranda` mengisi bagian atas halaman depan.
4. **Arah visual:** warna dasar = warna utama Pengaturan › Tampilan (turunan lewat `color-mix`), kertas netral `#F7F8F5`, satu aksen kuningan `#B8862B` (penanda waktu salat berikutnya, tautan aktif). Plus Jakarta Sans (sama dengan aplikasi), huruf Arab dari font sistem. Satu motif: **bingkai lengkung kubah** (dari logo masjid yayasan) untuk foto utama dan sambutan. Rata kiri, asimetris, tanpa label kapital, tanpa angka klaim.
5. **Ciri khas: strip "Hari ini di <kota>"** — tanggal Masehi & Hijriah (`intl` umalqura) dan jadwal salat dihitung lokal (`App\Support\Website\PrayerTimes`, rumus PrayTimes, kriteria Kemenag 20°/18°, ihtiyat 2 menit; koordinat `config('sekolah.website')`, bawaan Kolaka). Penanda "berikutnya" diperbarui di peramban.
6. **Tidak ada tautan mati:** menu bawaan hanya memuat bagian yang berisi; bagian beranda (berita, agenda, galeri, unduhan) hanya tampil bila ada data.
7. Konten & foto contoh (`WebsiteDemoSeeder`, foto dibuat AI di `database/seeders/website-samples/`) hanya untuk pratinjau; menolak jalan di produksi.

8. **Revisi desain (2026-11-29, arahan pemilik: lebih modern dan proper):** hero foto penuh layar dengan basmalah (Amiri) dan judul besar; header melayang di atas bagian gelap lalu memadat saat digulir; **penunjuk waktu salat** sebagai ciri utama (busur kubah Subuh sampai Isya, titik posisi sekarang, nama salat berikutnya dalam huruf Arab, hitung mundur); baris fakta dari data nyata (siswa aktif, guru, jenjang; nol tidak tampil); blok baru **Jenjang** (3 kartu berbingkai kubah) dan **Jadwal harian** (pita malam bermotif); kabar bergaya majalah; rel galeri; kaki situs malam bermotif; halaman panjang (kebijakan) dengan daftar isi menempel. Warna: hijau dari Pengaturan, malam (hijau tua), emas `#D8AB45` (teks di latar terang `#85630F`). Satu gerakan pembuka di hero, menghormati `prefers-reduced-motion`. Huruf Arab Amiri di-host sendiri lewat plugin font Vite (Bunny, diunduh saat build).
9. **Bahasa:** teks situs profesional tanpa kosakata khas AI dan tanpa tanda pisah panjang (antislop-copywriting). Isi 5 halaman lama disalin (`WebsiteLegacyPagesSeeder`), frasa promosi di Profil dihapus, fakta dan teks kebijakan dipertahankan.

**Akibat:** deploy membutuhkan `php artisan storage:link` (sudah di DEPLOYMENT) dan ekstensi PHP `intl`. Pemasangan paket npm `adhan` ditolak pengaman sesi, sehingga jadwal salat dihitung sendiri dan diuji terhadap jadwal Kemenag (toleransi 4 menit).

## Usulan terbuka (menunggu klien, lihat PRD §8)

- **U-01** Rumus nilai sikap (PRD §4.11). **Ditutup oleh ADR-029** (2026-11-27). Sisa untuk klien: cocokkan nama dimensi & label skala kokurikuler dengan panduan KMA 1503, dan kirim contoh format impor RDM.
- **U-02** Biaya admin Midtrans ditanggung siapa (PRD §4.5). Default: yayasan.
- **U-03** Keterlambatan otomatis menjadi pelanggaran (PRD §4.7). Default: tidak.
- **U-04** Streak mutabaah menghasilkan poin (PRD §4.9). **Diputuskan pemilik (2026-11-27): poin streak mutabaah dapat dikustomisasi oleh admin/user** (aktif/nonaktif, jumlah hari berturut-turut, dan bobot poin kebaikan melalui `SettingKey::HabitStreak*`).
- **U-05** ADR-009 kelebihan bayar. **Diputuskan pemilik (2026-11-28): dimatikan dulu** — kelebihan bayar ditinjau & dikembalikan manual oleh bendahara (lihat ADR-009).
- **U-06** Nama pencatat perilaku terlihat oleh wali. Default: tidak terlihat.
- **U-13** Celah menu dari pengamatan ulang admin aplikasi lama 2026-11-27 (lihat bagian U-13). Sudah tampil di menu sebagai "Segera" (ADR-028).
- **U-14** Pelunasan sisa tagihan `partial` lewat Midtrans. **Diputuskan pemilik (2026-11-28): ikuti PAYMENTS** — tagihan `partial` dilunasi di kasir (opsi 1).
- **U-12** Fitur aplikasi lama yang belum ada di rencana (paritas, REUSE_MAP §4). Sebagian diputuskan lewat ADR-021/ADR-022; yang tersisa: format e-rapor resmi, kebutuhan akuntansi lanjutan, cakupan asrama.

### U-12 — Paritas dengan aplikasi lama (Usulan, 2026-11-27)

**Konteks:** klien meminta "semua fitur sama, bahkan lebih baik". Observasi admin aplikasi lama (REUSE_MAP §4) menemukan fitur **yang dipakai** tetapi tidak ada di PRD; sebagian bertentangan dengan PRD §2 (bukan tujuan).

| #   | Fitur                                                            | Bukti pemakaian            | Usulan arsitek                                                                                                                                 | Perkiraan                        |
| --- | ---------------------------------------------------------------- | -------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------- |
| a   | Kartu **RFID** presensi (bukan QR)                               | 223 kartu aktif            | **Ambil.** UID RFID diterima sebagai token kartu (pembaca RFID USB mengetik UID seperti keyboard); QR tetap opsional; kartu lama dipakai ulang | Kecil: ubah ADR-008, T-501/T-502 |
| b   | Diskon & beasiswa berulang per siswa                             | 754 baris                  | **Ambil.** Master potongan per siswa per jenis tagihan (persen/nominal, masa berlaku), diterapkan otomatis saat penerbitan                     | Sedang, Fase 6                   |
| c   | Unggah bukti transfer oleh wali + verifikasi bendahara           | menu ada                   | **Ambil.** Pelengkap Midtrans                                                                                                                  | Sedang, Fase 6                   |
| d   | Presensi & izin guru/staf                                        | 35 baris                   | Ambil bila klien butuh; gerbang yang sama                                                                                                      | Sedang                           |
| e   | Jadwal pelajaran                                                 | 10 baris                   | Ambil versi sederhana (beranda wali + CBT)                                                                                                     | Kecil–sedang                     |
| f   | Tugas & PR                                                       | 13 baris                   | Tunda (e-learning = bukan tujuan PRD §2)                                                                                                       | Besar                            |
| g   | E-Rapor                                                          | 9 baris                    | Tunda; butuh format rapor resmi                                                                                                                | Besar                            |
| h   | Akuntansi: COA, pemasukan non-siswa, buku kas, payroll, BOS, ZIS | buku kas 1.551, payroll 30 | **Tunda / proyek terpisah**; berisiko tinggi, butuh aturan akuntansi yayasan                                                                   | Sangat besar                     |
| i   | Asrama (kamar, boarding pass)                                    | 143 baris                  | Konfirmasi: dipakai MI/RA/TPQ atau unit pesantren di luar cakupan?                                                                             | Sedang                           |
| j   | Kenaikan kelas, arsip mutasi                                     | 10 baris                   | **Ambil** di data induk (enrollment sudah menyimpan riwayat)                                                                                   | Kecil                            |
| k   | PPDB, CMS, perpustakaan, armada, koperasi, helpdesk              | hampir kosong              | Tetap bukan tujuan                                                                                                                             | —                                |

**Pertanyaan untuk klien:** dari (d)–(i), mana yang **wajib** saat peralihan dan mana yang boleh menyusul? Untuk akuntansi (h), apakah tetap di aplikasi lama/terpisah sementara?

### U-13 — Celah menu dari pengamatan ulang aplikasi lama (Usulan, 2026-11-27)

**Konteks:** pengamatan ulang menu admin `amaljayaberkah.id` (15 grup, ±130 item, hanya membaca) menemukan fitur yang belum ada di PRD/TODO maupun U-12. Atas keputusan pemilik (ADR-028) semuanya sudah tampil di sidebar sebagai item "Segera"; isinya menunggu keputusan di sini.

| #   | Fitur                                                   | Usulan arsitek                                                                                                     |
| --- | ------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------ |
| a   | Halaman publik Kebijakan Privasi & Kebijakan Pembayaran | **Wajib sebelum P-09b**: Midtrans mensyaratkan keduanya di situs merchant; aplikasi ini belum punya halaman publik |
| b   | Katalog menu/produk kantin                              | Konfirmasi: kasir di sana memilih menu atau mengetik nominal? Menentukan rancangan kasir kantin (P-10)             |
| c   | Ekstrakurikuler + anggota + nilai ekskul                | Ambil bila e-rapor memerlukan nilai ekskul                                                                         |
| d   | Kelulusan & cetak SKL                                   | Ambil, kecil (status lulus sudah ada di mutasi)                                                                    |
| e   | Presensi per mapel (per jam pelajaran)                  | Ambil setelah jadwal pelajaran (T-1602)                                                                            |
| f   | Impor guru & staf dari Excel                            | Ambil, kecil (pola impor siswa T-207)                                                                              |
| g   | Target capaian belajar (TP), supervisi modul ajar       | Tunda; tanyakan pemakaian nyata                                                                                    |
| h   | Inventaris aset, ruangan & peminjaman                   | Tunda; tanyakan pemakaian nyata                                                                                    |
| i   | Undangan rapat, buku tamu, penelusuran alumni           | Tunda; tanyakan pemakaian nyata                                                                                    |
| j   | Leger hasil belajar                                     | Bergantung format e-rapor (U-12 g)                                                                                 |

**Pertanyaan untuk klien:** urutan prioritas (a)–(j), dan apakah (g)–(i) benar dipakai di aplikasi lama.

### U-14 — Sisa tagihan yang sudah dicicil dibayar online (Diputuskan 2026-11-28: opsi 1, ikuti PAYMENTS)

**Temuan.** Mockup 16 "Wali — Tagihan & pembayaran online" menampilkan tagihan berstatus _Sebagian_ (Uang Pangkal, "sisa dari Rp1.250.000") yang bisa dicentang dan dibayar lewat Snap. Sementara `PAYMENTS.md` §3 langkah 1 hanya mengizinkan tagihan `unpaid` ("tagihan `partial` dibayar di kasir").

**Yang diterapkan sekarang (T-702).** Mengikuti `PAYMENTS.md`: tagihan `partial` tidak bisa dicentang; portal wali menjelaskan bahwa tagihan yang sudah dicicil dilunasi di kasir.

**Opsi.**

1. Tetap seperti sekarang (aturan PAYMENTS). Paling sederhana; wali harus ke kasir untuk sisa cicilan.
2. **(Rekomendasi)** Izinkan tagihan `partial` dibayar online sebesar **seluruh sisanya** (bukan cicilan baru). Tetap sesuai ADR-010 (lunas penuh per tagihan); risiko kasir menerima pembayaran di sela waktu sama dengan tagihan `unpaid` dan sudah ditangani alur kelebihan bayar (ADR-009). Perubahan: syarat status di `PaymentOrderService::createForInvoices`, satu tes, dan PAYMENTS §3.

**Dampak bila dipilih opsi 2:** perubahan kecil tanpa migrasi; PAYMENTS §3 dan TODO T-702 diperbarui.

### U-15 — Kenaikan kelas & kelulusan diputuskan wali kelas (Diputuskan 2026-11-29: a tidak, b dibuka admin per tahun ajaran, c kepala hanya meninjau)

**Arahan pemilik.** Kenaikan kelas dan kelulusan **disetujui wali kelas**, bukan kepala sekolah. Kepala hanya meninjau (sudah diterapkan: izin `students.review`, halaman hanya-lihat).

**Keadaan sekarang.** Admin memilih rombel asal → mencentang siswa → menjalankan `StudentPromotionService::execute` (naik/lulus massal). Kelulusan per siswa ditetapkan admin di Kelulusan & SKL (`GraduationService::decide`). Wali kelas tidak terlibat.

**Alur yang diusulkan.**

1. **Wali kelas memutuskan** di menu baru _Keputusan Kenaikan Kelas_ (hanya rombel perwaliannya, tahun ajaran aktif). Per siswa: **Naik** / **Tinggal kelas**; untuk tingkat akhir unit: **Lulus** / **Tidak lulus**. Catatan wajib untuk Tinggal kelas / Tidak lulus. Bawaan semua "Naik/Lulus" agar cepat.
2. Wali menekan **Ajukan** → keputusan rombel terkunci (status _diajukan_). Admin bisa **membuka kembali** dengan alasan (tercatat di jejak audit).
3. **Admin menjalankan**: halaman Kenaikan Kelas hanya bisa memproses rombel yang sudah _diajukan_, dan siswa otomatis tercentang sesuai keputusan wali (Tinggal kelas tidak ikut). Kelulusan & SKL mengambil status dari keputusan wali; SKL hanya untuk yang _Lulus_.
4. **Kepala meninjau**: rekap per rombel — sudah diajukan / belum, jumlah naik, tinggal kelas, lulus, tidak lulus, beserta catatan wali.
5. Lonceng wali kelas: "keputusan kenaikan kelas belum diajukan" saat periode kenaikan dibuka.

**Data.** Tabel baru `promotion_decisions` (student_id, classroom_id, academic_year_id, decision `promote|retain|graduate|not_graduate`, note, decided_by, decided_at; unik per siswa+tahun) dan kolom status pengajuan per rombel (`promotion_submitted_at`, `promotion_submitted_by` di `classrooms`, atau tabel kecil `promotion_submissions`). Tingkat akhir ditentukan dari `grade_levels` urutan terakhir per unit.

**Perlu keputusan pemilik.**

- a. Bolehkah **admin mengubah** keputusan wali? Rekomendasi: **tidak langsung**; admin hanya membuka kembali, wali yang mengubah.
- b. Perlu **periode/batas waktu** pengisian (dibuka admin), atau menu selalu tersedia di semester genap? Rekomendasi: dibuka admin per tahun ajaran (tombol "Buka keputusan kenaikan").
- c. Kepala cukup **meninjau** tanpa tanda tangan/persetujuan akhir? (Arahan pemilik: ya, hanya meninjau.)

**Dampak.** 1 migrasi, 1 service, 1 halaman wali kelas, perubahan halaman Kenaikan Kelas & Kelulusan, rekap kepala, tes fitur. Perkiraan ±1 hari kerja. Izin: memakai peran wali kelas (rombel `homeroom_teacher_id`) — tanpa izin baru.

## ADR-034 — PPDB di aplikasi (Diterima, 2026-11-29; arahan pemilik)

**Konteks:** PPDB sebelumnya dilewati. Pemilik meminta semua menu minimal setara aplikasi lama (Pengaturan, Data Pendaftar, Hasil Seleksi, Kasir PPDB, laporan Konversi & Demografi).

**Keputusan:**

1. `ppdb_waves` per unit + tahun ajaran (nama gelombang, kuota, biaya formulir, syarat berkas, buka/tutup). Kuota membatasi jumlah keputusan **lulus**, bukan jumlah pendaftar.
2. `ppdb_applicants` memuat biodata 6 bagian aplikasi lama. Nomor pendaftaran otomatis `KODEUNIT-0001` (boleh diisi manual) dan menjadi **NIS** saat konversi. Gelombang tanpa biaya langsung "lunas administrasi".
3. Biaya formulir dicatat ke Buku Kas Umum unit lewat pos sistem `ppdb_fee` "Pendaftaran PPDB" (sumber terkunci di BKU). Batal bayar = entri pembalik dengan alasan; tidak bisa setelah konversi.
4. Konversi hanya untuk pendaftar **lulus dan lunas**, satu unit per proses: siswa dibuat lewat `StudentService` (rombel opsional), akun wali lewat `GuardianService` (nomor HP yang sudah punya akun langsung ditautkan). Pas foto ikut dipindah.
5. Penulis tunggal `App\Services\Ppdb\PpdbService`; izin memakai `students.manage` (kasir juga `payments.receive`), laporan `reports.view`.

**Belum:** pendaftaran mandiri oleh calon wali dari situs publik, unggah berkas persyaratan, dan pembayaran PPDB online.

## ADR-035 — Warna netral mengikuti warna utama; tombol ringan berwarna (Diterima, 2026-11-29; arahan pemilik)

**Konteks:** ADR-027 mengunci latar krem hangat (`oklch(0.96 0.006 85)`) yang cocok untuk hijau. Setelah warna utama diganti (mis. indigo) di Pengaturan › Tampilan, krem bertabrakan dengan biru dan terasa kusam. Menu samping Pengaturan dan tombol varian `ghost` tampil sebagai teks polos tanpa tanda bisa diklik.

**Keputusan:**

1. `--background`, `--foreground`, `--secondary`, `--muted`, `--muted-foreground`, `--accent`, `--border`, `--input` diturunkan dari `--primary` dengan `color-mix(in oklch, var(--primary) N%, oklch(L 0 none))`. Hue `none` wajib agar rona diambil dari warna utama (dengan `0` rona ikut diinterpolasi ke merah muda). Kartu dan popover tetap putih. Kontras terukur dengan indigo: teks 15,15:1, teks redup 6,65:1 terhadap latar.
2. Menu bagian Pengaturan dan menu akun: item aktif = latar `primary/10`, teks warna utama, garis 3 px di kiri (penanda halaman aktif); item lain berubah warna saat disorot.
3. Varian tombol `ghost` = teks warna utama + latar `primary/10` saat disorot. Ikon utilitas topbar tetap netral lewat kelas sendiri.

Menggantikan butir latar hangat di ADR-027.

## ADR-036 — Prestasi berpoin dan kebersihan kelas (Diterima, 2026-11-29; arahan pemilik, diadaptasi dari SIPESAN)

1. **Prestasi siswa** punya catatan sendiri (`student_achievements`): judul, tingkat (sekolah/kecamatan/kabupaten/provinsi/nasional), peringkat (juara 1/2/3/peserta-harapan), penyelenggara, tanggal, foto sertifikat. Setiap prestasi otomatis menerbitkan poin kategori _prestasi_ lewat aturan poin `PRS-{TINGKAT}-{PERINGKAT}` (20 aturan, bisa diubah di Aturan Poin). Hapus prestasi = batalkan catatan poinnya.
2. **Kebersihan kelas** dinilai per kelas per tanggal (`class_cleanliness_scores`): lantai, sampah, rak, penataan masing-masing 0–25, total 0–100. Peringkat bulanan menampilkan rata-rata per kelas.
3. **Reward/punishment kelompok**: petugas menekan "Beri poin" pada kelas terbersih (aturan `KBR-KELAS-TOP`, kebaikan) atau terkotor (`KBR-KELAS-LOW`, pelanggaran) untuk satu bulan; semua siswa kelas itu mendapat catatan. Sekali per kelas per bulan per jenis (`class_cleanliness_awards`).
4. Aturan poin khas madrasah dari SIPESAN ditambahkan: `PL-ALAT-SHOLAT`, `PL-JUZ-AMMA`.

## ADR-037 — Pembukuan berpasangan (debit/kredit) di atas Buku Kas Umum (Diterima, 2026-11-29; permintaan klien, rekaman menu "Keuangan (Akuntansi)")

**Konteks:** klien menunjukkan modul akuntansi aplikasi lain: Akun Rekening, Pemetaan Akun Biaya, Jurnal Pembukuan, Laporan Akuntansi (neraca saldo + buku besar), Laba Rugi, Neraca. Buku Kas Umum (ADR-030) tetap menjadi sumber tunggal transaksi uang.

**Keputusan (dipilih pemilik: lapisan baru, Buku Kas tidak diubah):**

1. Tidak ada tabel jurnal untuk transaksi kas. `LedgerReportService` menurunkan jurnal dari `cash_entries` saat laporan dibuat: kas masuk = debit Kas/Bank, kredit akun pos; kas keluar = debit akun pos, kredit Kas/Bank. Entri pembalik sudah berarah terbalik, jadi koreksi otomatis konsisten. Mengubah pemetaan langsung berlaku ke seluruh riwayat (tidak ada data ganda yang bisa selisih).
2. Tabel baru: `ledger_accounts` (bagan akun per unit; jenis aset/kewajiban/ekuitas/pendapatan/beban; akun bawaan ber-`system_key`), `ledger_mappings` (pos kas → akun; tanpa baris = akun bawaan), `journals` + `journal_lines` (jurnal manual untuk saldo awal/penyesuaian, harus seimbang, append-only, koreksi = jurnal pembalik `JU/YYYY/MM/id`).
3. Akun bawaan per unit (dibuat otomatis): 1-100 Kas, 1-110 Bank, 2-100 Titipan Saldo Kantin, 2-200 Dana ZIS, 3-100 Ekuitas & Saldo Awal, 4-100 Pendapatan Tagihan, 4-300 Pendapatan BOS, 4-900 Pendapatan Lain, 5-200 Beban Gaji, 5-300 Beban BOS, 5-900 Beban Lain. Pos sistem dipetakan otomatis (saldo kantin dan ZIS = kewajiban, bukan pendapatan; tagihan dan PPDB = 4-100).
4. Kas/Bank tidak bisa dipilih sebagai tujuan pemetaan. Akun bawaan tidak bisa dihapus/dinonaktifkan; akun yang sudah dipakai tidak bisa dihapus atau diubah jenisnya.
5. Neraca: laba berjalan = seluruh pendapatan − beban sampai tanggal itu (belum ada tutup buku tahunan). Selisih aset − (kewajiban + ekuitas) ditampilkan sebagai pemeriksaan.
6. Penulis tunggal `JournalService` dan `LedgerAccountService`; izin `cash_book.manage`, kunci fitur `cash_book`. Semua laporan punya ekspor PDF/Excel (`?export=`).

**Belum:** penyusutan aset, tutup buku tahunan, penjualan kantin/koperasi sebagai pendapatan (mengikuti Buku Kas: uangnya tercatat sebagai titipan saldo atau saat tagihan dibayar).

## ADR-038 — Penyederhanaan kartu presensi siswa (Diterima, 2026-11-29; disetujui pemilik setelah keluhan "alur terlalu ribet")

**Konteks:** saat ini satu siswa hanya boleh punya satu kartu aktif. Setiap cetak kartu menerbitkan token QR baru (`StudentCardPdfService` → `issueQr`), sehingga kartu cetakan sebelumnya langsung tidak berlaku. Mendaftarkan RFID juga mencabut QR, dan sebaliknya. RFID hanya bisa didaftarkan dari menu terpisah (Kartu RFID). Akibatnya petugas sering memegang kartu yang sudah mati tanpa tahu sebabnya (kasus Aisyah, 2026-11-29).

**Usulan:**

1. **Cetak ulang tidak mengganti QR.** Token disimpan juga dalam bentuk terenkripsi (`encrypted` cast, APP_KEY) di samping hash, sehingga cetak ulang memakai token yang sama. Token baru hanya dibuat lewat tombol eksplisit **"Kartu hilang — ganti kartu"**, dengan konfirmasi.
2. **QR dan RFID boleh aktif bersamaan:** maksimal satu kartu aktif per jenis. Mendaftarkan RFID tidak mencabut QR.
3. **Daftar RFID langsung di gerbang:** bila kartu RFID tak dikenal ditempel dan petugas punya izin `students.manage`, pop-up menawarkan "Hubungkan kartu ini ke siswa…" (cari nama/NIS), lalu kartu langsung aktif. Petugas tanpa izin hanya melihat "Kartu belum terdaftar, hubungi admin".
4. **Pesan penolakan lebih spesifik:** bedakan "kartu sudah diganti (cetakan lama)" dari "kartu belum terdaftar" (cari juga di kartu yang dicabut).
5. **Migrasi:** kartu QR aktif saat ini tidak bisa dibaca ulang tokennya (hanya hash), jadi kartu yang sudah tercetak tetap berlaku. Kolom terenkripsi terisi saat kartu berikutnya dicetak (sekali ganti), dan sesudah itu stabil.

**Dampak keamanan:** token yang bisa dibaca ulang hanya dengan APP_KEY. Risikonya setara dengan kartu fisik yang difoto. Penggantian tetap tersedia bila kartu bocor atau hilang.

**Pelaksanaan (2026-11-29):** kolom `student_cards.token_encrypted` (migrasi `2026_11_29_100014`); `StudentCardService::qrTokenForPrint` (dipakai PDF), `issueQr` = ganti kartu (hanya mencabut QR), `registerRfid` hanya mencabut RFID, `revokeActive(?kind)`, `findRevokedByRawToken`, `rfidUidFromScan`. Kode penolakan gerbang: `revoked_card` (beserta pemilik kartu) dan `unregistered_card` (beserta `linkable_uid` bila petugas punya `students.manage`). Rute `gate.students.search` dan `gate.cards.link`. Relasi `Student::activeCard` diganti `activeCards`. Hari libur: kartu tetap dikenali, scan dicatat di log, pesan menyebut liburnya ("Hari Minggu" / "Libur: <judul>"), dan layar gerbang menampilkan spanduk libur (`SchoolCalendarService::holidayLabel`). QR cetak diperbesar 25 mm dengan zona tenang 3 modul; pembaca kamera memakai resolusi 1280×720 dan area dekode lebih besar.

## ADR-039 — PPDB di situs publik: informasi dan pendaftaran online (Diterima, 2026-11-30; arahan pemilik)

**Konteks:** ADR-034 menyisakan pendaftaran mandiri dari situs publik. Landing page belum menampilkan apa pun tentang PPDB, dan tautan `/ppdb` sempat dibuang karena 404.

**Keputusan:**

1. `ppdb_waves` mendapat `opens_on` dan `closes_on` (boleh kosong). Gelombang **terbuka untuk publik** bila aktif, tanggal hari ini (WITA) ada di rentang itu, dan jumlah keputusan **lulus** belum mencapai kuota. Jadi saat kuota terpenuhi di Hasil Seleksi, pendaftaran online **tertutup otomatis**. Pengecekan diulang di dalam transaksi dengan mengunci baris gelombang.
2. **Kuota tidak ditampilkan** di situs (arahan pemilik). Yang tampil: unit, nama gelombang, tahun ajaran, biaya formulir, syarat berkas, batas tanggal.
3. Beranda menampilkan bagian "Penerimaan Siswa Baru" dan menu situs mendapat tautan **PPDB**, keduanya hanya bila ada gelombang yang terbuka. Halaman `/ppdb` selalu ada (menampilkan "belum dibuka" bila tidak ada gelombang).
4. Formulir `/ppdb/daftar` menulis lewat `PpdbService::registerOnline` (nomor pendaftaran, status, dan aturan biaya sama dengan pendaftaran di kantor). Kolom baru `ppdb_applicants.source` (`office`/`online`). Pengaman: persetujuan pemrosesan data, honeypot, `throttle:5,1`, dan penolakan nama + tanggal lahir yang sama di gelombang yang sama. Biaya formulir tetap dibayar di Kasir PPDB.
5. Cek status `/ppdb/cek` dengan nomor pendaftaran + tanggal lahir (`throttle:10,1`), hanya menampilkan nama, gelombang, status administrasi, dan hasil seleksi.
6. Kontak: WhatsApp sekolah (Website › SEO) dan WhatsApp + nama narahubung **panitia PPDB** (`ppdb.whatsapp`, `ppdb.contact_name`, diatur di Penerimaan Siswa › Pengaturan PPDB).

**Belum:** pembayaran formulir lewat Midtrans (lihat ADR-041). Unggah berkas persyaratan: ADR-040.

**Pelaksanaan (2026-11-30):** migrasi `2026_11_30_100000`; `PpdbWave::publicStatus`, `PpdbService::publicWaves/isOpen/registerOnline`; `SitePpdbController` (rute `site.ppdb.*`: `/ppdb`, `/ppdb/daftar`, `/ppdb/daftar/berhasil`, `/ppdb/cek`); `SiteContent::shared()` (data layout bersama, kini juga dipakai `SiteController`) menambah tautan menu **PPDB** bila ada gelombang terbuka dan belum ada tautan `/ppdb` buatan admin; tampilan `resources/views/site/ppdb/*` + bagian beranda; `/ppdb` masuk sitemap. Tes: `tests/Feature/Website/PpdbSiteTest.php`.

## ADR-040 — Unggah berkas persyaratan dari formulir PPDB online (Diterima, 2026-11-30; disetujui pemilik)

**Konteks:** ADR-039 menyisakan unggah berkas persyaratan. Sebelumnya berkas hanya diserahkan saat daftar ulang.

**Keputusan:**

1. Formulir `/ppdb/daftar` menerima **opsional** paling banyak **5 berkas** (`PpdbApplicantDocument::MAX_FILES`), **PDF/JPG/PNG**, masing-masing **≤ 5 MB**. Tidak wajib: berkas tetap boleh diserahkan saat daftar ulang.
2. Disimpan di disk **privat** (`local`, folder `ppdb/documents`), tabel `ppdb_applicant_documents` (nama asli, path, MIME hasil deteksi isi, ukuran). Tidak pernah tersedia lewat URL publik.
3. Panitia (izin `students.manage`) membukanya di Pendaftar PPDB › ubah pendaftar, lewat `admin.ppdb.applicants.document` (binding berjenjang: berkas harus milik pendaftar di URL; `nosniff`). Daftar pendaftar menampilkan jumlah berkas.
4. Menghapus pendaftar ikut menghapus berkasnya. Bila pendaftaran gagal (validasi, gelombang tutup, duplikat), berkas yang sudah tersimpan dihapus.
5. Pemeriksaan jumlah/jenis/ukuran juga dijalankan di browser sebelum kirim. Bila kiriman melampaui `post_max_size` PHP, tampil halaman galat 413 berbahasa Indonesia.

**Syarat server:** Nginx `client_max_body_size 32M` (sebelumnya 5M di DEPLOYMENT §3), PHP `upload_max_filesize` ≥ 5M dan `post_max_size` ≥ 32M (5 × 5 MB + pas foto 3 MB). Halaman 413 berbahasa Indonesia hanya tampil bila PHP yang menolak; bila Nginx yang menolak, yang tampil halaman 413 Nginx. Server uji ini (Apache + PHP 8.3) memakai 20M/25M: kiriman penuh 5 berkas besar sekaligus bisa ditolak dengan 413; naikkan `post_max_size` ke 32M bila perlu.

## ADR-045 — Slot berkas per persyaratan dan akun wali otomatis di PPDB online (Diterima, 2026-12-02; permintaan klien)

**Konteks:** pendaftar online mengunggah berkas tanpa label (ADR-040) dan akun wali baru dibuat saat konversi. Aplikasi lama membuat akun saat daftar dan menaruh berkas di slot masing-masing.

**Keputusan:**

1. Tiap baris `ppdb_waves.requirements` menjadi satu slot unggah di formulir; baris berakhiran `*` wajib diunggah (divalidasi server, slot lain boleh menyusul). Berkas menyimpan nama persyaratannya (`ppdb_applicant_documents.requirement`). Batas PDF/JPG/PNG ≤ 5 MB dan privat tidak berubah; maksimal 10 slot.
2. Saat pendaftaran online berhasil, akun **wali** dibuat dari nomor HP orang tua lewat `GuardianService` (login = nomor HP, sandi acak tampil sekali di halaman sukses). Nomor yang sudah punya akun dipakai ulang tanpa menampilkan sandi. Akun **siswa** tidak dibuat sebelum lulus; anak ditautkan saat konversi.
3. Kegagalan membuat akun (mis. nomor milik akun terarsip) tidak menggagalkan pendaftaran.

**Belum:** sandi via WhatsApp (kanal masih no-op), wajib ganti sandi login pertama, kartu status PPDB di portal wali, pembersihan akun wali bila pendaftar dihapus.

## ADR-041 — Bayar biaya formulir PPDB lewat Midtrans (Diterima, 2026-12-02; disetujui pemilik)

**Konteks:** ADR-039 menyisakan pembayaran formulir online. `PAYMENTS.md` §1.1 membatasi Midtrans untuk `invoices` dan `wallet_topup`, dan `payment_orders.student_id`/`guardian_id` wajib, padahal pendaftar PPDB belum punya keduanya. Jadi fitur ini mengubah aturan pembayaran dan skema, dan sesuai AI_RULES §9 butuh keputusan pemilik dulu.

**Usulan rancangan:**

1. Tujuan baru `purpose=ppdb_fee`, `order_id` berawalan **`PPD-`** + ULID (tidak bentrok dengan `INV-`/`TOP-` dan order aplikasi lama). `PAYMENTS.md` §1 dan §2a diperbarui.
2. Skema: `payment_orders.student_id` dan `guardian_id` jadi nullable, tambah `ppdb_applicant_id` nullable. CHECK di level service: tepat satu pemilik sesuai `purpose`.
3. Membuat order: dari halaman sukses daftar dan halaman cek status (setelah nomor pendaftaran + tanggal lahir cocok), hanya bila status `registered` dan `form_fee > 0`. `gross_amount` = `ppdb_waves.form_fee` dari DB. Satu order `pending` aktif per pendaftar. `customer_details` = nama + HP orang tua dari isian. `callbacks.finish` ke `/ppdb/cek`.
4. Webhook: alur §4 yang sama (signature → Get Status → cocokkan nominal → `MidtransStatusMapper`). Saat `paid`: panggil jalur kasir yang sudah ada (`PpdbService`, entri Buku Kas pos "Pendaftaran PPDB", kas `bank`), status pendaftar `paid`, kuitansi dengan penerima "Midtrans". Bila kasir sudah menerima tunai lebih dulu → `review_reason=overpaid`, bendahara mengembalikan manual (sama dengan U-05).
5. Pembatalan bayar formulir di Kasir PPDB untuk pembayaran Midtrans ditolak (refund lewat dashboard Midtrans, ikuti tabel §4: `needs_review`).
6. Tes: skenario §6 yang relevan (1, 2, 4, 5, 6, 7, 8, 9, 10, 12) untuk `ppdb_fee`. Uji sandbox T-708 untuk `PPD-` sebelum dinyalakan, termasuk header `X-Override-Notification`.

**Opsi lain:** (a) tetap bayar di kantor saja (sekarang); (b) transfer manual + unggah bukti, diverifikasi kasir (tanpa Midtrans, tanpa ubah PAYMENTS.md).

**Rekomendasi arsitek:** rancangan di atas bila sekolah ingin pendaftar dari luar kota bisa bayar tanpa datang; bila tidak, opsi (a).

### U-16 — Fitur aplikasi jadwal-sekolah dibawa ke jadwal pelajaran (Diputuskan 2026-11-30: diterima; impor `.jadwal` tidak, guru tak tersedia = peringatan, penanda tangan = kepala sekolah)

**Konteks:** klien meminta fitur aplikasi desktop `jadwal-sekolah` (Electron, offline, satu berkas `.jadwal`, hanya-baca bagi kita) diterapkan di sini. Jadwal pelajaran di aplikasi ini masih kerangka (T-1602): jam pelajaran per unit yang sama untuk semua hari, Senin–Sabtu tetap, plot sel per sel lewat form per rombel, satu guru per sel, cek bentrok guru di server, PDF per rombel & per guru, Excel daftar datar. `jadwal-sekolah` **tidak** punya penyusun otomatis; kekuatannya ada pada cara menyusun manual yang cepat dengan pemeriksaan langsung.

**Usulan (yang diambil):**

1. **Struktur waktu per hari.** `lesson_periods` mendapat `kind` (`lesson`, `break`, `ceremony`, `worship`; menggantikan `is_break`) dan `weekday` nullable (null = berlaku tiap hari; berisi = khusus hari itu, mis. Jumat lebih pendek). Pola hari sekolah per unit (`school_days`, subset 1–7) menggantikan Senin–Sabtu tetap. Preset per jenjang (RA/MI/MTs) sebagai tombol "isi dari preset" di halaman Jam Pelajaran, bukan wizard terpisah.
2. **Ketersediaan guru.** Tabel `teacher_unavailabilities` (guru, unit, hari, jam pelajaran). Diisi lewat matriks hari × jam yang bisa diklik. Menempatkan guru di jam tak tersedia **boleh** tetapi menjadi peringatan (sekolah kadang terpaksa); bentrok guru tetap **ditolak**.
3. **Target jam per minggu.** Kolom `periods_per_week` (nullable) di `teaching_assignments`. Pemeriksa menghitung jam terpasang vs target per penugasan → peringatan beban kurang/lebih + daftar sisa jam.
4. **Team teaching.** Pivot `lesson_schedule_teachers`; `teacher_id` lama dimigrasikan ke pivot. Cek bentrok memeriksa semua guru di sel. (Penggabungan kelas paralel yang sudah ada tetap; konsepnya berbeda.)
5. **Bentrok ruang ditolak.** Kolom `room_id` sudah ada tetapi tidak pernah dicek: satu ruang tidak boleh dipakai dua rombel pada hari & jam yang sama (kecuali gabungan kelas paralel).
6. **Pemeriksa jadwal (`LessonScheduleChecker`).** Satu service murni yang mengembalikan daftar masalah bertingkat (galat/peringatan/info): bentrok guru, bentrok ruang, guru tak tersedia, beban kurang/lebih, mapel tanpa penugasan. Server tetap sumber kebenaran; tiap simpan sel mengembalikan daftar masalah terbaru, jadi tidak ada logika ganda di klien.
7. **Editor matriks semua rombel.** Halaman baru per unit: tab per hari, baris = jam, kolom = rombel. Sel diisi lewat combobox ketik-untuk-cari atas penugasan rombel itu (kode guru/mapel), navigasi panah/Tab/Enter, Delete = kosongkan. Panel samping: daftar masalah (klik → loncat ke sel) + sisa jam per penugasan. Form per rombel yang lama tetap ada.
8. **Cetak induk.** PDF & Excel: (a) matriks semua rombel × semua hari; (b) rekap beban mengajar per guru dengan blok tanda tangan pejabat (nama + NIP, pengaturan per unit) di bawah kop unit. Pratinjau PDF di tab baru sebelum unduh.
9. **Pelengkap (P2):** urungkan/ulangi per sesi editor (riwayat aksi di klien, diputar ulang lewat endpoint plot/kosongkan yang sama); warna per mapel di matriks.

**Tidak diambil:** simpan otomatis & cadangan berkas, cek kode asing/ganda (kebutuhan aplikasi berbasis berkas dan kode yang diketik bebas); penyusun otomatis (tidak ada di kedua aplikasi; usulkan terpisah bila klien meminta); impor berkas `.jadwal` (tanyakan klien apakah jadwal lama perlu dipindahkan, bila ya cukup satu perintah artisan sekali jalan).

**Batas:** jadwal tetap per tahun ajaran (lewat rombel); jadwal per semester tidak diambil kecuali klien memintanya.

**Jawaban pemilik (2026-11-30):** (a) tidak perlu impor: instansi baru, belum ada jadwal lama; (b) cukup **peringatan**; (c) penanda tangan = **kepala sekolah** unit (nama + NIP dari pengaturan unit).

**Paket:** P-22 di `docs/TODO.md` (Fase 17, T-1701–T-1708). Selesai 2026-11-30. Penyimpangan kecil: pola hari sekolah tidak memakai kolom baru `school_days`, tetapi akhir pekan di Kalender Sekolah (satu sumber dengan presensi).

## ADR-042 — Siswa dan wali bisa dihapus (Diterima, 2026-11-30; arahan pemilik)

Menggantikan aturan lama "siswa tidak dihapus, hanya dinonaktifkan". Hapus = soft delete, sama dengan Guru & Staf: riwayat presensi, nilai, dan keuangan tetap tersimpan dan tercatat di audit. Penjaga: siswa ditolak bila masih ada saldo kantin atau tagihan belum lunas, dan kartu presensinya dicabut. Wali ditolak selama masih terhubung ke siswa; akun loginnya ikut dinonaktifkan dan dihapus kecuali akun itu juga akun staf.

## ADR-043 — E-Rapor mengikuti format RDM v3.1, diambil dari proyek rapor-sts (Diterima, 2026-12-01; arahan pemilik)

**Konteks:** klien meminta e-rapor yang formatnya terintegrasi dengan **RDM** Kemenag. Pemilik punya proyek `rapor-sts` (github.com/ilhamrizqiawan21/rapor-sts, privat) yang sudah memetakan format RDM: template impor nilai RDM v3.1, tata letak rapor cetak RDM 2 halaman, dan aturan predikat/deskripsi. Pemilik: "yang kita ambil formatnya", bukan aplikasinya. Pemilik juga menugaskan e-rapor ke Claude (di luar pembagian LEGACY_DUPLICATION).

**Keputusan:**

- **Satu semester = satu baris `academic_years`.** Dua jenis rapor per semester (`ReportTerm`): `mid` = Sumatif Tengah Semester (STS) dan `final` = Sumatif Akhir Semester (SAS, ganjil) / Akhir Tahun (SAT, genap).
- **Nilai per penugasan mengajar.** Guru membuat lingkup materi (LM, boleh diambil dari Tujuan Pembelajaran) lalu mengisi nilai sumatif per LM, nilai tes STS, dan nilai tes SAS/SAT. Nilai kosong ≠ 0.
- **Rumus (dari rapor-sts, bobot dapat diubah per penugasan):** nilai rapor = rata-rata tertimbang komponen berbobot > 0 (rerata sumatif LM, tes STS, tes SAS/SAT). Bawaan STS 50:50 (LM:STS), akhir semester 50:0:50 (LM:STS:SAS). Komponen berbobot > 0 yang kosong → nilai rapor kosong. Hitung dengan BCMath, tampil bulat half-up.
- **Predikat dari KKTP** (bawaan 70): < KKTP Belum Tercapai; sisa rentang dibagi tiga Cukup/Baik/Sangat Baik. **Deskripsi capaian** pola RDM: "Menunjukkan penguasaan yang {predikat} dalam {LM terbaik}. Perlu bimbingan dalam {LM terlemah di bawah KKTP}." Guru boleh menimpa deskripsi.
- **Alur:** guru mengirim nilai per penugasan per jenis rapor → wali kelas mengisi kehadiran (terisi otomatis dari presensi harian) dan catatan → wali kelas mengunci kelas bila semua mapel terkirim → cetak/terbit. Pemegang `grades.manage` bisa membuka kunci dan kiriman.
- **Cetak format RDM:** halaman 1 kop + identitas + tabel Mapel | Nilai | Capaian Kompetensi (mapel dengan `report_group` sama, mis. Pendidikan Agama Islam, dicetak sebagai sub-mapel A., B., ...). Halaman 2: kokurikuler (penilaian karakter yang disetujui, ADR-029), ekstrakurikuler, prestasi, ketidakhadiran, catatan wali kelas, tanggapan orang tua, keputusan kenaikan (rapor akhir genap), tanda tangan. Terbitkan = PDF disimpan ke `report_cards` sehingga portal wali yang ada langsung bisa mengunduh.
- **Fokus rapor STS** (RDM tidak punya rapor tengah semester; rapor-sts adalah rekayasa ulang alur & tampilan RDM). Rapor SAS/SAT juga bisa dicetak di sini, berdampingan dengan rapor resmi dari RDM.
- **Ekspor ke RDM (klarifikasi pemilik 2026-12-01):** aplikasi mengekspor nilai dalam **tata letak yang sama dengan template nilai RDM v3.1** (sheet `SUM n` per lingkup materi dan sheet tes `STS 1`/`SAS 1`/`SAT 1`; judul A1, nama penilaian B2, kelas/mapel E2, materi B3, header baris 6, data mulai baris 7, kolom No | ID Siswa | NIS | NISN | Nama | Nilai; siswa urut nama seperti RDM). Sekolah mengunduh template dari RDM lalu menyalin kolom nilai dari berkas ini. Kolom "ID Siswa" dibiarkan kosong karena berisi token RDM. Pemetaan sel di `config/rdm.php` agar revisi RDM berikutnya cukup mengubah konfigurasi. Ditulis dengan OpenSpout (sudah di daftar izin), tanpa dependensi baru.
- **Template asli RDM tidak disimpan di repo** karena berisi nama dan NISN siswa asli. Tes memakai berkas tiruan yang dibuat di tes.

**Amandemen 2026-12-01 (arahan pemilik): alur, fitur, dan menu per role mengikuti rapor-sts, bukan hanya formatnya.** Tampilan tetap memakai standar UI aplikasi ini.

- **Menu unggah PDF "E-Rapor" di admin dihapus.** Rapor STS dan SAS/SAT sama-sama dicetak dan diterbitkan dari aplikasi (Cetak Rapor → Terbitkan); tabel `report_cards` tetap menjadi sumber portal wali murid.
- **Guru** (`grades.input`): Penilaian Rapor = daftar mapel → kelas dengan ✓/✕ status kirim; per mapel-kelas sub-menu **Penilaian · Bobot · Sumatif · Tes STS/SAS**. LM ditambah lewat modal "Tambah Nilai" sekaligus nilai semua siswa (ketercapaian langsung terlihat, "Isi semua"); tes diisi di tabel sendiri.
- **Wali kelas** (rombel perwalian): **Kehadiran & Catatan** (+ isi catatan massal untuk yang kosong), **Status Nilai** (progres, status per mapel, **batal kirim**, **kunci/buka kunci**), **Cetak Rapor** (per siswa, semua, leger PDF/Excel, terbitkan). Wali kelas kini boleh membatalkan kiriman guru dan membuka kunci kelasnya (rapor-sts FR-NIL-11, FR-WAL-05).
- **Operator** (`grades.manage`): Status Nilai & Cetak Rapor semua kelas, **Nilai KKTP** (bawaan per mapel per tingkat, tabel `report_kktp_defaults`, tidak per semester), **Pengaturan Cetak** (judul, label kolom nilai, tempat/tanggal, kertas, bagian yang tampil: capaian, ketidakhadiran, catatan, tanggapan ortu, ekskul, prestasi, baris jumlah).
- **Kepala unit** hanya memantau: izin baru **`grades.monitor`** menggantikan `grades.manage` (migrasi data `2026_12_01_100003`). Menu **Pemantauan Nilai** (% terkirim, guru belum kirim, kelas dikunci, rerata, progres per kelas, sebaran ketercapaian, unduh rekap Excel/PDF), **Rekap Nilai (Leger)** dengan tampilan nilai rapor/rerata sumatif/nilai tes, **Kinerja Input Guru**, **Lihat Rapor**. Server menolak semua aksi ubah dari kepala (policy).
- Unggah Excel (T-1808): template dari aplikasi, sheet `SUM1`, `SUM2`, … (sheet baru berisi ringkasan → SUM baru), sheet tes `STS`/`SAS`/`SAT`, sheet `Kehadiran`; kolom ID = id siswa; baris gagal dilaporkan, > 20% gagal → berkas dibatalkan. Cetak Sampul & Identitas Peserta Didik (T-1809). Label LM di tampilan menjadi **SUM n** mengikuti sheet template RDM (arahan pemilik).
- Belum diambil dari rapor-sts: QR verifikasi, watermark.

**Terbuka (default sementara, mudah diganti):** cara RDM membagi interval predikat; apakah STS ikut dihitung di nilai akhir semester; pola kalimat deskripsi persis; dukungan K13 (fase ini hanya Kurikulum Merdeka). Minta klien mengirim satu rapor hasil cetak RDM untuk dicocokkan.

## ADR-044 — Beban mengajar guru sebagai dasar honor di penggajian (Diterima, 2026-12-01; permintaan klien, keputusan pemilik)

**Konteks:** klien perlu melihat mapel apa saja yang diajar tiap guru dan berapa JP per minggu, untuk menggaji guru berdasarkan jumlah mapel dan jam. Penggajian sudah punya komponen `Jumlah JP × Tarif per JP`, tetapi Jumlah JP diisi manual.

**Keputusan:**

- Menu **Akademik › Beban Mengajar Guru** (`TeachingLoadService`): per guru daftar mapel × kelas dan JP/minggu, filter per guru, unduh Excel (Rekap + Rincian). Akses `classrooms.manage` atau `payroll.manage`.
- JP dihitung dari Jadwal Pelajaran seperti rekap Jadwal Induk (tiap sel = 1 JP untuk tiap guru di sel, termasuk team teaching). Mapel-kelas yang belum dijadwalkan memakai target `periods_per_week` penugasan.
- **Honor mengajar = JP per minggu × tarif per JP** (tarif = honor per jam per bulan), tanpa dikali jumlah minggu. Draf slip mengambil JP/minggu semester yang mencakup bulan gaji; tombol **Ambil JP dari jadwal** memperbarui draf yang ada. Pegawai tanpa beban mengajar tetap memakai JP slip bulan sebelumnya. Slip tetap bisa diubah manual sebelum dibayar.

**Amandemen 2026-12-01 (menutup celah, atas arahan pemilik):**

- JP dihitung dari **semua unit** tempat guru mengajar dan dijumlahkan ke slip di unit profil pegawainya (satu slip per pegawai per bulan); halaman Penggajian menampilkan rincian per unit.
- Slip mencatat asal JP (`teaching_hours_source`: `schedule` / `previous` / `manual`). Guru yang JP bulan lalunya dari jadwal tetapi kini tidak ada di jadwal mendapat **0 JP** (tidak lagi menyalin JP lama); salinan bulan lalu hanya untuk JP yang diisi manual.
- Peringatan per pegawai: tarif per JP Rp 0 padahal mengajar, JP draf berbeda dengan jadwal, JP disalin dari bulan lalu.
- Tetap: yang dibayar JP rencana (jadwal/target), bukan JP yang benar-benar diajar.

## ADR-046 — Webhook Midtrans yang tanda tangannya tidak cocok tetap dikonfirmasi lewat Get Status (Diterima, 2026-12-02; pemilik menyerahkan pilihan kepada Claude, diimplementasikan)

**Konteks:** uji live sandbox (2026-12-02, wali 003, VA BCA, Rp450.000) membuktikan alur Snap, VA, dan simulator bayar berjalan, tetapi **semua** webhook (pending dan settlement, notifikasi id 7–15) ditolak 403 karena `signature_valid=0`. Pesanan baru lunas setelah `payments:reconcile`. `MIDTRANS_SERVER_KEY` di `.env` sah (API menerimanya, satu karakter diubah → 401), namun SHA512(order_id + status_code + gross_amount + key) tidak sama dengan `signature_key` dari Midtrans, juga untuk respons Get Status Midtrans sendiri. Berbagai variasi (urutan field, format gross_amount, SHA256/384, HMAC, client key, merchant id) sudah dicoba tanpa hasil. Penyebab belum diketahui; dugaan: key di dashboard sudah dibuat ulang dan key lama masih diterima API. Selama belum jelas, pembayaran online tidak otomatis tercatat (hanya lewat rekonsiliasi harian 01.00 WITA, jadi wali menunggu hingga sehari).

**Usulan:** ubah PAYMENTS §1 butir 2 dan §4 langkah 2. Tanda tangan bukan lagi syarat tunggal; kebenaran status ditentukan **Get Status** (sudah wajib sebelum order lunas).

- Webhook tanda tangan valid: tidak berubah.
- Webhook tanda tangan tidak valid: tetap disimpan (`signature_valid=0`) dan dicatat peringatan, tetapi job `ProcessMidtransNotification` tetap dijalankan **hanya bila** `order_id` ada di `payment_orders` dan statusnya `pending`. Isi payload diabaikan; status dan nominal diambil dari Get Status, lalu aturan yang ada (nominal cocok, idempoten, `needs_review`) berlaku. Order tak dikenal atau sudah final: tetap 403 tanpa panggilan ke Midtrans.
- Batasan: `throttle` khusus per `order_id` (maks. 1 Get Status per order per 30 detik dari jalur ini) agar webhook palsu tidak membanjiri API Midtrans; respons untuk notifikasi tak valid tetap 403 agar Midtrans menjadwalkan ulang.
- Penanda `process_result` mencatat "dikonfirmasi tanpa tanda tangan" dan bendahara melihat jumlahnya di layar Pembayaran online, sehingga ketidakcocokan key terlihat dan bisa diperbaiki. Bila key sudah diperbaiki, jalur ini jarang terpakai.

**Risiko:** penyerang yang mengirim notifikasi palsu paling banyak memicu satu pengecekan Get Status; status lunas tetap hanya dari Midtrans. Risiko lebih besar dari jalur ini tidak ada, karena versi sekarang pun mengandalkan Get Status untuk konfirmasi akhir.

**Alternatif:** (1) hanya memperbaiki key bila penyebabnya key dashboard yang berubah, tanpa mengubah kode (lebih ketat, tetapi bergantung pada kebenaran konfigurasi tiap lingkungan); (2) menaikkan frekuensi rekonsiliasi (misalnya tiap 10 menit) tanpa mengubah webhook (lebih sederhana, tetapi tetap ada jeda).

**Tindak lanjut bila diterima:** ubah `MidtransWebhookController`, tes `MidtransWebhookTest` (tanda tangan salah + order pending → lunas; order tak dikenal → 403 tanpa panggilan HTTP; throttle per order), perbarui PAYMENTS §1/§4 dan HANDOFF.

**Penyebab ditemukan (2026-12-23):** sejak 28 Oktober 2026 Midtrans memakai Signature Secret Key yang terpisah dari Server Key untuk `signature_key`, sedangkan aplikasi masih memakai Server Key. Diperbaiki dengan `MIDTRANS_SIGNATURE_KEY` (PAYMENTS §2). Jalur konfirmasi tanpa tanda tangan di ADR ini tetap berlaku sebagai cadangan.

## ADR-047 — Akun siswa dibuat saat pendaftaran PPDB online (Diterima, 2026-12-02; permintaan klien, pemilik memilih rancangan ini)

**Konteks:** aplikasi lama klien membuat akun siswa **dan** orang tua saat pendaftaran berhasil. Aplikasi ini hanya membuat akun wali (ADR-045); siswa tidak punya akun (PRD §3, hanya NIS + PIN untuk ujian CBT).

**Keputusan:**

1. Peran baru `siswa` (`Role::Student`), tanpa izin staf, di luar `Role::staff()` dan `adminArea()`. Membuka hanya beranda siswa `/siswa` (`student.home`).
2. Saat daftar online dibuat akun siswa: username **`siswa.<nomor pendaftaran huruf kecil>`** (mis. `siswa.mi-0013`), sandi acak `InitialPassword`, tampil sekali di halaman "Pendaftaran terkirim" bersama akun wali. Username sengaja **bukan NIS polos**: login dengan NIS sudah dipetakan ke wali utama (ARCHITECTURE §9) dan form login menurunkan huruf identitas, jadi akun siswa ber-username NIS akan merebut login wali.
3. Tabel: `ppdb_applicants.user_id` dan `students.user_id` (nullable, unik, `nullOnDelete`; migrasi `2026_12_02_100002`). Saat konversi, `students.user_id` diisi dari pendaftar, jadi akun yang sama menjadi akun siswa. NIS = nomor pendaftaran (tidak berubah).
4. Menghapus pendaftar yang belum membayar ikut menghapus akun siswanya. Nomor pendaftaran yang usernamenya sudah terpakai dilewati (`nextNumber`).
5. Pendaftar yang dibuat panitia di kantor (bukan online) tidak mendapat akun siswa otomatis.
6. Pencarian NIS saat login dibuat tidak peka huruf (`LOWER(students.nis)`), karena NIS kini bisa berhuruf (`MI-0013`) dan form login menurunkan hurufnya (di SQLite, bedanya terlihat; di MariaDB kolasi sudah tidak peka).

**Beranda siswa (baca-saja):** status pendaftaran (nomor, gelombang, biaya formulir, hasil seleksi) sampai diterima; sesudahnya NIS, unit, dan kelas.

**Belum (butuh keputusan/rancangan sendiri):** jadwal, tugas, dan nilai untuk siswa; kirim sandi lewat WhatsApp; reset sandi siswa oleh panitia (kini lewat Pengguna); siswa yang sudah ada (impor/kantor) belum punya akun.

## ADR-048 — Tingkat keparahan pelanggaran, notifikasi selektif, dan rekap bulanan adab (Diterima pemilik 2026-12-02; permintaan klien, diadaptasi dari SIPESAN)

**Konteks:** klien meminta aplikasi merekam semua pelanggaran adab siswa agar orang tua mengetahui perkembangan anaknya. Pencatatan sudah ada (`behavior_records`, `point_rules`, ambang tindak lanjut BK, halaman Perilaku wali). SIPESAN hanya punya daftar 5 jenis pelanggaran berpoin 2–5 tanpa tingkat keparahan dan tanpa notifikasi; kelimanya sudah ada sebagai aturan `P-01`..`P-05` (`PointRuleSeeder`), jadi tidak ada data SIPESAN yang diimpor. Celahnya: (a) setiap catatan memicu notifikasi ke wali (`BehaviorRecordService`, tanpa syarat), sehingga pelanggaran kecil membanjiri wali; (b) tidak ada rekap berkala; (c) wali hanya melihat 30 catatan terakhir tahun ajaran aktif tanpa gambaran arah.

**Keputusan (arahan pemilik 2026-12-02):**

1. **Tingkat keparahan.** Kolom baru `point_rules.severity` (`ringan` | `sedang` | `berat`, bawaan `ringan`), hanya bermakna untuk kategori pelanggaran. Diatur di menu Aturan Poin dan templat impor Excel-nya. Kolom `level` yang ada tetap untuk tingkat lomba prestasi; tidak dipakai ulang.
2. **Notifikasi ke wali selektif.** Pelanggaran `sedang` dan `berat` memicu `BehaviorRecordedNotification`; `ringan` tidak. Pelanggaran ringan tetap tercatat, menambah poin, dan tampil di halaman Perilaku wali. Kebaikan dan prestasi tetap dinotifikasi seperti sekarang. Ambang tindak lanjut BK tetap dihitung dari akumulasi poin semua tingkat.
3. **Rekap bulanan untuk staf** (bukan untuk wali), per bulan: jumlah dan poin pelanggaran per tingkat, kebaikan/prestasi, selisih dibanding bulan sebelumnya, dan daftar siswa yang paling perlu perhatian; ekspor PDF/Excel. Akses: admin (semua unit), kepala unit (unitnya), BK (sesuai cakupan unitnya), wali kelas (hanya rombel yang diampu). Memakai pola laporan yang ada (`BehaviorReportService`), tanpa modul baru dan tanpa ketergantungan pada kanal WhatsApp.
4. **Aturan awal `P-01`..`P-05`** diberi tingkat saran: P-03 terlambat = ringan, P-05 kebersihan = ringan, P-04 atribut = sedang, P-01 alat sholat = sedang, P-02 Juz Amma = sedang. Hanya contoh awal: tata tertib dibuat **kustom oleh madrasah** lewat Aturan Poin (tambah, ubah, atau impor Excel) dan tidak perlu ditentukan lebih dulu (arahan pemilik 2026-12-02); tidak ada daftar resmi dari klien yang harus ditunggu.

**Di luar keputusan ini (paket terpisah, belum diputuskan):** tren dan penanda membaik/memburuk di portal wali, riwayat lintas tahun ajaran (saldo poin dihitung per tahun ajaran, jadi dibaca dari catatan), form cepat pencatatan untuk guru di HP, audit peran yang boleh mencatat, jalur keberatan wali, rekap berkala ke wali lewat WhatsApp.

**Risiko:** (1) klasifikasi tingkat yang keliru membuat wali tidak diberi tahu soal hal yang dianggap penting; mitigasi: tampil di portal dan rekap staf, ubah tingkat tanpa kehilangan data. (2) Catatan lama berisi `severity=ringan` otomatis; setelah migrasi, atur ulang aturan yang seharusnya sedang/berat sebelum produksi. (3) Catatan konseling rahasia tidak ikut rekap atau portal wali.

**Alternatif:** (1) menurunkan tingkat dari jumlah poin (≤3 ringan, 4–7 sedang, ≥8 berat): tanpa kolom baru, tetapi kebijakan terikat angka poin; (2) satu notifikasi harian untuk pelanggaran ringan: lebih informatif, tetapi butuh penjadwal dan menambah kompleksitas; dapat menyusul.

## ADR-049 — Pembukaan modul Keuangan Siswa, Kantin, Midtrans, dan Kelayakan Ujian secara bawaan (Diterima pemilik 2026-12-02; memperbarui ADR-021)

**Konteks:** ADR-021 sebelumnya menahan 4 kunci fitur (`billing`, `midtrans`, `wallet`, `exam_eligibility`) sebagai nonaktif secara bawaan selama masa paralel dengan aplikasi lama. Pemilik menginstruksikan pada 2026-12-02 agar seluruh fitur Keuangan Siswa dan Kantin beserta Midtrans dan Kelayakan Ujian dibuka langsung secara bawaan di semua lingkungan (tidak lagi disembunyikan).

**Keputusan:**

- `App\Enums\Feature::defaultEnabled()` mengembalikan `true` untuk semua modul kecuali `Dormitory` (T-1606).
- `App\Enums\Feature::heldUntilCutover()` mengembalikan `false` (tidak ada modul yang ditahan masa paralel), sedangkan `isFinance()` mengelompokkan `billing`, `midtrans`, `wallet`, dan `exam_eligibility` pada layar **Pengaturan › Kunci fitur** tanpa catatan penahanan masa paralel.
- Admin tetap dapat mematikan/menyalakan masing-masing kunci fitur per modul lewat Pengaturan › Kunci fitur.

**Akibat:** `Feature.php`, `FeatureFlagController.php`, `resources/js/pages/admin/settings/features.tsx`, `FeatureFlagsTest.php`, `GuardianLayoutTest.php`, `SCHEMA.md`, dan `HANDOFF.md` diperbarui. Menu **Keuangan Siswa**, **Kantin**, laporan keuangan/kantin, serta tagihan & dompet di portal wali aktif otomatis pada instalasi baru maupun yang tabel `feature_flags`-nya kosong.

## ADR-050 — Pembukuan terintegrasi per jenjang dan rekening bank (Diterima pemilik 2026-12-03; permintaan klien 8 butir, jawaban pemilik 2026-12-03, eksekutor Gemini)

**Konteks:** klien meminta (2026-12-03): (1) keterangan SPP dan lainnya dijelaskan; (2) selain SPP, semua uang masuk-keluar terekam di jurnal pembukuan; (3) SPP otomatis terjurnal ke pendapatan SPP; (4) SPP MI, TPQ, RA dipisahkan; (5) setiap laporan keuangan dibedakan per jenjang; (6) Jurnal Pembukuan belum terintegrasi; (7) hapus Pemetaan Akun Biaya; (8) total kas masuk, kas keluar, surplus kas periode, piutang siswa, dan total saldo yang terintegrasi dengan berbagai bank TPQ, RA, dan MI.

**Jawaban pemilik (2026-12-03):** (a) butir 1 = **data SPP punya daftar sendiri**, terpisah dari transaksi lain, dapat difilter per rombel, per bulan, dan per tahun ajaran; transaksi selain SPP punya **menu data sendiri**. (b) Frasa "selain dihapus" hanya catatan mentah percakapan, **bukan** kebutuhan. (c) Rekening bank menyesuaikan bank yang terdeteksi lewat Midtrans. (d) Dana Rp200 jt dari pembina yayasan dan data impor lain **tidak diubah** oleh aplikasi; klien yang mengurus. (e) Pemilik terakhir melihat SPP masih tergabung; Claude memastikan: kartu **Komposisi pemasukan** di Dasbor Yayasan mengelompokkan per `fee_types.category`, sehingga pada "Semua unit" SPP MI+RA+TPQ menjadi satu irisan "spp". (f) **Semua jenis transaksi** masuk ringkasan.

**Keadaan kode dan data (diperiksa 2026-12-03, DB lokal berisi data impor klien):**

- SPP **sudah** diposting otomatis ke Buku Kas Umum (`CashPostingService`, ADR-030 §9) dengan pos per jenis tagihan per unit (`Tagihan · SPP MI` dst.). Jenis tagihan SPP sudah terpisah per unit (`SPP MI` 350 rb, `SPP RA` 450 rb, `SPP TPQ` 100 rb).
- `ledger_mappings` **kosong**: semua pos tagihan jatuh ke `4-100 Pendapatan Tagihan Sekolah`, semua pos pengeluaran impor ke `5-900 Beban Lain-lain`. Laba Rugi tidak menampilkan "Pendapatan SPP" (sebab butir 3 dan 7).
- Halaman **Jurnal Pembukuan** hanya menampilkan jurnal manual (**0 baris**); jurnal turunan Buku Kas hanya ada di Laporan Akuntansi (sebab butir 2 dan 6).
- Belum ada **daftar pembayaran**. Daftar Tagihan mencampur semua jenis, filter rombel hanya untuk tahun ajaran aktif, tanpa filter tahun ajaran.
- `cash_entries.cash_box` hanya `cash|bank`: satu rekening bank per unit, padahal data impor menyebut beberapa rekening.
- Pos impor `KAS BANK *` mencampur saldo awal, pinjaman pembina yayasan, pemindahan kas, dan penjualan barang; ada pos yang dipakai lintas unit (`Gaji Guru & Staf MI` di RA/TPQ). Sesuai jawaban (d), aplikasi **tidak** mengubah data ini; klien membetulkannya sendiri lewat koreksi Buku Kas bila mau.

**Usulan:**

1. **Data SPP** (butir 1 dan 4): menu Keuangan Siswa › **Data SPP**, yaitu daftar pembayaran (alokasi pembayaran ke tagihan kategori SPP) dan status per siswa per bulan. Filter: unit (wajib, bawaan unit pengguna), tahun ajaran, rombel (rombel milik tahun ajaran terpilih, lewat `enrollments`), bulan, status, cari nama/NIS. Ringkasan di atas: tertagih, terbayar, sisa. Ekspor PDF/Excel. Pembayaran yang dibatalkan tampil dengan tanda.
2. **Data transaksi selain SPP** (butir 1 dan 2): menu Akuntansi › **Data Transaksi**: seluruh entri Buku Kas yang bukan SPP (uang pangkal & tagihan lain, PPDB, isi saldo, BOS, ZIS, gaji, pemasukan lain, pengeluaran, mutasi), dengan filter unit, periode, jenis/sumber, pos, rekening, dan arah masuk/keluar.
3. **Rekening kas** (butir 8): tabel `cash_boxes` (unit, jenis `cash|bank|gateway`, nama, nama bank, nomor rekening, aktif). Tiap unit otomatis punya "Kas Tunai Bendahara". Pembayaran Midtrans mencatat **kanal bank** dari notifikasi (`va_numbers[].bank`, `permata_va_number`, `payment_type`, mis. BCA VA, BNI VA, QRIS) di `payments`. Rekening tujuan dipilih lewat aturan per unit "kanal → rekening" yang diatur bendahara; kanal yang belum dikenal masuk rekening bawaan unit dan muncul sebagai kanal baru untuk dipetakan. Catatan teknis: Midtrans memberi tahu bank **pembayar** (kanal), bukan rekening penampung; dana disetor ke rekening yang terdaftar di dasbor Midtrans. Setiap rekening menjadi akun aset sendiri (`1-1xx`).
4. **Mutasi antar rekening**: dua entri `source_type=transfer` dalam satu transaksi.
5. **Hapus Pemetaan Akun Biaya** (butir 7). Pos Akun mendapat jenis akun (`pendapatan | beban | kewajiban | ekuitas`); setiap pos otomatis menjadi akun pembukuan sendiri (1:1). Pos tagihan bernama `Pendapatan <jenis tagihan>`, jadi SPP MI terjurnal ke **Pendapatan SPP MI** (butir 3). Menu, rute, halaman, dan tabel `ledger_mappings` dihapus.
6. **Jurnal Pembukuan terintegrasi** (butir 2 dan 6): menampilkan semua jurnal (turunan Buku Kas + manual) dengan kolom sumber dan filter unit, periode, sumber, akun. Entri pembalik tampil apa adanya (ledger append-only).
7. **Keterangan baku** untuk entri otomatis **baru**: `<Jenis tagihan> <periode> · <nama siswa> (NIS, rombel) · <metode/kanal>`. Entri lama tidak ditulis ulang.
8. **Per jenjang** (butir 4 dan 5): kategori SPP wajib ber-unit; Komposisi pemasukan di dasbor dikelompokkan per **jenis tagihan** (bukan kategori), sehingga SPP MI/RA/TPQ terpisah; semua laporan keuangan wajib punya filter unit, judul/ekspor menyebut unit, dan "Semua unit" menampilkan kolom MI | RA | TPQ | Total.
9. **Ringkasan keuangan** (butir 8) di Dasbor Yayasan dan atas Buku Kas, per unit dan konsolidasi: kas masuk dan kas keluar (**semua jenis transaksi**, jawaban f), surplus periode, piutang siswa, total saldo + rincian per rekening. Mutasi antar rekening ditampilkan sebagai baris terpisah di rincian, agar terlihat dan tidak membuat bingung.

**Rencana kerja:** Fase 20 di `docs/TODO.md` (paket P-25, jalur B/Gemini, risiko **T**: Claude meninjau **tiap** tugas). Usulan reklasifikasi data impor dibatalkan (jawaban d).

## ADR-051 — Menu Remedial: perbaikan nilai di bawah KKTP (Diterima sementara, 2026-12-04; pemilik menyerahkan pilihan kepada Claude, perancang Claude)

**Konteks:** pemilik meminta menu Remedial (2026-12-03). Fitur ini tidak ada di aplikasi lama maupun di aplikasi ini. Kurikulum Merdeka mewajibkan tindak lanjut bagi siswa yang belum mencapai KKTP pada suatu tujuan/lingkup materi. Saat ini guru hanya bisa **menimpa** nilai di Penilaian Rapor, sehingga nilai awal hilang dan tidak ada jejak bahwa siswa pernah remedial.

**Keadaan kode (diperiksa 2026-12-04):**

- Nilai rapor (ADR-043) disusun per penugasan mengajar (`teaching_assignments`) dan per jenis rapor (`ReportTerm`: `mid` = STS, `final` = SAS/SAT). Komponennya: nilai sumatif per lingkup materi (`summative_scores` → `assessment_scopes`, tiap LM punya `kktp` sendiri), tes STS dan SAS/SAT (`test_scores`), serta bobot di `grading_configs`. Nilai rapor dihitung saat dibaca oleh `GradeSheetBuilder` (tidak disimpan), dan predikat Belum Tercapai = nilai < KKTP penugasan (`AchievementResolver`).
- KKTP bawaan per mapel per tingkat ada di `report_kktp_defaults` (menu Nilai KKTP); KKTP per LM disalin ke `assessment_scopes.kktp`.
- Alur kunci: guru **mengirim** nilai (`grade_submissions`) → wali kelas **mengunci** rombel (`report_locks`). Selama terkirim/terkunci, nilai tidak bisa diubah.
- **CBT tidak terhubung ke nilai rapor.** `exam_results` tidak menulis ke `test_scores`/`summative_scores`. Satu ujian hanya menyasar rombel (`exams.classroom_ids`), bukan daftar siswa, dan satu siswa hanya punya satu sesi per ujian.
- Ekspor RDM v3.1 hanya mengenal satu nilai per siswa per sheet (`SUM n`, `STS 1`, `SAS 1`/`SAT 1`). Tidak ada kolom remedial.
- Portal wali sudah punya beranda, riwayat, dan notifikasi push (WhatsApp masih no-op).

**Usulan:**

1. **Satuan remedial = satu komponen nilai** pada satu penugasan dan satu jenis rapor: satu LM (sumatif), tes STS, atau tes SAS/SAT. Peserta otomatis = siswa yang nilainya di bawah KKTP komponen itu (KKTP LM untuk sumatif, KKTP penugasan untuk tes). Guru boleh menambah atau mengeluarkan peserta dengan alasan.
2. **Data baru, nilai asli tidak ditimpa:**
    - `remedial_programs`: `teaching_assignment_id`, `term`, `component` (`scope|mid_test|final_test`), `assessment_scope_id` (bila sumatif), `method` (`tugas|tes_tulis|lisan|cbt|praktik`), `scheduled_on`, `exam_id` (bila CBT), `instructions`, `status` (`draft|berjalan|selesai`), `created_by`.
    - `remedial_participants`: `remedial_program_id`, `student_id`, `original_score` (salinan saat program dibuat), `remedial_score`, `applied_score` (hasil aturan nilai, butir 3), `attempt` (ke-1, ke-2), `status` (`menunggu|dinilai|tidak_hadir|dikecualikan`), `note`, `scored_by`, `scored_at`. Unik `(program, student, attempt)`.
    - `GradeSheetBuilder` memakai **nilai efektif** = `applied_score` remedial terakhir yang dinilai, bila ada; selain itu nilai asli. Lembar nilai menampilkan tanda **R** dan nilai asli di tooltip.
3. **Aturan nilai remedial (perlu keputusan, lihat pertanyaan 1).** Rekomendasi: `applied_score = max(asli, min(remedial, KKTP))`. Siswa yang lulus remedial mencapai KKTP tetapi tidak melampaui teman yang tuntas sejak awal; nilai tidak pernah turun karena remedial. Batas atas disimpan sebagai pengaturan per unit (`kktp` | `tanpa_batas`).
4. **Alur dan kunci:** remedial hanya bisa dibuat dan dinilai selama komponen itu **belum terkirim** untuk jenis rapor tersebut. Bila sudah terkirim, guru membuka kiriman dulu (sudah ada untuk pemegang `grades.manage`) dan tindakan itu tercatat di audit. Rapor tetap memakai alur ADR-043 tanpa langkah baru.
5. **CBT remedial (tahap 2):** tombol "Buat ujian CBT remedial" pada program bermetode `cbt` menyalin ujian sumber (atau membuat ujian kosong) dengan `exams.student_ids` (kolom baru, menggantikan `classroom_ids` bila diisi). Setelah ujian ditutup, skor `exam_results` masuk sebagai `remedial_score` dengan satu klik "Tarik nilai CBT"; guru tetap memeriksa sebelum menyimpan.
6. **Menu dan layar** (grup **Rapor**, kunci fitur `report_cards`, mengikuti gaya `docs/mockup/menu.html`; mockup layar dibuat sebelum implementasi):
    - **Guru: Rapor › Remedial** (izin `grades.input`, hanya penugasannya sendiri). Daftar program per penugasan dengan filter jenis rapor dan status. Tombol "Buat remedial" memunculkan saran komponen yang punya siswa di bawah KKTP beserta jumlah siswanya. Layar program: tabel peserta (Nama, Nilai asli, KKTP, Nilai remedial, Nilai dipakai, Status) dengan isian cepat seperti Penilaian Rapor.
    - **Wali kelas: Rapor Kelas › Remedial Kelas** (baca saja): siswa × mapel yang masih di bawah KKTP, status remedialnya, dan penanda sebelum mengunci kelas ("3 siswa belum dinilai remedial").
    - **Kepala unit / pemantau: Pemantauan Rapor › Rekap Remedial** (izin `grades.monitor`): per mapel dan rombel, jumlah siswa < KKTP, sudah diremedial, lulus, belum lulus; ekspor PDF/Excel.
    - **Portal wali dan siswa:** kartu "Remedial" (mapel, materi, metode, jadwal, hasil setelah dinilai). Notifikasi push saat program dijadwalkan dan saat hasil dinilai.
7. **Ekspor RDM:** mengekspor **nilai efektif** karena RDM hanya menerima satu nilai. Rekap Remedial menjadi bukti tindak lanjut bila diaudit.
8. **Pengayaan** (siswa ≥ KKTP) **tidak** masuk tahap ini. Bila diinginkan, cukup memakai metode yang sama tanpa memengaruhi nilai.

**Pertanyaan untuk pemilik (dengan rekomendasi):**

1. **Aturan nilai remedial:** (a) dibatasi KKTP dan tidak boleh turun (**rekomendasi**, praktik umum madrasah); (b) nilai tertinggi tanpa batas; (c) rata-rata asli + remedial; (d) nilai remedial menggantikan.
2. **Berapa kali remedial per komponen?** Rekomendasi: maksimal 2 kali. Setelah itu guru mencatat tindak lanjut (bimbingan) tanpa mengubah nilai.
3. **Tes STS/SAS boleh diremedial, atau hanya lingkup materi?** Rekomendasi: boleh keduanya, karena nilai rapor STS 50% dari tes.
4. **CBT remedial masuk tahap pertama atau kedua?** Rekomendasi: tahap kedua. Tahap pertama cukup input manual (tugas, tes tulis, lisan) agar cepat dipakai guru.
5. **Wali diberi tahu?** Rekomendasi: ya, jadwal dan hasil lewat push dan portal. Nilai asli yang di bawah KKTP tidak dikirim sebagai notifikasi.

**Keputusan sementara (2026-12-04, pemilik: "sementara pilihkan yang terbaik dulu"):** kelima pertanyaan memakai rekomendasi Claude. (1) Nilai dipakai = `max(asli, min(remedial, KKTP))`, batas atas bisa diubah per unit. (2) Maksimal **2** kali remedial per komponen; setelah itu "Catat bimbingan" tanpa mengubah nilai. (3) Lingkup materi **dan** tes STS/SAS/SAT boleh diremedial. (4) CBT remedial di **tahap 2** (T-2106); tahap 1 input manual. (5) Wali dan siswa diberi tahu jadwal dan hasil (push + portal); nilai asli di bawah KKTP tidak dikirim lewat notifikasi. Pemilik boleh mengubah salah satu keputusan sebelum T-2101 dikerjakan; setelah itu perubahan aturan nilai perlu migrasi data. **Perubahan butir (1) oleh pemilik/klien (2026-12-04):** "nilai CBT kecil lalu remedial, nilai yang dipakai yang terbesar" → opsi **(b) nilai tertinggi tanpa batas KKTP**: `applied_score = max(asli, remedial)`, dan bila ada 2 percobaan nilai efektif = **terbesar** di antara asli dan semua percobaan yang dinilai (bukan percobaan terakhir). Bawaan pengaturan unit menjadi `tanpa_batas`; `kktp` tetap tersedia sebagai pilihan. **Mockup:** `docs/mockup/remedial.html` (layar R1–R7). Sumber `menu.html` ada di berkas `.figcraft` yang tidak bisa disunting tanpa alatnya, jadi mockup ini berkas pelengkap dengan token DESIGN §2.

**Rencana kerja:** Fase 21, paket P-26, risiko S. Draf tugas: T-2101 migrasi + model + `RemedialService` (aturan nilai, kunci kiriman, audit); T-2102 nilai efektif di `GradeSheetBuilder`, tanda R, dan ekspor RDM; T-2103 layar guru Rapor › Remedial (mockup dulu); T-2104 Remedial Kelas (wali kelas) + Rekap Remedial (pemantau) + ekspor; T-2105 kartu portal wali/siswa + notifikasi; T-2106 (tahap 2) CBT remedial `exams.student_ids` + tarik nilai. Jalur dan eksekutor ditentukan pemilik; menurut `AGENTS.md` §7 grup akademik = Gemini, Claude meninjau.

### Penyesuaian alur CBT awal dan Remedial — Disetujui pemilik

Revisi pemilik 2026-12-04. Ketuntasan dihitung otomatis dari nilai efektif terhadap KKTP. Guru menuntaskan siswa yang nilainya masih rendah melalui checkbox Tuntaskan siswa. Keputusan lama bernilai false mengikuti perhitungan otomatis. Batas dua percobaan dan tahapan bimbingan khusus percobaan kedua dihapus, sementara riwayat program tetap disimpan.

Guru dapat menandai ujian sebagai tes STS atau SAS/SAT. Hasil final masuk nilai tes rapor dan tersaring otomatis pada panel Perlu Remedial bila di bawah KKTP. Guru menentukan pembuatan program, metode, dan jadwal remedial. Hasil yang masih menunggu esai belum disalin. Komponen yang terkirim atau rapor terkunci mengikuti proteksi yang sudah berlaku. Nilai efektif memakai nilai tertinggi. Guru dapat menyimpan keputusan ketuntasan terpisah dengan audit. Keputusan tuntas menghentikan saran remedial berikutnya untuk komponen tersebut.

## ADR-052 — Portal pendaftar PPDB (Diterima pemilik 2026-12-03; rekomendasi Claude, T-2202 ditunda; eksekutor Gemini)

**Konteks:** sejak ADR-047, pendaftar online mendapat akun `siswa.<nomor pendaftaran>`, tetapi beranda `/siswa` hanya bisa dibaca: status, biaya, dan hasil seleksi. Berkas hanya bisa diunggah di formulir. Panitia tidak bisa menandai berkas diterima atau ditolak. Pembayaran masih lewat `/ppdb/cek` (nomor + tanggal lahir). Hasil seleksi langsung terlihat begitu panitia menilai. Portal wali belum punya kartu PPDB (ADR-045 "Belum"). Pemilik meminta portal lengkap yang bisa dimasuki dengan login.

**Usulan:**

1. **Akun:** tetap akun peran `siswa` dari ADR-047, tanpa peran baru. Selama status belum `converted`, `/siswa` menampilkan **Portal Pendaftar**. Navigasi bawah: Beranda, Berkas, Pembayaran, Akun. Pendaftar yang dibuat panitia di kantor bisa diberi akun lewat tombol "Buat akun pendaftar" di detail pendaftar. Ini mengubah ADR-047 butir 5.
2. ~~Wajib ganti sandi saat login pertama~~ **ditunda** (arahan pemilik 2026-12-03). Sandi bawaan `InitialPassword` tetap berlaku; pengguna boleh menggantinya sendiri di menu Akun.
3. **Beranda (P2):** satu kartu "Perlu tindakan" untuk langkah berikutnya saja, lalu linimasa: formulir terkirim → biaya formulir lunas → verifikasi berkas → tes & wawancara (jadwal) → pengumuman. Kolom baru di `ppdb_waves`: `verification_deadline`, `test_schedule` (teks bebas), `announcement_on`, `contact` (narahubung panitia).
4. **Berkas (P3, P7):** kolom baru di `ppdb_applicant_documents`: `status` (`pending|accepted|revision`), `review_note`, `reviewed_by`, `reviewed_at`. Pendaftar dan wali bisa mengunggah atau mengganti berkas di slot yang belum `accepted` sampai `verification_deadline`. Berkas pengganti menggantikan berkas lama (berkas lama dihapus dari penyimpanan) dan statusnya kembali `pending`. Panitia memilih "Terima" atau "Minta perbaikan" (alasan wajib); keduanya memicu push ke pendaftar dan wali. Daftar pendaftar mendapat filter "Berkas perlu diperiksa". Batas berkas tetap PDF/JPG/PNG ≤ 5 MB, privat, maksimal 10 slot.
5. **Pembayaran (P4):** biaya formulir dibayar dari akun, memakai `PaymentOrder`/Midtrans yang sama dengan `/ppdb/cek` (PAYMENTS.md berlaku). Akses diperiksa dari `ppdb_applicants.user_id`, bukan sesi verifikasi. `/ppdb/cek` tetap ada untuk yang tidak login.
6. **Pengumuman (P5, P8):** hasil seleksi baru terlihat setelah panitia menekan "Umumkan" per gelombang. Kolom baru di `ppdb_waves`: `announced_at`, `show_scores`, `reregistration_deadline`. Pengumuman ditolak bila masih ada pendaftar yang belum dinilai. Perubahan keputusan setelah pengumuman wajib disertai alasan, tercatat di audit, dan pendaftar diberi tahu ulang. Pendaftar yang lulus melihat batas daftar ulang, tombol "Konfirmasi daftar ulang" (`ppdb_applicants.reregistered_at`), dan surat penerimaan PDF. Pendaftar yang tidak lulus melihat ajakan ke gelombang berikutnya bila ada yang dibuka.
7. **Portal wali (P6):** kartu "Pendaftaran PPDB" di beranda wali untuk anak yang masih pendaftar. Wali bisa mengunggah berkas dan membayar atas nama anak. Kartu hilang setelah anak dikonversi menjadi siswa.
8. **Notifikasi:** push (kanal yang ada) untuk berkas diterima atau perlu diperbaiki, pembayaran lunas, dan hasil diumumkan. WhatsApp menyusul setelah kanalnya aktif.
9. **Mockup:** `docs/mockup/ppdb-portal.html` (P1–P9).

**Di luar cakupan:** tagihan daftar ulang otomatis (memakai Keuangan Siswa setelah konversi), tes CBT seleksi, dan pemilihan jadwal tes oleh pendaftar.

**Pertanyaan untuk pemilik (dengan rekomendasi):**

1. **Hasil ditahan sampai diumumkan?** Rekomendasi: ya. Kini hasil langsung terlihat begitu dinilai.
2. **Nilai tes dan wawancara diperlihatkan ke pendaftar?** Rekomendasi: pilihan per gelombang, bawaan "tidak".
3. **Pendaftar kantor diberi akun?** Rekomendasi: ya, lewat tombol (tidak otomatis), karena tidak semua punya HP.
4. **Wajib ganti sandi saat login pertama?** Rekomendasi: ya, untuk siswa dan wali.
5. **Surat penerimaan PDF dan konfirmasi daftar ulang masuk tahap ini?** Rekomendasi: ya, keduanya ringan.

**Keputusan sementara (2026-12-03, pemilik: "anda yang rekomendasikan dulu"):** kelima pertanyaan memakai rekomendasi Claude. (1) Hasil ditahan sampai "Umumkan". (2) Tampilkan nilai = pilihan per gelombang, bawaan **tidak**; mockup P8 menyesuaikan saat implementasi. (3) Pendaftar kantor diberi akun lewat tombol panitia. (4) ~~Wajib ganti sandi saat login pertama~~ — **dihapus dari tahap ini oleh pemilik (2026-12-03)**. (5) Surat penerimaan PDF dan konfirmasi daftar ulang masuk tahap ini. Pemilik boleh mengubah salah satu keputusan sebelum T-2201 dikerjakan.

**Rencana kerja:** paket P-27, risiko S (menyentuh pembayaran, jadi tinjau PAYMENTS). Draf tugas: T-2201 migrasi + status berkas + `PpdbPortalService` (unggah ulang, tinjau, kunci batas); ~~T-2202 wajib ganti sandi~~ (ditunda); T-2203 portal pendaftar P2–P4; T-2204 panitia P7 + filter; T-2205 umumkan hasil, daftar ulang, surat PDF (P5, P8); T-2206 kartu portal wali + notifikasi (P6). Menurut `AGENTS.md` §7, PPDB masuk grup Gemini; pembayaran dari akun (T-2203 bagian bayar) dikerjakan atau ditinjau Claude.

### ADR-052 revisi 1 — Struktur portal calon siswa (Disetujui pemilik 2026-12-03; konsep Claude)

**Konteks:** setelah T-2201, pemilik melihat `/siswa` masih halaman baca-saja dan meminta portal calon siswa yang lengkap: beranda, berkas, tagihan, pengumuman, hasil seleksi, sampai penempatan rombel.

**Keputusan (mengubah ADR-052 butir 1, 3, 5, 6):**

1. **Navigasi bawah 5 menu:** Beranda · Berkas · Tagihan · Pengumuman · Akun (menggantikan Beranda/Berkas/Pembayaran/Akun).
2. **Beranda:** kartu identitas, satu kartu "Perlu tindakan", linimasa **6 tahap**: formulir terkirim → biaya formulir → verifikasi berkas → tes & wawancara → hasil seleksi (tersembunyi sampai `announced_at`) → **penempatan rombel**. Narahubung panitia di bawah.
3. **Berkas:** menu sendiri (P3), memakai `PpdbPortalService` dari T-2201. Berkas "Perlu perbaikan" tampil paling atas dan menjadi isi "Perlu tindakan". Wali memakai layar yang sama atas nama anak.
4. **Tagihan:** biaya formulir (PaymentOrder/Midtrans dari akun, PAYMENTS.md berlaku) + riwayat. Setelah konversi, tagihan Keuangan Siswa milik siswa itu (daftar ulang, seragam) ikut tampil, hanya baca + bayar lewat alur yang sudah ada. Tidak ada pembuatan tagihan otomatis.
5. **Pengumuman:** (a) hasil seleksi pribadi setelah "Umumkan" (lulus: nilai bila `show_scores`, batas & konfirmasi daftar ulang, surat PDF; tidak lulus: ajakan gelombang berikutnya); (b) **pengumuman umum per gelombang** dari panitia — tabel baru `ppdb_announcements` (`ppdb_wave_id`, `title`, `body`, `published_at`, `created_by`), terbaru di atas; (c) **penempatan rombel**: kelas, wali kelas, NIS, tanggal mulai belajar, setelah konversi. Bila konversi tanpa rombel: "Menunggu penempatan rombel".
6. **Masa transisi:** portal pendaftar tetap tampil untuk pendaftar `converted` sampai `academic_years.starts_on` tahun ajaran gelombang; setelah itu `/siswa` beralih ke portal siswa biasa. Kartu PPDB portal wali mengikuti aturan yang sama (bukan hilang saat konversi).
7. **Mockup:** `docs/mockup/ppdb-portal.html` sudah diperbarui (P2 linimasa 6 tahap, P4 Tagihan, P5 pengumuman + rombel, navigasi 5 menu).

**Dampak tugas:** T-2203 = Beranda + Berkas + Tagihan + kerangka Pengumuman; T-2205 menambah pengumuman umum (migrasi + CRUD panitia) dan kartu rombel/masa transisi; T-2206 mengikuti masa transisi.

### Usulan terbuka: Tautan wali ke pendaftar PPDB sebelum konversi (ADR-052 butir 7, T-2201)

- **Konteks:** sebelum pendaftar dikonversi menjadi siswa, kolom `ppdb_applicants.student_id` masih `null` sehingga relasi `guardian_student` belum ada, padahal ADR-052 butir 7 dan T-2206 mewajibkan wali dapat melihat kartu PPDB, mengunggah berkas, dan membayar atas nama anak pendaftar.
- **Usulan:** wali dinyatakan memiliki akses ke `PpdbApplicant` apabila: (a) sesudah konversi, `student_id` tertaut ke wali di `guardian_student`; atau (b) sebelum konversi, nomor HP wali yang ternormalisasi (`PhoneNumber::normalize($guardian->phone)`) sama dengan nomor HP wali pendaftar (`PpdbService::normalizedGuardianPhone($applicant)`).
- **Alternatif:** menambah kolom `guardian_id` nullable pada `ppdb_applicants` yang diisi saat `registerOnline` / tautan manual panitia (butuh migrasi baru, lebih eksplisit bila satu nomor HP dipakai bergantian).
- **Status:** Usulan (menunggu konfirmasi pemilik/Claude sebelum T-2206).

## ADR-053 — Alur PPDB bertahap: sesi seleksi, uang pangkal, persyaratan (Eksekusi bertahap disetujui, 2026-12-04)

**Pengesahan lanjutan:** pemilik memerintahkan "mulai eksekusi satu persatu yang rapi" setelah rancangan disampaikan; Codex mengambil alih Claude. Pemilik memilih **kuota per sesi ditentukan panitia** melalui jawaban eksplisit. T-2301 menyiapkan fondasi saja; pemesanan dan penerapan kuota pada T-2302. Gelombang lama tetap `legacy`; belum ada aktivasi flow bertahap melalui UI. Rincian yang masih terbuka di bawah tetap menunggu keputusan saat tugas terkait dimulai.

**Dasar:** catatan klien dan keputusan pemilik di HANDOFF bagian "Permintaan klien: alur PPDB baru", ditegaskan kembali dalam sesi Codex 2026-12-04; pemilik memerintahkan mulai dan menyatakan Codex menggantikan Claude karena token Claude habis. Keputusan bisnis di bawah sudah dikonfirmasi pemilik; rincian teknis baru tetap berstatus Usulan sesuai AGENTS §6. ADR-052 dipertahankan sebagai riwayat, bukan diedit agar seolah sudah mencakup flow ini.

### Keputusan bisnis pemilik

1. Urutan: daftar → bayar formulir → pilih sesi seleksi → wawancara → pengumuman kelulusan → bayar uang pangkal → lengkapi persyaratan ketik/unggah. Uang pangkal hanya terbuka bagi yang lulus setelah hasil diumumkan; persyaratan terbuka setelah uang pangkal lunas.
2. Panitia menentukan sesi tanggal dan jam; pendaftar memilih sesi yang tersedia dan boleh mengganti pilihannya. Ini bukan input jadwal bebas oleh pendaftar.
3. Tidak memilih sesi sampai tenggat = gugur, berbeda dari tidak lulus. Sudah memilih namun tidak hadir = dijadwalkan ulang panitia. Pendaftar gugur yang ikut lagi mendapat pendaftaran dan nomor baru, membayar formulir lagi; riwayat lama disimpan.
4. Pengumuman serentak per gelombang, dilihat setelah login. Uang pangkal dibayar lunas sekali, nominal per jenjang/unit melalui pengaturan gelombang. Tenggat satu bulan sejak pengumuman; lewat tenggat hanya ditandai, keputusan lanjutan oleh panitia.
5. Formulir juga sekali bayar. Persyaratan terdiri dari isian manual dan unggahan; data mengacu EMIS setelah template operator tersedia.
6. "Nilai tertinggi" adalah aturan remedial ADR-051, bukan aturan seleksi PPDB.

### Usulan rancangan teknis

1. **Paket P-28, bertahap.** Tidak mengubah pembayaran formulir yang sudah ada. Migrasi baru, transaksi service + audit, otorisasi siswa/wali dan cakupan unit berlaku untuk semua jalur portal, kasir, gateway, serta aksi panitia.
2. **Sesi:** tabel `ppdb_selection_sessions` milik gelombang, `starts_at`, `ends_at`, `is_active`; waktu WITA, akhir sesudah awal. Gelombang mempunyai `selection_booking_deadline`. Pendaftar mempunyai `selection_session_id`, `selection_booked_at`, `selection_attended_at`, `disqualified_at`, `disqualification_reason`. Referensi sesi harus milik gelombang pendaftar. Pemilihan setelah formulir lunas, sebelum batas, dan sesi belum dimulai; perubahan mengunci baris pendaftar dan sesi. Reschedule panitia dicatat dengan alasan dan notifikasi. Kuota tiap sesi ditentukan panitia (jawaban pemilik); tidak ada batas bawaan yang dikarang oleh sistem.
3. **Gugur:** command terjadwal memproses pendaftar aktif yang sudah melewati batas tanpa sesi secara idempoten; simpan penanda gugur terpisah dari keputusan wawancara. Penilaian, pembayaran baru, dan konversi menolak pendaftar gugur. Pengumuman gelombang mengecualikan yang gugur dari pemeriksaan peserta belum dinilai. Tidak hadir tidak boleh ikut digugurkan otomatis.
4. **Uang pangkal khusus pendaftar (opsi A pilihan pemilik):** tujuan PaymentOrder terpisah dari `ppdb_fee`, misalnya `ppdb_entrance_fee`; tidak membuat siswa `candidate` atau invoice siswa sebelum konversi. Nominal di gelombang; nilai tagihan dan tenggat dibekukan saat pengumuman pertama, satu bulan kalender WITA memakai `addMonthNoOverflow` sebagai usulan penanganan akhir bulan. Pengumuman ulang tidak mereset tenggat. Order pending digunakan ulang, nominal dari server, proses webhook mengikuti PAYMENTS sepenuhnya. Kasir dan gateway memakai satu service pelunasan dan pencatatan kas; callback browser tidak melunasi. Pembayaran ganda masuk peninjauan, bukan pemasukan kedua. Status `paid` formulir tidak dipakai sebagai bukti lunas uang pangkal.
5. **Lewat tenggat:** tampilkan penanda tanpa otomatis menggugurkan atau menghapus tagihan. Penanganan order baru/tertunda setelah tenggat perlu keputusan eksplisit; settlement uang yang sudah diterima wajib direkonsiliasi, tidak boleh diabaikan hanya karena terlambat. Bila keputusan lulus diubah setelah ada pembayaran/order, tahan aksi dan arahkan peninjauan keuangan; jangan mengubah atau menghapus ledger.
6. **Persyaratan:** definisi terstruktur per gelombang dengan key stabil, label, jenis `text|file`, penanda wajib dan urutan; jawaban ketik terpisah dari dokumen privat yang ada. Versi definisi untuk pendaftar aktif harus dijaga agar perubahan konfigurasi tidak merusak jawaban lama. Validasi server mengunci tahap sebelum uang pangkal lunas, termasuk URL lama dan unggah atas nama oleh wali/panitia. Tipe/kolom EMIS tidak dikarang sebelum template diterima. Berkas lama tetap tersimpan dan dapat ditinjau; jangan hapus atau memaksa unggah ulang otomatis.
7. **Konversi:** usulan prasyarat hasil lulus sudah diumumkan, uang pangkal lunas, serta persyaratan wajib lengkap dan berkas wajib diterima. `confirmReregistration` bukan bukti pembayaran. Saat konversi, pertahankan tautan pembayaran uang pangkal dan cegah tagihan uang pangkal terbit lagi untuk siswa yang sudah lunas; integrasi Keuangan Siswa wajib diuji sebelum aktivasi.
8. **Menu:** pertahankan portal lima menu Beranda · Berkas · Tagihan · Pengumuman · Akun; pemilihan sesi di Beranda, uang formulir/pangkal di Tagihan, isian dan unggahan di Berkas dengan status terkunci sebelum tahapnya. Panitia: Pengaturan PPDB (gelombang, sesi, persyaratan), Data Pendaftar (jadwal/kehadiran/persyaratan), Hasil Seleksi (nilai dan umumkan), Kasir PPDB (formulir/pangkal). Mockup P2–P5/P7–P9 harus diperbarui sebelum implementasi UI.
9. **Transisi:** jangan mengaktifkan aturan baru ke gelombang berjalan secara otomatis. Usulan penanda flow per gelombang, gelombang lama tetap flow ADR-052 sampai pemilik menentukan migrasi. Pendaftar lama, pembayaran, berkas, dan hasil yang sudah diumumkan tidak boleh kehilangan akses atau dianggap gugur karena data sesi belum ada.

### Belum diputuskan / dependensi

- Kuota tiap sesi **sudah diputuskan: ditentukan panitia**. **Keputusan pemilik 2026-12-04 (T-2302):** setelah tenggat hanya panitia yang boleh menjadwalkan ulang, dengan alasan wajib; kuota tetap berlaku. Pendaftar memilih/mengganti sendiri sebelum tenggat.
- Pendaftar gugur boleh daftar baru dalam gelombang yang sama atau harus gelombang berikutnya.
- Template kolom EMIS; rincian tenggat kelengkapan persyaratan setelah uang pangkal.
- Kebijakan bayar setelah tenggat dan tindakan panitia (perpanjang/tolak/lanjut), termasuk efek perubahan kelulusan setelah uang pangkal dibayar.
- Persetujuan rincian teknis di atas, khususnya konversi dan transisi gelombang lama. Tidak menganggap perintah mulai sebagai persetujuan otomatis atas rincian yang baru dibuat setelah perintah tersebut.

**Keputusan pemilik T-2303 (2026-12-04):** tenggat satu bulan kalender WITA memakai tanggal/jam yang sama; bila tanggal tidak ada, gunakan hari terakhir bulan berikutnya (`addMonthNoOverflow`). Contoh 31 Januari pukul 10.00 → 28/29 Februari pukul 10.00. Lewat tenggat tetap hanya ditandai tanpa otomatis gugur; kebijakan penerimaan pembayaran terlambat tetap dibahas saat T-2304.

**Keputusan pemilik T-2304 (2026-12-04):** pembayaran baru setelah tenggat memerlukan persetujuan panitia dengan alasan. Dana Midtrans yang sudah terkonfirmasi terlambat tanpa persetujuan dicatat sebagai order dibayar tetapi perlu ditinjau; tagihan tetap belum lunas sampai persetujuan dan rekonsiliasi ulang. Pengumuman, nominal dan tenggat tidak diubah. Implementasi memakai purpose `ppdb_entrance_fee` dan referensi bill eksplisit; satu pelunasan/entri kas per bill di bawah urutan kunci seragam **`wave → applicant → bill → order`** di kasir, webhook `process`, `reconcileOrder`, dan `ExpirePaymentOrders` (bebas deadlock pada uji MariaDB dua koneksi). Order ganda masuk tinjauan, bukan pemasukan kedua. Koreksi kelulusan ditahan setelah ada order/pelunasan uang pangkal.

**Keputusan pemilik T-2305 (2026-12-04):** bangun mesin definisi persyaratan fleksibel berversi (`text`/`file` kustom per gelombang) tanpa preset kolom EMIS dulu sambil menunggu template dari klien; tenggat kelengkapan persyaratan memakai `reregistration_deadline` yang sudah ada. Gate konversi disetujui: pada flow bertahap (`staged`), konversi wajib memenuhi hasil lulus sudah diumumkan + uang pangkal lunas + seluruh isian persyaratan wajib terisi dan berkas wajib berstatus `accepted`, serta tidak menerbitkan tagihan uang pangkal siswa dua kali.

**Validasi sebelum aktivasi:** tes tahap terlarang lewat URL langsung; lintas pendaftar/unit; ganti sesi; gugur idempoten; tidak hadir; pengumuman berulang; akhir bulan; webhook ganda dan balapan kasir/gateway; telat bayar; perubahan keputusan; berkas lama; konversi tanpa tagihan ganda. `composer check` wajib hijau; UI sesuai mockup dan diverifikasi antislop-ui/playwright-cli.

### Persetujuan perbaikan validasi pendukung (pemilik, 2026-12-04)

Pemilik mengizinkan memperbaiki setup tes usang tanpa mengurangi assertion bisnis, kemudian secara eksplisit mengizinkan mengganti assertion panjang sandi dengan konstanta sandi bawaan (hash/audit/kebocoran tetap diuji), label komposisi menjadi SPP MI, serta mempertahankan total 7 jurnal dengan filter 6 Kas Tunai dan 1 Bank. Ini menyelaraskan tes dengan keputusan sebelumnya, bukan perubahan aturan produk baru.

## ADR-065 — Akses baca-saja Kepala Unit untuk Pengguna dan PPDB (Usulan, 2026-12-06)

**Status:** Usulan (menunggu persetujuan pemilik dan tinjauan Claude).

### Konteks

Kepala Unit (`unit_head`) perlu memantau data Guru & Staf, Orang Tua / Wali, serta seluruh tahapan PPDB di unitnya tanpa memiliki wewenang mengubah data, mengelola akun, atau menerima pembayaran. Sebelumnya, modul Guru & Staf, Wali, dan PPDB hanya memiliki izin tulis (`users.manage`, `guardians.manage`, `students.manage`).

### Usulan keputusan

1. Tambahkan dua izin baca-saja baru di `App\Enums\Permission` dan `App\Support\PermissionCatalog`:
    - `users.view` (`Permission::UsersView`): melihat daftar Guru & Staf dan daftar Orang Tua / Wali dalam cakupan unitnya (`UnitScope::boundUnitId`), tanpa akses ke Peran & Hak Akses maupun Rapat.
    - `ppdb.view` (`Permission::PpdbView`): melihat keenam layar PPDB (Dashboard PPDB, Pengaturan PPDB & detail gelombang, Data Pendaftar beserta foto/berkas, Pembayaran PPDB beserta kuitansi, Jadwal Seleksi, dan Seleksi & Penerimaan) dalam cakupan unitnya.
2. Pisahkan rute baca (`GET`) dan rute tulis (`POST`/`PUT`/`PATCH`/`DELETE`) di `routes/users.php`, `routes/guardians.php`, dan `routes/ppdb.php`, serta perketat `UserPolicy`, `GuardianPolicy`, `PpdbController`, dan `Navigation` agar tombol/menu tulis tersembunyi dan rute tulis tetap mengembalikan `403`.
3. **Data sensitif (default, menunggu konfirmasi pemilik):** pemegang `users.view` tanpa `users.manage` tidak menerima maupun mengekspor data sensitif kepegawaian (`base_salary`, `allowance`, `hourly_rate`, `nik`, `nuptk`, `address`, `birth_place`, `birth_date`); pemegang `users.view` tanpa `guardians.manage` tidak menerima maupun mengekspor `address` dan `family_card_number` wali.

### Dampak

- Setelah disetujui dan dipasang ke produksi, wajib menjalankan `php artisan db:seed --class=RolesAndPermissionsSeeder --force` agar izin baru terbuat dan terpasang pada peran `kepala_unit`.
- Apabila pemilik memutuskan Kepala Unit boleh melihat gaji/NIK/NUPTK/alamat pegawai atau wali, aturan penyaringan di `StaffUserResource`, `GuardianResource`, `GuardianController`, dan tampilan terkait dapat dibuka atas konfirmasi tertulis.
