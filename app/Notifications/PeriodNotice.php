<?php

namespace App\Notifications;

use App\Notifications\Concerns\RespectsNotificationPreferences;
use App\Shared\Notifications\NotificationData;
use Illuminate\Notifications\Notification;

/** Thông báo của quy trình một kỳ số liệu. Nội dung chỉ gồm mã kỳ, mã hoặc loại đơn vị và số lượng: không họ tên, email hay số định danh. */
class PeriodNotice extends Notification
{
    use RespectsNotificationPreferences;

    /** @param  array<string, string|int>  $meta  chỉ ID, mã và số lượng */
    public function __construct(
        private readonly string $type, private readonly string $title, private readonly string $body, private readonly string $url,
        private readonly string $severity = 'info', private readonly array $meta = [],
    ) {}

    protected function notificationType(): string
    {
        return $this->type;
    }

    public function toDatabase(object $notifiable): array
    {
        return NotificationData::make($this->type, $this->title, $this->body, $this->url, $this->severity === 'warning' ? 'warning' : 'bell', $this->severity, $this->meta);
    }
}
