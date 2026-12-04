<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationCategory;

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

    public function url(object $notifiable): string
    {
        return $this->targetUrl;
    }

    public function tag(object $notifiable): string
    {
        return $this->tagKey;
    }
}
