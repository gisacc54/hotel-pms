<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Invitation for a new staff account (FR-1.3): a link to choose a password. Sent synchronously,
 * so the token is never written to the jobs table.
 */
class StaffInvitation extends Notification
{
    public function __construct(#[\SensitiveParameter] public readonly string $token) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $hotelName = $notifiable->loadMissing('hotel')->hotel?->name ?? config('app.name');
        $hours = (int) round(config('auth.passwords.invites.expire') / 60);

        return (new MailMessage)
            ->subject(__('mail.invitation.subject', ['hotel' => $hotelName]))
            ->greeting(__('mail.invitation.greeting', ['name' => $notifiable->name]))
            ->line(__('mail.invitation.intro', ['hotel' => $hotelName, 'app' => config('app.name')]))
            ->action(__('mail.invitation.action'), route('admin.invitation.show', [
                'token' => $this->token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ]))
            ->line(__('mail.invitation.expiry', ['hours' => $hours]))
            ->line(__('mail.invitation.ignore'));
    }
}
