<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationCategory;

/**
 * Notifikasi push jadwal dan hasil remedial ke wali murid (ADR-051 butir 5 / T-2105).
 * Nilai asli yang di bawah KKTP tidak pernah dikirim lewat notifikasi.
 */
final class RemedialNotification extends GuardianNotification
{
    public function __construct(
        private readonly string $titleText,
        private readonly string $bodyText,
        private readonly string $targetUrl,
        private readonly string $tagKey,
    ) {
        parent::__construct();
    }

    public function category(): NotificationCategory
    {
        return NotificationCategory::Account;
    }

    public function title(object $notifiable): string
    {
        return $this->titleText;
    }

    public function body(object $notifiable): string
    {
        return $this->bodyText;
    }

    public function url(object $notifiable): string
    {
        return $this->targetUrl;
    }

    public function tag(object $notifiable): string
    {
        return $this->tagKey;
    }
}
