<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationCategory;

/**
 * Pemberitahuan JP pengganti (ADR-074): JP dilepas atau sudah diambil. Memakai kategori Presensi.
 */
final class TeachingSessionNotification extends GuardianNotification
{
    public function __construct(
        private readonly int $sessionId,
        private readonly string $heading,
        private readonly string $message,
        private readonly string $link,
    ) {
        parent::__construct();
    }

    public function category(): NotificationCategory
    {
        return NotificationCategory::Attendance;
    }

    public function title(object $notifiable): string
    {
        return $this->heading;
    }

    public function body(object $notifiable): string
    {
        return $this->message;
    }

    public function url(object $notifiable): string
    {
        return $this->link;
    }

    public function tag(object $notifiable): string
    {
        return 'teaching-session-'.$this->sessionId;
    }
}
