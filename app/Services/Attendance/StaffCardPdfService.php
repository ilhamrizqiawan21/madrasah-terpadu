<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Models\User;
use App\Services\Documents\Letterhead;
use App\Services\Settings\SettingsRepository;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Pembuat PDF kartu identitas pegawai ukuran ID-1 (85,6 × 54 mm), 10 kartu per lembar A4 (T-2439, ADR-071).
 * Tanpa QR code (presensi gerbang pegawai memakai RFID).
 */
final class StaffCardPdfService
{
    public function __construct(
        private readonly SettingsRepository $settings,
    ) {}

    public function renderForStaff(User $staff): string
    {
        $staff->loadMissing('staffProfile.unit');

        /** @var Collection<int, User> $staffList */
        $staffList = new Collection([$staff]);

        return $this->renderForStaffCollection($staffList);
    }

    /**
     * @param  Collection<int, User>  $staffList
     */
    public function renderForStaffCollection(Collection $staffList): string
    {
        $staffList->loadMissing('staffProfile.unit');

        $identity = $this->settings->identity();
        $primaryColor = $identity['primary_color'] ?? '#166534';
        $schoolName = $identity['app_name'] ?: $identity['foundation_name'];

        $distinctUnitIds = $staffList
            ->map(fn (User $u): ?int => $u->staffProfile?->unit_id)
            ->filter(fn (?int $id): bool => $id !== null)
            ->unique()
            ->values();

        $singleUnit = $distinctUnitIds->count() === 1
            ? $staffList->first(fn (User $u): bool => $u->staffProfile?->unit_id === $distinctUnitIds->first())?->staffProfile?->unit
            : null;

        $kop = app(Letterhead::class)->forUnit($singleUnit);
        $headerTitle = Str::upper($singleUnit !== null ? $kop['line2'] : $schoolName);

        $cards = [];

        foreach ($staffList as $staff) {
            $profile = $staff->staffProfile;
            $unit = $profile?->unit;
            $baseName = trim(implode(' ', array_filter([$profile?->title_prefix, $staff->name])));
            $fullName = $profile?->title_suffix ? "{$baseName}, {$profile->title_suffix}" : $baseName;

            $cards[] = [
                'name' => $fullName,
                'nip' => $profile?->nip ?: '—',
                'position' => $profile?->position ?: '—',
                'unit' => $unit !== null ? $unit->code : 'Yayasan',
                'unit_name' => $unit?->name,
                'photo_data_uri' => $this->photoDataUri($profile?->photo_path),
                'initials' => $this->initials($staff->name),
            ];
        }

        return Pdf::loadView('pdf.staff-cards', [
            'kop' => $kop,
            'headerTitle' => $headerTitle,
            'cards' => $cards,
            'pages' => array_chunk($cards, 10),
            'primaryColor' => $primaryColor,
        ])
            ->setPaper('a4', 'portrait')
            ->output();
    }

    private function photoDataUri(?string $photoPath): ?string
    {
        if ($photoPath === null || $photoPath === '' || ! Storage::disk('local')->exists($photoPath)) {
            return null;
        }

        $bytes = Storage::disk('local')->get($photoPath);

        if ($bytes === null || $bytes === '') {
            return null;
        }

        $mime = match (strtolower(pathinfo($photoPath, PATHINFO_EXTENSION))) {
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            default => 'image/jpeg',
        };

        return "data:{$mime};base64,".base64_encode($bytes);
    }

    private function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];

        return mb_strtoupper(
            collect($parts)
                ->filter(fn (string $part): bool => $part !== '')
                ->take(2)
                ->map(fn (string $part): string => mb_substr($part, 0, 1))
                ->implode(''),
        );
    }
}
