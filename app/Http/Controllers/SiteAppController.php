<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Website\AndroidAppRelease;
use App\Services\Website\SiteContent;
use Illuminate\Contracts\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

/**
 * Halaman unduhan aplikasi Android di situs publik. APK disajikan dari luar public/
 * dengan tipe MIME tetap, tanpa parameter jalur dari pengguna.
 */
class SiteAppController extends Controller
{
    public function __construct(
        private readonly SiteContent $site,
        private readonly AndroidAppRelease $release,
    ) {}

    public function show(): View
    {
        $release = $this->release->current();
        abort_if($release === null, 404);

        return view('site.app', [
            'release' => $release,
            'meta' => ['title' => 'Aplikasi Android', 'description' => 'Unduh aplikasi Android resmi untuk wali, siswa, dan guru.'],
        ] + $this->site->shared());
    }

    public function download(): BinaryFileResponse
    {
        $release = $this->release->current();
        abort_if($release === null, 404);

        $response = response()->download($release['path'], $release['file_name'], [
            'Content-Type' => 'application/vnd.android.package-archive',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=3600',
        ], ResponseHeaderBag::DISPOSITION_ATTACHMENT);
        $response->setEtag($release['sha256']);

        return $response;
    }
}
