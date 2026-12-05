<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent to the provider as soon as a booking is paid (2026-12-05): what to deliver, when, and where,
 * including the location the customer pinned at Checkout, so the provider can find the event.
 * Written in English and Arabic. The customer's phone is shared only now that the booking is paid.
 */
class NewBookingForProvider extends Notification
{
    use Queueable;

    public function __construct(public readonly Order $order) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /** Google Maps link for the pinned location (same format as Convene's "Open in Google Maps"). */
    public static function mapUrl(Order $order): ?string
    {
        if ($order->location_lat === null || $order->location_lng === null) {
            return null;
        }

        return sprintf('https://www.google.com/maps/search/?api=1&query=%s,%s', (float) $order->location_lat, (float) $order->location_lng);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $order = $this->order->loadMissing(['item', 'customer']);
        $item = $order->item;
        $time = fn ($t) => $t ? substr((string) $t, 0, 5) : null;
        $slot = $time($item?->start_time).($item?->end_time ? ' – '.$time($item->end_time) : '');
        $map = self::mapUrl($order);

        $mail = (new MailMessage)
            ->subject("New paid booking {$order->order_reference} · حجز جديد مدفوع")
            ->greeting('New booking · حجز جديد')
            ->line("**{$item?->service_name_snapshot}** — {$order->order_reference}")
            ->line('Date · التاريخ: '.$item?->event_date?->toDateString())
            ->line('Your time · وقتك: '.$slot);

        if ($order->event_end_time) {
            $mail->line('Event ends · ينتهي الحفل: '.$time($order->event_end_time));
        }
        if ($item?->guest_count) {
            $mail->line('Guests · الضيوف: '.$item->guest_count);
        }
        $mail->line('Area · المنطقة: '.$order->delivery_area);
        if ($order->event_address) {
            $mail->line('Address · العنوان: '.$order->event_address);
        }
        if ($map) {
            $mail->line(sprintf('Location · الموقع: %.6f, %.6f', (float) $order->location_lat, (float) $order->location_lng));
        }
        if ($order->customer) {
            $mail->line('Customer · العميل: '.$order->customer->name.($order->customer->phone ? ' · '.$order->customer->phone : ''));
        }
        if ($order->notes) {
            $mail->line('Notes · ملاحظات: '.$order->notes);
        }

        return $map
            ? $mail->action('Open in Google Maps · افتح في خرائط جوجل', $map)
            : $mail->line('No map location was added for this booking. · لم يُضف موقع على الخريطة لهذا الحجز.');
    }
}
