<?php

declare(strict_types=1);

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Http\Responses\LoginResponse;
use App\Http\Responses\LogoutResponse;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\PhoneNumber;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Fortify\Actions\AttemptToAuthenticate;
use Laravel\Fortify\Actions\CanonicalizeUsername;
use Laravel\Fortify\Actions\EnsureLoginIsNotThrottled;
use Laravel\Fortify\Actions\PrepareAuthenticatedSession;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;
use Laravel\Fortify\Contracts\RedirectsIfTwoFactorAuthenticatable;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(LogoutResponseContract::class, LogoutResponse::class);
        $this->app->singleton(LoginResponseContract::class, LoginResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureAuthentication();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);
    }

    private function configureAuthentication(): void
    {
        // Sama dengan pipeline bawaan Fortify, kecuali tantangan 2FA hanya dipasang bila
        // fitur 2FA dinyalakan (ADR-026).
        Fortify::authenticateThrough(fn (Request $request): array => array_values(array_filter([
            config('fortify.limiters.login') ? null : EnsureLoginIsNotThrottled::class,
            config('fortify.lowercase_usernames') ? CanonicalizeUsername::class : null,
            config('sekolah.security.two_factor_enabled') ? RedirectsIfTwoFactorAuthenticatable::class : null,
            AttemptToAuthenticate::class,
            PrepareAuthenticatedSession::class,
        ])));

        Fortify::authenticateUsing(function (Request $request): ?User {
            $identity = trim((string) $request->input(Fortify::username()));
            $password = (string) $request->input('password');

            if ($identity === '' || $password === '') {
                return null;
            }

            $user = $this->resolveUserByIdentity($identity);

            if ($user === null || ! $user->is_active || ! Hash::check($password, $user->password)) {
                $this->recordFailedLogin($request, $user, $identity);

                return null;
            }

            return $user;
        });

        Event::listen(Login::class, function (Login $event): void {
            if ($event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now()])->save();
            }
        });
    }

    private function resolveUserByIdentity(string $identity): ?User
    {
        $lowerIdentity = Str::lower($identity);

        $user = User::query()
            ->where('username', $lowerIdentity)
            ->orWhere('email', $lowerIdentity)
            ->first();

        if ($user !== null) {
            return $user;
        }

        $normalizedPhone = PhoneNumber::normalize($identity);

        if ($normalizedPhone !== null) {
            $user = User::query()
                ->where('phone', $normalizedPhone)
                ->first();

            if ($user !== null) {
                return $user;
            }
        }

        return $this->resolvePrimaryGuardianByNis($identity);
    }

    /**
     * NIS dipetakan ke wali utama siswa (ARCHITECTURE §9). Akun nonaktif tetap ditolak
     * di authenticateUsing; wali yang diarsipkan diabaikan.
     */
    private function resolvePrimaryGuardianByNis(string $nis): ?User
    {
        $userId = DB::table('students')
            ->join('guardian_student', 'guardian_student.student_id', '=', 'students.id')
            ->join('guardians', 'guardians.id', '=', 'guardian_student.guardian_id')
            ->whereRaw('LOWER(students.nis) = ?', [Str::lower($nis)])
            ->whereNull('students.deleted_at')
            ->whereNull('guardians.deleted_at')
            ->orderByDesc('guardian_student.is_primary')
            ->orderBy('guardian_student.id')
            ->value('guardians.user_id');

        if (! is_int($userId) && ! is_string($userId)) {
            return null;
        }

        return User::query()->find((int) $userId);
    }

    private function recordFailedLogin(Request $request, ?User $user, string $identity): void
    {
        app(AuditLogger::class)->record(
            action: 'login_failed',
            subject: User::class,
            after: ['identity' => $identity],
            userId: $user?->id,
        );
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/reset-password', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/forgot-password', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/verify-email', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::registerView(fn () => Inertia::render('auth/register', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/two-factor-challenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/confirm-password'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower((string) $request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('passkeys', function (Request $request) {
            return Limit::perMinute(10)->by(
                ($request->input('credential.id') ?: $request->session()->getId()).'|'.$request->ip(),
            );
        });
    }
}
