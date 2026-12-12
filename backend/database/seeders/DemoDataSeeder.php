<?php

namespace Database\Seeders;

use App\Models\Service;
use App\Services\Booking\PricingService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * DEVELOPMENT / DEMO DATA ONLY (2026-12-12). Never run this on production.
 *
 *   php artisan db:seed --class=MarketplaceSeeder   (first: providers and services)
 *   php artisan db:seed --class=DemoDataSeeder
 *
 * Fills every screen of Fiesta with realistic activity around the marketplace catalogue:
 *  - 14 customers (one disabled by the admin), with favourites and items waiting in their bags;
 *  - provider applications: 3 pending, 2 rejected, and 1 approved provider the admin disabled;
 *  - 4 Fiesta packages (one per main occasion, 10% off, half of the discount carried by providers);
 *  - about 90 paid bookings between September 2026 and February 2027 in every status:
 *      delivered (earning available or already transferred), active, prepare, ready (some today),
 *      cancelled by the provider with the refund returned or still pending, and cancelled at
 *      payment because the time was taken meanwhile;
 *  - every booking has exactly the money records a real one gets (customer payment, Fiesta's
 *    commission, provider earning, refund, provider transfer), one paid checkout per payment,
 *    plus abandoned (expired) and failed payment pages;
 *  - reviews on most finished bookings, and blocked dates in the providers' calendars.
 *
 * Everything is marked as demo: booking references start with FST-DEMO-, transfer references with
 * DEMO-TRX-, customer and applicant e-mails end with @fiesta-demo.test. Their passwords are
 * generated once and written to storage/app/private/demo-accounts.txt (outside git).
 * Running it again adds nothing: bookings are created only when no FST-DEMO- booking exists yet.
 * The random choices use a fixed seed, so a fresh database always gets the same demo data.
 */
class DemoDataSeeder extends Seeder
{
    private const ACCOUNTS_FILE = 'demo-accounts.txt';
    private const TZ = 'Asia/Amman';

    private PricingService $pricing;
    private CarbonImmutable $now;
    private array $passwords = [];
    private int $ref = 0;
    private int $trx = 0;

    public function run(PricingService $pricing): void
    {
        $this->pricing = $pricing;
        $this->now = CarbonImmutable::now(self::TZ);
        mt_srand(20261212);

        if (! DB::table('services')->exists()) {
            $this->command?->error('Run MarketplaceSeeder first: there are no services yet.');

            return;
        }

        DB::transaction(function () {
            $customers = $this->customers();
            $this->applicants();
            $packages = $this->packages();

            if (DB::table('orders')->where('order_reference', 'like', 'FST-DEMO-%')->exists()) {
                $this->command?->warn('Demo bookings already exist — accounts updated, nothing else added.');
            } else {
                $this->bookings($customers, $packages);
                $this->abandonedCheckouts($customers);
                $this->favoritesAndBags($customers, $packages);
                $this->blockedDates();
            }
            $this->writeAccounts();
        });

        $count = fn ($t, $w = null) => $w ? DB::table($t)->where(...$w)->count() : DB::table($t)->count();
        $this->command?->info(sprintf(
            '%d customers, %d bookings (%d delivered, %d upcoming, %d cancelled), %d reviews, %d money records, %d packages.',
            $count('users', ['role', 'customer']), $count('orders'), $count('orders', ['status', 'delivered']),
            DB::table('orders')->whereIn('status', ['active', 'prepare', 'ready'])->count(), $count('orders', ['status', 'cancelled']),
            $count('reviews'), $count('financial_transactions'), $count('packages'),
        ));
        $this->command?->info('Demo accounts: storage/app/private/'.self::ACCOUNTS_FILE);
    }

    // ------------------------------------------------------------------ people

    private const CUSTOMERS = [
        ['Rawan Al-Khatib', 'rawan.alkhatib', '+962 79 611 2043'],
        ['Ahmad Haddad', 'ahmad.haddad', '+962 77 520 8831'],
        ['Dana Masri', 'dana.masri', '+962 78 904 1172'],
        ['Mohammad Al-Zoubi', 'mohammad.zoubi', '+962 79 330 6614'],
        ['Leen Abu Ghazaleh', 'leen.abughazaleh', '+962 77 181 5520'],
        ['Tamara Qasem', 'tamara.qasem', '+962 79 742 0098'],
        ['Yousef Al-Majali', 'yousef.majali', '+962 78 266 3471'],
        ['Hala Shami', 'hala.shami', '+962 79 058 7716'],
        ['Omar Nabulsi', 'omar.nabulsi', '+962 77 913 4402'],
        ['Noor Hijazi', 'noor.hijazi', '+962 79 404 2289'],
        ['Zaid Obeidat', 'zaid.obeidat', '+962 78 617 9053'],
        ['Farah Al-Tal', 'farah.altal', '+962 79 825 1167'],
        ['Kareem Sweis', 'kareem.sweis', '+962 77 349 6610'],
        ['Maya Dajani', 'maya.dajani', '+962 79 270 3394'], // disabled by the admin
    ];

    /** @return array<int, object> active customers */
    private function customers(): array
    {
        $rows = [];
        foreach (self::CUSTOMERS as $i => [$name, $handle, $phone]) {
            $email = "{$handle}@fiesta-demo.test";
            $joined = $this->now->subDays(150 - $i * 9)->setTime(10 + $i % 8, 15);
            $id = $this->account($email, [
                'name' => $name, 'phone' => $phone, 'role' => 'customer', 'vendor_approval_status' => null,
                'is_active' => $i !== 13, 'email_verified_at' => $joined,
            ], $joined, 'Customer'.($i === 13 ? ' (disabled by the admin)' : ''));
            if ($i !== 13) {
                $rows[] = (object) ['id' => $id, 'name' => $name, 'joined' => $joined];
            }
        }

        return $rows;
    }

    /** Provider applications in each review state (none of them has services). */
    private function applicants(): void
    {
        $list = [
            ['pending', 3, 'Mais Barakat', 'bloom.petal', '+962 79 188 0457', 'Bloom & Petal Flowers', 'بلوم آند بيتل للورود', 'Amman',
                'Fresh flower arrangements, bridal bouquets and table centrepieces from our shop in Um Uthaina.'],
            ['pending', 1, 'Fadi Kawar', 'albait.kitchen', '+962 77 640 9921', 'Al-Bait Home Kitchen', 'مطبخ البيت', 'Zarqa',
                'Home-cooked Jordanian dishes for family gatherings: maqluba, musakhan and stuffed vegetables.'],
            ['pending', 0, 'Reem Odeh', 'snap.moments', '+962 78 552 7140', 'Snap Moments', 'سناب مومنتس', 'Irbid',
                'Event photography and short reels for birthdays and graduations in Irbid and the north.'],
            ['rejected', 12, 'Samer Hamdan', 'party.wholesale', '+962 79 901 3386', 'Party Toys Wholesale', 'جملة ألعاب الحفلات', 'Amman',
                'Wholesale party toys and plastic decorations by the carton.'],
            ['rejected', 20, 'Lubna Saleh', 'quick.print', '+962 77 230 6618', 'Quick Print Express', null, 'Aqaba', null],
            ['approved', 60, 'Nadia Haddadin', 'lumiere.candles', '+962 79 377 2051', 'Lumière Candles', 'لوميير للشموع', 'Amman',
                'Hand-poured scented candles and candle favors. Account disabled by the admin while their business licence is renewed.'],
        ];
        foreach ($list as [$status, $daysAgo, $name, $handle, $phone, $business, $businessAr, $city, $description]) {
            $at = $this->now->subDays($daysAgo)->setTime(11, 40);
            $this->account("{$handle}@fiesta-demo.test", [
                'name' => $name, 'phone' => $phone, 'role' => 'vendor', 'vendor_approval_status' => $status,
                'is_active' => $status !== 'approved', // the approved one is the provider the admin disabled
                'business_name' => $business, 'business_name_ar' => $businessAr, 'business_city' => $city,
                'business_description' => $description, 'email_verified_at' => $at,
            ], $at, 'Provider application — '.($status === 'approved' ? 'approved, then disabled by the admin' : $status));
        }
    }

    private function account(string $email, array $fields, CarbonImmutable $at, string $label): int
    {
        $row = DB::table('users')->where('email', $email)->first();
        if ($row) {
            DB::table('users')->where('id', $row->id)->update($fields + ['deleted_at' => null, 'updated_at' => $at]);
            $this->passwords[$email] = [$label, null, $fields['name']];

            return $row->id;
        }
        $password = Str::password(12, symbols: false);
        $this->passwords[$email] = [$label, $password, $fields['name']];

        return DB::table('users')->insertGetId($fields + [
            'email' => $email, 'password' => Hash::make($password), 'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    // ------------------------------------------------------------------ packages

    private const PACKAGES = [
        ['birthday', 'Sweet Birthday Package', 'باكج عيد الميلاد الحلو',
            'Everything for a happy birthday at home: a fresh cream cake, a balloon garland, favor bags for the little guests and a photographer for two hours.',
            'كل ما تحتاجه لعيد ميلاد سعيد في البيت: كيكة بالكريمة الطازجة وقوس بالونات وأكياس توزيعات للضيوف الصغار ومصور لمدة ساعتين.',
            [['Classic Birthday Cake', 3], ['Organic Balloon Garland', 1], ['Birthday Party Favor Bags', 20], ['Kids’ Birthday Party Photography', 2]]],
        ['graduation', 'Graduation Celebration', 'احتفال التخرّج',
            'Celebrate the graduate: a graduation cap cake, a styled photo corner, a portrait session and a grazing table for 30 guests.',
            'احتفل بالخريج: كيكة قبعة التخرّج وركن تصوير منسق وجلسة تصوير وطاولة ضيافة لثلاثين ضيفاً.',
            [['Graduation Cap Cake', 3], ['Graduation Photo Corner', 1], ['Graduation Portrait Session', 2], ['Graduation Grazing Table', 30]]],
        ['engagement', 'Engagement Elegance', 'أناقة الخطوبة',
            'An elegant engagement: a floral stage, a two-tier cake, three hours of photography, invitations and Arabic coffee for your guests.',
            'خطوبة أنيقة: منصة ورود وكيكة بطبقتين وثلاث ساعات تصوير وبطاقات دعوة وقهوة عربية لضيوفك.',
            [['Floral Engagement Stage', 1], ['Two-Tier Engagement Cake', 1], ['Engagement Party Photography', 3], ['Engagement Invitation Suite', 60], ['Arabic Coffee & Dates Corner', 40]]],
        ['baby-shower', 'Baby Shower Bliss', 'فرحة استقبال المولود',
            'A soft pastel baby shower: the décor, a pastel cake, guest favors and a brunch buffet for 25.',
            'حفلة استقبال مولود بألوان الباستيل: الديكور وكيكة باستيل وتوزيعات للضيوف وبوفيه برانش لخمسة وعشرين ضيفاً.',
            [['Baby Shower Pastel Setup', 1], ['Baby Shower Pastel Cake', 3], ['Baby Shower Guest Favors', 30], ['Baby Shower Brunch Buffet', 25]]],
    ];

    /** @return array<string, array{id:int, items:array}> by event slug */
    private function packages(): array
    {
        $admin = DB::table('users')->where('role', 'admin')->value('id');
        $out = [];
        foreach (self::PACKAGES as [$event, $name, $nameAr, $desc, $descAr, $items]) {
            $resolved = [];
            foreach ($items as [$serviceName, $qty]) {
                $s = DB::table('services')->where('name', $serviceName)->first();
                $agreed = round((float) $s->price * 0.9, 2);
                $resolved[] = ['service' => $s, 'qty' => $qty, 'agreed' => $agreed];
            }
            $first = json_decode((string) $resolved[0]['service']->images, true)[0] ?? null;
            $values = [
                'type' => 'fiesta', 'created_by_user_id' => $admin, 'customer_id' => null, 'level' => null,
                'name_ar' => $nameAr, 'description' => $desc, 'description_ar' => $descAr, 'image_url' => $first,
                'event_type_id' => DB::table('event_types')->where('slug', $event)->value('id'),
                'price' => array_sum(array_map(fn ($r) => $r['agreed'] * $r['qty'], $resolved)),
                'is_active' => true, 'deleted_at' => null, 'updated_at' => $this->now,
            ];
            $id = DB::table('packages')->where('name', $name)->where('type', 'fiesta')->value('id');
            $id ? DB::table('packages')->where('id', $id)->update($values)
                : $id = DB::table('packages')->insertGetId($values + ['name' => $name, 'created_at' => $this->now->subDays(70)]);

            foreach ($resolved as $r) {
                DB::table('package_items')->updateOrInsert(
                    ['package_id' => $id, 'service_id' => $r['service']->id],
                    ['quantity' => $r['qty'], 'original_price' => $r['service']->price, 'agreed_price' => $r['agreed'],
                        'provider_discount_share' => 50, 'deleted_at' => null, 'created_at' => $this->now->subDays(70), 'updated_at' => $this->now],
                );
            }
            $out[$event] = ['id' => $id, 'items' => $resolved];
        }

        return $out;
    }

    // ------------------------------------------------------------------ bookings

    private const AREAS_ADDRESS = [
        'Abdoun' => 'Abdoun, Ali Nasouh Al-Taher St. 18, villa 2', 'Dabouq' => 'Dabouq, Al-Kindi St. 7, ground floor',
        'Khalda' => 'Khalda, Amer Bin Malek St. 40, apt 5', 'Sweifieh' => 'Sweifieh, Abdel Rahim Al-Waked St. 12, apt 9',
        'Shmeisani' => 'Shmeisani, Abdul Hameed Sharaf St. 61, apt 3', 'Jubeiha' => 'Jubeiha, Yajouz St. 25, second floor',
        'Tla’ Al-Ali' => 'Tla’ Al-Ali, Wasfi Al-Tal St. 230, apt 7', 'Marj Al-Hamam' => 'Marj Al-Hamam, Al-Bayader St. 14, villa',
        'Jabal Amman' => 'Jabal Amman, Rainbow St. 22, first floor', 'Jabal Al-Hussein' => 'Jabal Al-Hussein, Nablus St. 9, apt 4',
        'Salt' => 'Salt, Al-Maidan St. 5, family house', 'Zarqa' => 'Zarqa, New Zarqa, Al-Batrawi St. 11',
    ];

    private const NOTES = [
        null, null, null, 'Please call 30 minutes before arriving.', 'The building has no lift — third floor.',
        'Surprise party, please don’t call the birthday girl.', 'Nut-free please, one guest has an allergy.',
        'الرجاء الاتصال قبل الوصول بنصف ساعة.', 'Gate code 2580.', 'Please use the side entrance near the garden.',
    ];

    private const PROVIDER_REASONS = [
        'Our oven broke down and the replacement part arrives after your date. We’re very sorry.',
        'Our team is fully booked for a large event that day after a scheduling error on our side.',
        'نعتذر، المصور المسؤول عن الحجز مريض ولا يتوفر بديل في هذا التاريخ.',
        'The flowers for this design are not available from our supplier this week.',
    ];

    /**
     * Each scenario: [count, earliest day, latest day (relative to today), status].
     * Bookings paid together (same customer, date and place) share one checkout.
     */
    private function bookings(array $customers, array $packages): void
    {
        $services = Service::with('vendor')->get()->all();
        $scenarios = [
            [26, -88, -16, 'delivered_paid_out'],   // finished and the provider has been paid
            [14, -15, -1, 'delivered_available'],   // finished, transfer still to be made
            [2, -40, -5, 'cancelled_refunded_past'],
            [3, 0, 0, 'today'],                     // today: ready / prepare
            [4, 1, 3, 'soon'],                      // next days: prepare / ready
            [18, 4, 60, 'active'],                  // paid, waiting to be prepared
            [3, 5, 30, 'cancelled_refunded'],       // cancelled by the provider, refund returned
            [1, 6, 20, 'cancelled_refund_pending'], // Stripe refused the refund: still to be returned
            [1, 8, 25, 'cancelled_at_payment'],     // the time was taken while paying
        ];

        foreach ($scenarios as [$count, $from, $to, $kind]) {
            $made = 0;
            while ($made < $count) {
                $customer = $customers[mt_rand(0, count($customers) - 1)];
                $day = $this->now->startOfDay()->addDays(mt_rand($from, $to));
                $size = in_array($kind, ['delivered_paid_out', 'delivered_available', 'active'], true) ? mt_rand(1, 3) : 1;
                $size = min($size, $count - $made);
                $picked = $this->pickServices($services, $size, $day);
                $this->checkout($customer, $picked, $day, $kind);
                $made += count($picked);
            }
        }

        // Two package bookings: one finished (reviewed), one coming up.
        $this->packageCheckout($customers[0], $packages['birthday'], $this->now->startOfDay()->subDays(24), 'delivered_paid_out');
        $this->packageCheckout($customers[4], $packages['engagement'], $this->now->startOfDay()->addDays(21), 'active');
    }

    private function pickServices(array $services, int $size, CarbonImmutable $day): array
    {
        $picked = [];
        $vendors = [];
        while (count($picked) < $size) {
            $s = $services[mt_rand(0, count($services) - 1)];
            if (isset($vendors[$s->vendor_id])) {
                continue; // one booking per provider in a checkout keeps the demo easy to read
            }
            $vendors[$s->vendor_id] = true;
            $picked[] = $s;
        }

        return $picked;
    }

    private function checkout(object $customer, array $services, CarbonImmutable $day, string $kind): void
    {
        $area = $this->commonArea($services);
        $paidAt = $this->paidAt($services, $day, $customer);
        $group = (string) Str::uuid();
        $session = 'cs_test_demo_'.Str::lower(Str::random(24));
        $intent = 'pi_demo_'.Str::lower(Str::random(20));
        $plans = [];
        foreach ($services as $s) {
            $plans[] = $this->plan($s, $this->randomInput($s), $area, $day);
        }
        $this->saveCheckout($customer, $plans, $group, $session, $intent, $paidAt, $day, $kind);
    }

    private function packageCheckout(object $customer, array $package, CarbonImmutable $day, string $kind): void
    {
        $services = array_map(fn ($r) => Service::with('vendor')->find($r['service']->id), $package['items']);
        $area = $this->commonArea($services);
        $paidAt = $this->paidAt($services, $day, $customer);
        $plans = [];
        foreach ($package['items'] as $i => $r) {
            $s = $services[$i];
            $original = (float) $s->price;
            $discount = round(($original - $r['agreed']) * $r['qty'], 3);
            $plans[] = $this->plan($s, ['quantity' => $r['qty'], 'guest_count' => $r['qty'], 'options' => []] + $this->randomInput($s), $area, $day, [
                'package_id' => $package['id'], 'discount' => $discount, 'provider_discount' => round($discount * 0.5, 3),
            ]);
        }
        $this->saveCheckout($customer, $plans, (string) Str::uuid(), 'cs_test_demo_'.Str::lower(Str::random(24)), 'pi_demo_'.Str::lower(Str::random(20)), $paidAt, $day, $kind);
    }

    /** An area every provider of the checkout delivers to. */
    private function commonArea(array $services): string
    {
        $sets = array_map(fn ($s) => array_column($s->vendor->delivery_zones ?? [], 'area'), $services);
        $common = array_values(count($sets) === 1 ? $sets[0] : array_intersect(...$sets));

        return $common[mt_rand(0, count($common) - 1)] ?? $sets[0][0];
    }

    private function paidAt(array $services, CarbonImmutable $day, object $customer): CarbonImmutable
    {
        $notice = max(array_map(fn ($s) => (int) $s->advance_notice_days, $services));
        $paid = $day->subDays($notice + mt_rand(1, 12))->setTime(mt_rand(9, 22), mt_rand(0, 59));
        if ($paid->lt($customer->joined)) {
            $paid = $customer->joined->addHours(3);
        }

        return $paid->gt($this->now->subHours(2)) ? $this->now->subHours(mt_rand(3, 30)) : $paid;
    }

    private function randomInput(Service $s): array
    {
        $min = (int) $s->min_quantity;
        $max = (int) $s->max_quantity;
        $qty = match ($s->pricing_method) {
            'per_item' => min($max, $min + mt_rand(0, max(0, min($max - $min, $min * 2)))),
            'per_person' => min($max, max($min, 5 * mt_rand(intdiv($min + 4, 5), intdiv(min($max, 60), 5)))),
            'duration' => min($max, $min + mt_rand(0, 2)),
            default => 1,
        };
        $choices = [];
        foreach ($s->choice_groups ?? [] as $g) {
            $choices[$g['key']] = $g['options'][mt_rand(0, count($g['options']) - 1)]['key'];
        }
        $options = [];
        foreach ($s->options ?? [] as $o) {
            if (mt_rand(1, 100) <= 35) {
                $options[] = $o['key'];
            }
        }

        return ['quantity' => $qty, 'guest_count' => $qty, 'choices' => $choices, 'options' => $options];
    }

    /** Same plan the checkout builds (prices from the real pricing code). */
    private function plan(Service $s, array $input, string $area, CarbonImmutable $day, array $package = []): array
    {
        $q = $this->pricing->quote($s, $input + ['delivery_area' => $area]);
        $start = $s->pricing_method === 'duration'
            ? sprintf('%02d:00', mt_rand(12, 23 - (int) $q['units']))
            : ['11:00', '13:00', '15:00', '16:00', '17:00', '18:00', '19:00'][mt_rand(0, 6)];
        $end = $s->pricing_method === 'duration' ? sprintf('%02d:00', (int) $start + (int) $q['units']) : null;

        $subtotal = $package ? round((float) $s->price * $q['units'], 3) : (float) $q['subtotal'];
        $options = $package ? [] : array_merge($q['options'], array_map(fn ($c) => [
            'key' => $c['group'].':'.$c['key'], 'name' => $c['group_name'].': '.$c['name'],
            'name_ar' => ($c['group_name_ar'] ?? $c['group_name']).': '.($c['name_ar'] ?? $c['name']), 'price' => $c['price'],
        ], $q['choices'] ?? []));
        $discount = $package['discount'] ?? 0;
        $providerDiscount = $package['provider_discount'] ?? 0;
        $delivery = (float) $q['delivery_fee'];

        return [
            'reference' => sprintf('FST-DEMO-%04d', ++$this->ref),
            'vendor_id' => $s->vendor_id, 'service_id' => $s->id, 'package_id' => $package['package_id'] ?? null,
            'service_name' => $s->name, 'pricing_method' => $s->pricing_method, 'units' => (int) $q['units'],
            'guest_count' => $s->pricing_method === 'per_person' ? (int) $q['units'] : null,
            'event_date' => $day->toDateString(), 'start_time' => $start, 'end_time' => $end,
            'unit_price' => $q['unit_price'], 'base_amount' => $q['base_amount'], 'options' => $options,
            'subtotal' => $subtotal, 'discount_amount' => $discount, 'provider_discount_amount' => $providerDiscount,
            'delivery_fee' => $delivery, 'total' => round($subtotal - $discount + $delivery, 3),
            'commission_rate' => (float) config('fiesta.commission_rate'),
            'commission_amount' => max(0, round($subtotal * (float) config('fiesta.commission_rate') / 100, 3) - ($discount - $providerDiscount)),
            'delivery_area' => $q['delivery_area'], 'event_address' => self::AREAS_ADDRESS[$area] ?? "{$area}, Amman",
            'notes' => self::NOTES[mt_rand(0, count(self::NOTES) - 1)],
        ];
    }

    private function saveCheckout(object $customer, array $plans, string $group, string $session, string $intent, CarbonImmutable $paidAt, CarbonImmutable $day, string $kind): void
    {
        DB::table('checkout_attempts')->insert([
            'checkout_group' => $group, 'customer_id' => $customer->id, 'stripe_session_id' => $session,
            'status' => 'paid', 'amount' => array_sum(array_column($plans, 'total')), 'currency' => 'JOD',
            'cart_item_ids' => json_encode([]), 'bookings' => json_encode($plans, JSON_UNESCAPED_UNICODE),
            'expires_at' => $paidAt->addMinutes(30), 'paid_at' => $paidAt, 'created_at' => $paidAt->subMinutes(4), 'updated_at' => $paidAt,
        ]);

        foreach ($plans as $i => $plan) {
            $status = $this->statusFor($kind, $i);
            $this->saveBooking($customer, $plan, $group, $session, $intent, $paidAt, $day, $status, $kind);
        }
    }

    private function statusFor(string $kind, int $i): string
    {
        return match ($kind) {
            'delivered_paid_out', 'delivered_available' => 'delivered',
            'today' => $i === 0 && mt_rand(0, 2) ? 'ready' : ['ready', 'prepare'][mt_rand(0, 1)],
            'soon' => ['prepare', 'prepare', 'ready', 'active'][mt_rand(0, 3)],
            'active' => 'active',
            default => 'cancelled',
        };
    }

    private function saveBooking(object $customer, array $p, string $group, string $session, string $intent, CarbonImmutable $paidAt, CarbonImmutable $day, string $status, string $kind): void
    {
        $start = CarbonImmutable::parse($p['event_date'].' '.$p['start_time'], self::TZ);
        $end = $p['end_time'] ? CarbonImmutable::parse($p['event_date'].' '.$p['end_time'], self::TZ) : $start->addHours(3);
        $prepareAt = $this->between($paidAt, $start->subDay()->setTime(10, 0));
        $readyAt = $this->between($prepareAt, $start->subHours(2));
        $atPayment = $kind === 'cancelled_at_payment';
        $cancelledAt = match (true) {
            $atPayment => $paidAt,
            $status === 'cancelled' => $this->between($paidAt->addHours(5), min($start->subDay(), $this->now->subHours(1))),
            default => null,
        };

        $stamps = [
            'active_at' => $atPayment ? null : $paidAt,
            'prepare_at' => in_array($status, ['prepare', 'ready', 'delivered'], true) ? $prepareAt : null,
            'ready_at' => in_array($status, ['ready', 'delivered'], true) ? $readyAt : null,
            'delivered_at' => $status === 'delivered' ? $end : null,
        ];
        $refunded = in_array($kind, ['cancelled_refunded', 'cancelled_refunded_past', 'cancelled_at_payment'], true);
        $orderId = DB::table('orders')->insertGetId([
            'order_reference' => $p['reference'], 'checkout_group' => $group, 'customer_id' => $customer->id,
            'vendor_id' => $p['vendor_id'], 'event_address' => $p['event_address'], 'delivery_area' => $p['delivery_area'],
            'event_end_time' => null, 'location_lat' => null, 'location_lng' => null,
            'delivery_fee' => $p['delivery_fee'], 'notes' => $p['notes'], 'subtotal' => $p['subtotal'],
            'discount_amount' => $p['discount_amount'], 'provider_discount_amount' => $p['provider_discount_amount'],
            'total_amount' => $p['total'], 'commission_rate' => $p['commission_rate'], 'commission_amount' => $p['commission_amount'],
            'status' => $status, 'payment_status' => $refunded ? 'refunded' : 'paid', 'paid_at' => $paidAt,
            'cancelled_at' => $cancelledAt,
            'cancelled_by' => $status === 'cancelled' && ! $atPayment ? $p['vendor_id'] : null,
            'cancellation_reason' => match (true) {
                $atPayment => 'The time was booked by another customer before this payment completed.',
                $status === 'cancelled' => self::PROVIDER_REASONS[mt_rand(0, count(self::PROVIDER_REASONS) - 1)],
                default => null,
            },
            'created_at' => $paidAt, 'updated_at' => max(array_filter([$paidAt, $cancelledAt, ...array_values($stamps)])),
        ] + $stamps);

        $itemId = DB::table('order_items')->insertGetId([
            'order_id' => $orderId, 'service_id' => $p['service_id'], 'package_id' => $p['package_id'],
            'service_name_snapshot' => $p['service_name'], 'pricing_method_snapshot' => $p['pricing_method'],
            'quantity' => $p['units'], 'guest_count' => $p['guest_count'], 'event_date' => $p['event_date'],
            'start_time' => $p['start_time'].':00', 'end_time' => $p['end_time'] ? $p['end_time'].':00' : null,
            'unit_price_snapshot' => $p['unit_price'], 'total_price_snapshot' => $p['base_amount'],
            'options_snapshot' => json_encode($p['options'], JSON_UNESCAPED_UNICODE),
            'created_at' => $paidAt, 'updated_at' => $paidAt,
        ]);

        // Money records, exactly as the checkout, the lifecycle and cancellations write them.
        $this->money($orderId, null, 'customer_payment', $p['total'], 'paid', $paidAt, [
            'payment_method' => 'stripe', 'stripe_session_id' => $session, 'stripe_payment_intent_id' => $intent, 'paid_at' => $paidAt,
        ]);
        if (! $atPayment) {
            $earning = round($p['total'] - $p['commission_amount'], 3);
            $open = match ($status) {
                'delivered' => 'available',
                'cancelled' => 'failed',
                default => 'pending',
            };
            $failure = $status === 'cancelled' ? ['failure_reason' => 'Booking cancelled.'] : [];
            $later = $status === 'cancelled' ? $cancelledAt : ($status === 'delivered' ? $end : $paidAt);
            $this->money($orderId, $p['vendor_id'], 'platform_commission', $p['commission_amount'], $open, $paidAt, $failure, $later);
            $earningId = $this->money($orderId, $p['vendor_id'], 'vendor_earning', $earning, $open, $paidAt, $failure, $later);

            if ($kind === 'delivered_paid_out') {
                $paidOutAt = min($end->addDays(mt_rand(3, 8))->setTime(mt_rand(10, 15), 0), $this->now->subDay());
                DB::table('financial_transactions')->where('id', $earningId)->update(['status' => 'paid', 'paid_at' => $paidOutAt, 'updated_at' => $paidOutAt]);
                $this->money($orderId, $p['vendor_id'], 'vendor_payout', $earning, 'paid', $paidOutAt, [
                    'payment_method' => mt_rand(0, 2) ? 'Bank transfer' : 'CliQ', 'transaction_reference' => sprintf('DEMO-TRX-%04d', ++$this->trx), 'paid_at' => $paidOutAt,
                ]);
            }
        }
        if ($status === 'cancelled') {
            $pending = $kind === 'cancelled_refund_pending';
            $this->money($orderId, null, 'refund', $p['total'], $pending ? 'pending' : 'paid', $cancelledAt, [
                'payment_method' => 'stripe',
                'transaction_reference' => $pending ? null : 're_demo_'.Str::lower(Str::random(18)),
                'paid_at' => $pending ? null : $cancelledAt->addMinute(),
                'failure_reason' => $atPayment
                    ? 'The time was booked by another customer before this payment completed.'
                    : 'Booking cancelled by the provider.'.($pending ? ' Automatic refund failed; Fiesta must refund this amount manually.' : ''),
            ]);
        }

        if ($status === 'delivered' && mt_rand(1, 100) <= 78) {
            $this->review($itemId, $customer->id, $p, $end);
        } elseif ($status === 'cancelled' && $kind === 'cancelled_refunded_past') {
            $this->review($itemId, $customer->id, $p, $cancelledAt, cancelled: true);
        }
    }

    private function money(int $orderId, ?int $vendorId, string $type, float $amount, string $status, CarbonImmutable $at, array $extra = [], ?CarbonImmutable $updated = null): int
    {
        return DB::table('financial_transactions')->insertGetId($extra + [
            'order_id' => $orderId, 'vendor_id' => $vendorId, 'type' => $type, 'amount' => $amount, 'currency' => 'JOD',
            'status' => $status, 'created_at' => $at, 'updated_at' => $updated ?? $at,
        ]);
    }

    private function between(CarbonImmutable $a, CarbonImmutable $b): CarbonImmutable
    {
        return $b->lte($a) ? $a->addMinutes(30) : $a->addSeconds(mt_rand(0, (int) $a->diffInSeconds($b)));
    }

    // ------------------------------------------------------------------ reviews

    private const COMMENTS = [
        5 => [
            'Absolutely perfect — everyone asked who did it. Will book again!',
            'On time, beautifully done and so friendly. Highly recommended.',
            'Exceeded our expectations, the details were stunning.',
            'ممتاز جداً، الالتزام بالموعد والجودة رائعة. شكراً لكم!',
            'من أجمل الخدمات اللي جربناها، الكل سأل عنها.',
            'Fresh, delicious and exactly like the photos. Thank you!',
        ],
        4 => [
            'Very good overall, arrived 15 minutes late but the result was lovely.',
            'Great quality and nice team. Slightly pricey but worth it.',
            'جيد جداً، بس كان في تأخير بسيط بالتوصيل.',
            'Happy with it — would love a few more colour options next time.',
        ],
        3 => [
            'Good, but not quite what we discussed. They fixed part of it on the spot.',
            'مقبول، الجودة جيدة لكن التواصل كان بطيء.',
        ],
        2 => ['Late by an hour and the setup looked rushed. Disappointing for the price.'],
        1 => ['Not what we ordered and the team was hard to reach. Fiesta support helped with a solution.'],
    ];

    private function review(int $itemId, int $customerId, array $p, CarbonImmutable $after, bool $cancelled = false): void
    {
        $roll = mt_rand(1, 100);
        $rating = $cancelled ? 2 : ($roll <= 52 ? 5 : ($roll <= 82 ? 4 : ($roll <= 93 ? 3 : ($roll <= 98 ? 2 : 1))));
        $comment = $cancelled
            ? 'They cancelled a week before our party. The refund came back quickly, but we had to find someone else in a hurry.'
            : (mt_rand(1, 100) <= 85 ? self::COMMENTS[$rating][mt_rand(0, count(self::COMMENTS[$rating]) - 1)] : null);
        $at = min($after->addDays(mt_rand(1, 5))->setTime(mt_rand(9, 23), mt_rand(0, 59)), $this->now->subHours(1));
        DB::table('reviews')->insert([
            'order_item_id' => $itemId, 'customer_id' => $customerId, 'service_id' => $p['service_id'],
            'rating' => $rating, 'comment' => $comment, 'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    // ------------------------------------------------------------------ the rest

    /** Payment pages that never became bookings: abandoned (expired) and refused cards. */
    private function abandonedCheckouts(array $customers): void
    {
        $rows = [
            [2, 'expired', 'The payment page expired.', 3],
            [5, 'expired', 'The payment page expired.', 9],
            [8, 'failed', 'Your card was declined.', 1],
            [10, 'failed', 'The payment page could not be opened.', 15],
        ];
        foreach ($rows as [$c, $status, $reason, $daysAgo]) {
            $at = $this->now->subDays($daysAgo)->setTime(20, 10);
            $s = Service::with('vendor')->inRandomOrder()->first();
            $plan = $this->plan($s, $this->randomInput($s), $this->commonArea([$s]), $this->now->startOfDay()->addDays(14));
            $this->ref--; // not a booking: keep the FST-DEMO numbers continuous
            $plan['reference'] = 'FST-'.$at->format('ymd').'-'.Str::upper(Str::random(6));
            DB::table('checkout_attempts')->insert([
                'checkout_group' => (string) Str::uuid(), 'customer_id' => $customers[$c]->id,
                'stripe_session_id' => $status === 'expired' || $reason === 'Your card was declined.' ? 'cs_test_demo_'.Str::lower(Str::random(24)) : null,
                'status' => $status, 'amount' => $plan['total'], 'currency' => 'JOD', 'cart_item_ids' => json_encode([]),
                'bookings' => json_encode([$plan], JSON_UNESCAPED_UNICODE), 'failure_reason' => $reason,
                'expires_at' => $at->addMinutes(30), 'paid_at' => null, 'created_at' => $at, 'updated_at' => $at->addMinutes(31),
            ]);
        }
    }

    private function favoritesAndBags(array $customers, array $packages): void
    {
        $serviceIds = DB::table('services')->pluck('id')->all();
        $vendorIds = DB::table('users')->where('role', 'vendor')->where('vendor_approval_status', 'approved')->where('is_active', true)->pluck('id')->all();
        foreach ($customers as $i => $c) {
            $at = $c->joined->addDays(2);
            $favs = [];
            foreach ((array) array_rand(array_flip($serviceIds), mt_rand(2, 5)) as $sid) {
                $favs[] = ['service_id' => $sid, 'package_id' => null, 'vendor_id' => null];
            }
            if ($i % 3 === 0) {
                $favs[] = ['service_id' => null, 'package_id' => array_values($packages)[$i % 4]['id'], 'vendor_id' => null];
            }
            if ($i % 4 === 1) {
                $favs[] = ['service_id' => null, 'package_id' => null, 'vendor_id' => $vendorIds[$i % count($vendorIds)]];
            }
            foreach ($favs as $f) {
                DB::table('favorites')->insert($f + ['user_id' => $c->id, 'created_at' => $at, 'updated_at' => $at]);
            }
        }

        // Three customers left things in their bag.
        foreach ([1, 6, 11] as $n => $c) {
            $at = $this->now->subHours(5 + $n * 20);
            foreach (Service::inRandomOrder()->limit($n + 1)->get() as $s) {
                $input = $this->randomInput($s);
                DB::table('cart_items')->insert([
                    'user_id' => $customers[$c]->id, 'item_type' => 'service', 'service_id' => $s->id, 'package_id' => null,
                    'quantity' => $s->pricing_method === 'per_person' ? 1 : $input['quantity'],
                    'guest_count' => $s->pricing_method === 'per_person' ? $input['guest_count'] : null,
                    'event_date' => null, 'start_time' => null, 'delivery_area' => null, 'event_address' => null,
                    'options' => json_encode($input['options']), 'choices' => json_encode((object) $input['choices']),
                    'notes' => null, 'created_at' => $at, 'updated_at' => $at,
                ]);
            }
        }
        DB::table('cart_items')->insert([
            'user_id' => $customers[11]->id, 'item_type' => 'package', 'service_id' => null, 'package_id' => $packages['baby-shower']['id'],
            'quantity' => 1, 'guest_count' => null, 'event_date' => null, 'start_time' => null, 'delivery_area' => null,
            'event_address' => null, 'options' => null, 'choices' => null, 'notes' => null,
            'created_at' => $this->now->subHours(2), 'updated_at' => $this->now->subHours(2),
        ]);
    }

    /** Days off in the providers' calendars (whole provider or one service; one repeats monthly). */
    private function blockedDates(): void
    {
        $vendor = fn ($email) => DB::table('users')->where('email', $email)->value('id');
        $service = fn ($name) => DB::table('services')->where('name', $name)->value('id');
        $rows = [
            [$vendor('events@sufra-hospitality.test'), null, '2026-12-31', false, 'New Year’s Eve — private event'],
            [$vendor('hello@maison-sukkar.test'), null, '2027-01-01', false, 'New Year holiday'],
            [$vendor('book@nour-lens.test'), null, '2026-12-25', false, 'Team holiday'],
            [null, $service('Drone Aerial Event Coverage'), '2026-12-20', false, 'Drone in maintenance'],
            [$vendor('design@farah-decor.test'), null, '2027-01-05', true, 'Monthly stock-taking day'],
            [null, $service('Mansaf Feast for Family Gatherings'), $this->now->addDays(9)->toDateString(), false, 'Lamb supplier closed'],
        ];
        foreach ($rows as [$vid, $sid, $date, $monthly, $reason]) {
            DB::table('blocked_dates')->insert([
                'vendor_id' => $vid, 'service_id' => $sid, 'blocked_date' => $date, 'repeat_monthly' => $monthly,
                'reason' => $reason, 'created_at' => $this->now->subDays(10), 'updated_at' => $this->now->subDays(10),
            ]);
        }
    }

    private function writeAccounts(): void
    {
        $disk = Storage::disk('local');
        $known = [];
        if ($disk->exists(self::ACCOUNTS_FILE)) {
            preg_match_all('/^Email: (\S+)\s+Password: (\S+)/m', (string) $disk->get(self::ACCOUNTS_FILE), $m, PREG_SET_ORDER);
            foreach ($m as [, $email, $password]) {
                $known[$email] = $password;
            }
        }
        $lines = ['Fiesta — demo customer and applicant accounts (development only)', 'Generated by DemoDataSeeder. Do not commit or share.', str_repeat('=', 64), ''];
        foreach ($this->passwords as $email => [$label, $password, $name]) {
            $lines[] = "{$name} — {$label}";
            $lines[] = "Email: {$email}    Password: ".($password ?? $known[$email] ?? '(unchanged)');
            $lines[] = '';
        }
        $disk->put(self::ACCOUNTS_FILE, implode("\n", $lines));
    }
}
