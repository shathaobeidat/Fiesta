<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\EventType;
use App\Models\FinancialTransaction;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Review;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * LOCAL DEVELOPMENT DATA ONLY: fictional sample records so the admin dashboard
 * can be demonstrated and tested. Never run this against real business data.
 *
 *   php artisan db:seed --class=DevelopmentSeeder
 *
 * Test sign-ins created here (local development only):
 *   admin     admin@fiesta.test      password: DevAdmin123
 *   customer  customer@fiesta.test   password: DevAdmin123   (for checking that non-admins are refused)
 *   customer  qa.header@example.test password: Hdr76775Qa   (created by hand on 2026-12-04 to check the header while logged in)
 */
class DevelopmentSeeder extends Seeder
{
    private const DEV_PASSWORD = 'DevAdmin123';

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('DevelopmentSeeder must not run in production.');
        }

        if (User::where('email', 'admin@fiesta.test')->exists()) {
            $this->command?->warn('Development data already present. Run migrate:fresh first to reseed.');

            return;
        }

        mt_srand(2026);

        DB::transaction(function () {
            $this->seedPeopleAndCatalog();
        });

        $this->command?->info('Development data created. Admin: admin@fiesta.test (password in DevelopmentSeeder.php)');
    }

    private function seedPeopleAndCatalog(): void
    {
        // --- Accounts -------------------------------------------------------
        $this->makeUser('Dana Haddad', 'admin@fiesta.test', '+962 79 555 0100', User::ROLE_ADMIN);
        $customers = collect([$this->makeUser('Sample Customer', 'customer@fiesta.test', '+962 79 555 0101', User::ROLE_CUSTOMER)]);

        $customerNames = [
            'Lina Khoury', 'Omar Nasser', 'Rania Saleh', 'Yousef Hamdan', 'Maya Awad', 'Khaled Barakat',
            'Sara Mansour', 'Hadi Qasem', 'Noor Abbadi', 'Tariq Odeh', 'Leen Shami', 'Faris Daher',
            'Jana Hijazi', 'Basel Rahman', 'Aya Kanaan', 'Zaid Tamimi', 'Hala Azar', 'Sami Jaber',
            'Rawan Issa', 'Majd Khalil', 'Tala Masri', 'Ahmad Salem', 'Dima Nimri',
        ];
        foreach ($customerNames as $i => $name) {
            $slug = strtolower(str_replace(' ', '.', $name));
            $customers->push($this->makeUser($name, "{$slug}@example.test", '+962 7'.mt_rand(7, 9).' '.mt_rand(100, 999).' '.mt_rand(1000, 9999), User::ROLE_CUSTOMER, Carbon::now()->subDays(mt_rand(5, 200)), $i % 11 !== 5));
        }

        $vendorProfiles = [
            ['Golden Spoon Catering', 'Nadia Farah', 'Amman', 'Full-service catering for weddings and corporate events, from canapés to plated dinners.', 'approved'],
            ['Lens & Light Studio', 'Rami Haddad', 'Amman', 'Event photography and short highlight films.', 'approved'],
            ['Bloom Atelier', 'Salma Qudah', 'Irbid', 'Floral design, centrepieces and stage decoration.', 'approved'],
            ['Beat Lab DJs', 'Karim Sawalha', 'Amman', 'DJs, sound systems and lighting for parties of every size.', 'approved'],
            ['Sugar Story Cakes', 'Reem Batayneh', 'Zarqa', 'Custom celebration cakes and dessert tables.', 'approved'],
            ['Grand Hall Rentals', 'Fadi Majali', 'Aqaba', 'Tents, chairs, tables and stage rentals.', 'approved'],
            ['Little Stars Entertainment', 'Huda Zoubi', 'Amman', 'Kids entertainment, face painting and party hosts.', 'approved'],
            ['Velvet Invitations', 'Mira Sabbagh', 'Salt', 'Printed and digital invitations.', 'approved'],
            ['Desert Rose Events', 'Ali Momani', 'Madaba', 'Outdoor event styling inspired by local heritage.', 'pending'],
            ['Pixel Booth', 'Laith Shdeifat', 'Amman', 'Photo booths with instant prints.', 'pending'],
            ['Oud & Strings Ensemble', 'Yara Haddadin', 'Irbid', 'Live traditional and acoustic music.', 'pending'],
            ['Quick Party Supplies', 'Nabil Kurdi', 'Zarqa', 'Balloons and party supplies.', 'rejected'],
        ];

        $vendors = collect();
        foreach ($vendorProfiles as $i => [$business, $holder, $city, $description, $approval]) {
            $slug = strtolower(preg_replace('/[^a-z]+/i', '', $business));
            $vendor = $this->makeUser($holder, "{$slug}@example.test", '+962 79 '.mt_rand(100, 999).' '.mt_rand(1000, 9999), User::ROLE_VENDOR, Carbon::now()->subDays($approval === 'pending' ? mt_rand(1, 6) : mt_rand(90, 300)));
            $vendor->fill([
                'business_name' => $business,
                'business_description' => $description,
                'business_address' => mt_rand(1, 120).' '.['Mecca St', 'Gardens St', 'University St', 'Rainbow St', 'King Abdullah II St'][$i % 5],
                'business_city' => $city,
            ]);
            $vendor->vendor_approval_status = $approval;
            $vendor->is_active = $business !== 'Velvet Invitations'; // one approved vendor is disabled
            $vendor->save();
            $vendors->push($vendor);
        }

        // --- Catalog --------------------------------------------------------
        $categories = collect([
            ['Catering', 'Food and beverage service for events.'],
            ['Photography', 'Photo and video coverage.'],
            ['Decoration', 'Flowers, styling and stage design.'],
            ['Music & DJ', 'DJs, bands and sound.'],
            ['Cakes & Desserts', 'Cakes, sweets and dessert tables.'],
            ['Rentals', 'Furniture, tents and equipment.'],
            ['Entertainment', 'Hosts, performers and activities.'],
            ['Invitations', 'Printed and digital invitations.'],
        ])->mapWithKeys(function ($row) {
            $category = new Category(['name' => $row[0], 'description' => $row[1]]);
            $category->is_active = $row[0] !== 'Invitations';
            $category->save();

            return [$row[0] => $category];
        });

        $eventTypes = collect(['Wedding', 'Engagement', 'Birthday', 'Graduation', 'Corporate', 'Baby Shower', 'Henna Night'])
            ->map(function ($name) {
                $type = new EventType(['name' => $name, 'description' => "Services suited to a {$name} celebration."]);
                $type->is_active = $name !== 'Henna Night';
                $type->save();

                return $type;
            });

        $catalog = [
            'Golden Spoon Catering' => ['Catering', [['Wedding buffet (per guest)', 18, 'per guest'], ['Canapé reception', 9.5, 'per guest'], ['Corporate lunch box', 7, 'per box']]],
            'Lens & Light Studio' => ['Photography', [['Full-day photography', 450, 'per event'], ['Highlight film', 600, 'per event']]],
            'Bloom Atelier' => ['Decoration', [['Bridal stage décor', 900, 'per event'], ['Table centrepieces', 25, 'per table']]],
            'Beat Lab DJs' => ['Music & DJ', [['DJ set (4 hours)', 350, 'per event'], ['Dance floor lighting', 150, 'per event']]],
            'Sugar Story Cakes' => ['Cakes & Desserts', [['Three-tier celebration cake', 120, 'per cake'], ['Dessert table', 280, 'per table']]],
            'Grand Hall Rentals' => ['Rentals', [['Garden tent (100 guests)', 700, 'per day'], ['Chiavari chairs', 2.5, 'per chair']]],
            'Little Stars Entertainment' => ['Entertainment', [['Kids party host', 140, 'per 2 hours'], ['Face painting', 60, 'per hour']]],
            'Velvet Invitations' => ['Invitations', [['Printed invitation cards', 1.8, 'per card']]],
        ];

        $services = collect();
        foreach ($catalog as $business => [$categoryName, $rows]) {
            $vendor = $vendors->firstWhere('business_name', $business);
            foreach ($rows as [$name, $price, $unit]) {
                $service = Service::create([
                    'vendor_id' => $vendor->id,
                    'category_id' => $categories[$categoryName]->id,
                    'name' => $name,
                    'description' => "{$name} by {$business}.",
                    'price' => $price,
                    'pricing_unit' => $unit,
                ]);
                $service->eventTypes()->attach($eventTypes->random(mt_rand(2, 4))->pluck('id'));
                $services->push($service);
            }
        }

        $this->seedOrders($customers, $services->filter(fn ($s) => $s->vendor->is_active)->values(), $vendors);
    }

    private function seedOrders($customers, $services, $vendors): void
    {
        $commission = config('fiesta.commission_amount'); // null = not configured, so no commission rows
        $methods = ['Card', 'Card', 'Card', 'Apple Pay'];
        $comments = [
            5 => ['Absolutely wonderful, our guests loved it.', 'Professional from start to finish.', 'Exceeded every expectation!'],
            4 => ['Very good service, arrived slightly late.', 'Great quality, would book again.'],
            3 => ['Decent, but communication could be better.'],
            2 => ['Not what we were promised in the photos.'],
            1 => ['Did not show up on time and was rude to staff.'],
        ];

        for ($n = 1; $n <= 48; $n++) {
            $createdAt = Carbon::now()->subDays(mt_rand(0, 80))->setTime(mt_rand(8, 22), mt_rand(0, 59));
            $ageDays = (int) $createdAt->diffInDays(now());
            $customer = $customers->random();

            $roll = mt_rand(1, 100);
            $paymentStatus = $roll <= 84 ? 'paid' : ($roll <= 93 ? 'pending' : 'failed');
            if ($paymentStatus === 'pending' && $ageDays > 2) {
                $paymentStatus = 'failed';
            }

            $checkout = new Order([
                'order_reference' => 'FST-'.$createdAt->format('ymd').'-'.str_pad((string) $n, 4, '0', STR_PAD_LEFT),
                'customer_id' => $customer->id,
                'type' => Order::TYPE_CHECKOUT,
                'total_amount' => 0,
                'status' => $paymentStatus === 'paid' ? 'paid' : ($paymentStatus === 'pending' ? 'pending_payment' : 'failed'),
                'payment_status' => $paymentStatus,
                'paid_at' => $paymentStatus === 'paid' ? $createdAt->copy()->addMinutes(mt_rand(1, 10)) : null,
            ]);
            $checkout->created_at = $createdAt;
            $checkout->updated_at = $createdAt;
            $checkout->save();

            // 1-3 vendors per checkout, 1-2 services each.
            $byVendor = $services->groupBy('vendor_id')->random(mt_rand(1, 3));
            $grandTotal = 0;
            $v = 0;

            foreach ($byVendor as $vendorServices) {
                $v++;
                $vendorId = $vendorServices->first()->vendor_id;
                $stage = $this->stageFor($paymentStatus, $ageDays);

                $sub = new Order([
                    'order_reference' => $checkout->order_reference.'-V'.$v,
                    'parent_order_id' => $checkout->id,
                    'customer_id' => $customer->id,
                    'vendor_id' => $vendorId,
                    'type' => Order::TYPE_VENDOR,
                    'total_amount' => 0,
                    'status' => $stage,
                    'payment_status' => $paymentStatus,
                    'paid_at' => $checkout->paid_at,
                ]);
                $sub->created_at = $createdAt;
                $sub->updated_at = $createdAt;
                $sub->save();

                $subTotal = 0;
                foreach ($vendorServices->random(min($vendorServices->count(), mt_rand(1, 2))) as $service) {
                    $quantity = $service->price < 30 ? mt_rand(20, 150) : 1;
                    $lineTotal = round($service->price * $quantity, 2);
                    $item = new OrderItem([
                        'order_id' => $sub->id,
                        'service_id' => $service->id,
                        'service_name_snapshot' => $service->name,
                        'quantity' => $quantity,
                        'event_date' => $createdAt->copy()->addDays(mt_rand(7, 40))->toDateString(),
                        'unit_price_snapshot' => $service->price,
                        'total_price_snapshot' => $lineTotal,
                        'status' => in_array($stage, Order::FULFILLMENT_STAGES, true) ? $stage : 'paid',
                    ]);
                    $item->created_at = $createdAt;
                    $item->save();
                    $subTotal += $lineTotal;

                    if ($stage === 'completed' && mt_rand(1, 100) <= 65) {
                        $rating = [5, 5, 5, 4, 4, 4, 3, 2, 1][mt_rand(0, 8)];
                        $review = Review::create([
                            'order_item_id' => $item->id,
                            'customer_id' => $customer->id,
                            'service_id' => $service->id,
                            'rating' => $rating,
                            'comment' => $comments[$rating][array_rand($comments[$rating])],
                        ]);
                        if ($rating === 1 && mt_rand(0, 1)) {
                            $review->delete(); // an example of a hidden review
                        }
                    }
                }

                $sub->total_amount = $subTotal;
                $sub->save();
                $grandTotal += $subTotal;

                if ($paymentStatus === 'paid') {
                    $fee = $commission !== null ? min($commission, $subTotal) : 0;
                    if ($commission !== null) {
                        $this->transaction($sub->id, $vendorId, 'platform_commission', $fee, 'available', $createdAt);
                    }
                    $this->transaction($sub->id, $vendorId, 'vendor_earning', $subTotal - $fee, $stage === 'completed' ? 'available' : 'pending', $createdAt);
                }
            }

            $checkout->total_amount = $grandTotal;
            $checkout->save();

            if ($paymentStatus !== 'pending') {
                $payment = $this->transaction($checkout->id, null, 'customer_payment', $grandTotal, $paymentStatus === 'paid' ? 'paid' : 'failed', $createdAt);
                $payment->payment_method = $methods[array_rand($methods)];
                $payment->transaction_reference = 'PAY-'.strtoupper(substr(md5((string) $checkout->id), 0, 10));
                $payment->paid_at = $checkout->paid_at;
                $payment->save();
            }
        }

        // Vendor payouts: some already transferred, some still waiting.
        foreach ($vendors->where('vendor_approval_status', 'approved')->values() as $i => $vendor) {
            $available = FinancialTransaction::where('vendor_id', $vendor->id)->where('type', 'vendor_earning')->where('status', 'available')->sum('amount');
            if ($available <= 0) {
                continue;
            }
            $paidPart = round($available * 0.6, 2);
            $paid = $this->transaction(null, $vendor->id, 'vendor_payout', $paidPart, 'paid', Carbon::now()->subDays(mt_rand(5, 20)));
            $paid->payment_method = 'Bank transfer';
            $paid->transaction_reference = 'TRF-'.strtoupper(substr(md5('payout'.$vendor->id), 0, 10));
            $paid->paid_at = $paid->created_at->copy()->addDay();
            $paid->save();

            if ($i % 2 === 0) {
                $this->transaction(null, $vendor->id, 'vendor_payout', round($available - $paidPart, 2), 'pending', Carbon::now()->subDays(mt_rand(0, 3)));
            }
        }
    }

    /** Older paid orders are further along the fulfillment pipeline. */
    private function stageFor(string $paymentStatus, int $ageDays): string
    {
        if ($paymentStatus !== 'paid') {
            return $paymentStatus === 'pending' ? 'pending_payment' : 'failed';
        }
        if ($ageDays > 35) {
            return mt_rand(1, 10) <= 9 ? 'completed' : 'delivered';
        }
        if ($ageDays > 14) {
            return ['completed', 'completed', 'delivered', 'ready'][mt_rand(0, 3)];
        }

        return ['paid', 'paid', 'preparing', 'preparing', 'ready'][mt_rand(0, 4)];
    }

    private function transaction(?int $orderId, ?int $vendorId, string $type, float $amount, string $status, Carbon $at): FinancialTransaction
    {
        $transaction = new FinancialTransaction([
            'order_id' => $orderId,
            'vendor_id' => $type === 'customer_payment' ? null : $vendorId,
            'type' => $type,
            'amount' => round($amount, 2),
            'status' => $status,
        ]);
        $transaction->created_at = $at;
        $transaction->updated_at = $at;
        $transaction->save();

        return $transaction;
    }

    private function makeUser(string $name, string $email, ?string $phone, string $role, ?Carbon $createdAt = null, bool $active = true): User
    {
        $user = new User(['name' => $name, 'email' => $email, 'phone' => $phone, 'password' => self::DEV_PASSWORD]);
        $user->role = $role;
        $user->is_active = $active;
        $user->vendor_approval_status = $role === User::ROLE_VENDOR ? 'pending' : null;
        $user->created_at = $createdAt ?? Carbon::now()->subDays(mt_rand(30, 300));
        $user->save();

        return $user;
    }
}
