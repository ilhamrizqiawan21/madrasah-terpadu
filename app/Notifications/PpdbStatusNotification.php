<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationCategory;
use App\Enums\Role;
use App\Models\User;

final class PpdbStatusNotification extends GuardianNotification
{
    public function __construct(
        private readonly string $titleText,
        private readonly string $bodyText,
        private readonly string $targetUrl,
        private readonly string $tagKey,
        private readonly NotificationCategory $notificationCategory = NotificationCategory::Account,
    ) {
        parent::__construct();
    }

    public function category(): NotificationCategory
    {
        return $this->notificationCategory;
    }

    public function title(object $notifiable): string
    {
        return $this->titleText;
    }

    public function body(object $notifiable): string
    {
        return $this->bodyText;
    }

    /**
     * Notifikasi PPDB dikirim sekaligus ke akun pendaftar dan wali. Tautan portal pendaftar
     * (/siswa...) ditolak untuk akun wali, jadi untuk wali diarahkan ke halaman wali yang setara.
     */
    public function url(object $notifiable): string
    {
        if (! $notifiable instanceof User || ! $notifiable->hasRole(Role::Guardian->value) || $notifiable->hasRole(Role::Student->value)) {
            return $this->targetUrl;
        }

        $path = (string) parse_url($this->targetUrl, PHP_URL_PATH);
        if ($path !== '/siswa' && ! str_starts_with($path, '/siswa/')) {
            return $this->targetUrl;
        }

        return $path === '/siswa/tagihan' ? '/wali/tagihan' : '/wali';
    }

    public function tag(object $notifiable): string
    {
        return $this->tagKey;
    }
}
