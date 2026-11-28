<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use App\Models\WebsiteDownload;
use App\Models\WebsiteEvent;
use App\Models\WebsiteGalleryItem;
use App\Models\WebsitePage;
use App\Models\WebsitePost;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Konten CONTOH untuk Website Sekolah agar tampilan situs bisa dinilai sebelum konten asli diisi.
 * Foto dibuat dengan AI (database/seeders/website-samples) dan semua teks adalah contoh: ganti lewat
 * menu Website Sekolah sebelum situs diumumkan. Idempoten; menolak berjalan di produksi.
 *
 *   php artisan db:seed --class=WebsiteDemoSeeder
 */
class WebsiteDemoSeeder extends Seeder
{
    private const DIR = 'website/contoh';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('WebsiteDemoSeeder dilarang berjalan di lingkungan produksi.');
        }

        $disk = Storage::disk('public');
        foreach (glob(database_path('seeders/website-samples/*.webp')) ?: [] as $file) {
            $disk->put(self::DIR.'/'.basename($file), (string) file_get_contents($file));
        }
        $img = fn (string $name): string => self::DIR.'/'.$name.'.webp';
        $author = User::query()->orderBy('id')->firstOrFail();
        $today = CarbonImmutable::now('Asia/Makassar')->startOfDay();

        $this->page(WebsitePage::HOME_SLUG, 'Beranda', [
            ['type' => 'hero', 'title' => 'Belajar mengaji, belajar adab, belajar bersama.',
                'subtitle' => 'Raudhatul Athfal, Madrasah Ibtidaiyah, dan Taman Pendidikan Al-Qur\'an Darul Istiqamah di Kolaka. Satu yayasan yang menemani anak dari usia empat tahun hingga lulus madrasah.',
                'image' => $img('halaman-sekolah'), 'button_text' => 'Kenali sekolah kami', 'button_url' => '/profil-sekolah'],
            ['type' => 'two_col', 'title' => 'Tiga jenjang, satu kampus',
                'text' => "**Raudhatul Athfal (RA)** untuk anak usia 4–6 tahun: bermain sambil mengenal huruf hijaiyah, doa harian, dan kebiasaan baik.\n\n**Madrasah Ibtidaiyah (MI)** untuk usia 6–12 tahun: kurikulum nasional Kementerian Agama ditambah tahfidz juz 30 dan praktik ibadah.\n\n**TPQ** di sore hari untuk anak sekitar kampus yang ingin lancar membaca Al-Qur'an dengan metode Iqro.",
                'image' => $img('kelas-ra'), 'image_side' => 'right'],
            ['type' => 'welcome', 'name' => 'Ketua Yayasan', 'role' => 'Yayasan Amal Jaya Berkah', 'photo' => '',
                'message' => "Pendidikan adalah amanah yang kami jalankan bersama orang tua. Di madrasah ini anak-anak belajar ilmu pengetahuan, sekaligus belajar menjaga salat, menghormati guru, dan menyayangi teman.\n\nKami membuka pintu bagi Bapak dan Ibu untuk berkunjung, bertanya, dan ikut memberi masukan. Semoga Allah memudahkan setiap langkah anak-anak kita."],
            ['type' => 'cta', 'title' => 'Ingin melihat langsung suasana belajar?', 'subtitle' => 'Jadwalkan kunjungan pada hari sekolah, Senin sampai Sabtu pukul 08.00–11.00.',
                'button_text' => 'Hubungi kami', 'button_url' => '/hubungi-kami'],
        ]);

        $this->page('profil-sekolah', 'Profil Sekolah', [
            ['type' => 'hero', 'title' => 'Profil sekolah', 'subtitle' => 'Sejarah singkat, visi, dan misi Yayasan Amal Jaya Berkah.', 'image' => $img('tilawah-pagi'), 'button_text' => '', 'button_url' => ''],
            ['type' => 'two_col', 'title' => 'Berawal dari pengajian sore',
                'text' => "Yayasan bermula dari kelompok mengaji anak-anak di serambi masjid. Dari sana tumbuh TPQ, lalu Raudhatul Athfal, dan kemudian Madrasah Ibtidaiyah.\n\nHingga kini kegiatan pagi tetap dibuka dengan tilawah bersama sebelum pelajaran dimulai.",
                'image' => $img('tpq-sore'), 'image_side' => 'left'],
            ['type' => 'vision_mission', 'vision' => 'Membentuk generasi yang mencintai Al-Qur\'an, beradab, dan siap belajar sepanjang hayat.',
                'missions' => "Membiasakan tilawah dan salat berjamaah setiap hari sekolah\nMenyelenggarakan pembelajaran yang menyenangkan dan sesuai tahap tumbuh kembang anak\nMembangun komunikasi yang terbuka antara guru dan orang tua\nMenjaga lingkungan madrasah yang bersih, aman, dan ramah anak"],
        ]);

        $this->page('hubungi-kami', 'Hubungi Kami', [
            ['type' => 'paragraph', 'text' => 'Kantor yayasan melayani tamu pada hari sekolah pukul 08.00–14.00 WITA. Untuk pertanyaan pendaftaran, silakan kirim pesan WhatsApp terlebih dahulu.'],
            ['type' => 'contact', 'address' => "Jl. Tamalaki, Laloeha\nKec. Kolaka, Kabupaten Kolaka\nSulawesi Tenggara 93561", 'phone' => '', 'email' => '', 'map_url' => ''],
        ]);

        $posts = [
            ['juara-mhq', 'achievement', 'Siswa MI meraih juara Musabaqah Hifzhil Qur\'an tingkat kabupaten', 2,
                "Salah satu siswa kelas 5 Madrasah Ibtidaiyah meraih juara pertama cabang hafalan 5 juz pada Musabaqah Hifzhil Qur'an tingkat Kabupaten Kolaka.\n\nPersiapan dilakukan selama tiga bulan melalui setoran harian setelah salat Zuhur bersama guru tahfidz.\n\n_Ini tulisan contoh. Ganti dengan berita asli lewat Website Sekolah › Berita & Artikel._"],
            ['ujian-mi', 'announcement', 'Jadwal Penilaian Akhir Semester ganjil', 6,
                "Penilaian Akhir Semester ganjil untuk MI berlangsung selama satu pekan. Siswa hadir pukul 07.15 dan pulang setelah salat Zuhur berjamaah.\n\nKartu peserta dapat diambil wali kelas. Mohon pastikan anak beristirahat cukup selama masa ujian.\n\n_Ini tulisan contoh._"],
            ['kelas-ra', 'news', 'Belajar huruf hijaiyah lewat permainan balok di RA', 11,
                "Anak-anak Raudhatul Athfal mengenal huruf hijaiyah dengan menyusun balok kayu bergambar huruf. Cara ini membantu anak mengingat bentuk huruf sambil melatih motorik halus.\n\n_Ini tulisan contoh._"],
            ['tpq-sore', 'news', 'TPQ sore kembali dibuka untuk anak di sekitar kampus', 18,
                "Kelas TPQ sore kembali dibuka setiap Senin sampai Kamis pukul 16.00–17.30. Anak usia 5–12 tahun dari lingkungan sekitar dapat bergabung.\n\n_Ini tulisan contoh._"],
        ];
        foreach ($posts as [$image, $category, $title, $daysAgo, $body]) {
            WebsitePost::query()->updateOrCreate(['slug' => str($title)->slug()->limit(150, '')->toString()], [
                'title' => $title, 'category' => $category, 'cover_path' => $img($image), 'body' => $body,
                'author_id' => $author->id, 'published_at' => $today->subDays($daysAgo)->setTime(9, 0),
            ]);
        }

        $events = [
            ['Penilaian Akhir Semester ganjil (MI)', 'academic', 3, 8, '07.15–11.30', 'Ruang kelas MI'],
            ['Pertemuan wali murid dan pembagian rapor', 'meeting', 13, null, '08.00 WITA', 'Aula yayasan'],
            ['Libur semester ganjil', 'holiday', 15, 28, null, null],
            ['Peringatan Isra Mikraj', 'phbi', 34, null, '08.00–10.00', 'Masjid kampus'],
            ['Kemah pramuka siaga', 'student', 41, 42, null, 'Lapangan madrasah'],
        ];
        foreach ($events as [$title, $category, $start, $end, $time, $location]) {
            WebsiteEvent::query()->updateOrCreate(['title' => $title], [
                'category' => $category, 'starts_on' => $today->addDays($start), 'ends_on' => $end !== null ? $today->addDays($end) : null,
                'time_text' => $time, 'location' => $location, 'is_published' => true,
            ]);
        }

        foreach ([['halaman-sekolah', 'Pagi di halaman madrasah'], ['tilawah-pagi', 'Tilawah sebelum pelajaran'], ['kelas-ra', 'Kelas RA mengenal huruf hijaiyah'],
            ['ujian-mi', 'Penilaian tengah semester MI'], ['juara-mhq', 'Juara MHQ tingkat kabupaten'], ['tpq-sore', 'TPQ sore di serambi']] as [$image, $title]) {
            WebsiteGalleryItem::query()->updateOrCreate(['title' => $title], ['type' => WebsiteGalleryItem::TYPE_PHOTO, 'image_path' => $img($image)]);
        }

        foreach ([['Kalender akademik semester ganjil', 'calendar', 'kalender-akademik.pdf'], ['Surat edaran libur semester', 'circular', 'surat-edaran-libur.pdf']] as [$title, $category, $file]) {
            $path = self::DIR.'/'.$file;
            $disk->put($path, Pdf::loadHTML('<h1 style="font-family: sans-serif">'.e($title).'</h1><p style="font-family: sans-serif">Berkas contoh untuk pratinjau situs.</p>')->output());
            WebsiteDownload::query()->updateOrCreate(['title' => $title], [
                'category' => $category, 'file_path' => $path, 'file_name' => $file, 'file_size' => (int) $disk->size($path), 'is_published' => true,
            ]);
        }
    }

    /**
     * @param  list<array<string, string>>  $blocks
     */
    private function page(string $slug, string $title, array $blocks): void
    {
        WebsitePage::query()->updateOrCreate(['slug' => $slug], ['title' => $title, 'blocks' => $blocks, 'is_published' => true]);
    }
}
