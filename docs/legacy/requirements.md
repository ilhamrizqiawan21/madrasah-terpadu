# Syarat minimal per menu (dari salinan HTML aplikasi lama)

Sumber: folder lokal `amaljayaberkah(aplikasiasli)/` (90 halaman HTML yang disimpan dari amaljayaberkah.id, 2026-11-29). Folder itu **berisi data pribadi siswa/wali dan tidak boleh di-commit**.
Dokumen ini hanya mencatat struktur: filter, kolom, isian form, tombol, dan cetakan. Aturan: menu baru **minimal setara** daftar ini; boleh lebih baik, tidak boleh kurang.

Format: **Filter** · **Kolom** · **Form** · **Aksi/Cetak**. Hampir semua halaman lama punya filter Unit + kotak cari + Reset Filter + urut per kolom; tidak ditulis ulang di bawah kecuali berbeda.

## Dasbor yayasan (`/dashboard/yayasan`) — sudah dikerjakan

Filter entitas (semua unit/per unit) + periode (hari ini … kustom, kumulatif). Status WA/Midtrans/backup. Kartu: kas masuk (SPP, BOS), kas keluar (operasional & gaji, belanja BOS K-7), surplus, sisa kas kumulatif, runway bulan, piutang SPP + capaian. Grafik arus kas, komposisi kas masuk, realisasi pengeluaran, dompet & kas eksternal, siswa vs penerimaan SPP, aset & buku, kehadiran per unit. Top 5 piutang (tombol WA), mutasi kas terkini, audit trail.

## PPDB (Penerimaan Siswa) — belum dibangun di aplikasi baru

- **Pengaturan PPDB**: tahun ajaran pendaftaran, gelombang aktif, kuota, biaya registrasi.
- **Data Pendaftar**: filter status administrasi (belum bayar formulir / lunas), jenis kelamin. Kolom: foto, no. daftar, nama, no. KK, wali, WA, status administrasi. Form 6 bagian: identitas (no. daftar, NISN, nama, JK, TTL, agama); KK & alamat; ayah & ibu (nama, pekerjaan, HP); wali (sama dengan ayah/ibu/lainnya, hubungan, tautkan akun wali yang ada, HP); saudara di yayasan; pas foto. Cetak pendaftar.
- **Hasil Seleksi**: filter keputusan (lulus/tidak/belum dinilai). Kolom: pilih, no. seleksi, nama, status bayar, nilai tes akademik, wawancara, rata-rata, keputusan. Aksi **Konversi Siswa Lulus (n)** massal → jadi siswa. Cetak rekap.
- **Kasir PPDB**: cari no. pendaftaran → nama, biaya formulir, uang diterima, kembalian → kuitansi lunas (cetak).
- **Laporan**: Konversi & Demografi PPDB.

## Pengguna

- **Hak Akses**: pilih peran; matriks per halaman × (Tambah, Buka, Ubah, Hapus); centang/kosongkan semua & per kategori.
- **Guru & Staf**: filter tipe penugasan (guru, staf TU, admin unit, musyrif, satpam, kebersihan). Kolom: foto, nama+gelar, NIP/NUPTK/NIK, tipe & status kerja, unit, kontak, gaji pokok. Pilih banyak + hapus terpilih. Form: unit; gelar depan/belakang, nama, NIK, NUPTK, NIP, JK, TTL, alamat; tipe penugasan, status ikatan kerja, gaji pokok, tunjangan, tarif honor/JP; username, sandi, HP, email, peran; pas foto. Cetak daftar.
- **Rapat**: kolom tanggal, agenda, sasaran peserta, status notulensi. Form: agenda, tanggal, penerima (semua/guru/wali kelas/TU/musyrif), notulensi teks kaya → "Simpan & Siarkan WA". Cetak jadwal.
- **Siswa**: filter rombel (termasuk "belum di-plot"), JK. Kolom: foto, NIS, nama, no. KK, unit & rombel, wali, WA. Aksi: penempatan rombel; detail 2 tab (rincian tagihan: total/terbayar/sisa + tautan Kartu SPP; biodata & keluarga); edit biodata (foto, NIS, NISN, KK, nama, JK, TTL, agama, alamat, ayah/ibu + pekerjaan, WA ortu, wali + hubungan, saudara kandung). Cetak leger siswa.
- **Orang Tua**: kolom username, nama, no. KK, alamat, WA, anak terhubung. Aksi: kirim akun via WA (satuan & semua), edit, hapus, tambah akun wali. Cetak daftar.
- **Arsip Mutasi**: filter status (mutasi/DO). Kolom: NIS, nama, unit asal, status, keterangan tagihan (tagihan bulanan dihentikan). Cetak berkas.
- **Karir Alumni**: filter status karir; kartu jumlah per status (kuliah, bekerja, wirausaha, mencari kerja). Kolom: nama & NIS, angkatan, status, kampus/tempat kerja, prodi/posisi, kesesuaian, saran. Cetak.
- **Survei Alumni**: angkatan, status, institusi, prodi/posisi, rentang penghasilan, kesesuaian kurikulum, saran.

## Akademik

- **Tahun Ajaran**: nama, status aktif (mengaktifkan menonaktifkan lainnya).
- **Gedung**: unit, nama, kode. **Ruangan**: filter gedung; unit, gedung, nama, kode, kapasitas.
- **Tingkat Kelas / Rombel / Jurusan**: master nama per unit.
- **Jam Pelajaran**: nama slot, mulai, selesai, urutan, penanda istirahat.
- **Kelas & Wali Kelas**: kolom tingkat, rombel, jurusan, wali kelas, unit, kuota. Cetak daftar rombel.
- **Ekstrakurikuler**: nama, pembina guru internal **atau** pelatih luar (teks).
- **Mata Pelajaran**: filter kategori (nasional/muatan lokal); kode, nama, kategori.
- **Tujuan Pembelajaran**: filter mapel, rombel; mapel, rombel, kode TP, deskripsi.
- **Jadwal Pelajaran**: matriks slot × Senin–Sabtu per rombel; klik slot → mapel, guru, ruangan, gabung rombel paralel. Cetak jadwal kelas.
- **Kenaikan Kelas**: rombel asal → target rombel + tahun ajaran → centang siswa → proses massal.
- **Kelulusan & SKL**: filter rombel akhir; kolom NIS, nama, rombel, rata-rata, status; pratinjau & cetak SKL.
- **Supervisi Modul Ajar**: filter status (disetujui/revisi/menunggu); kolom minggu ke-, judul, guru, berkas, status. Unggah (minggu, judul, PDF/DOCX ≤5 MB); verifikasi (setujui/revisi + catatan).
- **Nilai & Anggota Ekskul**: filter ekskul, rombel; kolom NIS, nama, kelas, ekskul, kehadiran (x/y sesi, %), predikat; tombol cepat A/B/C/D; input presensi ekskul; daftarkan siswa; cetak rekap. Predikat otomatis dari kehadiran, masuk E-Rapor.
- **Pinjam Ruangan**: unit, ruangan, tanggal, jam mulai/selesai; kolom ruangan, tanggal, waktu, guru pemesan. Cetak jadwal booking.

## E-Learning

- **Tugas & PR**: filter rombel; kolom rombel, mapel, judul, tenggat, lampiran, nilai (jumlah terkumpul). Form: unit, rombel, mapel, tenggat (tanggal+jam), judul, instruksi teks kaya, lampiran PDF/DOCX/ZIP ≤10 MB. Daftar pengumpulan (berkas jawaban, nilai, catatan) + input nilai 0–100.
- **Bank Soal**: filter tingkat, mapel, kesulitan; pilih banyak + hapus; unduh template Word, **impor dari Word** (.docx: PG, esai, Arab, gambar). Form: unit, tingkat, mapel, tipe, kesulitan, teks (mode Arab RTL), gambar ≤5 MB, opsi A–D + kunci, panduan esai. Cetak.
- **Jadwal Ujian**: nama, kategori (untuk rapor), rombel, mapel, durasi, waktu mulai, toleransi pindah tab (kunci otomatis), soal acak (jumlah) atau pilih manual. Kolom: nama, mapel & kelas, mulai, durasi & soal, status. Cetak.
- **Pantau Ujian**: pilih ujian; ringkasan total/selesai/mengerjakan/terkunci; kartu peserta live.
- **Hasil Ujian**: filter ujian; kolom siswa, ujian, nilai akhir, jumlah pindah tab, status; koreksi esai; buka blokir. Cetak.
- **E-Rapor**: pilih rombel → siswa; rata-rata; grafik radar; rapor A4 (intrakurikuler + capaian TP, P5 per dimensi MB/SB/BSH/SAB dengan input, ekskul, ketidakhadiran, tanda tangan).

## Absensi

- **Jam Absensi**: aturan per hari (+ opsional tingkat): mulai masuk, batas telat, jam pulang, per unit.
- **Denda & Potongan**: per unit: denda per terlambat, toleransi menit, potongan alpa/izin/sakit per hari; terhubung ke penggajian.
- **Izin Siswa**: filter rombel, jenis (sakit/keluarga/dispensasi); kartu ringkas per jenis; kolom NIS, nama, rombel, unit, jenis, rentang tanggal, alasan, bukti, status. Form: rombel → siswa, jenis, tanggal mulai/sampai, alasan, foto bukti. Cetak rekap. Tersinkron ke presensi.
- **Izin & Cuti Pegawai**: filter status & jenis (sakit, izin, cuti tahunan, melahirkan, dinas luar); kartu menunggu/disetujui/ditolak; kolom pegawai, jenis, rentang, alasan, lampiran, status + penyetuju. Input admin langsung disetujui.
- **Log Biometrik/Gerbang**: filter rombel, tanggal, jenis tap; kartu tap masuk/pulang/terlambat; kolom waktu, NIS, nama, rombel, jenis, status, notifikasi WA. Cetak log.
- **Scan QR/Kartu**: layar gerbang (jam WITA, mode masuk/pulang/izin, uji manual NIS/NIP, kamera QR, kartu RFID).
- **Absensi Mapel**: rombel, mapel, tanggal → daftar siswa H/S/I/A, "Set semua hadir", hitungan per status.
- **Absensi Pegawai**: filter jabatan, tanggal, bulan; kolom nama, jabatan, jam masuk/pulang, status hari ini, hadir bulan ini, terlambat; koreksi (status, jam, catatan); presensi manual; cetak rekap.
- **Buku Tamu**: nama, instansi, HP, keperluan, **foto wajah dari kamera**; kolom foto, nama & instansi, keperluan, waktu. Cetak jurnal.
- **Aktivasi RFID**: mode siswa/pegawai, tempel kartu → simpan → lanjut otomatis; filter rombel, status kartu, unit.
- **Cetak Kartu**: studio desain kartu (layer foto, nama, peran, rombel, TTL, alamat, NIS/NIP, NISN/NUPTK, QR, barcode, logo, masa berlaku, TTD), latar kustom, siswa/pegawai, cetak massal per filter.

## Kesiswaan & Asrama

- **Tata Tertib**: jenis (pelanggaran/prestasi), nama, bobot poin.
- **Buku Saku BK**: filter kategori, rombel; kolom foto, NIS, nama, rombel, peristiwa, kategori, poin, tanggal. Input **massal** (aturan + centang banyak siswa + foto bukti). Cetak rekap.
- **Mutabaah**: master item per unit; harian: tanggal, rombel, cari siswa → centang amalan, capaian %, simpan & verifikasi.
- **Master Surat**: 114 surat; filter juz; no, nama latin & Arab, juz, ayat, makkiyah/madaniyah, target kurikulum.
- **Master Hadits**: kategori kitab, no, tema, perawi, kitab riwayat, Arab, latin, terjemahan.
- **Master Doa**: kategori (Qur'an/Sunnah), no, judul, rujukan, Arab, latin, arti.
- **Setoran Tahfidz / Hadits / Doa**: filter rombel, kategori; kartu total, mutqin, perlu pembinaan; leger (tanggal, siswa, rombel, kategori, surat & ayat/hadits/doa, juz, kelancaran, pengampu). Form: siswa, kategori (ziyadah/muraja'ah/tasmi'), tanggal, materi, ayat dari–sampai, juz, kelancaran, catatan → "Simpan & Kirim WA". Cetak rekap.
- **Kamar Asrama**: tab penempatan / kamar / gedung; plot massal dengan proteksi kapasitas; inspeksi penghuni; kamar (gedung, nama, kapasitas, musyrif); gedung (nama, peruntukan putra/putri).
- **Boarding Pass**: rombel → siswa, tanggal keluar, batas kembali, alasan; pratinjau lembar + QR token untuk satpam; cetak; riwayat (token, status).

## Keuangan, Akuntansi, Kantin, Koperasi — milik Claude, paritas sudah diaudit 2026-11-29

Master Tarif (target gender, siklus, jatuh tempo tanggal/hari, cicilan, sinkron tagihan), Diskon & Beasiswa (matriks, massal), Kartu SPP (tab menunggak/belum tempo/lunas, bayar cepat massal, kartu A4), Tagihan & Cicilan (terbitkan massal, filter metode & dasar tanggal), Kasir loket (uang diterima, kuitansi), Bukti Transfer, Midtrans log, COA, Pemasukan Non-Siswa (pengirim, rekening, no. ref), Penggajian (gaji SPP vs honor BOP, potongan absen), ZIS, BKU (sumber dana, kegiatan RKAS, K7), BOS termin/RKAS/BKU, Pemetaan Alokasi, Saldo e-wallet (setor tunai, top up online, tautkan kartu, batas jajan), Riwayat top up, Kategori produk, Menu kantin, POS kantin, Atribut & Penjualan Koperasi. Rincian di `docs/HANDOFF.md` bagian Keuangan.

## Fasilitas

- **Inventaris**: filter gedung, kondisi (baik/rusak ringan/rusak berat); nama, nomor seri, ruangan, kondisi. Cetak.
- **Kategori Buku** (DDC), **Katalog** (kategori, judul, penulis, barcode; cetak katalog).
- **Peminjaman Buku**: filter status; denda Rp/hari; kolom peminjam, judul & barcode, unit, tgl pinjam, jatuh tempo, tgl kembali, status & denda. Form: rombel → siswa, **scan barcode**, tanggal pinjam, jatuh tempo. Cetak.
- **Armada**: nama rute/kendaraan, sopir, kapasitas, tarif bulanan. Cetak.
- **Rute Bus**: filter rombel, rute, status langganan; kolom NIS, nama, kelas, unit, rute, sopir, tarif, status. Plot massal (rute → centang siswa). Cetak penumpang.

## Pengaduan, Website, Laporan, Pengaturan

Semua sudah ada padanannya di aplikasi baru (lihat `app/Support/Navigation.php`). Laporan lama yang belum ada: **Konversi & Demografi PPDB**.
