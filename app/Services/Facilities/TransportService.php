<?php

declare(strict_types=1);

namespace App\Services\Facilities;

use App\Models\Student;
use App\Models\TransportRoute;
use App\Models\TransportRouteStudent;
use App\Models\TransportVehicle;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Penulis tunggal armada dan rute antar-jemput siswa.
 */
final class TransportService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @param  array{
     *     unit_id: int,
     *     code: string,
     *     plate_number: string,
     *     name: string,
     *     driver_name: string,
     *     driver_phone?: string|null,
     *     capacity: int,
     *     is_active: bool,
     * }  $data
     */
    public function createVehicle(array $data, User $actor): TransportVehicle
    {
        return DB::transaction(function () use ($data, $actor): TransportVehicle {
            $code = Str::upper(trim($data['code']));
            if (TransportVehicle::query()->where('unit_id', $data['unit_id'])->where('code', $code)->exists()) {
                throw ValidationException::withMessages(['code' => 'Kode kendaraan sudah digunakan di unit ini.']);
            }

            $vehicle = TransportVehicle::query()->create([
                'unit_id' => $data['unit_id'],
                'code' => $code,
                'plate_number' => Str::upper(trim($data['plate_number'])),
                'name' => trim($data['name']),
                'driver_name' => trim($data['driver_name']),
                'driver_phone' => isset($data['driver_phone']) && trim($data['driver_phone']) !== '' ? trim($data['driver_phone']) : null,
                'capacity' => $data['capacity'],
                'is_active' => $data['is_active'],
            ]);

            $this->auditLogger->record('created', $vehicle, after: ['code' => $vehicle->code, 'name' => $vehicle->name], userId: $actor->id);

            return $vehicle;
        });
    }

    /**
     * @param  array{
     *     unit_id: int,
     *     code: string,
     *     plate_number: string,
     *     name: string,
     *     driver_name: string,
     *     driver_phone?: string|null,
     *     capacity: int,
     *     is_active: bool,
     * }  $data
     */
    public function updateVehicle(TransportVehicle $vehicle, array $data, User $actor): TransportVehicle
    {
        return DB::transaction(function () use ($vehicle, $data, $actor): TransportVehicle {
            $code = Str::upper(trim($data['code']));
            if (TransportVehicle::query()->where('unit_id', $data['unit_id'])->where('code', $code)->whereKeyNot($vehicle->id)->exists()) {
                throw ValidationException::withMessages(['code' => 'Kode kendaraan sudah digunakan di unit ini.']);
            }

            $vehicle->forceFill([
                'unit_id' => $data['unit_id'],
                'code' => $code,
                'plate_number' => Str::upper(trim($data['plate_number'])),
                'name' => trim($data['name']),
                'driver_name' => trim($data['driver_name']),
                'driver_phone' => isset($data['driver_phone']) && trim($data['driver_phone']) !== '' ? trim($data['driver_phone']) : null,
                'capacity' => $data['capacity'],
                'is_active' => $data['is_active'],
            ])->save();

            $this->auditLogger->record('updated', $vehicle, after: ['code' => $vehicle->code, 'name' => $vehicle->name], userId: $actor->id);

            return $vehicle;
        });
    }

    public function deleteVehicle(TransportVehicle $vehicle, User $actor): void
    {
        DB::transaction(function () use ($vehicle, $actor): void {
            if ($vehicle->routes()->exists()) {
                throw ValidationException::withMessages(['vehicle' => 'Kendaraan masih terhubung dengan rute antar-jemput.']);
            }

            $this->auditLogger->record('deleted', $vehicle, before: ['code' => $vehicle->code], userId: $actor->id);
            $vehicle->delete();
        });
    }

    /**
     * @param  array{
     *     unit_id: int,
     *     vehicle_id?: int|null,
     *     name: string,
     *     pickup_area: string,
     *     departure_time: string,
     *     return_time?: string|null,
     *     monthly_fee: int,
     *     is_active: bool,
     * }  $data
     */
    public function createRoute(array $data, User $actor): TransportRoute
    {
        return DB::transaction(function () use ($data, $actor): TransportRoute {
            $route = TransportRoute::query()->create([
                'unit_id' => $data['unit_id'],
                'vehicle_id' => $data['vehicle_id'] ?? null,
                'name' => trim($data['name']),
                'pickup_area' => trim($data['pickup_area']),
                'departure_time' => $data['departure_time'],
                'return_time' => isset($data['return_time']) && $data['return_time'] !== '' ? $data['return_time'] : null,
                'monthly_fee' => $data['monthly_fee'],
                'is_active' => $data['is_active'],
            ]);

            $this->auditLogger->record('created', $route, after: ['name' => $route->name], userId: $actor->id);

            return $route;
        });
    }

    /**
     * @param  array{
     *     unit_id: int,
     *     vehicle_id?: int|null,
     *     name: string,
     *     pickup_area: string,
     *     departure_time: string,
     *     return_time?: string|null,
     *     monthly_fee: int,
     *     is_active: bool,
     * }  $data
     */
    public function updateRoute(TransportRoute $route, array $data, User $actor): TransportRoute
    {
        return DB::transaction(function () use ($route, $data, $actor): TransportRoute {
            $route->forceFill([
                'unit_id' => $data['unit_id'],
                'vehicle_id' => $data['vehicle_id'] ?? null,
                'name' => trim($data['name']),
                'pickup_area' => trim($data['pickup_area']),
                'departure_time' => $data['departure_time'],
                'return_time' => isset($data['return_time']) && $data['return_time'] !== '' ? $data['return_time'] : null,
                'monthly_fee' => $data['monthly_fee'],
                'is_active' => $data['is_active'],
            ])->save();

            $this->auditLogger->record('updated', $route, after: ['name' => $route->name], userId: $actor->id);

            return $route;
        });
    }

    public function deleteRoute(TransportRoute $route, User $actor): void
    {
        DB::transaction(function () use ($route, $actor): void {
            $this->auditLogger->record('deleted', $route, before: ['name' => $route->name], userId: $actor->id);
            $route->delete();
        });
    }

    public function addPassenger(TransportRoute $route, int $studentId, ?string $pickupPoint, User $actor): TransportRouteStudent
    {
        return DB::transaction(function () use ($route, $studentId, $pickupPoint, $actor): TransportRouteStudent {
            $locked = TransportRoute::query()->with('vehicle')->whereKey($route->id)->lockForUpdate()->firstOrFail();

            if (TransportRouteStudent::query()->where('route_id', $locked->id)->where('student_id', $studentId)->exists()) {
                throw ValidationException::withMessages(['student_id' => 'Siswa sudah terdaftar di rute ini.']);
            }

            if ($locked->vehicle !== null && $locked->passengers()->count() >= $locked->vehicle->capacity) {
                throw ValidationException::withMessages(['student_id' => 'Kapasitas kendaraan pada rute ini sudah penuh.']);
            }

            $passenger = TransportRouteStudent::query()->create([
                'route_id' => $locked->id,
                'student_id' => $studentId,
                'pickup_point' => $pickupPoint !== null && trim($pickupPoint) !== '' ? trim($pickupPoint) : null,
            ]);

            $this->auditLogger->record('created', $passenger, after: ['route_id' => $locked->id, 'student_id' => $studentId], userId: $actor->id);

            return $passenger;
        });
    }

    /**
     * Daftarkan banyak siswa sekaligus (aplikasi lama: "Plotting Siswa ke Rute Bus (Massal)").
     * Siswa yang sudah terdaftar dilewati; kapasitas kendaraan dicek untuk seluruh tambahan.
     *
     * @param  list<int>  $studentIds
     * @return int jumlah siswa yang baru didaftarkan
     */
    public function addPassengers(TransportRoute $route, array $studentIds, ?string $pickupPoint, User $actor): int
    {
        return DB::transaction(function () use ($route, $studentIds, $pickupPoint, $actor): int {
            $locked = TransportRoute::query()->with('vehicle')->whereKey($route->id)->lockForUpdate()->firstOrFail();
            $existing = TransportRouteStudent::query()->where('route_id', $locked->id)->pluck('student_id')->all();
            $new = array_values(array_diff(array_unique($studentIds), $existing));

            $wrongUnit = Student::query()->whereIn('id', $new)->where('unit_id', '!=', $locked->unit_id)->exists();
            if ($wrongUnit) {
                throw ValidationException::withMessages(['student_ids' => 'Siswa harus dari unit yang sama dengan rute.']);
            }
            if ($locked->vehicle !== null && count($existing) + count($new) > $locked->vehicle->capacity) {
                $left = max(0, $locked->vehicle->capacity - count($existing));
                throw ValidationException::withMessages(['student_ids' => "Kapasitas kendaraan tidak cukup: sisa {$left} kursi, dipilih ".count($new).' siswa baru.']);
            }

            $point = $pickupPoint !== null && trim($pickupPoint) !== '' ? trim($pickupPoint) : null;
            foreach ($new as $studentId) {
                $passenger = TransportRouteStudent::query()->create(['route_id' => $locked->id, 'student_id' => $studentId, 'pickup_point' => $point]);
                $this->auditLogger->record('created', $passenger, after: ['route_id' => $locked->id, 'student_id' => $studentId], userId: $actor->id);
            }

            return count($new);
        });
    }

    public function removePassenger(TransportRouteStudent $passenger, User $actor): void
    {
        DB::transaction(function () use ($passenger, $actor): void {
            $this->auditLogger->record('deleted', $passenger, before: ['route_id' => $passenger->route_id, 'student_id' => $passenger->student_id], userId: $actor->id);
            $passenger->delete();
        });
    }
}
