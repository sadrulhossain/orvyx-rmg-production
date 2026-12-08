<?php

namespace App\Notifications;

use App\Support\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** One email with everything new for a person. */
class AlertDigest extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  list<string>  $messages */
    public function __construct(public readonly array $messages) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject(Settings::get('site_name').': '.count($this->messages).' new alerts');

        foreach ($this->messages as $message) {
            $mail->line($message);
        }

        return $mail;
    }
}
