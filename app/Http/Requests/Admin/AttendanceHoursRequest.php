<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\Permission;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class AttendanceHoursRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('web')?->can(Permission::UnitsManage->value) === true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'check_in_opens_at' => ['required', 'date_format:H:i'],
            'late_after' => ['required', 'date_format:H:i', 'after:check_in_opens_at'],
            'absent_after' => ['required', 'date_format:H:i', 'after:late_after'],
            'check_out_opens_at' => ['required', 'date_format:H:i', 'after:late_after'],
            'day_overrides' => ['sometimes', 'array:1,2,3,4,5,6,7'],
            'day_overrides.*.check_in_opens_at' => ['required', 'date_format:H:i'],
            'day_overrides.*.late_after' => ['required', 'date_format:H:i', 'after:day_overrides.*.check_in_opens_at'],
            'day_overrides.*.absent_after' => ['required', 'date_format:H:i', 'after:day_overrides.*.late_after'],
            'day_overrides.*.check_out_opens_at' => ['required', 'date_format:H:i', 'after:day_overrides.*.late_after'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'check_in_opens_at' => 'jam masuk dibuka',
            'late_after' => 'batas terlambat',
            'absent_after' => 'batas alpa',
            'check_out_opens_at' => 'jam pulang minimal',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'date_format' => ':Attribute harus berupa jam 24 jam, misalnya 07.00.',
            'late_after.after' => 'Batas terlambat harus setelah jam masuk dibuka.',
            'absent_after.after' => 'Batas alpa harus setelah batas terlambat.',
            'check_out_opens_at.after' => 'Jam pulang minimal harus setelah batas terlambat.',
            'day_overrides.*.late_after.after' => 'Batas terlambat harus setelah jam masuk dibuka.',
            'day_overrides.*.absent_after.after' => 'Batas alpa harus setelah batas terlambat.',
            'day_overrides.*.check_out_opens_at.after' => 'Jam pulang minimal harus setelah batas terlambat.',
        ];
    }

    /**
     * @return array{check_in_opens_at: string, late_after: string, absent_after: string, check_out_opens_at: string, day_overrides?: array<string, array{check_in_opens_at: string, late_after: string, absent_after: string, check_out_opens_at: string}>}
     */
    public function attendanceHours(): array
    {
        /** @var array{check_in_opens_at: string, late_after: string, absent_after: string, check_out_opens_at: string, day_overrides?: array<int|string, array{check_in_opens_at: string, late_after: string, absent_after: string, check_out_opens_at: string}>} $validated */
        $validated = $this->validated();

        $hours = [
            'check_in_opens_at' => $validated['check_in_opens_at'],
            'late_after' => $validated['late_after'],
            'absent_after' => $validated['absent_after'],
            'check_out_opens_at' => $validated['check_out_opens_at'],
        ];

        if ($this->has('day_overrides')) {
            $days = [];
            foreach ($validated['day_overrides'] ?? [] as $day => $h) {
                $days[(string) $day] = [
                    'check_in_opens_at' => $h['check_in_opens_at'],
                    'late_after' => $h['late_after'],
                    'absent_after' => $h['absent_after'],
                    'check_out_opens_at' => $h['check_out_opens_at'],
                ];
            }
            ksort($days);
            $hours['day_overrides'] = $days;
        }

        return $hours;
    }
}
