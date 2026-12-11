<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent to a provider when an admin approves or rejects their application (2026-12-08).
 * Approved providers can sign in and open their workspace at /vendor. English and Arabic.
 */
class ProviderApplicationDecision extends Notification
{
    use Queueable;

    public function __construct(public readonly bool $approved) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $frontend = rtrim((string) config('fiesta.frontend_url', config('app.url')), '/');

        if ($this->approved) {
            return (new MailMessage)
                ->subject('Your Fiesta provider account is approved · تمت الموافقة على حسابك في فييستا')
                ->greeting('Welcome to Fiesta · أهلاً بك في فييستا')
                ->line('Your provider application was approved. Sign in to add your services and availability.')
                ->line('تمت الموافقة على طلبك كمزوّد. سجّل الدخول لإضافة خدماتك ومواعيدك.')
                ->action('Open your workspace · افتح مساحتك', $frontend.'/login');
        }

        return (new MailMessage)
            ->subject('Your Fiesta provider application · طلبك كمزوّد في فييستا')
            ->line('Thank you for applying. Your provider application was not approved at this time.')
            ->line('شكراً لتقديمك. لم تتم الموافقة على طلبك كمزوّد حالياً.')
            ->line('Please contact Fiesta if you would like more details. · تواصل مع فييستا لمزيد من التفاصيل.');
    }
}
