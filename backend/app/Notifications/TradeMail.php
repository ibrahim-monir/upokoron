<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Plain email mirror of an in-app trade notification. */
class TradeMail extends Notification
{
    public function __construct(
        private readonly string $title,
        private readonly ?string $body = null,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->title)->line($this->title);
        if (filled($this->body)) {
            $mail->line($this->body);
        }

        return $mail;
    }
}
