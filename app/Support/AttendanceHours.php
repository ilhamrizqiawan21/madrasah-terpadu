<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Jam presensi per unit (PRD §4.2), disimpan di `units.attendance_settings` dalam format H:i WITA.
 * Urutan wajib: jam masuk dibuka < batas terlambat < batas alpa, dan jam pulang minimal > batas terlambat.
 */
final class AttendanceHours
{
    public const KEYS = ['check_in_opens_at', 'late_after', 'absent_after', 'check_out_opens_at'];

    /**
     * @return array{check_in_opens_at: string, late_after: string, absent_after: string, check_out_opens_at: string}
     */
    public static function defaults(): array
    {
        /** @var array<string, string> $configured */
        $configured = (array) config('sekolah.attendance.defaults', []);

        return [
            'check_in_opens_at' => (string) ($configured['check_in_opens_at'] ?? '05:30'),
            'late_after' => (string) ($configured['late_after'] ?? '07:00'),
            'absent_after' => (string) ($configured['absent_after'] ?? '09:00'),
            'check_out_opens_at' => (string) ($configured['check_out_opens_at'] ?? '11:00'),
        ];
    }

    /**
     * Jam yang berlaku pada satu tanggal: jam bawaan unit ditimpa jam khusus harinya (mis. Jumat pulang
     * lebih awal) bila diatur di `day_overrides` (kunci = hari ISO 1 Senin … 7 Ahad).
     *
     * @param  array<string, mixed>  $settings  `units.attendance_settings`
     * @return array{check_in_opens_at: string, late_after: string, absent_after: string, check_out_opens_at: string}
     */
    public static function forDate(array $settings, CarbonInterface $date): array
    {
        $hours = [];
        $defaults = self::defaults();
        $overrides = is_array($settings['day_overrides'] ?? null) ? $settings['day_overrides'] : [];
        $day = $overrides[(string) $date->isoWeekday()] ?? $overrides[$date->isoWeekday()] ?? null;

        foreach (self::KEYS as $key) {
            $value = is_array($day) && is_string($day[$key] ?? null) ? $day[$key] : ($settings[$key] ?? $defaults[$key]);
            $hours[$key] = is_string($value) ? $value : $defaults[$key];
        }

        return $hours;
    }
}
