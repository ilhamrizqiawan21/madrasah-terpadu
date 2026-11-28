<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\WebsitePage;
use App\Support\Website\Blocks;
use Illuminate\Database\Seeder;

/**
 * Isi 5 halaman situs dari aplikasi lama (amaljayaberkah.id, dibaca 2026-11-29), disalin ke blok halaman
 * baru. Fakta & teks kebijakan dipertahankan; frasa promosi di Profil ("ekosistem Smart Campus modern",
 * "berdaya saing global", "terkemuka") dihapus atas arahan pemilik (bahasa profesional, tanpa kata khas AI). Slug lama dipertahankan agar tautan dan hasil Google tetap mengarah ke halaman
 * yang benar. Hanya membuat halaman yang belum ada (suntingan admin tidak ditimpa), jadi aman dijalankan
 * sekali saat peralihan di produksi:
 *
 *   php artisan db:seed --class=WebsiteLegacyPagesSeeder --force
 *
 * Telepon & email kontak tidak disalin: blok Kontak memakai data Pengaturan > Identitas Sekolah.
 */
class WebsiteLegacyPagesSeeder extends Seeder
{
    public function run(): void
    {
        $this->page('profil-sekolah', 'Profil Sekolah', 'Profil Pesantren & Madrasah Terpadu Darul Istiqamah Kolaka: sejarah, visi, dan misi lembaga.', [
            ['type' => 'hero', 'title' => 'Pesantren & Madrasah Terpadu Darul Istiqamah Kolaka',
                'subtitle' => 'Lembaga pendidikan Islam terpadu yang memadukan kurikulum Kementerian Agama, kurikulum ketahfidzan bersanad, dan pembinaan adab santri di Kabupaten Kolaka, Sulawesi Tenggara.'],
            ['type' => 'two_col', 'title' => 'Sejarah & Komitmen Lembaga',
                'text' => "Yayasan Darul Istiqamah Kolaka mengelola tiga jenjang pendidikan: Raudhatul Athfal (RA), Madrasah Ibtidaiyah (MI), dan Taman Pendidikan Al-Qur'an (TPQ).\n\nSantri didampingi asatidz lulusan perguruan tinggi Islam. Orang tua dapat membayar administrasi sekolah secara online maupun di loket kasir."],
            ['type' => 'vision_mission', 'vision' => 'Terwujudnya generasi santri yang bertaqwa, berakhlak mulia, cerdas, berprestasi, dan berjiwa kepemimpinan Islam.',
                'missions' => "Menyelenggarakan program Tahfidzul Qur'an yang mutqin dan bersanad.\nMengintegrasikan kurikulum Kementerian Agama dan sains modern.\nMenumbuhkan kemandirian, adab santri, dan kecakapan teknologi digital."],
            ['type' => 'contact', 'address' => 'Jl. Tamalaki, Laloeha, Kec. Kolaka, Kabupaten Kolaka, Sulawesi Tenggara 93561'],
        ]);

        $this->page('hubungi-kami-peta-lokasi', 'Hubungi Kami & Peta Lokasi', 'Alamat, telepon, email, dan peta lokasi Pesantren & Madrasah Terpadu Darul Istiqamah Kolaka.', [
            ['type' => 'paragraph', 'text' => 'Selamat datang di halaman resmi kami.'],
            ['type' => 'contact', 'address' => 'Jl. Tamalaki, Laloeha, Kec. Kolaka, Kabupaten Kolaka, Sulawesi Tenggara 93561'],
            ['type' => 'button', 'text' => 'Buka lokasi di Google Maps', 'url' => 'https://maps.app.goo.gl/ZTcKpCsQLioy3FnV9'],
        ]);

        $this->page('kebijakan-privasi', 'Kebijakan Privasi & Perlindungan Data Pribadi', 'Cara Yayasan Darul Istiqamah Kolaka mengumpulkan, menyimpan, memproses, dan melindungi data pribadi sesuai UU PDP.', [
            ['type' => 'paragraph', 'text' => 'Berlaku efektif sejak: 15 Agustus 2026'],
            ['type' => 'heading', 'text' => '1. Pendahuluan & Landasan Hukum', 'level' => 'h2'],
            ['type' => 'paragraph', 'text' => 'Yayasan Darul Istiqamah Kolaka ("Kami") melindungi data pribadi seluruh santri, orang tua/wali murid, calon santri, serta tenaga pendidik sesuai dengan **Undang-Undang Republik Indonesia Nomor 27 Tahun 2022 tentang Perlindungan Data Pribadi (UU PDP)**. Kebijakan ini menjelaskan bagaimana data Anda dikumpulkan, disimpan, diproses, dan dilindungi.'],
            ['type' => 'heading', 'text' => '2. Jenis Data Pribadi yang Dikumpulkan', 'level' => 'h2'],
            ['type' => 'paragraph', 'text' => "- **Data Identitas Santri:** Nama lengkap, Nomor Induk Siswa (NIS), NISN, tempat dan tanggal lahir, jenis kelamin, agama, golongan darah, foto profil, dan catatan rekam medis dasar.\n- **Data Identitas Keluarga:** Nomor Kartu Keluarga (No. KK), NIK orang tua/wali, nama ayah dan ibu kandung, pekerjaan orang tua, alamat domisili lengkap, serta nomor handphone / WhatsApp aktif.\n- **Data Akademik & Finansial:** Nilai rapor Kurikulum Merdeka, catatan presensi biometrik kehadiran, histori transaksi tagihan SPP, slip pembayaran, saldo e-wallet jajan kantin, dan data penelusuran lulusan (tracer study)."],
            ['type' => 'heading', 'text' => '3. Tujuan Pemrosesan Data', 'level' => 'h2'],
            ['type' => 'paragraph', 'text' => "- Penyelenggaraan administrasi akademik, buku rapor elektronik, dan penerbitan Surat Keterangan Lulus (SKL).\n- Pelaporan resmi data pokok pendidikan ke sistem EMIS Kementerian Agama dan DAPODIK Kemendikbudristek RI.\n- Pengiriman notifikasi otomatis kehadiran santri, tagihan SPP, dan kuitansi pembayaran melalui WhatsApp Gateway resmi.\n- Pemrosesan pembayaran digital nontunai melalui mitra Payment Gateway berlisensi Bank Indonesia (Midtrans)."],
        ]);

        $this->page('kebijakan-pembayaran-pengembalian-dana', 'Kebijakan Pembayaran, Transaksi & Pengembalian Dana (Refund)', 'Kanal pembayaran resmi, mekanisme transaksi, dan kuitansi elektronik untuk pembayaran online, loket kasir, dan transfer manual.', [
            ['type' => 'paragraph', 'text' => 'Berlaku untuk Pembayaran Online (Midtrans Snap), Loket Kasir, & Transfer Manual.'],
            ['type' => 'heading', 'text' => '1. Kanal Pembayaran Resmi', 'level' => 'h2'],
            ['type' => 'paragraph', 'text' => "- **Payment Gateway Online (Midtrans):** Mendukung transaksi 24 jam melalui QRIS (GoPay, OVO, ShopeePay, DANA, LinkAja), Virtual Account Bank (BCA, BNI, BRI, Mandiri, Permata), dan e-Banking.\n- **Loket Kasir Tunai Sekolah:** Pembayaran tunai fisik langsung di kantor bendahara unit pada jam kerja operasional madrasah.\n- **Transfer Bank Manual:** Pembayaran antar-bank ke rekening giro resmi yayasan (Bank Syariah Indonesia) dengan mengunggah foto resi/slip transfer pada sistem."],
            ['type' => 'heading', 'text' => '2. Mekanisme Transaksi & Kuitansi Elektronik', 'level' => 'h2'],
            ['type' => 'paragraph', 'text' => 'Setiap tagihan yang diterbitkan memiliki nomor invoice unik (*Order ID*). Setelah transaksi online diselesaikan melalui Midtrans Snap API, sistem akan otomatis melakukan rekonsiliasi (*settlement*) dalam hitungan detik, mengubah status tagihan menjadi **LUNAS (Paid)**, menerbitkan kuitansi ber-barcode sah, dan mengirimkan bukti pembayaran via WhatsApp resmi ke nomor wali murid.'],
        ]);

        $this->page('syarat-ketentuan', 'Syarat & Ketentuan Tata Tertib Santri', 'Pedoman kedisiplinan akademik, akhlak, dan keasramaan santri.', [
            ['type' => 'paragraph', 'text' => 'Pedoman Kedisiplinan Akademik, Akhlak & Keasramaan.'],
            ['type' => 'heading', 'text' => '1. Ketentuan Akademik & Proses Belajar', 'level' => 'h2'],
            ['type' => 'paragraph', 'text' => "- Santri wajib hadir mengikuti seluruh kegiatan belajar mengajar (KBM) tepat waktu dengan batas toleransi keterlambatan 15 menit.\n- Santri wajib menjaga adab, ketertiban, dan menghormati seluruh asatidz, pegawai, serta sesama santri.\n- Santri wajib mengenakan seragam resmi madrasah yang rapi, bersih, dan menutup aurat secara syar'i sesuai jadwal harian."],
        ]);
    }

    /**
     * @param  list<array<string, string>>  $blocks
     */
    private function page(string $slug, string $title, string $description, array $blocks): void
    {
        WebsitePage::query()->firstOrCreate(['slug' => $slug], [
            'title' => $title,
            'blocks' => Blocks::sanitize($blocks),
            'meta_description' => $description,
            'is_published' => true,
        ]);
    }
}
