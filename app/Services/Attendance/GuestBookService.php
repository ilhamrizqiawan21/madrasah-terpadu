<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Models\GuestBookEntry;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Pencatatan buku tamu sekolah (Absensi > Buku Tamu).
 */
final class GuestBookService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{
     *     unit_id: int,
     *     visit_date: string,
     *     visitor_name: string,
     *     institution: ?string,
     *     phone: ?string,
     *     purpose: string,
     *     meet_with: ?string,
     *     arrived_at: string,
     *     left_at: ?string,
     *     notes: ?string
     * }  $data
     */
    public function save(?GuestBookEntry $entry, array $data, User $actor, ?UploadedFile $photo = null): GuestBookEntry
    {
        if ($data['left_at'] !== null && $data['left_at'] < $data['arrived_at']) {
            throw ValidationException::withMessages([
                'left_at' => 'Jam keluar tidak boleh sebelum jam datang.',
            ]);
        }

        return DB::transaction(function () use ($entry, $data, $actor, $photo): GuestBookEntry {
            $before = $entry?->only(array_keys($data));
            $entry ??= new GuestBookEntry;

            $entry->fill($data);
            $oldPhoto = $entry->photo_path;
            if ($photo !== null) {
                $stored = Storage::disk('local')->putFile('guest-book', $photo);
                $entry->photo_path = $stored !== false ? $stored : $oldPhoto;
                if ($oldPhoto !== null && $oldPhoto !== $entry->photo_path) {
                    DB::afterCommit(fn () => Storage::disk('local')->delete($oldPhoto));
                }
            }
            if ($before === null) {
                $entry->recorded_by = $actor->id;
            }
            $entry->save();

            $this->audit->record(
                $before === null ? 'guest_book.created' : 'guest_book.updated',
                $entry,
                $before,
                $entry->only(array_keys($data)),
                $actor->id,
            );

            return $entry;
        });
    }

    public function markCheckout(GuestBookEntry $entry, string $leftAt, User $actor): GuestBookEntry
    {
        if ($leftAt < $entry->arrived_at) {
            throw ValidationException::withMessages([
                'left_at' => 'Jam keluar tidak boleh sebelum jam datang.',
            ]);
        }

        return DB::transaction(function () use ($entry, $leftAt, $actor): GuestBookEntry {
            $before = ['left_at' => $entry->left_at];
            $entry->forceFill(['left_at' => $leftAt])->save();

            $this->audit->record(
                'guest_book.checked_out',
                $entry,
                $before,
                ['left_at' => $leftAt],
                $actor->id,
            );

            return $entry;
        });
    }

    public function delete(GuestBookEntry $entry, User $actor): void
    {
        DB::transaction(function () use ($entry, $actor): void {
            $this->audit->record(
                'guest_book.deleted',
                $entry,
                $entry->only(['unit_id', 'visit_date', 'visitor_name', 'purpose']),
                null,
                $actor->id,
            );
            $photo = $entry->photo_path;
            $entry->delete();
            if ($photo !== null) {
                DB::afterCommit(fn () => Storage::disk('local')->delete($photo));
            }
        });
    }
}
