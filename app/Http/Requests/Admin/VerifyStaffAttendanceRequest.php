<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\StaffAttendance;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class VerifyStaffAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->can('manage', StaffAttendance::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['required', 'integer', 'distinct', 'exists:staff_attendances,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'ids' => 'daftar presensi',
            'ids.*' => 'baris presensi',
        ];
    }

    /**
     * @return list<int>
     */
    public function attendanceIds(): array
    {
        /** @var array<int, int|string> $raw */
        $raw = $this->validated('ids', []);

        return array_values(array_map('intval', $raw));
    }
}
