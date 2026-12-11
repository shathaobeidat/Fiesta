<?php

namespace Tests\Feature;

use App\Models\BlockedDate;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\EventType;
use App\Models\Order;
use App\Models\Package;
use App\Models\Service;
use App\Models\User;
use App\Services\Planner\PlannerAi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fakes\FakePlannerAi;
use Tests\Feature\Concerns\BooksServices;
use Tests\TestCase;

/**
 * AI Planner backend. Claude is replaced by FakePlannerAi; prices, times and availability
 * are real (same code as the bag and checkout). "Today" = Saturday 2027-01-02.
 */
class PlannerTest extends TestCase
{
    use BooksServices;
    use RefreshDatabase;

    private FakePlannerAi $ai;
    private User $customer;
    private Category $photo;
    private EventType $birthday;
    private array $sweets = [];
    private array $photos = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBooking();

        $this->ai = new FakePlannerAi;
        $this->app->instance(PlannerAi::class, $this->ai);

        $this->customer = $this->makeUser('customer');
        $this->birthday = EventType::create(['name' => 'Birthday', 'name_ar' => 'عيد ميلاد', 'slug' => 'birthday']);

        $this->photo = new Category(['name' => 'Photography', 'slug' => 'photography']);
        $this->photo->is_active = true;
        $this->photo->save();

        // Sweets (category from the trait): three cakes at different prices.
        foreach ([['Cake S', 40], ['Cake M', 60], ['Cake L', 90]] as [$name, $price]) {
            $this->sweets[] = $this->forBirthday($this->makeService(name: $name, price: $price));
        }

        // Photography from another provider (delivery fee 5).
        $photographer = $this->makeUser('vendor', ['business_name' => 'Lens', 'delivery_zones' => [['area' => 'Abdoun', 'area_ar' => 'عبدون', 'fee' => 5]]]);
        foreach ([['Photos A', 100], ['Photos B', 150]] as [$name, $price]) {
            $s = $this->makeService($photographer, $name, $price);
            $s->forceFill(['category_id' => $this->photo->id])->save();
            $this->photos[] = $this->forBirthday($s);
        }
    }

    protected function tearDown(): void
    {
        $this->tearDownBooking();
        parent::tearDown();
    }

    private function forBirthday(Service $service): Service
    {
        $service->eventTypes()->attach($this->birthday->id);

        return $service->fresh(['rule']);
    }

    private function filters(array $overrides = []): array
    {
        return array_merge([
            'event_type' => 'birthday',
            'guest_count' => 25,
            'budget' => 200,
            'event_date' => '2027-01-09', // Saturday
            'event_time' => '18:00',
            'delivery_area' => 'Abdoun',
            'event_address' => 'Abdoun, Street 5',
            'categories' => ['sweets', 'photography'],
            'requirements' => [['category' => 'sweets', 'details' => 'Vanilla, pastel pink']],
            'theme' => 'pastel pink',
        ], $overrides);
    }

    private function asCustomer()
    {
        return $this->actingAs($this->customer);
    }

    // ---- Analyze -------------------------------------------------------------

    public function test_planner_requires_a_customer_account(): void
    {
        $this->postJson('/api/planner/analyze', ['text' => 'A birthday for 20 guests'])->assertUnauthorized();
        $this->postJson('/api/planner/generate', ['filters' => $this->filters()])->assertUnauthorized();
        $this->postJson('/api/planner/cart', [])->assertUnauthorized();
    }

    public function test_analysis_keeps_only_supported_values_and_code_decides_what_is_missing(): void
    {
        $this->ai->analyzeAnswer = [
            'event_type' => 'birthday',
            'guest_count' => 25,
            'budget' => 300,
            'event_date' => '2026-01-01',            // in the past → dropped
            'event_time' => '7pm',                   // not HH:MM → dropped
            'delivery_area' => 'Mars',               // not a served area → dropped
            'event_address' => '<b>Street 5</b>',
            'categories' => ['sweets', 'spaceships'], // unknown category → dropped
            'requirements' => [['category' => 'sweets', 'details' => 'Vanilla'], ['category' => 'spaceships', 'details' => 'x']],
            'theme' => 'pastel',
            'questions' => [
                ['field' => 'event_date', 'question' => 'When is the party?'],
                ['field' => 'budget', 'question' => 'Not missing, must be ignored'],
            ],
        ];

        $data = $this->asCustomer()->postJson('/api/planner/analyze', ['text' => 'Pastel birthday for 25 guests, 300 JOD', 'lang' => 'en'])
            ->assertOk()->json('data');

        $this->assertSame('ai', $data['source']);
        $this->assertSame(['sweets'], $data['filters']['categories']);
        $this->assertSame([['category' => 'sweets', 'details' => 'Vanilla']], $data['filters']['requirements']);
        $this->assertSame('Street 5', $data['filters']['event_address']);
        $this->assertSame(['event_date', 'event_time', 'delivery_area'], $data['missing']);
        $this->assertSame('When is the party?', $data['questions'][0]['question']);
        $this->assertSame('At what time does it start?', $data['questions'][1]['question']); // code default
        $this->assertCount(3, $data['questions']);

        // The AI only ever sees the real lists.
        $context = $this->ai->calls[0][2];
        $this->assertSame(['Abdoun'], $context['areas']);
        $this->assertContains('birthday', $context['event_types']);
    }

    public function test_without_ai_the_text_reader_fills_what_is_clearly_written(): void
    {
        $text = 'عيد ميلاد لابنتي الساعة ٦ مساءً في عبدون، ٢٥ ضيف، الميزانية 200 دينار، بدنا كيكة ومصوّر، ألوان وردي';
        $data = $this->asCustomer()->postJson('/api/planner/analyze', ['text' => $text, 'lang' => 'ar'])->assertOk()->json('data');

        $this->assertSame('rules', $data['source']);
        $this->assertSame('birthday', $data['filters']['event_type']);
        $this->assertSame(25, $data['filters']['guest_count']);
        $this->assertEquals(200, $data['filters']['budget']);
        $this->assertSame('18:00', $data['filters']['event_time']);
        $this->assertSame('Abdoun', $data['filters']['delivery_area']);
        $this->assertEqualsCanonicalizing(['sweets', 'photography'], $data['filters']['categories']);
        $this->assertSame('وردي', $data['filters']['theme']);

        // Nothing invented: the date was not written, so it stays empty and is asked for.
        $this->assertNull($data['filters']['event_date']);
        $this->assertSame(['event_date'], $data['missing']);
        $this->assertSame('event_date', $data['questions'][0]['field']);
    }

    public function test_the_text_reader_supports_partial_english_descriptions(): void
    {
        $data = $this->asCustomer()->postJson('/api/planner/analyze', ['text' => 'Budget 450 JOD for about 30 guests', 'lang' => 'en'])->assertOk()->json('data');

        $this->assertSame(30, $data['filters']['guest_count']);
        $this->assertEquals(450, $data['filters']['budget']);
        $this->assertNull($data['filters']['event_type']);
        $this->assertSame([], $data['filters']['categories']);
        $this->assertContains('event_type', $data['missing']);
    }

    public function test_the_text_reader_finds_start_and_end_times(): void
    {
        $en = $this->asCustomer()->postJson('/api/planner/analyze', ['text' => 'A birthday for 20 guests from 6 to 10 pm', 'lang' => 'en'])->assertOk()->json('data.filters');
        $this->assertSame('18:00', $en['event_time']);
        $this->assertSame('22:00', $en['event_end_time']);

        $ar = $this->asCustomer()->postJson('/api/planner/analyze', ['text' => 'عيد ميلاد من الساعة 5 إلى 8 مساء', 'lang' => 'ar'])->assertOk()->json('data.filters');
        $this->assertSame('17:00', $ar['event_time']);
        $this->assertSame('20:00', $ar['event_end_time']);

        $single = $this->asCustomer()->postJson('/api/planner/analyze', ['text' => 'A birthday at 7pm for 20 guests', 'lang' => 'en'])->assertOk()->json('data.filters');
        $this->assertSame('19:00', $single['event_time']);
        $this->assertNull($single['event_end_time']);
    }

    // ---- Generate ------------------------------------------------------------

    public function test_ai_picks_services_but_the_code_prices_them_and_orders_the_levels(): void
    {
        [$cakeS, $cakeM, $cakeL] = $this->sweets;
        [$photoA, $photoB] = $this->photos;
        $this->ai->chooseAnswer = ['packages' => [
            // Deliberately out of order, with an invented id the code must ignore.
            ['level' => 'basic', 'services' => [['service_id' => $cakeL->id, 'quantity' => 1], ['service_id' => $photoB->id, 'quantity' => 1]], 'explanation' => 'Big cake and long photos.'],
            ['level' => 'medium', 'services' => [['service_id' => $cakeM->id, 'quantity' => 1], ['service_id' => 999999, 'quantity' => 1]], 'explanation' => 'Middle.'],
            ['level' => 'premium', 'services' => [['service_id' => $cakeS->id, 'quantity' => 1], ['service_id' => $photoA->id, 'quantity' => 1]], 'explanation' => 'Small cake.'],
        ]];

        $data = $this->asCustomer()->postJson('/api/planner/generate', ['filters' => $this->filters(), 'lang' => 'en'])->assertOk()->json('data');

        $this->assertSame('ai', $data['source']);
        $packages = $data['packages'];
        $this->assertSame(['basic', 'medium', 'premium'], array_column($packages, 'level'));

        // Real totals: cake + photos + delivery (3 for the cake provider, 5 for the photographer).
        $this->assertSame('148.000', $packages[0]['totals']['total']); // 40 + 100 + 8
        $this->assertSame('Small cake.', $packages[0]['explanation']);
        $this->assertSame('248.000', $packages[2]['totals']['total']); // 90 + 150 + 8
        $this->assertSame('over', $packages[2]['budget']['status']);
        $this->assertSame('48.000', $packages[2]['budget']['difference']);

        // The invented id was replaced by a real photography service (the rule choice for that level).
        $medium = array_column($packages[1]['items'], 'service_id');
        $this->assertContains($cakeM->id, $medium);
        $this->assertNotContains(999999, $medium);
        $this->assertCount(2, $medium);

        // Each service starts at the event time (18:00).
        $this->assertSame('18:00', $packages[0]['services'][0]['start_time']);

        // The AI saw only available candidates, with real prices.
        $candidates = $this->ai->calls[0][2];
        $this->assertCount(3, $candidates['sweets']);
        $this->assertSame('40.000', $candidates['sweets'][0]['total_jod_for_default_quantity']);
    }

    public function test_unavailable_services_are_never_offered(): void
    {
        $this->ai->chooseAnswer = null; // rules

        // A cake for another occasion only, a cake whose provider does not serve Abdoun, and a closed day.
        $notForBirthday = $this->makeService(name: 'Wedding cake', price: 10);
        $farProvider = $this->makeUser('vendor', ['delivery_zones' => [['area' => 'Zarqa', 'area_ar' => 'الزرقاء', 'fee' => 7]]]);
        $this->forBirthday($this->makeService($farProvider, 'Far cake', 5));

        $data = $this->asCustomer()->postJson('/api/planner/generate', ['filters' => $this->filters(['categories' => ['sweets']])])->assertOk()->json('data');
        $offered = collect($data['packages'])->flatMap(fn ($p) => array_column($p['items'], 'service_id'))->unique()->values()->all();
        $this->assertNotContains($notForBirthday->id, $offered);
        $this->assertEqualsCanonicalizing([$this->sweets[0]->id, $this->sweets[1]->id, $this->sweets[2]->id], $offered);

        // Every provider blocks Monday the 11th (one of them every month) → clear message, nothing generated.
        foreach (User::where('role', 'vendor')->pluck('id')->values() as $i => $vendorId) {
            BlockedDate::create(['vendor_id' => $vendorId, 'blocked_date' => '2027-01-11', 'repeat_monthly' => $i === 0]);
        }
        $this->asCustomer()->postJson('/api/planner/generate', ['filters' => $this->filters(['event_date' => '2027-01-11'])])
            ->assertUnprocessable()->assertJsonValidationErrors('categories');
    }

    public function test_without_ai_rules_build_cheapest_middle_and_most_expensive(): void
    {
        $data = $this->asCustomer()->postJson('/api/planner/generate', ['filters' => $this->filters(), 'lang' => 'en'])->assertOk()->json('data');

        $this->assertSame('rules', $data['source']);
        // Medium: middle cake (60) + the lower of the two photo options (100) + delivery 8.
        $this->assertSame(['148.000', '168.000', '248.000'], array_column(array_column($data['packages'], 'totals'), 'total'));
        $this->assertStringContainsString('Cake S', $data['packages'][0]['explanation']);
    }

    public function test_requirements_must_be_complete_and_supported(): void
    {
        $this->asCustomer()->postJson('/api/planner/generate', ['filters' => $this->filters(['delivery_area' => 'Mars'])])
            ->assertUnprocessable()->assertJsonValidationErrors('filters.delivery_area');
        $this->asCustomer()->postJson('/api/planner/generate', ['filters' => $this->filters(['event_date' => '2026-01-01'])])
            ->assertUnprocessable()->assertJsonValidationErrors('filters.event_date');
        $this->asCustomer()->postJson('/api/planner/generate', ['filters' => $this->filters(['categories' => []])])
            ->assertUnprocessable()->assertJsonValidationErrors('filters.categories');
        // The end time is optional, but when given it must come after the start.
        $this->asCustomer()->postJson('/api/planner/generate', ['filters' => $this->filters(['event_end_time' => '10:00'])])
            ->assertUnprocessable()->assertJsonValidationErrors('filters.event_end_time');
    }

    // ---- Customise -----------------------------------------------------------

    public function test_replacement_options_stay_in_the_same_category_and_adding_shows_all(): void
    {
        $data = $this->asCustomer()->postJson('/api/planner/services', [
            'filters' => $this->filters(), 'category' => 'sweets', 'exclude' => [$this->sweets[0]->id],
        ])->assertOk()->json('data');
        $this->assertSame([$this->sweets[1]->id, $this->sweets[2]->id], array_column(array_column($data, 'service'), 'id'));
        $this->assertSame(['sweets'], array_values(array_unique(array_column($data, 'category'))));

        $all = $this->asCustomer()->postJson('/api/planner/services', ['filters' => $this->filters()])->assertOk()->json('data');
        $this->assertEqualsCanonicalizing(['sweets', 'photography'], array_values(array_unique(array_column($all, 'category'))));
    }

    public function test_customised_package_is_repriced_by_the_backend(): void
    {
        $payload = [
            'filters' => $this->filters(),
            'level' => 'medium',
            'items' => [['service_id' => $this->sweets[2]->id, 'quantity' => 1], ['service_id' => $this->photos[0]->id]],
            'total' => '1.000', // ignored: prices never come from the browser
        ];

        $this->asCustomer()->postJson('/api/planner/quote', $payload)
            ->assertOk()
            ->assertJsonPath('data.totals.total', '198.000') // 90 + 100 + 3 + 5
            ->assertJsonPath('data.level', 'medium');

        $payload['items'][] = ['service_id' => $this->sweets[2]->id];
        $this->asCustomer()->postJson('/api/planner/quote', $payload)->assertUnprocessable()->assertJsonValidationErrors('items');
    }

    // ---- Bag -------------------------------------------------------------------

    public function test_customised_package_becomes_one_private_bag_line_and_can_be_paid(): void
    {
        $payload = [
            'filters' => $this->filters(),
            'level' => 'premium',
            'items' => [['service_id' => $this->sweets[1]->id], ['service_id' => $this->photos[1]->id]],
            'explanation' => '<script>x</script>A lovely set.',
            'prompt' => 'Pastel birthday for 25',
        ];

        // No address is needed here: the event location is pinned at Checkout.
        $this->asCustomer()->postJson('/api/planner/cart', array_replace_recursive($payload, ['filters' => ['event_address' => null]]))->assertCreated()->assertJsonPath('data.cart_count', 1);

        $package = Package::where('type', 'ai')->sole();
        $this->assertSame($this->customer->id, $package->customer_id);
        $this->assertSame('premium', $package->level);
        $this->assertSame('210.000', $package->price); // 60 + 150, delivery excluded
        $this->assertSame('xA lovely set.', $package->description);
        $this->assertSame('Pastel birthday for 25', $package->planner_details['prompt']);
        $this->assertSame(2, $package->items()->count());

        // One bag line with the services inside.
        $this->asCustomer()->getJson('/api/cart')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', 'package')
            ->assertJsonPath('data.0.package.type', 'ai')
            ->assertJsonCount(2, 'data.0.services')
            ->assertJsonPath('data.0.total', '218.000');

        // Another customer cannot use it.
        $other = $this->makeUser('customer');
        CartItem::create(['user_id' => $other->id, 'item_type' => 'package', 'package_id' => $package->id, 'event_date' => '2027-01-09', 'start_time' => '18:00:00', 'quantity' => 1, 'delivery_area' => 'Abdoun', 'event_address' => 'x']);
        $this->actingAs($other)->getJson('/api/cart')->assertJsonPath('data.0.available', false);

        // Checkout: one booking per service, no discount, normal commission.
        $group = $this->asCustomer()->postJson('/api/checkout', ['location' => ['lat' => 31.95, 'lng' => 35.91]])->assertCreated()->json('data.checkout_group');
        $this->payLatestSession();
        $orders = Order::with('item')->where('checkout_group', $group)->get();
        $this->assertCount(2, $orders);
        $this->assertSame([$package->id, $package->id], $orders->pluck('item.package_id')->all());
        $this->assertSame(['0.000', '0.000'], $orders->pluck('discount_amount')->all());
        $this->assertSame('6.000', $orders->firstWhere('vendor_id', $this->vendor->id)->commission_amount); // 10% of 60
    }

    // ---- Provider profile ------------------------------------------------------

    public function test_provider_profile_is_public_but_shows_no_private_data(): void
    {
        $this->vendor->forceFill(['phone' => '+962790000111', 'portfolio' => ['https://images.unsplash.com/photo-1']])->save();

        $this->getJson("/api/providers/{$this->vendor->id}")
            ->assertOk()
            ->assertJsonPath('data.name', 'Maison Lulu')
            ->assertJsonPath('data.portfolio.0', 'https://images.unsplash.com/photo-1')
            ->assertJsonCount(3, 'data.services')
            ->assertJsonMissingPath('data.email')
            ->assertJsonMissingPath('data.phone')
            ->assertJsonMissingPath('data.max_daily_bookings');

        $pending = $this->makeUser('vendor');
        $pending->forceFill(['vendor_approval_status' => 'pending'])->save();
        $this->getJson("/api/providers/{$pending->id}")->assertNotFound();
        $this->getJson("/api/providers/{$this->customer->id}")->assertNotFound();
    }
}
