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
            ['type' => 'hero', 'title' => "Belajar Al-Qur'an dan adab sejak usia empat tahun",
                'subtitle' => 'Raudhatul Athfal, Madrasah Ibtidaiyah, dan TPQ Darul Istiqamah berada dalam satu yayasan di Laloeha, Kolaka. Anak dapat bersekolah di sini dari usia empat tahun sampai lulus kelas 6.',
                'image' => $img('halaman-sekolah'), 'button_text' => 'Lihat profil sekolah', 'button_url' => '/profil-sekolah'],
            ['type' => 'programs', 'title' => 'Tiga jenjang dalam satu yayasan',
                'subtitle' => 'Anak yang lulus RA dapat melanjutkan ke MI di kampus yang sama, dengan guru dan kebiasaan harian yang sudah dikenalnya.',
                'item1_name' => 'Raudhatul Athfal', 'item1_meta' => 'Usia 4 sampai 6 tahun', 'item1_image' => $img('kelas-ra'), 'item1_url' => '',
                'item1_text' => 'Pengenalan huruf hijaiyah, doa harian, dan kebiasaan baik melalui kegiatan bermain.',
                'item2_name' => 'Madrasah Ibtidaiyah', 'item2_meta' => 'Kelas 1 sampai 6', 'item2_image' => $img('ujian-mi'), 'item2_url' => '',
                'item2_text' => 'Kurikulum Kementerian Agama dengan tambahan hafalan juz 30 dan praktik ibadah setiap hari.',
                'item3_name' => "Taman Pendidikan Al-Qur'an", 'item3_meta' => 'Sore hari', 'item3_image' => $img('tpq-sore'), 'item3_url' => '',
                'item3_text' => "Belajar membaca Al-Qur'an dengan metode Iqro untuk anak usia 5 sampai 12 tahun."],
            ['type' => 'schedule', 'title' => 'Sehari di madrasah', 'subtitle' => 'Jadwal siswa MI pada hari Senin sampai Kamis.',
                'items' => "07.00 | Apel dan doa pagi\n07.15 | Tilawah dan murajaah hafalan\n07.45 | Pelajaran pertama\n09.45 | Istirahat dan salat Duha\n10.15 | Pelajaran kedua\n11.45 | Salat Zuhur berjamaah\n12.30 | Siswa pulang"],
            ['type' => 'welcome', 'name' => 'Ketua Yayasan', 'role' => 'Yayasan Amal Jaya Berkah', 'photo' => '',
                'message' => "Terima kasih telah mengunjungi situs kami. Pendidikan anak adalah amanah yang kami jalankan bersama orang tua.\n\nDi madrasah ini anak mempelajari pelajaran umum dan agama, menjaga salat, serta belajar menghormati guru dan teman. Kami mengundang Bapak dan Ibu untuk berkunjung dan berbincang langsung dengan para guru."],
            ['type' => 'cta', 'title' => 'Ingin melihat langsung suasana belajar?', 'subtitle' => 'Kunjungan dapat dijadwalkan pada hari sekolah, Senin sampai Sabtu pukul 08.00 sampai 11.00 WITA.',
                'button_text' => 'Atur jadwal kunjungan', 'button_url' => '/hubungi-kami-peta-lokasi'],
        ]);

        // Profil, Kontak, dan kebijakan memakai isi asli: WebsiteLegacyPagesSeeder.
        $this->call(WebsiteLegacyPagesSeeder::class);

        $posts = [
            ['juara-mhq', 'achievement', 'Siswa MI meraih juara Musabaqah Hifzhil Qur\'an tingkat kabupaten', 2,
                "Salah satu siswa kelas 5 Madrasah Ibtidaiyah meraih juara pertama cabang hafalan 5 juz pada Musabaqah Hifzhil Qur'an tingkat Kabupaten Kolaka.\n\nIa berlatih selama tiga bulan dengan setoran hafalan setiap hari setelah salat Zuhur bersama guru tahfidz."],
            ['ujian-mi', 'announcement', 'Jadwal Penilaian Akhir Semester Ganjil', 6,
                "Penilaian Akhir Semester ganjil untuk MI berlangsung selama satu pekan. Siswa hadir pukul 07.15 dan pulang setelah salat Zuhur berjamaah.\n\nKartu peserta dibagikan oleh wali kelas. Mohon pastikan anak cukup beristirahat selama masa ujian."],
            ['kelas-ra', 'news', 'Belajar huruf hijaiyah lewat permainan balok di RA', 11,
                'Anak-anak Raudhatul Athfal mengenal huruf hijaiyah dengan menyusun balok kayu bergambar huruf. Kegiatan ini membantu anak mengingat bentuk huruf sekaligus melatih motorik halus.'],
            ['tpq-sore', 'news', 'TPQ sore kembali dibuka untuk anak di sekitar kampus', 18,
                'Kelas TPQ sore kembali dibuka setiap Senin sampai Kamis pukul 16.00 sampai 17.30. Pendaftaran terbuka untuk anak usia 5 sampai 12 tahun.'],
        ];
        foreach ($posts as [$image, $category, $title, $daysAgo, $body]) {
            WebsitePost::query()->updateOrCreate(['slug' => str($title)->slug()->limit(150, '')->toString()], [
                'title' => $title, 'category' => $category, 'cover_path' => $img($image), 'body' => $body,
                'author_id' => $author->id, 'published_at' => $today->subDays($daysAgo)->setTime(9, 0),
            ]);
        }

        $events = [
            ['Penilaian Akhir Semester Ganjil MI', 'academic', 3, 8, '07.15 sampai 11.30', 'Ruang kelas MI'],
            ['Pertemuan wali murid dan pembagian rapor', 'meeting', 13, null, '08.00 WITA', 'Aula yayasan'],
            ['Libur semester ganjil', 'holiday', 15, 28, null, null],
            ['Peringatan Isra Mikraj', 'phbi', 34, null, '08.00 sampai 10.00', 'Masjid kampus'],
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
