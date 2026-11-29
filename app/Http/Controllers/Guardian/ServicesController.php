<?php

declare(strict_types=1);

namespace App\Http\Controllers\Guardian;

use App\Http\Controllers\Controller;
use App\Models\BoardingPass;
use App\Models\BookLoan;
use App\Models\Student;
use App\Models\TransportRouteStudent;
use Carbon\CarbonImmutable;
use Inertia\Inertia;
use Inertia\Response;

/** Layanan sekolah untuk anak: antar-jemput, perpustakaan, izin pulang asrama. Hanya baca. */
class ServicesController extends Controller
{
    public function __invoke(Student $student): Response
    {
        $today = CarbonImmutable::now('Asia/Makassar')->startOfDay();

        $transport = TransportRouteStudent::query()
            ->with('route.vehicle')
            ->where('student_id', $student->id)
            ->whereHas('route', fn ($q) => $q->where('is_active', true))
            ->get()
            ->map(fn (TransportRouteStudent $r): array => [
                'id' => $r->id,
                'route' => $r->route->name,
                'pickup_area' => $r->route->pickup_area,
                'pickup_point' => $r->pickup_point,
                'departure_time' => substr($r->route->departure_time, 0, 5),
                'return_time' => $r->route->return_time !== null ? substr($r->route->return_time, 0, 5) : null,
                'monthly_fee' => $r->route->monthly_fee,
                'vehicle' => $r->route->vehicle?->name,
                'plate_number' => $r->route->vehicle?->plate_number,
                'driver_name' => $r->route->vehicle?->driver_name,
                'driver_phone' => $r->route->vehicle?->driver_phone,
            ])
            ->all();

        $loans = BookLoan::query()
            ->with('book:id,title,author')
            ->where('student_id', $student->id)
            ->orderByRaw("status = 'borrowed' desc")
            ->orderByDesc('borrowed_on')
            ->limit(20)
            ->get()
            ->map(fn (BookLoan $l): array => [
                'id' => $l->id,
                'title' => $l->book->title,
                'author' => $l->book->author,
                'borrowed_on' => $l->borrowed_on->toDateString(),
                'due_on' => $l->due_on->toDateString(),
                'returned_on' => $l->returned_on?->toDateString(),
                'is_borrowed' => $l->status === 'borrowed',
                'is_overdue' => $l->status === 'borrowed' && $l->due_on->lt($today),
                'fine_amount' => $l->fine_amount,
            ])
            ->all();

        $passes = BoardingPass::query()
            ->where('student_id', $student->id)
            ->orderByDesc('departure_date')
            ->limit(10)
            ->get()
            ->map(fn (BoardingPass $p): array => [
                'id' => $p->id,
                'reason' => $p->reason,
                'pickup_name' => $p->pickup_name,
                'departure_date' => $p->departure_date->toDateString(),
                'expected_return_date' => $p->expected_return_date->toDateString(),
                'returned_at' => $p->returned_at?->toIso8601String(),
                'is_out' => $p->status === 'out',
            ])
            ->all();

        return Inertia::render('guardian/services', [
            'student' => ['id' => $student->id, 'name' => $student->name],
            'transport' => $transport,
            'loans' => $loans,
            'passes' => $passes,
        ]);
    }

    /** Dipakai beranda: apakah anak punya data layanan sama sekali. */
    public static function hasAny(Student $student): bool
    {
        return TransportRouteStudent::query()->where('student_id', $student->id)->exists()
            || BookLoan::query()->where('student_id', $student->id)->exists()
            || BoardingPass::query()->where('student_id', $student->id)->exists();
    }
}
