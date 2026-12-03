<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Application roles. Values are stored in spatie/laravel-permission's
 * `roles.name` column, so renaming a case requires a data migration.
 * See docs/PRD.md §3 for what each role may do.
 */
enum Role: string
{
    case Admin = 'admin';
    case Treasurer = 'bendahara';
    case Teacher = 'guru';
    case Counselor = 'bk';
    case UnitHead = 'kepala_unit';
    case FoundationAdvisor = 'pembina_yayasan';
    case GateOfficer = 'petugas_gerbang';
    case CanteenCashier = 'kasir_kantin';
    case Guardian = 'wali';
    case Student = 'siswa';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Treasurer => 'Bendahara',
            self::Teacher => 'Guru',
            self::Counselor => 'Guru BK',
            self::UnitHead => 'Kepala Unit',
            self::FoundationAdvisor => 'Pembina Yayasan',
            self::GateOfficer => 'Petugas Gerbang',
            self::CanteenCashier => 'Kasir Kantin',
            self::Guardian => 'Wali Murid',
            self::Student => 'Siswa',
        };
    }

    /**
     * Roles that work inside the staff area. Guardians and students use their own portals.
     *
     * @return list<self>
     */
    public static function staff(): array
    {
        return [
            self::Admin,
            self::Treasurer,
            self::Teacher,
            self::Counselor,
            self::UnitHead,
            self::FoundationAdvisor,
            self::GateOfficer,
            self::CanteenCashier,
        ];
    }

    /**
     * Roles allowed into the /admin route group (the staff panel with the unit/year picker).
     *
     * @return list<self>
     */
    public static function adminArea(): array
    {
        return [
            self::Admin,
            self::Treasurer,
            self::Teacher,
            self::Counselor,
            self::UnitHead,
            self::FoundationAdvisor,
            // Petugas gerbang membuka Buku Tamu dan log mesin sidik jari dari sidebar staf.
            self::GateOfficer,
        ];
    }
}
