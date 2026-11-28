<?php

declare(strict_types=1);

namespace App\Support\Website;

use Carbon\CarbonImmutable;

/**
 * Jadwal salat harian dihitung lokal (rumus PrayTimes.org) dengan parameter Kemenag RI:
 * Subuh 20°, Isya 18°, Asar mazhab Syafi'i (bayangan 1×), Magrib = terbenam, ihtiyat +2 menit.
 * Tanpa layanan luar, sehingga situs tetap cepat dan tidak bergantung pada API pihak ketiga.
 */
final class PrayerTimes
{
    private const FAJR_ANGLE = 20.0;

    private const ISHA_ANGLE = 18.0;

    private const RISE_SET_ANGLE = 0.833;

    private const IHTIYAT_MINUTES = 2;

    /**
     * @return array<string, CarbonImmutable> nama => waktu (zona $timezone), urut sepanjang hari
     */
    public static function forDate(CarbonImmutable $date, float $latitude, float $longitude, string $timezone): array
    {
        $local = $date->setTimezone($timezone)->startOfDay();
        $offsetHours = $local->utcOffset() / 60;
        $jd = self::julian($local->year, $local->month, $local->day) - $longitude / (15 * 24);

        // Satu iterasi dari tebakan awal, seperti PrayTimes.
        $fajr = self::sunAngleTime($jd, self::FAJR_ANGLE, 5 / 24, $latitude, true);
        $sunrise = self::sunAngleTime($jd, self::RISE_SET_ANGLE, 6 / 24, $latitude, true);
        $dhuhr = self::midDay($jd, 12 / 24);
        $asr = self::asrTime($jd, 1, 13 / 24, $latitude);
        $maghrib = self::sunAngleTime($jd, self::RISE_SET_ANGLE, 18 / 24, $latitude, false);
        $isha = self::sunAngleTime($jd, self::ISHA_ANGLE, 18 / 24, $latitude, false);

        $shift = $offsetHours - $longitude / 15;
        $at = function (float $hours, int $extraMinutes) use ($local, $shift): CarbonImmutable {
            $minutes = (int) round(($hours + $shift) * 60) + $extraMinutes;

            return $local->addMinutes($minutes);
        };

        return [
            'Subuh' => $at($fajr, self::IHTIYAT_MINUTES),
            'Terbit' => $at($sunrise, -self::IHTIYAT_MINUTES),
            'Zuhur' => $at($dhuhr, self::IHTIYAT_MINUTES),
            'Asar' => $at($asr, self::IHTIYAT_MINUTES),
            'Magrib' => $at($maghrib, self::IHTIYAT_MINUTES),
            'Isya' => $at($isha, self::IHTIYAT_MINUTES),
        ];
    }

    private static function julian(int $year, int $month, int $day): float
    {
        if ($month <= 2) {
            $year--;
            $month += 12;
        }
        $a = intdiv($year, 100);
        $b = 2 - $a + intdiv($a, 4);

        return floor(365.25 * ($year + 4716)) + floor(30.6001 * ($month + 1)) + $day + $b - 1524.5;
    }

    /**
     * @return array{0: float, 1: float} [deklinasi (derajat), persamaan waktu (jam)]
     */
    private static function sunPosition(float $jd): array
    {
        $d = $jd - 2451545.0;
        $g = self::fixAngle(357.529 + 0.98560028 * $d);
        $q = self::fixAngle(280.459 + 0.98564736 * $d);
        $l = self::fixAngle($q + 1.915 * self::sin($g) + 0.020 * self::sin(2 * $g));
        $e = 23.439 - 0.00000036 * $d;

        $ra = self::atan2(self::cos($e) * self::sin($l), self::cos($l)) / 15;
        $eqt = $q / 15 - self::fixHour($ra);
        $decl = self::asin(self::sin($e) * self::sin($l));

        return [$decl, $eqt];
    }

    private static function midDay(float $jd, float $dayPortion): float
    {
        [, $eqt] = self::sunPosition($jd + $dayPortion);

        return self::fixHour(12 - $eqt);
    }

    private static function sunAngleTime(float $jd, float $angle, float $dayPortion, float $lat, bool $beforeNoon): float
    {
        [$decl] = self::sunPosition($jd + $dayPortion);
        $noon = self::midDay($jd, $dayPortion);
        $t = self::acos((-self::sin($angle) - self::sin($decl) * self::sin($lat)) / (self::cos($decl) * self::cos($lat))) / 15;

        return $noon + ($beforeNoon ? -$t : $t);
    }

    private static function asrTime(float $jd, int $factor, float $dayPortion, float $lat): float
    {
        [$decl] = self::sunPosition($jd + $dayPortion);
        $angle = -rad2deg(atan(1 / ($factor + tan(deg2rad(abs($lat - $decl))))));

        return self::sunAngleTime($jd, $angle, $dayPortion, $lat, false);
    }

    private static function sin(float $deg): float
    {
        return sin(deg2rad($deg));
    }

    private static function cos(float $deg): float
    {
        return cos(deg2rad($deg));
    }

    private static function asin(float $x): float
    {
        return rad2deg(asin($x));
    }

    private static function acos(float $x): float
    {
        return rad2deg(acos(max(-1.0, min(1.0, $x))));
    }

    private static function atan2(float $y, float $x): float
    {
        return rad2deg(atan2($y, $x));
    }

    private static function fixAngle(float $a): float
    {
        return $a - 360 * floor($a / 360);
    }

    private static function fixHour(float $h): float
    {
        return $h - 24 * floor($h / 24);
    }
}
