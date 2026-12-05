<?php

namespace Database\Seeders;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Review;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * DEVELOPMENT / DEMO DATA ONLY — approved by the project owner on 2026-12-04 so the homepage
 * reviews section can be shown with several cards. Never run this on production.
 *
 *   php artisan db:seed --class=DemoReviewsSeeder
 *
 * For each demo review it creates a demo customer (cannot log in: random password), a completed
 * and paid booking of a real catalogue service (current one-booking-per-service schema), and the
 * review itself — so the Review model's rule (only after a completed booking by that customer)
 * is respected. Everything is marked: references start with FST-DEMO-, emails with demo.reviewer.
 * Running it again changes nothing.
 */
class DemoReviewsSeeder extends Seeder
{
    /** [customer name, service name, rating, comment, days ago] */
    private const REVIEWS = [
        ['Lina Haddad', 'Celebration Buffet', 5, 'The buffet was generous and beautifully presented. Our guests are still talking about it.', 3],
        ['Omar Khalil', 'Custom Celebration Cake', 5, 'The cake looked exactly like our design and tasted even better.', 5],
        ['Sara Nasser', 'Balloon Arch', 4, 'A gorgeous balloon arch in our colours. Set up quickly and on time.', 8],
        ['Yousef Ali', 'Printed Invitation Cards', 5, 'Elegant invitations on lovely paper. Every guest asked where we printed them.', 11],
        ['Rania Saleh', 'Luxury Gift Hamper', 4, 'Thoughtful, well wrapped and delivered right to the door.', 14],
        ['Dana Odeh', 'Arabic Coffee & Tea Corner', 5, 'The coffee corner made the evening feel warm and welcoming.', 18],
        ['Hiba Mansour', 'Floral Table Styling', 5, 'The table flowers were soft and romantic, just as we imagined.', 22],
        ['Kareem Aziz', 'Photo Booth', 4, 'Great fun for everyone, and the printed photos came out sharp.', 27],
    ];

    public function run(): void
    {
        DB::transaction(function () {
            foreach (self::REVIEWS as $i => [$name, $serviceName, $rating, $comment, $daysAgo]) {
                $reference = sprintf('FST-DEMO-%02d', $i + 1);
                if (Order::where('order_reference', $reference)->exists()) {
                    continue; // already seeded
                }

                $service = Service::bookable()->with('rule')->where('name', $serviceName)->first();
                if (! $service) {
                    $this->command?->warn("Skipped: service \"{$serviceName}\" not found.");
                    continue;
                }

                $customer = User::where('email', sprintf('demo.reviewer%d@example.test', $i + 1))->first()
                    ?? $this->makeCustomer($name, sprintf('demo.reviewer%d@example.test', $i + 1));

                $at = Carbon::now()->subDays($daysAgo)->setTime(18, 0);
                [$quantity, $guests] = $this->amounts($service);
                $units = $guests ?? $quantity;
                $subtotal = round((float) $service->price * $units, 3);
                $rate = (float) config('fiesta.commission_rate', 10);

                $order = new Order(['customer_id' => $customer->id, 'event_address' => 'Demo address', 'delivery_area' => 'Abdoun']);
                $order->forceFill([
                    'order_reference' => $reference,
                    'checkout_group' => (string) Str::uuid(),
                    'vendor_id' => $service->vendor_id,
                    'delivery_fee' => 0,
                    'subtotal' => $subtotal,
                    'discount_amount' => 0,
                    'provider_discount_amount' => 0,
                    'total_amount' => $subtotal,
                    'commission_rate' => $rate,
                    'commission_amount' => round($subtotal * $rate / 100, 3),
                    'status' => Order::STATUS_COMPLETED,
                    'payment_status' => 'paid',
                    'paid_at' => $at->copy()->subDays(7),
                    'confirmed_at' => $at->copy()->subDays(7),
                    'completed_at' => $at,
                    'created_at' => $at->copy()->subDays(7),
                    'updated_at' => $at,
                ])->save();

                $item = OrderItem::create([
                    'order_id' => $order->id,
                    'service_id' => $service->id,
                    'service_name_snapshot' => $service->name,
                    'pricing_method_snapshot' => $service->pricing_method,
                    'quantity' => $quantity,
                    'guest_count' => $guests,
                    'event_date' => $at->toDateString(),
                    'start_time' => '16:00:00',
                    'end_time' => '18:00:00',
                    'unit_price_snapshot' => $service->price,
                    'total_price_snapshot' => $subtotal,
                    'options_snapshot' => [],
                ]);

                $review = Review::create([
                    'order_item_id' => $item->id,
                    'customer_id' => $customer->id,
                    'service_id' => $service->id,
                    'rating' => $rating,
                    'comment' => $comment,
                ]);
                $review->forceFill(['created_at' => $at->copy()->addDay(), 'updated_at' => $at->copy()->addDay()])->saveQuietly();
            }
        });
    }

    private function makeCustomer(string $name, string $email): User
    {
        $user = new User(['name' => $name, 'email' => $email, 'phone' => null, 'password' => Hash::make(Str::random(40))]);
        $user->role = User::ROLE_CUSTOMER;
        $user->is_active = true;
        $user->save();

        return $user;
    }

    /** The provider's minimum quantity (per item / hours) or guests (per person); fixed-price services count once. */
    private function amounts(Service $service): array
    {
        $min = max(1, (int) ($service->rule?->min_quantity ?? 1));

        return match ($service->pricing_method) {
            'per_person' => [1, $min],
            'per_item', 'duration' => [$min, null],
            default => [1, null],
        };
    }
}
