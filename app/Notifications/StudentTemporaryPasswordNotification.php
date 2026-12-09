<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class StudentTemporaryPasswordNotification extends Notification
{
    public function __construct(public string $temporaryPassword, public string $copyPasswordUrl) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your temporary LEMU password')
            ->view([
                'html' => 'emails.student-temporary-password',
                'text' => 'emails.student-temporary-password-text',
            ], [
                'studentName' => $notifiable->name,
                'temporaryPassword' => $this->temporaryPassword,
                'copyPasswordUrl' => $this->copyPasswordUrl,
                'loginUrl' => route('login'),
            ]);
    }
}
