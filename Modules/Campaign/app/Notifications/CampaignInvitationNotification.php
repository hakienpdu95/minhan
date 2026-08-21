<?php

namespace Modules\Campaign\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Campaign\Models\CampaignParticipant;

class CampaignInvitationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly CampaignParticipant $participant,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $campaign = $this->participant->campaign;

        return (new MailMessage)
            ->subject('Lời mời tham gia chiến dịch: ' . $campaign->name)
            ->greeting('Xin chào ' . $notifiable->name . '!')
            ->line('Bạn được mời tham gia chiến dịch đánh giá năng lực sau:')
            ->line('**' . $campaign->name . '**')
            ->when($campaign->description, fn (MailMessage $m) => $m->line($campaign->description))
            ->action('Xem lời mời', rtrim(config('app.url'), '/') . '/dashboard/campaign-invitations')
            ->line('Việc tham gia là tự nguyện — bạn có thể chấp nhận hoặc từ chối lời mời này.')
            ->salutation('Trân trọng, Đội ngũ hỗ trợ');
    }
}
