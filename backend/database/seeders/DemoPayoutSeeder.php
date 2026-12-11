<?php

namespace Database\Seeders;

use App\Models\FinancialTransaction;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * DEVELOPMENT / DEMO DATA ONLY (2026-12-12) — shows the vendor payout flow in the admin's
 * Finance page. Never run this on production.
 *
 *   php artisan db:seed --class=DemoPayoutSeeder
 *
 * Creates three delivered, paid bookings with their money records, exactly as a real paid
 * booking has them (customer payment, platform commission, vendor earning):
 *  - FST-DEMO-PAY-01 and -02: the earning is AVAILABLE → "Record transfer" appears on it.
 *  - FST-DEMO-PAY-03: already paid out → its earning is PAID and a vendor payout is recorded
 *    (reference DEMO-TRX-0003), so the result of a transfer can be seen too.
 *  - FST-DEMO-PAY-04 (Bloom Atelier): READY for today, not delivered yet → the provider can mark
 *    it Delivered from the dashboard today; its earning then becomes available. (If the
 *    scheduler is running, it is delivered automatically after the end of the day.)
 * Everything is marked: references start with FST-DEMO-PAY-, the customer is
 * demo.payout@example.test (cannot log in: random password), transfer references start with
 * DEMO-TRX-. Running it again changes nothing.
 */
class DemoPayoutSeeder extends Seeder
{
    /** [reference, service name, days ago (event day; 0 = today), state: available | paid_out | ready] */
    private const BOOKINGS = [
        ['FST-DEMO-PAY-01', 'Balloon Arch', 2, 'available'],
        ['FST-DEMO-PAY-02', 'Custom Celebration Cake', 4, 'available'],
        ['FST-DEMO-PAY-03', 'Floral Table Styling', 9, 'paid_out'],
        ['FST-DEMO-PAY-04', 'Balloon Arch', 0, 'ready'],
    ];

    public function run(): void
    {
        DB::transaction(function () {
            $customer = User::where('email', 'demo.payout@example.test')->first() ?? $this->makeCustomer();
            $rate = (float) config('fiesta.commission_rate', 10);

            foreach (self::BOOKINGS as $i => [$reference, $serviceName, $daysAgo, $state]) {
                $paidOut = $state === 'paid_out';
                $ready = $state === 'ready';
                if (Order::where('order_reference', $reference)->exists()) {
                    continue; // already seeded
                }
                $service = Service::where('name', $serviceName)->first();
                if (! $service) {
                    $this->command?->warn("Skipped {$reference}: service \"{$serviceName}\" not found.");
                    continue;
                }

                $event = Carbon::now(config('fiesta.timezone'))->subDays($daysAgo)->setTime(18, 0);
                $paidAt = $ready ? Carbon::now()->subDays(3) : $event->copy()->subDays(6);
                $quantity = max(1, (int) $service->min_quantity);
                $units = in_array($service->pricing_method, ['fixed', 'package'], true) ? 1 : $quantity;
                $subtotal = round((float) $service->price * $units, 3);
                $delivery = 3.0;
                $total = round($subtotal + $delivery, 3);
                $commission = round($subtotal * $rate / 100, 3);   // delivery is excluded from commission
                $earning = round($total - $commission, 3);

                $order = new Order(['customer_id' => $customer->id, 'event_address' => 'Demo address', 'delivery_area' => 'Abdoun']);
                $order->forceFill([
                    'order_reference' => $reference,
                    'checkout_group' => (string) Str::uuid(),
                    'vendor_id' => $service->vendor_id,
                    'delivery_fee' => $delivery,
                    'subtotal' => $subtotal,
                    'discount_amount' => 0,
                    'provider_discount_amount' => 0,
                    'total_amount' => $total,
                    'commission_rate' => $rate,
                    'commission_amount' => $commission,
                    // Delivered, or Ready for today (prepared and waiting for the provider's last step).
                    'status' => $ready ? Order::STATUS_READY : Order::STATUS_DELIVERED,
                    'payment_status' => 'paid',
                    'paid_at' => $paidAt,
                    'active_at' => $paidAt,
                    'prepare_at' => $ready ? $paidAt->copy()->addDay() : null,
                    'ready_at' => $ready ? Carbon::now()->subHours(2) : null,
                    'delivered_at' => $ready ? null : $event->copy()->addHours(4),
                    'created_at' => $paidAt,
                    'updated_at' => $ready ? Carbon::now()->subHours(2) : $event->copy()->addHours(4),
                ])->save();

                OrderItem::create([
                    'order_id' => $order->id,
                    'service_id' => $service->id,
                    'service_name_snapshot' => $service->name,
                    'pricing_method_snapshot' => $service->pricing_method,
                    'quantity' => $quantity,
                    'guest_count' => $service->pricing_method === 'per_person' ? $quantity : null,
                    'event_date' => $event->toDateString(),
                    'start_time' => '18:00:00',
                    'end_time' => null,
                    'unit_price_snapshot' => $service->price,
                    'total_price_snapshot' => $subtotal,
                    'options_snapshot' => [],
                ]);

                // The same three money records a real paid booking gets: pending until delivered, then available.
                $open = $ready ? 'pending' : 'available';
                $this->record($order, ['type' => FinancialTransaction::TYPE_CUSTOMER_PAYMENT, 'amount' => $total, 'status' => 'paid',
                    'payment_method' => 'stripe', 'paid_at' => $paidAt], $paidAt, includeVendor: false);
                $this->record($order, ['type' => FinancialTransaction::TYPE_PLATFORM_COMMISSION, 'amount' => $commission, 'status' => $open], $paidAt);
                $earningRow = $this->record($order, ['type' => FinancialTransaction::TYPE_VENDOR_EARNING, 'amount' => $earning,
                    'status' => $paidOut ? 'paid' : $open, 'paid_at' => $paidOut ? $event->copy()->addDays(2) : null], $paidAt);

                if ($paidOut) {
                    $this->record($order, ['type' => FinancialTransaction::TYPE_VENDOR_PAYOUT, 'amount' => $earningRow->amount, 'status' => 'paid',
                        'payment_method' => 'Bank transfer', 'transaction_reference' => sprintf('DEMO-TRX-%04d', $i + 1),
                        'paid_at' => $event->copy()->addDays(2)], $event->copy()->addDays(2));
                }
            }
        });
    }

    private function record(Order $order, array $fields, Carbon $at, bool $includeVendor = true): FinancialTransaction
    {
        $row = new FinancialTransaction;
        $row->forceFill($fields + [
            'order_id' => $order->id,
            'vendor_id' => $includeVendor ? $order->vendor_id : null,
            'currency' => config('fiesta.currency'),
            'created_at' => $at,
            'updated_at' => $at,
        ])->save();

        return $row;
    }

    private function makeCustomer(): User
    {
        $user = new User(['name' => 'Demo Payout Customer', 'email' => 'demo.payout@example.test', 'phone' => null, 'password' => Hash::make(Str::random(40))]);
        $user->role = User::ROLE_CUSTOMER;
        $user->is_active = true;
        $user->save();

        return $user;
    }
}
