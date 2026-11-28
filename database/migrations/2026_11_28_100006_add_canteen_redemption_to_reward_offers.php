<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Arahan klien 2026-11-28: poin kebaikan bisa ditukar langsung di kasir kantin tanpa persetujuan BK;
        // penawaran mana yang boleh dan minimal saldo poin yang "layak" diatur admin & BK.
        Schema::table('reward_offers', function (Blueprint $table): void {
            $table->boolean('redeem_at_canteen')->default(false)->after('is_active');
            $table->unsignedSmallInteger('min_balance')->default(0)->after('redeem_at_canteen');
        });
    }

    public function down(): void
    {
        Schema::table('reward_offers', function (Blueprint $table): void {
            $table->dropColumn(['redeem_at_canteen', 'min_balance']);
        });
    }
};
