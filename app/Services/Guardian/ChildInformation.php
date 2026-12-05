<?php

declare(strict_types=1);

namespace App\Services\Guardian;

use App\Enums\Feature;
use App\Enums\SettingKey;
use App\Models\AcademicYear;
use App\Models\BoardingPass;
use App\Models\BookLoan;
use App\Models\DormitoryPlacement;
use App\Models\ExtracurricularMember;
use App\Models\Student;
use App\Models\StudentCard;
use App\Services\Settings\SettingsRepository;
use App\Support\AppTimezone;
use App\Support\PhoneNumber;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

final class ChildInformation
{
    public const MENUS = [
        'extracurricular' => ['Ekstrakurikuler', 'ekstrakurikuler', Feature::GuardianExtracurricular, 'belajar'],
        'library' => ['Perpustakaan', 'perpustakaan', Feature::GuardianLibrary, 'belajar'],
        'dormitory' => ['Asrama', 'asrama', Feature::Dormitory, 'kehadiran_adab'],
        'profile' => ['Profil anak', 'profil', Feature::GuardianProfile, 'sekolah'],
        'homeroom' => ['Kontak wali kelas', 'kontak-wali-kelas', Feature::GuardianHomeroom, 'sekolah'],
    ];

    public function __construct(private readonly SettingsRepository $settings) {}

    private function year(): ?int
    {
        return AcademicYear::query()->where('is_active', true)->first()?->id;
    }

    /** @return Builder<ExtracurricularMember> */
    private function membership(Student $student): Builder
    {
        return ExtracurricularMember::query()->where('student_id', $student->id)->where('academic_year_id', $this->year());
    }

    /** @return Builder<BookLoan> */
    private function loans(Student $student): Builder
    {
        return BookLoan::query()->where('student_id', $student->id)->whereNull('returned_on');
    }

    private function placement(Student $student): ?DormitoryPlacement
    {
        return DormitoryPlacement::query()->with('room')->where('student_id', $student->id)->whereNull('left_on')->latest('placed_on')->first();
    }

    /** @return array{whatsappUrl: ?string, recipientName: ?string, recipientRole: ?string} */
    private function contact(Student $student): array
    {
        $classroom = $student->enrollments()->where('academic_year_id', $this->year())->with('classroom.homeroomTeacher')->first()?->classroom;
        $teacher = $classroom?->homeroomTeacher;

        if ($classroom !== null && $teacher?->guardian_whatsapp_allowed && ($url = $this->whatsapp($teacher->phone)) !== null) {
            return ['whatsappUrl' => $url, 'recipientName' => $teacher->name, 'recipientRole' => 'Wali kelas '.$classroom->name];
        }

        $url = $this->whatsapp($student->unit->school_phone) ?? $this->whatsapp($this->settings->identity()['phone']);

        return ['whatsappUrl' => $url, 'recipientName' => $url === null ? null : 'Nomor sekolah '.$student->unit->name, 'recipientRole' => null];

    }

    private function whatsapp(?string $phone): ?string
    {
        $number = PhoneNumber::normalize($phone);

        return $number !== null && preg_match('/^0[1-9][0-9]{7,12}$/D', $number)
            ? 'https://wa.me/62'.substr($number, 1)
            : null;
    }

    public function hasData(Student $student, string $section): bool
    {
        return match ($section) {
            'extracurricular' => $this->membership($student)->exists(),
            'library' => $this->loans($student)->exists(),
            'dormitory' => $this->placement($student) !== null,
            'profile' => true,
            'homeroom' => $this->contact($student)['whatsappUrl'] !== null,
            default => false,
        };
    }

    /** @return array<string, mixed> */
    public function page(Student $student, string $section): array
    {
        $today = today(AppTimezone::name());

        return match ($section) {
            'extracurricular' => ['rows' => $this->membership($student)->with('extracurricular.coach')->get()->map(
                fn (ExtracurricularMember $member): array => [
                    'label' => $member->extracurricular->name,
                    'detail' => ($member->extracurricular->schedule ?? 'Jadwal belum tersedia').' · Pembina: '.$member->extracurricular->coachLabel(),
                ],
            )],
            'library' => ['rows' => $this->loans($student)->with('book')->orderBy('due_on')->get()->map(
                fn (BookLoan $loan): array => [
                    'label' => $loan->book->title,
                    'detail' => 'Kembali '.$loan->due_on->translatedFormat('j M Y'),
                    'badge' => $loan->due_on->toDateString() < $today->toDateString()
                        ? 'Terlambat '.(int) $today->diffInDays(Carbon::parse($loan->due_on->toDateString(), AppTimezone::name()), true).' hari'
                        : null,
                ],
            )],
            'dormitory' => $this->dormitory($student),
            'profile' => ['rows' => [
                ['label' => 'NIS', 'detail' => $student->nis],
                ['label' => 'NISN', 'detail' => $student->nisn ?? '—'],
                ['label' => 'Unit', 'detail' => $student->unit->name],
                ['label' => 'Tempat, tanggal lahir', 'detail' => implode(', ', array_filter([$student->birth_place, $student->birth_date?->translatedFormat('j M Y')])) ?: '—'],
                ['label' => 'Alamat', 'detail' => $student->address ?? '—'],
            ], 'cardUrl' => $this->hasCard($student) ? route('guardian.students.profile.card', $student) : null],
            'homeroom' => [...$this->contact($student), 'hours' => $this->settings->get(SettingKey::GuardianServiceHours)],
            default => [],
        };
    }

    public function hasCard(Student $student): bool
    {
        return StudentCard::query()->where('student_id', $student->id)->active()->exists();
    }

    /** @return array<string, mixed> */
    private function dormitory(Student $student): array
    {
        $room = $this->placement($student)?->room;

        return [
            'room' => $room ? implode(' · ', array_filter([$room->building, $room->name])) : null,
            'rows' => $room ? BoardingPass::query()->where('student_id', $student->id)->latest('departure_date')->limit(30)->get()->map(
                fn (BoardingPass $pass): array => [
                    'label' => $pass->reason,
                    'detail' => $pass->departure_date->translatedFormat('j M Y').' – '.$pass->expected_return_date->translatedFormat('j M Y'),
                    'status' => match ($pass->status) {
                        'returned' => 'Sudah kembali',
                        'cancelled' => 'Dibatalkan',
                        'out' => 'Sedang pulang',
                        default => $pass->status,
                    },
                ],
            ) : [],
        ];
    }
}
