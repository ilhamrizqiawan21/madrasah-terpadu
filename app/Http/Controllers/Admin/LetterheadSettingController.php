<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\SettingKey;
use App\Http\Controllers\Controller;
use App\Models\Unit;
use App\Models\User;
use App\Services\Documents\Letterhead;
use App\Services\Documents\PdfRenderer;
use App\Services\Settings\IdentitySettingsService;
use App\Services\Settings\SettingsRepository;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pengaturan > Kop Surat: kop manual (baris teks + logo) atau gambar kop yang diunggah.
 * Dipakai semua laporan, surat, kuitansi, dan kartu (App\Services\Documents\Letterhead).
 */
class LetterheadSettingController extends Controller
{
    private const string DIRECTORY = 'branding/kop';

    public function edit(Letterhead $letterhead, SettingsRepository $settings): Response
    {
        $stored = $letterhead->stored();
        $units = Unit::query()->where('is_active', true)->orderBy('id')->get(['id', 'code', 'name']);
        $preview = $letterhead->forUnit($units->first());

        return Inertia::render('admin/settings/letterhead', [
            'letterhead' => [
                'mode' => $stored['mode'],
                'line1' => $stored['line1'],
                'line2' => $stored['line2'],
                'line3' => $stored['line3'],
                'address' => $stored['address'],
                'contact' => $stored['contact'],
                'signer_title' => $stored['signer_title'],
                'has_image' => $stored['image_path'] !== null,
                'has_right_logo' => $stored['right_logo_path'] !== null,
            ],
            'preview' => [
                'image' => $this->previewUri($stored['image_path']),
                'logo_left' => $preview['logo_left'],
                'logo_right' => $preview['logo_right'],
                'unit_name' => $preview['unit_name'],
                'city' => $preview['city'],
            ],
            'hasIdentityLogo' => $settings->identity()['logo_path'] !== null,
            'units' => $units->map(fn (Unit $u): array => ['id' => $u->id, 'name' => $u->name])->values()->all(),
        ]);
    }

    public function update(Request $request, SettingsRepository $settings): RedirectResponse
    {
        $data = $request->validate([
            'mode' => ['required', Rule::in([Letterhead::MODE_MANUAL, Letterhead::MODE_IMAGE])],
            'line1' => ['nullable', 'string', 'max:120'],
            'line2' => ['required', 'string', 'max:120'],
            'line3' => ['nullable', 'string', 'max:160'],
            'address' => ['nullable', 'string', 'max:200'],
            'contact' => ['nullable', 'string', 'max:200'],
            'signer_title' => ['required', 'string', 'max:120'],
            'image' => ['nullable', 'file', 'mimes:png,jpg,jpeg', 'max:2048', 'dimensions:min_width=600'],
            'right_logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg', 'max:1024'],
            'remove_image' => ['boolean'],
            'remove_right_logo' => ['boolean'],
        ], [
            'image.dimensions' => 'Lebar gambar kop minimal 600 piksel agar tajam saat dicetak.',
        ], [
            'line1' => 'baris 1', 'line2' => 'baris 2 (nama sekolah)', 'line3' => 'baris 3',
            'address' => 'alamat', 'contact' => 'kontak', 'signer_title' => 'jabatan penanda tangan',
            'image' => 'gambar kop', 'right_logo' => 'logo kanan',
        ]);

        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $current = [
            'image' => $settings->get(SettingKey::LetterheadImagePath),
            'right' => $settings->get(SettingKey::LetterheadRightLogoPath),
        ];
        $image = $this->storeUpload($request->file('image'));
        $right = $this->storeUpload($request->file('right_logo'));

        if ($data['mode'] === Letterhead::MODE_IMAGE && $image === null && ($current['image'] === null || $request->boolean('remove_image'))) {
            back()->withErrors(['image' => 'Unggah gambar kop untuk memakai kop gambar.'])->throwResponse();
        }

        $values = [
            SettingKey::LetterheadMode->value => $data['mode'],
            SettingKey::LetterheadLine1->value => $this->clean($data['line1'] ?? null),
            SettingKey::LetterheadLine2->value => $this->clean($data['line2']),
            SettingKey::LetterheadLine3->value => $this->clean($data['line3'] ?? null),
            SettingKey::LetterheadAddress->value => $this->clean($data['address'] ?? null),
            SettingKey::LetterheadContact->value => $this->clean($data['contact'] ?? null),
            SettingKey::LetterheadSigner->value => $this->clean($data['signer_title']),
        ];
        $obsolete = [];
        if ($image !== null || $request->boolean('remove_image')) {
            $values[SettingKey::LetterheadImagePath->value] = $image;
            $obsolete[] = $current['image'];
        }
        if ($right !== null || $request->boolean('remove_right_logo')) {
            $values[SettingKey::LetterheadRightLogoPath->value] = $right;
            $obsolete[] = $current['right'];
        }

        $settings->setMany($values, $actor);
        $obsolete = array_values(array_filter($obsolete, fn (mixed $p): bool => is_string($p) && $p !== ''));
        DB::afterCommit(fn () => $obsolete === [] ? null : Storage::disk(IdentitySettingsService::DISK)->delete($obsolete));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kop surat disimpan dan dipakai di semua dokumen.']);

        return back();
    }

    /** Contoh dokumen dengan kop tersimpan, untuk memeriksa hasil cetak. */
    public function sample(Request $request, Letterhead $letterhead, PdfRenderer $pdf): HttpResponse
    {
        $unit = Unit::query()->find($request->integer('unit')) ?? Unit::query()->where('is_active', true)->orderBy('id')->first();

        return $pdf->download('contoh-kop-surat.pdf', 'pdf.letterhead-sample', [
            'kop' => $letterhead->forUnit($unit),
            'title' => 'Contoh Kop Surat',
        ], inline: true);
    }

    private function storeUpload(?UploadedFile $file): ?string
    {
        if ($file === null) {
            return null;
        }
        $path = $file->store(self::DIRECTORY, IdentitySettingsService::DISK);

        return $path === false ? null : $path;
    }

    private function previewUri(?string $path): ?string
    {
        if ($path === null || ! Storage::disk(IdentitySettingsService::DISK)->exists($path)) {
            return null;
        }
        $mime = str_ends_with(strtolower($path), '.png') ? 'image/png' : 'image/jpeg';

        return "data:{$mime};base64,".base64_encode((string) Storage::disk(IdentitySettingsService::DISK)->get($path));
    }

    private function clean(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}
