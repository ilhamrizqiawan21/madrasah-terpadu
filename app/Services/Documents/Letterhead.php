<?php

declare(strict_types=1);

namespace App\Services\Documents;

use App\Enums\Role;
use App\Enums\SettingKey;
use App\Models\Unit;
use App\Models\User;
use App\Services\Settings\IdentitySettingsService;
use App\Services\Settings\SettingsRepository;
use App\Support\SchoolContext;
use Illuminate\Support\Facades\Storage;

/**
 * Kop surat bersama untuk semua dokumen PDF dan Excel.
 *
 * Dua mekanisme (Pengaturan > Kop Surat):
 * - `manual`: disusun dari baris teks + logo identitas (+ logo kanan opsional).
 * - `image`: satu gambar kop yang diunggah admin, dipasang selebar halaman.
 *
 * `{unit}` di baris kop dan jabatan penanda tangan diganti nama unit dokumen.
 */
final class Letterhead
{
    public const string MODE_MANUAL = 'manual';

    public const string MODE_IMAGE = 'image';

    public function __construct(private readonly SettingsRepository $settings) {}

    /**
     * Nilai tersimpan (dengan bawaan) untuk halaman pengaturan.
     *
     * @return array{mode: string, line1: string, line2: string, line3: string|null, address: string|null, contact: string|null, signer_title: string, image_path: string|null, right_logo_path: string|null}
     */
    public function stored(): array
    {
        $identity = $this->settings->identity();
        $mode = (string) $this->settings->get(SettingKey::LetterheadMode, self::MODE_MANUAL);

        return [
            'mode' => in_array($mode, [self::MODE_MANUAL, self::MODE_IMAGE], true) ? $mode : self::MODE_MANUAL,
            'line1' => $this->text(SettingKey::LetterheadLine1) ?? mb_strtoupper($identity['foundation_name']),
            'line2' => $this->text(SettingKey::LetterheadLine2) ?? '{unit}',
            'line3' => $this->text(SettingKey::LetterheadLine3),
            'address' => $this->text(SettingKey::LetterheadAddress) ?? $this->defaultAddress($identity),
            'contact' => $this->text(SettingKey::LetterheadContact) ?? $this->defaultContact($identity),
            'signer_title' => $this->text(SettingKey::LetterheadSigner) ?? 'Kepala {unit}',
            'image_path' => $this->text(SettingKey::LetterheadImagePath),
            'right_logo_path' => $this->text(SettingKey::LetterheadRightLogoPath),
        ];
    }

    /**
     * Data siap pakai untuk partial `pdf.partials.letterhead` dan blok tanda tangan.
     *
     * @return array{mode: string, image: string|null, logo_left: string|null, logo_right: string|null, line1: string, line2: string, line3: string|null, address: string|null, contact: string|null, unit_name: string, city: string|null, signer_title: string, signer_name: string|null, app_name: string}
     */
    public function forUnit(?Unit $unit = null): array
    {
        $unit ??= $this->contextUnit();
        $identity = $this->settings->identity();
        $stored = $this->stored();
        $unitName = $unit->name ?? $identity['app_name'];
        $fill = static fn (?string $value): ?string => $value === null ? null : str_replace('{unit}', $unitName, $value);
        $image = $stored['mode'] === self::MODE_IMAGE ? $this->dataUri($stored['image_path']) : null;

        return [
            'mode' => $image !== null ? self::MODE_IMAGE : self::MODE_MANUAL,
            'image' => $image,
            'logo_left' => $this->dataUri($identity['logo_path']),
            'logo_right' => $this->dataUri($stored['right_logo_path']),
            'line1' => (string) $fill($stored['line1']),
            'line2' => (string) $fill($stored['line2']),
            'line3' => $fill($stored['line3']),
            'address' => $fill($stored['address']),
            'contact' => $fill($stored['contact']),
            'unit_name' => $unitName,
            'city' => $identity['city'],
            'signer_title' => (string) $fill($stored['signer_title']),
            'signer_name' => $unit !== null ? $this->unitHeadName($unit) : null,
            'app_name' => $identity['app_name'],
        ];
    }

    /**
     * Baris teks kop untuk lembar Excel (tanpa gambar).
     *
     * @return list<string>
     */
    public function textLines(?Unit $unit = null): array
    {
        $kop = $this->forUnit($unit);

        return array_values(array_filter([
            $kop['line1'], mb_strtoupper($kop['line2']), $kop['line3'], $kop['address'], $kop['contact'],
        ], fn (?string $line): bool => $line !== null && trim($line) !== ''));
    }

    /** Unit aktif di pemilih topbar (bila dokumen tidak menyebut unitnya sendiri). */
    private function contextUnit(): ?Unit
    {
        $request = request();
        if (! $request->hasSession()) {
            return null;
        }
        $code = SchoolContext::resolve($request->session())['unit'] ?? null;

        return $code === null ? null : Unit::query()->where('code', $code)->first();
    }

    private function unitHeadName(Unit $unit): ?string
    {
        // Kepala unit resmi (Pengaturan > Unit); bila kosong, akun Kepala Unit di unit itu.
        $headId = Unit::query()->whereKey($unit->getKey())->value('head_user_id');
        $head = $headId !== null ? User::query()->whereKey($headId)->value('name') : null;
        if (is_string($head) && $head !== '') {
            return $head;
        }

        return User::role(Role::UnitHead->value)
            ->whereHas('staffProfile', fn ($q) => $q->where('unit_id', $unit->id))
            ->orderBy('id')
            ->value('name');
    }

    private function dataUri(?string $path): ?string
    {
        if ($path === null) {
            return null;
        }
        $disk = Storage::disk(IdentitySettingsService::DISK);
        if (! $disk->exists($path)) {
            return null;
        }
        $mime = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            default => null,
        };

        return $mime === null ? null : "data:{$mime};base64,".base64_encode((string) $disk->get($path));
    }

    private function text(SettingKey $key): ?string
    {
        $value = $this->settings->get($key);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /** @param array<string, string|null> $identity */
    private function defaultAddress(array $identity): ?string
    {
        $parts = array_filter([$identity['address'] ?? null, $identity['city'] ?? null]);

        return $parts === [] ? null : implode(', ', $parts);
    }

    /** @param array<string, string|null> $identity */
    private function defaultContact(array $identity): ?string
    {
        $parts = array_filter([
            ($identity['phone'] ?? null) !== null ? 'Telp. '.$identity['phone'] : null,
            ($identity['email'] ?? null) !== null ? 'Email: '.$identity['email'] : null,
        ]);

        return $parts === [] ? null : implode(' · ', $parts);
    }
}
