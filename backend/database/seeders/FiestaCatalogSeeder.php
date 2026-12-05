<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\EventType;
use App\Models\Package;
use App\Models\PackageItem;
use App\Models\Service;
use App\Models\ServiceRule;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Fiesta starting catalog, approved by the project owner on 2026-12-02:
 * 6 categories, 6 event types, 12 providers (10 new + Bloom Atelier and Lens and Light), 18 services, 3 curated packages.
 *
 * Safe to run more than once (everything is matched and updated, never duplicated).
 * It creates no orders, payments or reviews: reviews only come from real completed bookings.
 *
 *   php artisan db:seed --class=FiestaCatalogSeeder
 *
 * Provider accounts use SEED_PROVIDER_PASSWORD from .env (a random password if it is not set).
 */
class FiestaCatalogSeeder extends Seeder
{
    private const IMG = 'https://images.unsplash.com/photo-';

    /** Package discount: 10% off genuine prices, provider carries 50% of it. */
    private const PACKAGE_DISCOUNT = 0.10;
    private const PROVIDER_DISCOUNT_SHARE = 50;

    public function run(): void
    {
        DB::transaction(function () {
            $categories = $this->seedCategories();
            $events = $this->seedEventTypes();
            $this->retireOldSampleData();
            $providers = $this->seedProviders();
            $services = $this->seedServices($providers, $categories, $events);
            $this->seedPortfolios($providers);
            $this->seedServiceDetails($services);
            $this->seedPackages($services, $events);
        });

        $this->command?->info('Fiesta catalog seeded: 6 categories, 6 event types, 12 providers, 18 services, 3 packages.');
    }

    // ---------------------------------------------------------------------
    // Categories & event types
    // ---------------------------------------------------------------------

    private function seedCategories(): array
    {
        $rows = [
            ['Sweets', 'حلويات', 'Celebration cakes, dessert boxes and sweet tables.', 'كيك المناسبات وبوكسات وطاولات الحلويات.', '1558326567-98ae2405596b'],
            ['Gifts', 'هدايا', 'Guest favors, hampers and personalised keepsakes.', 'توزيعات الضيوف وسلال الهدايا والتذكارات الخاصة.', '1513201099705-a9746e1e201f'],
            ['Printing', 'طباعة', 'Invitations, signage, stickers and labels.', 'بطاقات الدعوة واللوحات والستيكرات والليبلات.', '1632610992723-82d7c212f6d7'],
            ['Photography', 'تصوير', 'Photographers and photo booths for your celebration.', 'مصورون وفوتو بوث لمناسبتك.', '1611550287705-7ff8b459c8eb'],
            ['Catering', 'ضيافة', 'Buffets, canapés and hospitality for your guests.', 'بوفيهات وكانابيه وضيافة لضيوفك.', '1555244162-803834f70033'],
            ['Themes & Decoration', 'ثيمات وديكور', 'Party themes, floral styling, balloons and celebration set-ups.', 'ثيمات الحفلات وتنسيق الورود والبالونات وتجهيز ركن الاحتفال.', '1511795409834-ef04bbd61622'],
        ];

        $result = [];
        foreach ($rows as $i => [$name, $nameAr, $description, $descriptionAr, $image]) {
            // Matched by slug, so renaming a category (e.g. Decoration -> Themes & Decoration) updates it instead of duplicating it.
            $slug = $name === 'Themes & Decoration' ? 'decoration' : Str::slug($name);
            $category = Category::withTrashed()->firstOrNew(['slug' => $slug]);
            $category->fill([
                'name' => $name,
                'name_ar' => $nameAr,
                'slug' => $slug,
                'description' => $description,
                'description_ar' => $descriptionAr,
                'image_url' => self::IMG.$image,
                'sort_order' => $i + 1,
            ]);
            $category->is_active = true;
            $category->deleted_at = null;
            $category->save();
            $result[$slug] = $category;
        }

        return $result;
    }

    private function seedEventTypes(): array
    {
        // Fiesta targets small celebrations (15–60 guests); weddings are out of scope.
        $wedding = EventType::where('name', 'Wedding')->first();
        if ($wedding) {
            DB::table('service_event_types')->where('event_type_id', $wedding->id)->whereNull('deleted_at')->update(['deleted_at' => now()]);
            $wedding->delete();
        }

        $rows = [
            ['Birthday', 'عيد ميلاد', 'Birthday celebrations.', 'احتفالات أعياد الميلاد.'],
            ['Graduation', 'تخرّج', 'Graduation celebrations.', 'احتفالات التخرّج.'],
            ['Engagement', 'خطوبة', 'Engagement celebrations.', 'احتفالات الخطوبة.'],
            ['Katb Kitab', 'كتب كتاب', 'Katb Kitab ceremonies.', 'حفلات كتب الكتاب.'],
            ['Private Celebration', 'احتفال خاص', 'Other private celebrations and special occasions.', 'احتفالات خاصة ومناسبات مميزة أخرى.'],
            ['Baby Shower', 'استقبال المولود', 'Baby shower and new baby celebrations.', 'حفلات استقبال المولود.'],
        ];

        $result = [];
        foreach ($rows as [$name, $nameAr, $description, $descriptionAr]) {
            $event = EventType::withTrashed()->firstOrNew(['name' => $name]);
            $event->fill([
                'name_ar' => $nameAr,
                'slug' => Str::slug($name),
                'description' => $description,
                'description_ar' => $descriptionAr,
            ]);
            $event->is_active = true;
            $event->deleted_at = null;
            $event->save();
            $result[Str::slug($name)] = $event;
        }

        return $result;
    }

    /** Old sample packages and services with wedding/inconsistent prices are soft deleted (kept for history). */
    private function retireOldSampleData(): void
    {
        foreach (Package::whereIn('name', ['Wedding Essentials', 'Engagement Celebration'])->get() as $package) {
            $package->items()->delete();
            $package->delete();
        }

        $olive = User::where('email', 'olive.events@example.test')->first();
        if ($olive) {
            Service::where('vendor_id', $olive->id)->whereIn('name', ['Wedding Catering', 'Event Photography'])->get()->each->delete();
        }
    }

    // ---------------------------------------------------------------------
    // Providers
    // ---------------------------------------------------------------------

    private function seedProviders(): array
    {
        $password = env('SEED_PROVIDER_PASSWORD') ?: Str::random(32);

        $rows = [
            // key, email, owner, business, business_ar, description, description_ar, address
            ['sukkar', 'sukkar@example.test', 'Dana Khoury', 'Sukkar Patisserie', 'سكّر للحلويات', 'Made-to-order celebration cakes and dessert boxes.', 'كيك مناسبات وبوكسات حلويات حسب الطلب.', 'Al-Wakalat Street, Sweifieh'],
            ['lulu', 'maison.lulu@example.test', 'Lama Odeh', 'Maison Lulu', 'ميزون لولو', 'Styled dessert tables for intimate celebrations.', 'طاولات حلويات منسّقة للاحتفالات الصغيرة.', 'Abdoun Circle'],
            ['wrapped', 'wrapped@example.test', 'Hala Saadeh', 'Wrapped & Co.', 'رابد آند كو', 'Personalised guest favors and gift hampers.', 'توزيعات ضيوف بأسماء وسلال هدايا.', 'Mecca Street, Um Uthaina'],
            ['ribbon', 'little.ribbon@example.test', 'Yara Haddadin', 'Little Ribbon', 'ليتل ريبون', 'Engraved keepsakes made to remember the day.', 'تذكارات محفورة لتبقى ذكرى اليوم.', 'Khalda, Wasfi Al-Tal Street'],
            ['papermoon', 'paper.moon@example.test', 'Rasha Nimri', 'Paper Moon Studio', 'بيبر مون ستوديو', 'Invitations and event signage, designed and printed.', 'تصميم وطباعة بطاقات الدعوة ولوحات المناسبات.', 'Jabal Al-Weibdeh'],
            ['inkwell', 'inkwell@example.test', 'Faris Azar', 'Inkwell Print', 'إنكويل برنت', 'Custom stickers, labels and tags for every party.', 'ستيكرات وليبلات وتاغات مخصصة لكل حفلة.', 'Jubeiha, University Street'],
            ['lens', 'lens@example.test', 'Rami Haddad', 'Lens and Light', 'لنز آند لايت', 'Event photography and video.', 'تصوير فوتوغرافي وفيديو للمناسبات.', 'Mecca Street'],
            ['goldenhour', 'golden.hour@example.test', 'Tamara Bisharat', 'Golden Hour Studio', 'غولدن آور ستوديو', 'Natural-light photography packages and photo booths.', 'باكجات تصوير بإضاءة طبيعية وفوتو بوث.', 'Rainbow Street, Jabal Amman'],
            ['saj', 'saj.spoon@example.test', 'Khaled Majali', 'Saj & Spoon', 'صاج آند سبون', 'Home-style buffets and canapés for small gatherings.', 'بوفيهات بطابع بيتي وكانابيه للتجمعات الصغيرة.', 'Tla Al-Ali, Gardens Street'],
            ['qahwa', 'qahwa.house@example.test', 'Sami Tarawneh', 'Qahwa House', 'بيت القهوة', 'Arabic coffee and tea corners with a host.', 'ركن قهوة عربية وشاي مع مقدّم.', 'Al-Rabieh'],
            ['bloom', 'bloom@example.test', 'Salma Qudah', 'Bloom Atelier', 'بلوم أتيليه', 'Floral design and event decoration.', 'تنسيق ورود وديكور مناسبات.', 'Gardens Street'],
            ['velvet', 'velvet.vine@example.test', 'Noor Halaseh', 'Velvet & Vine', 'فيلفيت آند فاين', 'Backdrops and full celebration corner set-ups.', 'خلفيات وتجهيز كامل لركن الاحتفال.', 'Dabouq'],
        ];

        $zones = [
            ['area' => 'Abdoun', 'area_ar' => 'عبدون', 'fee' => 3.000],
            ['area' => 'Khalda', 'area_ar' => 'خلدا', 'fee' => 3.000],
            ['area' => 'Sweifieh', 'area_ar' => 'الصويفية', 'fee' => 2.500],
            ['area' => 'Jubeiha', 'area_ar' => 'الجبيهة', 'fee' => 3.500],
            ['area' => 'Zarqa', 'area_ar' => 'الزرقاء', 'fee' => 7.000],
        ];

        $result = [];
        foreach ($rows as [$key, $email, $owner, $business, $businessAr, $description, $descriptionAr, $address]) {
            $user = User::withTrashed()->firstOrNew(['email' => $email]);
            $isNew = ! $user->exists;

            $user->fill([
                'name' => $user->name ?: $owner,
                'business_name' => $business,
                'business_name_ar' => $businessAr,
                'business_description' => $description,
                'business_description_ar' => $descriptionAr,
                'business_address' => $address,
                'business_city' => 'Amman',
                'delivery_zones' => $zones,
            ]);

            // Starting provider-wide limits for the sample providers. Only filled when empty,
            // so re-running the seeder never overwrites limits the provider has set.
            $user->max_daily_bookings ??= 3;
            $user->max_weekly_bookings ??= 12;

            if ($isNew) {
                $user->password = Hash::make($password);
                $user->email_verified_at = now();
            }

            // Not mass-assignable on purpose: set explicitly here.
            $user->forceFill([
                'role' => User::ROLE_VENDOR,
                'vendor_approval_status' => 'approved',
                'is_active' => true,
                'deleted_at' => null,
            ])->save();

            $result[$key] = $user;
        }

        return $result;
    }

    // ---------------------------------------------------------------------
    // Services
    // ---------------------------------------------------------------------

    private function seedServices(array $p, array $c, array $e): array
    {
        $all = ['birthday', 'graduation', 'engagement', 'katb-kitab', 'private-celebration', 'baby-shower'];

        $services = [
            'cake' => [
                'vendor' => 'sukkar', 'category' => 'sweets', 'events' => $all,
                'name' => 'Custom Celebration Cake', 'name_ar' => 'كيكة احتفال حسب الطلب',
                'description' => 'A layered celebration cake designed around your theme, baked fresh the day before your event.',
                'description_ar' => 'كيكة طبقات مصممة حسب ثيم مناسبتك، تُخبز طازجة قبل المناسبة بيوم.',
                'price' => 18.000, 'pricing_method' => 'per_item', 'pricing_unit' => 'per kg', 'duration' => 30,
                'images' => ['1606983340126-99ab4feaa64a', '1558301211-0d8c8ddee6ec'],
                'options' => [['key' => 'fondant_design', 'name' => 'Fondant design', 'name_ar' => 'تصميم فوندان', 'price' => 15.000], ['key' => 'cake_topper', 'name' => 'Personalised topper', 'name_ar' => 'توبر بالاسم', 'price' => 5.000]],
                'inclusions' => [['en' => 'Theme consultation', 'ar' => 'استشارة لاختيار الثيم'], ['en' => 'Cake board and box', 'ar' => 'قاعدة وعلبة للكيكة']],
                'rule' => [2, 10, 3, 4, 18],
            ],
            'mini_desserts' => [
                'vendor' => 'sukkar', 'category' => 'sweets', 'events' => $all,
                'name' => 'Mini Dessert Box', 'name_ar' => 'بوكس حلويات صغيرة',
                'description' => 'Bite-sized tarts, cupcakes and pastries, boxed and ready to serve.',
                'description_ar' => 'تارت وكب كيك ومعجنات صغيرة، مغلفة وجاهزة للتقديم.',
                'price' => 1.250, 'pricing_method' => 'per_item', 'pricing_unit' => 'per piece', 'duration' => 30,
                'images' => ['1670819916757-e8d5935a6c65', '1530648672449-81f6c723e2f1'],
                'options' => [['key' => 'gift_box', 'name' => 'Gift box packaging', 'name_ar' => 'تغليف علب هدايا', 'price' => 6.000]],
                'inclusions' => [['en' => 'Assorted flavours', 'ar' => 'نكهات متنوعة'], ['en' => 'Serving trays', 'ar' => 'صواني تقديم']],
                'rule' => [24, 200, 2, 4, 20],
            ],
            'dessert_table' => [
                'vendor' => 'lulu', 'category' => 'sweets', 'events' => $all,
                'name' => 'Styled Dessert Table', 'name_ar' => 'طاولة حلويات كاملة',
                'description' => 'A complete dessert table styled in your colours, set up at your venue.',
                'description_ar' => 'طاولة حلويات كاملة بألوان مناسبتك، تُجهَّز في مكان الحفل.',
                'price' => 4.500, 'pricing_method' => 'per_person', 'pricing_unit' => 'per guest', 'duration' => 90,
                'images' => ['1765946026563-4f9db06eb328', '1508349307373-ab2edc239589'],
                'options' => [['key' => 'cake_centerpiece', 'name' => 'Centerpiece cake', 'name_ar' => 'كيكة رئيسية للطاولة', 'price' => 30.000]],
                'inclusions' => [['en' => 'Stands and table styling', 'ar' => 'استاندات وتنسيق الطاولة'], ['en' => 'Set-up and pick-up', 'ar' => 'التركيب والاستلام']],
                'rule' => [15, 60, 5, 2, 8],
            ],
            'guest_favors' => [
                'vendor' => 'wrapped', 'category' => 'gifts', 'events' => $all,
                'name' => 'Personalised Guest Favors', 'name_ar' => 'توزيعات ضيوف بالأسماء',
                'description' => 'Small favor bags with sweets and a name tag for every guest.',
                'description_ar' => 'أكياس توزيعات صغيرة فيها حلوى وبطاقة باسم كل ضيف.',
                'price' => 2.750, 'pricing_method' => 'per_item', 'pricing_unit' => 'per piece', 'duration' => 30,
                'images' => ['1765946025035-ee05aaad2250', '1683743238422-b470d3609b21'],
                'options' => [['key' => 'premium_wrap', 'name' => 'Premium satin ribbon', 'name_ar' => 'شريطة ساتان فاخرة', 'price' => 8.000]],
                'inclusions' => [['en' => 'Name tag per favor', 'ar' => 'بطاقة اسم لكل توزيعة'], ['en' => 'Colour-matched wrapping', 'ar' => 'تغليف بألوان المناسبة']],
                'rule' => [15, 120, 4, 3, 12],
            ],
            'gift_hamper' => [
                'vendor' => 'wrapped', 'category' => 'gifts', 'events' => $all,
                'name' => 'Luxury Gift Hamper', 'name_ar' => 'سلة هدايا فاخرة',
                'description' => 'A hand-arranged hamper with flowers, sweets and small treats.',
                'description_ar' => 'سلة منسقة يدوياً فيها ورود وحلويات وهدايا صغيرة.',
                'price' => 45.000, 'pricing_method' => 'fixed', 'pricing_unit' => 'per hamper', 'duration' => 30,
                'images' => ['1508899203029-1c9eb493c9bd', '1588821323157-9fc67e64659c'],
                'options' => [['key' => 'greeting_card', 'name' => 'Handwritten card', 'name_ar' => 'بطاقة بخط اليد', 'price' => 3.000]],
                'inclusions' => [['en' => 'Fresh flowers', 'ar' => 'ورود طبيعية'], ['en' => 'Delivery-ready basket', 'ar' => 'سلة جاهزة للتوصيل']],
                'rule' => [1, 5, 2, 4, 15],
            ],
            'keepsake_box' => [
                'vendor' => 'ribbon', 'category' => 'gifts', 'events' => $all,
                'name' => 'Engraved Keepsake Box', 'name_ar' => 'صندوق ذكرى محفور',
                'description' => 'A wooden keepsake box engraved with names and the date of your celebration.',
                'description_ar' => 'صندوق خشبي محفور عليه الأسماء وتاريخ المناسبة.',
                'price' => 12.000, 'pricing_method' => 'per_item', 'pricing_unit' => 'per box', 'duration' => 30,
                'images' => ['1549315393-aeac60e09d29', '1607437817193-3b3b029b5b75'],
                'options' => [['key' => 'velvet_lining', 'name' => 'Velvet lining', 'name_ar' => 'بطانة مخمل', 'price' => 4.000]],
                'inclusions' => [['en' => 'Custom engraving', 'ar' => 'حفر حسب الطلب'], ['en' => 'Gift wrapping', 'ar' => 'تغليف هدية']],
                'rule' => [1, 30, 5, 3, 10],
            ],
            'invitations' => [
                'vendor' => 'papermoon', 'category' => 'printing', 'events' => $all,
                'name' => 'Printed Invitation Cards', 'name_ar' => 'بطاقات دعوة مطبوعة',
                'description' => 'Invitation cards designed for your occasion and printed on premium paper.',
                'description_ar' => 'بطاقات دعوة مصممة لمناسبتك ومطبوعة على ورق فاخر.',
                'price' => 0.850, 'pricing_method' => 'per_item', 'pricing_unit' => 'per card', 'duration' => 30,
                'images' => ['1738898179451-b5fc497f9f8e', '1732649124686-3bab54f79aa3'],
                'options' => [['key' => 'envelopes', 'name' => 'Matching envelopes', 'name_ar' => 'أظرف مطابقة', 'price' => 10.000], ['key' => 'gold_foil', 'name' => 'Gold foil finish', 'name_ar' => 'طباعة ذهبية', 'price' => 15.000]],
                'inclusions' => [['en' => 'Two design revisions', 'ar' => 'تعديلين على التصميم'], ['en' => 'Arabic and English text', 'ar' => 'نص عربي وإنجليزي']],
                'rule' => [20, 200, 5, 4, 15],
            ],
            'welcome_sign' => [
                'vendor' => 'papermoon', 'category' => 'printing', 'events' => $all,
                'name' => 'Welcome Sign', 'name_ar' => 'لوحة ترحيب',
                'description' => 'A large printed welcome sign on a stand, matching your invitation design.',
                'description_ar' => 'لوحة ترحيب كبيرة على ستاند، بنفس تصميم الدعوة.',
                'price' => 35.000, 'pricing_method' => 'fixed', 'pricing_unit' => 'per sign', 'duration' => 30,
                'images' => ['1600577916048-804c9191e36c'],
                'options' => [['key' => 'easel', 'name' => 'Wooden easel', 'name_ar' => 'ستاند خشبي', 'price' => 10.000]],
                'inclusions' => [['en' => 'Custom design', 'ar' => 'تصميم خاص'], ['en' => 'Foam board print', 'ar' => 'طباعة على فوم بورد']],
                'rule' => [1, 3, 3, 4, 15],
            ],
            'stickers' => [
                'vendor' => 'inkwell', 'category' => 'printing', 'events' => $all,
                'name' => 'Party Stickers & Labels', 'name_ar' => 'ستيكرات وليبلات للحفلة',
                'description' => 'Custom stickers, tags and labels for favors, boxes and bottles.',
                'description_ar' => 'ستيكرات وتاغات وليبلات مخصصة للتوزيعات والعلب والقناني.',
                'price' => 0.250, 'pricing_method' => 'per_item', 'pricing_unit' => 'per sticker', 'duration' => 30,
                'images' => ['1571907483086-3c0ea40cc16d', '1571907483091-fbe746bee132'],
                'options' => [['key' => 'die_cut', 'name' => 'Custom die-cut shape', 'name_ar' => 'قص بشكل خاص', 'price' => 7.000]],
                'inclusions' => [['en' => 'Name and date design', 'ar' => 'تصميم بالاسم والتاريخ'], ['en' => 'Matte or gloss finish', 'ar' => 'لمسة مطفية أو لامعة']],
                'rule' => [50, 500, 3, 5, 20],
            ],
            'photo_coverage' => [
                'vendor' => 'lens', 'category' => 'photography', 'events' => $all, 'legacy' => ['Engagement Photography'],
                'name' => 'Event Photography Coverage', 'name_ar' => 'تغطية تصوير المناسبة',
                'description' => 'A professional photographer covering your celebration, billed by the hour.',
                'description_ar' => 'مصور محترف يغطي مناسبتك، والسعر بالساعة.',
                'price' => 75.000, 'pricing_method' => 'duration', 'pricing_unit' => 'per hour', 'duration' => 60,
                'images' => ['1563404203912-0b424db17de6', '1570459061335-c3acc6926ab7'],
                'options' => [['key' => 'printed_album', 'name' => 'Printed photo album', 'name_ar' => 'ألبوم صور مطبوع', 'price' => 40.000], ['key' => 'extra_edits', 'name' => '50 extra edited photos', 'name_ar' => '50 صورة معدلة إضافية', 'price' => 25.000]],
                'inclusions' => [['en' => 'Edited photos within 7 days', 'ar' => 'صور معدلة خلال 7 أيام'], ['en' => 'Online gallery', 'ar' => 'معرض صور أونلاين']],
                'rule' => [2, 6, 3, 2, 8],
            ],
            'photo_package' => [
                'vendor' => 'goldenhour', 'category' => 'photography', 'events' => $all,
                'name' => 'Celebration Photo Package', 'name_ar' => 'باكج تصوير المناسبة',
                'description' => 'Three hours of coverage with 150 edited photos in natural, warm tones.',
                'description_ar' => 'ثلاث ساعات تغطية مع 150 صورة معدلة بألوان دافئة وطبيعية.',
                'price' => 250.000, 'pricing_method' => 'package', 'pricing_unit' => 'per package', 'duration' => 180,
                'images' => ['1508657794088-375f2f60c581'],
                'options' => [['key' => 'short_video', 'name' => 'One-minute highlight video', 'name_ar' => 'فيديو ملخص دقيقة', 'price' => 60.000]],
                'inclusions' => [['en' => '3 hours of coverage', 'ar' => '3 ساعات تغطية'], ['en' => '150 edited photos', 'ar' => '150 صورة معدلة']],
                'rule' => [1, 1, 5, 1, 5],
            ],
            'photo_booth' => [
                'vendor' => 'goldenhour', 'category' => 'photography', 'events' => $all,
                'name' => 'Photo Booth', 'name_ar' => 'فوتو بوث',
                'description' => 'A photo booth with props and instant prints for your guests.',
                'description_ar' => 'فوتو بوث مع إكسسوارات وطباعة فورية لضيوفك.',
                'price' => 60.000, 'pricing_method' => 'duration', 'pricing_unit' => 'per hour', 'duration' => 60,
                'images' => ['1746587224861-521244472226', '1778641603107-850c6a5f66c0'],
                'options' => [['key' => 'custom_frame', 'name' => 'Custom print frame', 'name_ar' => 'إطار طباعة مخصص', 'price' => 15.000]],
                'inclusions' => [['en' => 'Unlimited instant prints', 'ar' => 'طباعة فورية غير محدودة'], ['en' => 'Props and attendant', 'ar' => 'إكسسوارات ومشرف']],
                'rule' => [2, 5, 4, 1, 5],
            ],
            'buffet' => [
                'vendor' => 'saj', 'category' => 'catering', 'events' => $all,
                'name' => 'Celebration Buffet', 'name_ar' => 'بوفيه مناسبات',
                'description' => 'A home-style buffet of mains, salads and bread, served hot at your venue.',
                'description_ar' => 'بوفيه بطابع بيتي من أطباق رئيسية وسلطات وخبز، يُقدَّم ساخناً في مكان الحفل.',
                'price' => 9.500, 'pricing_method' => 'per_person', 'pricing_unit' => 'per guest', 'duration' => 120,
                'images' => ['1696940823960-ee5242bddc47', '1576842546422-60562b9242ae'],
                'options' => [['key' => 'dessert_station', 'name' => 'Dessert station', 'name_ar' => 'ركن حلويات', 'price' => 40.000], ['key' => 'waiter', 'name' => 'Serving staff', 'name_ar' => 'طاقم تقديم', 'price' => 35.000]],
                'inclusions' => [['en' => 'Chafing dishes and set-up', 'ar' => 'سخانات وتجهيز'], ['en' => 'Disposable tableware', 'ar' => 'أدوات مائدة']],
                'rule' => [15, 60, 4, 2, 8],
            ],
            'canapes' => [
                'vendor' => 'saj', 'category' => 'catering', 'events' => $all,
                'name' => 'Canapés & Light Bites', 'name_ar' => 'كانابيه وضيافة خفيفة',
                'description' => 'Assorted canapés and finger food for a standing reception.',
                'description_ar' => 'تشكيلة كانابيه ومقبلات صغيرة لاستقبال الضيوف.',
                'price' => 6.000, 'pricing_method' => 'per_person', 'pricing_unit' => 'per guest', 'duration' => 90,
                'images' => ['1771154136172-0633db70b7dc', '1650847897525-64244fc9f8df'],
                'options' => [['key' => 'fresh_juice', 'name' => 'Fresh juice bar', 'name_ar' => 'ركن عصائر طازجة', 'price' => 30.000]],
                'inclusions' => [['en' => '6 pieces per guest', 'ar' => '6 قطع لكل ضيف'], ['en' => 'Serving platters', 'ar' => 'صواني تقديم']],
                'rule' => [15, 60, 3, 3, 10],
            ],
            'coffee_corner' => [
                'vendor' => 'qahwa', 'category' => 'catering', 'events' => $all,
                'name' => 'Arabic Coffee & Tea Corner', 'name_ar' => 'ركن قهوة عربية وشاي',
                'description' => 'A traditional coffee and tea corner with a host serving your guests.',
                'description_ar' => 'ركن قهوة عربية وشاي تقليدي مع مقدّم يخدم ضيوفك.',
                'price' => 40.000, 'pricing_method' => 'duration', 'pricing_unit' => 'per hour', 'duration' => 60,
                'images' => ['1774529233247-d3f34ed11994', '1604924434662-4127d9fa3070'],
                'options' => [['key' => 'dates_platter', 'name' => 'Dates platter', 'name_ar' => 'صينية تمر', 'price' => 12.000]],
                'inclusions' => [['en' => 'Host in traditional dress', 'ar' => 'مقدّم بلباس تقليدي'], ['en' => 'Cups and serving set', 'ar' => 'فناجين وأدوات تقديم']],
                'rule' => [2, 5, 2, 3, 12],
            ],
            'floral' => [
                'vendor' => 'bloom', 'category' => 'decoration', 'events' => $all, 'legacy' => ['Floral Event Styling'],
                'name' => 'Floral Table Styling', 'name_ar' => 'تنسيق ورود للطاولات',
                'description' => 'Fresh floral centerpieces and table styling for your celebration.',
                'description_ar' => 'تنسيق ورود طبيعية وسنترات للطاولات في مناسبتك.',
                'price' => 180.000, 'pricing_method' => 'fixed', 'pricing_unit' => 'per event', 'duration' => 120,
                'images' => ['1690974549891-54c691419401', '1569387006778-d468606c407b'],
                'options' => [['key' => 'entrance_arrangement', 'name' => 'Entrance arrangement', 'name_ar' => 'تنسيق للمدخل', 'price' => 60.000]],
                'inclusions' => [['en' => 'Up to 6 centerpieces', 'ar' => 'حتى 6 سنترات'], ['en' => 'Set-up and pick-up', 'ar' => 'التركيب والاستلام']],
                'rule' => [1, 1, 5, 2, 6],
            ],
            'balloon_arch' => [
                'vendor' => 'bloom', 'category' => 'decoration', 'events' => $all,
                'name' => 'Balloon Arch', 'name_ar' => 'قوس بالونات',
                'description' => 'An organic balloon arch in your colour palette, installed at your venue.',
                'description_ar' => 'قوس بالونات بألوان مناسبتك، يُركَّب في مكان الحفل.',
                'price' => 95.000, 'pricing_method' => 'fixed', 'pricing_unit' => 'per arch', 'duration' => 90,
                'images' => ['1560128411-79892dd93bf8', '1602328790041-ee36d98e677c'],
                'options' => [['key' => 'name_banner', 'name' => 'Name banner', 'name_ar' => 'بانر بالاسم', 'price' => 20.000]],
                'inclusions' => [['en' => 'Up to 3 colours', 'ar' => 'حتى 3 ألوان'], ['en' => 'Installation', 'ar' => 'التركيب']],
                'rule' => [1, 2, 3, 3, 10],
            ],
            'backdrop' => [
                'vendor' => 'velvet', 'category' => 'decoration', 'events' => $all,
                'name' => 'Backdrop & Celebration Corner', 'name_ar' => 'خلفية وتجهيز ركن الاحتفال',
                'description' => 'A styled backdrop with lighting, florals and seating for photos and the main moment.',
                'description_ar' => 'خلفية منسقة مع إضاءة وورود وجلسة للصور واللحظة الرئيسية.',
                'price' => 220.000, 'pricing_method' => 'fixed', 'pricing_unit' => 'per event', 'duration' => 150,
                'images' => ['1758810743028-6b8e150ec98f', '1653821355736-0c2598d0a63e'],
                'options' => [['key' => 'neon_sign', 'name' => 'Custom neon sign', 'name_ar' => 'لافتة نيون بالاسم', 'price' => 45.000]],
                'inclusions' => [['en' => 'Backdrop and lighting', 'ar' => 'خلفية وإضاءة'], ['en' => 'Set-up and pick-up', 'ar' => 'التركيب والاستلام']],
                'rule' => [1, 1, 5, 2, 6],
            ],
        ];

        $result = [];
        foreach ($services as $key => $s) {
            $vendor = $p[$s['vendor']];

            $service = Service::withTrashed()
                ->where('vendor_id', $vendor->id)
                ->whereIn('name', array_merge([$s['name']], $s['legacy'] ?? []))
                ->first() ?? new Service(['vendor_id' => $vendor->id]);

            $service->fill([
                'vendor_id' => $vendor->id,
                'category_id' => $c[$s['category']]->id,
                'name' => $s['name'],
                'name_ar' => $s['name_ar'],
                'description' => $s['description'],
                'description_ar' => $s['description_ar'],
                'price' => $s['price'],
                'pricing_method' => $s['pricing_method'],
                'pricing_unit' => $s['pricing_unit'],
                'duration_minutes' => $s['duration'],
                'images' => array_map(fn ($id) => self::IMG.$id, $s['images']),
                'options' => $s['options'],
                'inclusions' => $s['inclusions'],
            ]);
            $service->is_active = true;
            $service->deleted_at = null;
            $service->save();

            [$min, $max, $notice, $daily, $weekly] = $s['rule'];
            $rule = ServiceRule::withTrashed()->firstOrNew(['service_id' => $service->id]);
            $rule->fill([
                'min_quantity' => $min,
                'max_quantity' => $max,
                'advance_notice_days' => $notice,
                'daily_limit' => $daily,
                'weekly_limit' => $weekly,
                'weekly_slots' => $this->standardSlots(),
            ]);
            $rule->deleted_at = null;
            $rule->save();

            $this->linkEventTypes($service, array_map(fn ($slug) => $e[$slug]->id, $s['events']));

            $result[$key] = $service;
        }

        return $result;
    }

    /** Saturday to Thursday: a morning and an evening slot, two bookings each. Friday is closed. */
    private function standardSlots(): array
    {
        $slots = [];
        foreach (['sat', 'sun', 'mon', 'tue', 'wed', 'thu'] as $day) {
            $slots[] = ['day' => $day, 'start' => '10:00', 'end' => '14:00', 'capacity' => 2];
            $slots[] = ['day' => $day, 'start' => '16:00', 'end' => '20:00', 'capacity' => 2];
        }

        return $slots;
    }

    /** The pivot has soft deletes and a unique (service_id, event_type_id), so rows are restored, not re-inserted. */
    private function linkEventTypes(Service $service, array $eventTypeIds): void
    {
        foreach ($eventTypeIds as $eventTypeId) {
            DB::table('service_event_types')->updateOrInsert(
                ['service_id' => $service->id, 'event_type_id' => $eventTypeId],
                ['deleted_at' => null, 'updated_at' => now(), 'created_at' => now()]
            );
        }

        DB::table('service_event_types')
            ->where('service_id', $service->id)
            ->whereNotIn('event_type_id', $eventTypeIds)
            ->whereNull('deleted_at')
            ->update(['deleted_at' => now()]);
    }

    // ---------------------------------------------------------------------
    // Curated packages
    // ---------------------------------------------------------------------

    /**
     * Specifications and customer choices for the sample services (details page, approved 2026-12-04).
     * Only filled when empty, so re-running the seeder never overwrites what a provider has set.
     * Keys per category: config/fiesta_services.php.
     */
    private function seedServiceDetails(array $services): void
    {
        $t = fn (string $en, string $ar) => ['en' => $en, 'ar' => $ar];
        $opt = fn (string $key, string $en, string $ar, float $price = 0) => ['key' => $key, 'name' => $en, 'name_ar' => $ar, 'price' => $price];
        $group = fn (string $key, string $en, string $ar, array $options, bool $required = true) => ['key' => $key, 'name' => $en, 'name_ar' => $ar, 'required' => $required, 'options' => $options];

        $flavor = $group('flavor', 'Flavour', 'النكهة', [
            $opt('vanilla', 'Vanilla', 'فانيلا'), $opt('chocolate', 'Chocolate', 'شوكولاتة'),
            $opt('red_velvet', 'Red velvet', 'ريد فيلفت', 2), $opt('pistachio', 'Pistachio', 'فستق حلبي', 3),
        ]);
        $palette = $group('color', 'Colour palette', 'لوحة الألوان', [
            $opt('blush', 'Blush & ivory', 'وردي وعاجي'), $opt('lavender', 'Lavender & white', 'بنفسجي وأبيض'),
            $opt('sage', 'Sage & beige', 'أخضر ناعم وبيج'), $opt('gold', 'Gold & white', 'ذهبي وأبيض'),
        ]);

        $details = [
            'cake' => [
                'specs' => ['flavors' => $t('Vanilla, chocolate, red velvet, pistachio', 'فانيلا، شوكولاتة، ريد فيلفت، فستق حلبي'), 'size' => $t('From 2 kg (about 15 guests) to 10 kg', 'من 2 كغ (حوالي 15 ضيفاً) حتى 10 كغ'), 'allergens' => $t('Contains gluten, eggs and dairy. May contain nuts.', 'يحتوي على الجلوتين والبيض والحليب. قد يحتوي على مكسرات.'), 'preparation_time' => $t('3 days', '3 أيام')],
                'choices' => [$flavor, $group('tiers', 'Tiers', 'الطبقات', [$opt('one', 'One tier', 'طبقة واحدة'), $opt('two', 'Two tiers', 'طبقتان', 10)])],
            ],
            'mini_desserts' => [
                'specs' => ['flavors' => $t('Assorted: chocolate, fruit tart, cheesecake', 'متنوعة: شوكولاتة، تارت فواكه، تشيز كيك'), 'size' => $t('Bite-size pieces, boxed by 24', 'قطع صغيرة، علب من 24 قطعة'), 'allergens' => $t('Contains gluten, eggs and dairy.', 'يحتوي على الجلوتين والبيض والحليب.'), 'preparation_time' => $t('2 days', 'يومان')],
                'choices' => [$group('mix', 'Mix', 'التشكيلة', [$opt('assorted', 'Chef\'s assortment', 'تشكيلة الشيف'), $opt('chocolate', 'All chocolate', 'شوكولاتة فقط'), $opt('fruit', 'Fruit & cream', 'فواكه وكريمة')])],
            ],
            'dessert_table' => [
                'specs' => ['flavors' => $t('Seasonal selection matched to your theme', 'تشكيلة موسمية تناسب الثيم'), 'size' => $t('Table for 15 to 60 guests', 'طاولة لـ 15 حتى 60 ضيفاً'), 'allergens' => $t('Nut-free table available on request.', 'يمكن طلب طاولة خالية من المكسرات.'), 'preparation_time' => $t('3 days', '3 أيام')],
                'choices' => [$palette],
            ],
            'guest_favors' => [
                'specs' => ['customization' => $t('Guest names or a short message on every favor', 'أسماء الضيوف أو عبارة قصيرة على كل توزيعة'), 'available_choices' => $t('Jars, pouches or mini boxes', 'مرطبانات أو أكياس أو علب صغيرة'), 'preparation_time' => $t('4 days', '4 أيام')],
                'choices' => [$group('container', 'Container', 'الشكل', [$opt('jar', 'Glass jar', 'مرطبان زجاجي'), $opt('pouch', 'Organza pouch', 'كيس أورجانزا'), $opt('box', 'Mini box', 'علبة صغيرة')]), $palette],
            ],
            'gift_hamper' => [
                'specs' => ['customization' => $t('Handwritten card and ribbon colour', 'بطاقة بخط اليد ولون الشريطة'), 'available_choices' => $t('Sweet, spa or celebration hamper', 'سلة حلويات أو عناية أو احتفال'), 'preparation_time' => $t('2 days', 'يومان')],
                'choices' => [$group('theme', 'Hamper type', 'نوع السلة', [$opt('sweet', 'Sweet treats', 'حلويات'), $opt('spa', 'Spa & care', 'عناية واسترخاء', 5), $opt('celebration', 'Celebration', 'احتفال')])],
            ],
            'keepsake_box' => [
                'specs' => ['customization' => $t('Engraved name and date', 'نقش الاسم والتاريخ'), 'available_choices' => $t('Natural wood or white wood', 'خشب طبيعي أو أبيض'), 'preparation_time' => $t('5 days', '5 أيام')],
                'choices' => [$group('wood', 'Wood', 'الخشب', [$opt('natural', 'Natural wood', 'خشب طبيعي'), $opt('white', 'White wood', 'خشب أبيض')])],
            ],
            'invitations' => [
                'specs' => ['sizes' => $t('A6 or 5×7 in', 'A6 أو 5×7 إنش'), 'materials' => $t('Matte card 350 g or pearl card', 'كرتون مطفي 350 غ أو كرتون لؤلؤي'), 'design_files' => $t('Send a PDF or image link in the notes, or use our template', 'أرسل رابط PDF أو صورة في الملاحظات، أو استخدم قالبنا'), 'printing_time' => $t('3 days', '3 أيام')],
                'choices' => [$group('size', 'Size', 'المقاس', [$opt('a6', 'A6', 'A6'), $opt('5x7', '5×7 in', '5×7 إنش')]), $group('paper', 'Paper', 'الورق', [$opt('matte', 'Matte 350 g', 'مطفي 350 غ'), $opt('pearl', 'Pearl', 'لؤلؤي', 8)])],
            ],
            'welcome_sign' => [
                'specs' => ['sizes' => $t('60×90 cm', '60×90 سم'), 'materials' => $t('Foam board or acrylic', 'فوم بورد أو أكريليك'), 'design_files' => $t('Text and colours in the notes; we design it for you', 'النص والألوان في الملاحظات ونصممها لك'), 'printing_time' => $t('2 days', 'يومان')],
                'choices' => [$group('material', 'Material', 'الخامة', [$opt('foam', 'Foam board', 'فوم بورد'), $opt('acrylic', 'Acrylic', 'أكريليك', 15)])],
            ],
            'stickers' => [
                'specs' => ['sizes' => $t('5 cm round or 4×6 cm', 'دائري 5 سم أو 4×6 سم'), 'materials' => $t('Glossy or matte vinyl', 'فينيل لامع أو مطفي'), 'design_files' => $t('Send a link in the notes, or choose our design', 'أرسل رابطاً في الملاحظات أو اختر تصميمنا'), 'printing_time' => $t('2 days', 'يومان')],
                'choices' => [$group('shape', 'Shape', 'الشكل', [$opt('round', 'Round 5 cm', 'دائري 5 سم'), $opt('rect', 'Rectangle 4×6 cm', 'مستطيل 4×6 سم')]), $group('finish', 'Finish', 'اللمسة', [$opt('glossy', 'Glossy', 'لامع'), $opt('matte', 'Matte', 'مطفي')])],
            ],
            'photo_coverage' => [
                'specs' => ['session_duration' => $t('2 to 6 hours', 'من ساعتين حتى 6 ساعات'), 'edited_photos' => $t('About 40 edited photos per hour', 'حوالي 40 صورة معدّلة لكل ساعة'), 'delivery_time' => $t('7 days, online gallery', '7 أيام، معرض صور إلكتروني')],
                'choices' => [$group('style', 'Style', 'الأسلوب', [$opt('natural', 'Natural & candid', 'طبيعي وعفوي'), $opt('classic', 'Classic posed', 'كلاسيكي')])],
            ],
            'photo_package' => [
                'specs' => ['session_duration' => $t('Full event, up to 4 hours', 'المناسبة كاملة حتى 4 ساعات'), 'edited_photos' => $t('150 edited photos + printed album', '150 صورة معدّلة مع ألبوم مطبوع'), 'delivery_time' => $t('10 days', '10 أيام')],
                'choices' => [],
            ],
            'photo_booth' => [
                'specs' => ['session_duration' => $t('2 to 5 hours', 'من ساعتين حتى 5 ساعات'), 'edited_photos' => $t('Unlimited instant prints', 'طباعة فورية بلا حدود'), 'delivery_time' => $t('Digital copies within 3 days', 'نسخ رقمية خلال 3 أيام')],
                'choices' => [$group('backdrop', 'Backdrop', 'الخلفية', [$opt('flowers', 'Flower wall', 'جدار ورود'), $opt('sequin', 'Sequin', 'ترتر'), $opt('plain', 'Plain pastel', 'باستيل سادة')])],
            ],
            'buffet' => [
                'specs' => ['menu' => $t('Mixed grill, rice, two salads, mezze and dessert', 'مشاوي مشكلة، أرز، سلطتان، مقبلات وحلو'), 'delivery' => $t('Delivered hot with chafing dishes, set up 1 hour before', 'يصل ساخناً مع سخانات، ويُجهّز قبل ساعة'), 'allergens' => $t('Vegetarian dishes included; tell us about allergies in the notes', 'يشمل أطباقاً نباتية؛ اكتب الحساسية في الملاحظات')],
                'choices' => [$group('main', 'Main dish', 'الطبق الرئيسي', [$opt('grill', 'Mixed grill', 'مشاوي مشكلة'), $opt('mansaf', 'Mansaf', 'منسف', 20), $opt('chicken', 'Roast chicken', 'دجاج محمّر')])],
            ],
            'canapes' => [
                'specs' => ['menu' => $t('8 savoury and 4 sweet bites per guest', '8 قطع مالحة و4 حلوة لكل ضيف'), 'delivery' => $t('Delivered on serving trays', 'تصل على صواني تقديم'), 'allergens' => $t('Gluten-free bites on request', 'قطع خالية من الجلوتين عند الطلب')],
                'choices' => [$group('selection', 'Selection', 'التشكيلة', [$opt('classic', 'Classic', 'كلاسيكية'), $opt('vegetarian', 'Vegetarian', 'نباتية')])],
            ],
            'coffee_corner' => [
                'specs' => ['menu' => $t('Arabic coffee, tea and dates', 'قهوة عربية وشاي وتمر'), 'delivery' => $t('Host and corner set up on site', 'مضيف وركن يُجهّز في المكان'), 'allergens' => $t('—', '—')],
                'choices' => [],
            ],
            'floral' => [
                'specs' => ['setup_includes' => $t('Centrepieces for up to 6 tables and an entrance arrangement', 'تنسيقات لحتى 6 طاولات وتنسيق للمدخل'), 'colors' => $t('Any pastel palette', 'أي ألوان باستيل'), 'setup_time' => $t('2 hours on site', 'ساعتان في المكان')],
                'choices' => [$palette],
            ],
            'balloon_arch' => [
                'specs' => ['setup_includes' => $t('Organic balloon arch about 3 m wide', 'قوس بالونات بعرض 3 أمتار تقريباً'), 'colors' => $t('Up to 4 colours', 'حتى 4 ألوان'), 'setup_time' => $t('1.5 hours on site', 'ساعة ونصف في المكان')],
                'choices' => [$palette],
            ],
            'backdrop' => [
                'specs' => ['setup_includes' => $t('Backdrop, balloons, flowers, name sign and cake table', 'خلفية وبالونات وورود ولوحة اسم وطاولة كيك'), 'colors' => $t('Themes in the approved pastel palette', 'ثيمات بألوان الباستيل'), 'setup_time' => $t('3 hours on site', '3 ساعات في المكان')],
                'choices' => [$palette, $group('theme', 'Theme', 'الثيم', [$opt('garden', 'Garden', 'حديقة'), $opt('boho', 'Boho', 'بوهو'), $opt('classic', 'Classic', 'كلاسيكي')])],
            ],
        ];

        foreach ($details as $key => $data) {
            $service = $services[$key] ?? null;
            if (! $service) {
                continue;
            }
            if (empty($service->specifications)) {
                $service->specifications = $data['specs'];
            }
            if ($service->choice_groups === null) {
                $service->choice_groups = $data['choices'];
            }
            $service->save();
        }
    }

    /** Sample portfolios: the photos of each provider's own services (only filled when empty). */
    private function seedPortfolios(array $providers): void
    {
        foreach ($providers as $provider) {
            if (! empty($provider->portfolio)) {
                continue;
            }
            $photos = Service::where('vendor_id', $provider->id)->pluck('images')->flatten()->filter()->unique()->values()->all();
            $provider->forceFill(['portfolio' => $photos])->save();
        }
    }

    private function seedPackages(array $s, array $e): void
    {
        $admin = User::where('role', User::ROLE_ADMIN)->orderBy('id')->first();

        $packages = [
            [
                'name' => 'Birthday Bliss', 'name_ar' => 'باقة عيد الميلاد', 'event' => 'birthday', 'guests' => 25,
                'description' => 'A cake, a balloon arch and matching stickers for a joyful birthday.',
                'description_ar' => 'كيكة وقوس بالونات وستيكرات متناسقة لعيد ميلاد مبهج.',
                'image' => '1531956531700-dc0ee0f1f9a5',
                'items' => [['cake', 3], ['balloon_arch', 1], ['stickers', 100]],
            ],
            [
                'name' => 'Graduation Glow', 'name_ar' => 'باقة التخرّج', 'event' => 'graduation', 'guests' => 30,
                'description' => 'A welcome sign, two hours of photography and a box of mini desserts.',
                'description_ar' => 'لوحة ترحيب وساعتين تصوير وبوكس حلويات صغيرة.',
                'image' => '1767070805821-60c701885151',
                'items' => [['welcome_sign', 1], ['photo_coverage', 2], ['mini_desserts', 48]],
            ],
            [
                'name' => 'Katb Kitab Classic', 'name_ar' => 'باقة كتب الكتاب', 'event' => 'katb-kitab', 'guests' => 30,
                'description' => 'Floral table styling, a full photo package and a dessert table for 30 guests.',
                'description_ar' => 'تنسيق ورود للطاولات وباكج تصوير كامل وطاولة حلويات لـ 30 ضيف.',
                'image' => '1469371670807-013ccf25f16a',
                'items' => [['floral', 1], ['photo_package', 1], ['dessert_table', 30]],
            ],
        ];

        foreach ($packages as $data) {
            $package = Package::withTrashed()->firstOrNew(['type' => Package::TYPE_FIESTA, 'name' => $data['name']]);
            $package->fill([
                'type' => Package::TYPE_FIESTA,
                'created_by_user_id' => $admin?->id,
                'name_ar' => $data['name_ar'],
                'description' => $data['description'],
                'description_ar' => $data['description_ar'],
                'image_url' => self::IMG.$data['image'],
                'event_type_id' => $e[$data['event']]->id,
                'guest_count' => $data['guests'],
                'price' => 0,
            ]);
            $package->is_active = true;
            $package->deleted_at = null;
            $package->save();

            $total = 0.0;
            foreach ($data['items'] as [$serviceKey, $quantity]) {
                $service = $s[$serviceKey];
                $original = (float) $service->price;
                $agreed = round($original * (1 - self::PACKAGE_DISCOUNT), 3);

                $item = PackageItem::withTrashed()->firstOrNew(['package_id' => $package->id, 'service_id' => $service->id]);
                $item->fill([
                    'quantity' => $quantity,
                    'original_price' => $original,
                    'agreed_price' => $agreed,
                    'provider_discount_share' => self::PROVIDER_DISCOUNT_SHARE,
                ]);
                $item->deleted_at = null;
                $item->save();

                $total += $agreed * $quantity;
            }

            // Package price is always the sum of its discounted items: never an invented number.
            $package->price = round($total, 3);
            $package->save();
        }
    }
}
