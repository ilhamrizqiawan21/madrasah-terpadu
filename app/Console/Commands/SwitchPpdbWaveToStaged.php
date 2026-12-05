<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\PpdbWave;
use App\Models\User;
use App\Services\Ppdb\PpdbSelectionSessionService;
use App\Support\AppTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

/**
 * Operasi sekali jalan (T-2406): alihkan gelombang legacy berpendaftar ke alur bertahap.
 * Buat backup database lebih dulu; perintah meminta konfirmasi kecuali --force.
 */
final class SwitchPpdbWaveToStaged extends Command
{
    protected $signature = 'ppdb:switch-to-staged
        {wave : ID gelombang}
        {--deadline= : Batas pilih sesi, format "Y-m-d H:i" WITA}
        {--by= : Username admin/panitia yang tercatat di audit}
        {--reason= : Alasan pengalihan}
        {--force : Lewati konfirmasi}';

    protected $description = 'Alihkan gelombang PPDB legacy yang sudah berpendaftar ke alur bertahap (beraudit).';

    public function handle(PpdbSelectionSessionService $sessions): int
    {
        $wave = PpdbWave::query()->with(['unit', 'academicYear'])->withCount('applicants')->find((int) $this->argument('wave'));
        $actor = User::query()->where('username', (string) $this->option('by'))->first();
        $deadlineText = (string) $this->option('deadline');
        if ($wave === null || $actor === null || $deadlineText === '' || trim((string) $this->option('reason')) === '') {
            $this->error('Wajib: ID gelombang yang ada, --by=<username>, --deadline="Y-m-d H:i", dan --reason.');

            return self::FAILURE;
        }
        $deadline = CarbonImmutable::createFromFormat('Y-m-d H:i', $deadlineText, AppTimezone::name());
        if (! $deadline instanceof CarbonImmutable) {
            $this->error('Format --deadline harus "Y-m-d H:i".');

            return self::FAILURE;
        }

        $this->line("Gelombang #{$wave->id} {$wave->unit->code} · {$wave->name} ({$wave->academicYear->name}), {$wave->applicants_count} pendaftar, alur {$wave->flow->value}.");
        $this->line('Batas pilih sesi: '.$deadline->format('d/m/Y H:i').' WITA.');
        if (! $this->option('force') && ! $this->confirm('Sudah membuat backup database dan lanjutkan pengalihan?')) {
            return self::FAILURE;
        }

        try {
            $sessions->switchLegacyWaveToStaged($wave, $deadline, $actor, (string) $this->option('reason'));
        } catch (ValidationException $e) {
            $this->error(collect($e->errors())->flatten()->implode(' '));

            return self::FAILURE;
        }
        $this->info('Gelombang dialihkan ke alur bertahap. Siapkan sesi seleksi, nominal uang pangkal, dan persyaratan di menu panitia.');

        return self::SUCCESS;
    }
}
