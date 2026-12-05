<?php

namespace App\Notifications;

use App\Models\AccountingStatement;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

class AccountingStatementPushNotification extends Notification
{
    public function __construct(
        public AccountingStatement $statement,
    ) {}

    public function via(object $notifiable): array
    {
        return [WebPushChannel::class];
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        $periodLabel = $this->statement->periodLabel();

        return (new WebPushMessage)
            ->title("Estado de cuenta de {$periodLabel}")
            ->icon('/images/icon-192.png')
            ->body("El estado de cuenta de {$periodLabel} se ha subido y está en espera de aprobación para ser publicado.")
            ->data(['url' => '/admin']);
    }
}
