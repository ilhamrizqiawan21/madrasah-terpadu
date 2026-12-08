<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\StudentCardKind;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Student;
use App\Models\StudentCard;
use App\Models\Unit;
use App\Support\AppTimezone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Absensi > Kartu Siswa (menggabungkan pendaftaran/pencabutan/hapus RFID dan cetak kartu QR/ID-1).
 * Memakai StudentCardController untuk aksi daftar RFID, terbit QR, cabut, hapus, dan cetak PDF.
 */
class AttendanceCardController extends Controller
{
    public function rfid(Request $request): RedirectResponse
    {
        return redirect()->route('admin.student-cards.index', $request->query());
    }

    public function print(Request $request): Response
    {
        return Inertia::render('admin/attendance/student-cards', [
            ...$this->buildProps($request),
            'csrfToken' => csrf_token(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildProps(Request $request): array
    {
        $unitId = $request->integer('unit_id') ?: null;
        $classroomId = $request->integer('classroom_id') ?: null;
        $cardStatus = $request->string('card_status')->toString();
        $search = trim($request->string('search')->toString());

        $activeYear = AcademicYear::query()->where('is_active', true)->first();

        $paginator = Student::query()
            ->with([
                'unit:id,code,name',
                'activeCards:id,student_id,kind,issued_at',
                'cards' => fn ($q) => $q
                    ->where('kind', StudentCardKind::Rfid->value)
                    ->orderByDesc('id')
                    ->select(['id', 'student_id', 'kind', 'issued_at', 'revoked_at']),
                'enrollments' => fn ($q) => $activeYear
                    ? $q->where('academic_year_id', $activeYear->id)->with('classroom:id,name')
                    : $q->limit(0),
            ])
            ->where('status', 'active')
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->when($classroomId !== null && $activeYear !== null, function (Builder $q) use ($classroomId, $activeYear): void {
                $q->whereHas('enrollments', fn (Builder $eq) => $eq
                    ->where('academic_year_id', $activeYear->id)
                    ->where('classroom_id', $classroomId));
            })
            ->when(
                in_array($cardStatus, ['rfid', 'active'], true),
                fn (Builder $q) => $q->whereHas('activeCards', fn (Builder $cq) => $cq->where('kind', StudentCardKind::Rfid->value)),
            )
            ->when(
                $cardStatus === 'revoked',
                fn (Builder $q) => $q
                    ->whereDoesntHave('activeCards', fn (Builder $cq) => $cq->where('kind', StudentCardKind::Rfid->value))
                    ->whereHas('cards', fn (Builder $cq) => $cq->where('kind', StudentCardKind::Rfid->value)->whereNotNull('revoked_at')),
            )
            ->when($cardStatus === 'qr', fn (Builder $q) => $q->whereHas('activeCards', fn (Builder $cq) => $cq->where('kind', StudentCardKind::Qr->value)))
            ->when($cardStatus === 'none', fn (Builder $q) => $q->whereDoesntHave('cards', fn (Builder $cq) => $cq->where('kind', StudentCardKind::Rfid->value)))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $sub) use ($search): void {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('nis', 'like', "%{$search}%")
                        ->orWhere('nisn', 'like', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString();

        $tz = AppTimezone::name();

        $rows = array_values(array_map(function (Student $s) use ($tz): array {
            $enrollment = $s->enrollments->first();
            $qr = $s->activeCards->first(fn (StudentCard $c): bool => $c->kind === StudentCardKind::Qr);
            $rfid = $s->activeCards->first(fn (StudentCard $c): bool => $c->kind === StudentCardKind::Rfid);
            $latestRfid = $s->cards->first();
            $rfidRevokedAt = $rfid === null && $latestRfid?->revoked_at !== null
                ? $latestRfid->revoked_at->setTimezone($tz)->format('d/m/Y')
                : null;
            $rfidStatus = match (true) {
                $rfid !== null => 'active',
                $rfidRevokedAt !== null => 'revoked',
                default => 'none',
            };

            return [
                'id' => $s->id,
                'nis' => $s->nis,
                'nisn' => $s->nisn,
                'name' => $s->name,
                'unit_id' => $s->unit_id,
                'unit' => $s->unit->code,
                'classroom_name' => $enrollment?->classroom->name,
                // ADR-038: QR dan RFID bisa aktif bersamaan.
                'qr_issued_at' => $qr?->issued_at->setTimezone($tz)->format('d/m/Y'),
                'rfid_issued_at' => $rfid?->issued_at->setTimezone($tz)->format('d/m/Y'),
                'rfid_revoked_at' => $rfidRevokedAt,
                'rfid_status' => $rfidStatus,
            ];
        }, $paginator->items()));

        $units = Unit::query()
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(fn (Unit $u): array => ['id' => $u->id, 'code' => $u->code, 'name' => $u->name])
            ->all();

        $classrooms = Classroom::query()
            ->when($activeYear !== null, fn (Builder $q) => $q->where('academic_year_id', $activeYear->id))
            ->when($unitId !== null, fn (Builder $q) => $q->where('unit_id', $unitId))
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'unit_id', 'name'])
            ->map(fn (Classroom $c): array => ['id' => $c->id, 'unit_id' => $c->unit_id, 'name' => $c->name])
            ->all();

        return [
            'students' => [
                'data' => $rows,
                'meta' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'from' => $paginator->firstItem(),
                    'to' => $paginator->lastItem(),
                ],
            ],
            'units' => $units,
            'classrooms' => $classrooms,
            'filters' => [
                'unit_id' => $unitId,
                'classroom_id' => $classroomId,
                'card_status' => $cardStatus,
                'search' => $search,
            ],
        ];
    }
}
