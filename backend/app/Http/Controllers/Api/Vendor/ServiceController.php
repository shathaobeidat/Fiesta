<?php

namespace App\Http\Controllers\Api\Vendor;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\EventType;
use App\Models\PackageItem;
use App\Models\Service;
use App\Models\ServiceRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The provider's own services: list, create, edit and show/hide.
 * Ownership always comes from the signed-in provider; another provider's service is a 404.
 *
 * Saved bookings are not affected by edits: each booking keeps its own snapshot of the name,
 * prices and options (order_items). Packages compare the package's original price with the
 * service's current price, so a price change hides a package until Fiesta updates it.
 */
class ServiceController extends Controller
{
    public const MAX_IMAGES = 10;

    /** GET /api/vendor/services */
    public function index(Request $request): JsonResponse
    {
        $services = $request->user()->services()
            ->with(['category', 'rule'])
            ->orderByDesc('is_active')->orderBy('name')
            ->get();
        $packaged = $this->packagedPrices($services->pluck('id')->all());

        return response()->json([
            'data' => $services->map(fn (Service $s) => $this->summary($s, $packaged))->values(),
            'meta' => ['form' => $this->form()],
        ]);
    }

    /** GET /api/vendor/services/{id} — everything the editor needs. */
    public function show(Request $request, int $id): JsonResponse
    {
        $service = $this->owned($request, $id);

        return response()->json(['data' => $this->detail($service), 'meta' => ['form' => $this->form()]]);
    }

    /** POST /api/vendor/services — a new service starts hidden unless is_active is sent as true. */
    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, null);

        $service = DB::transaction(function () use ($request, $data) {
            $service = new Service(['vendor_id' => $request->user()->id]);
            $this->fill($service, $data);
            $service->is_active = (bool) ($data['is_active'] ?? false);
            $service->save();

            ServiceRule::create([
                'service_id' => $service->id,
                'min_quantity' => $data['min_quantity'],
                'max_quantity' => $data['max_quantity'],
                'advance_notice_days' => 1,
                'daily_limit' => null,
                'weekly_limit' => null,
            ]);
            $this->syncEventTypes($service, $data['event_type_ids']);

            return $service;
        });

        return response()->json(['data' => $this->detail($service->fresh())], 201);
    }

    /**
     * PATCH /api/vendor/services/{id} — any subset of the editor fields, or just { is_active }.
     * The service, its quantity limits and its occasions are saved together or not at all.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $service = $this->owned($request, $id);
        $data = $this->validated($request, $service);

        DB::transaction(function () use ($service, $data) {
            $service = Service::lockForUpdate()->findOrFail($service->id);
            $this->fill($service, $data);
            if (array_key_exists('is_active', $data)) {
                $service->is_active = (bool) $data['is_active'];
            }
            $service->save();

            if (array_key_exists('min_quantity', $data) || array_key_exists('max_quantity', $data)) {
                $rule = ServiceRule::firstOrNew(['service_id' => $service->id], [
                    'advance_notice_days' => 1,
                ]);
                $rule->min_quantity = $data['min_quantity'] ?? $rule->min_quantity;
                $rule->max_quantity = $data['max_quantity'] ?? $rule->max_quantity;
                $rule->save();
            }
            if (array_key_exists('event_type_ids', $data)) {
                $this->syncEventTypes($service, $data['event_type_ids']);
            }
        });

        return response()->json(['data' => $this->detail($service->fresh())]);
    }

    // ---------------------------------------------------------------------

    private function owned(Request $request, int $id): Service
    {
        return $request->user()->services()->with(['category', 'rule', 'eventTypes'])->findOrFail($id);
    }

    /** Validation. On create every editor field is required; on update only what is sent. */
    private function validated(Request $request, ?Service $service): array
    {
        $creating = $service === null;
        // Required on create; on update only checked when sent, and then it may not be empty.
        $req = $creating ? ['required'] : ['sometimes', 'required'];

        $data = $request->validate([
            'category_id' => [...$req, 'integer', Rule::exists('categories', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'name' => [...$req, 'string', 'max:255'],
            'name_ar' => ['sometimes', 'nullable', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'description_ar' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'price' => [...$req, 'numeric', 'min:0', 'max:99999', 'decimal:0,3'],
            'pricing_method' => [...$req, Rule::in(Service::PRICING_METHODS)],
            'options' => ['sometimes', 'array', 'max:20'],
            'options.*.key' => ['nullable', 'string', 'max:50', 'regex:/^[a-z0-9_]+$/'],
            'options.*.name' => ['required', 'string', 'max:120'],
            'options.*.name_ar' => ['nullable', 'string', 'max:120'],
            'options.*.price' => ['required', 'numeric', 'min:0', 'max:99999', 'decimal:0,3'],
            'inclusions' => ['sometimes', 'array', 'max:20'],
            'inclusions.*.en' => ['required', 'string', 'max:200'],
            'inclusions.*.ar' => ['nullable', 'string', 'max:200'],
            'specifications' => ['sometimes', 'array'],
            'specifications.*.en' => ['nullable', 'string', 'max:500'],
            'specifications.*.ar' => ['nullable', 'string', 'max:500'],
            'choice_groups' => ['sometimes', 'array', 'max:10'],
            'choice_groups.*.key' => ['nullable', 'string', 'max:50', 'regex:/^[a-z0-9_]+$/'],
            'choice_groups.*.name' => ['required', 'string', 'max:120'],
            'choice_groups.*.name_ar' => ['nullable', 'string', 'max:120'],
            'choice_groups.*.required' => ['sometimes', 'boolean'],
            'choice_groups.*.options' => ['required', 'array', 'min:1', 'max:20'],
            'choice_groups.*.options.*.key' => ['nullable', 'string', 'max:50', 'regex:/^[a-z0-9_]+$/'],
            'choice_groups.*.options.*.name' => ['required', 'string', 'max:120'],
            'choice_groups.*.options.*.name_ar' => ['nullable', 'string', 'max:120'],
            'choice_groups.*.options.*.price' => ['required', 'numeric', 'min:0', 'max:99999', 'decimal:0,3'],
            'event_type_ids' => [...$req, 'array', 'min:1'],
            'event_type_ids.*' => ['integer', 'distinct', Rule::exists('event_types', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'min_quantity' => [...$req, 'integer', 'min:1', 'max:10000'],
            'max_quantity' => [...$req, 'integer', 'min:1', 'max:10000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $min = $data['min_quantity'] ?? $service?->rule?->min_quantity;
        $max = $data['max_quantity'] ?? $service?->rule?->max_quantity;
        if ($min !== null && $max !== null && $max < $min) {
            throw ValidationException::withMessages(['max_quantity' => __('The maximum must be at least the minimum.')]);
        }

        // Photography (and any hourly category) is always booked by the hour: the price is the hourly rate.
        $categoryId = $data['category_id'] ?? $service?->category_id;
        if (in_array(Category::whereKey($categoryId)->value('slug'), config('fiesta.hourly_categories', []), true)) {
            $data['pricing_method'] = 'duration';
        }

        // Specifications: only the fields defined for the service's category, empty ones dropped.
        if (array_key_exists('specifications', $data) || array_key_exists('category_id', $data)) {
            $slug = Category::whereKey($categoryId)->value('slug');
            $allowed = array_keys(config("fiesta_services.specifications.$slug", []));
            $specs = $data['specifications'] ?? ($service?->specifications ?? []);
            $unknown = array_diff(array_keys($specs), $allowed);
            if (array_key_exists('specifications', $data) && $unknown) {
                throw ValidationException::withMessages(['specifications' => __('These details do not belong to this category: :keys', ['keys' => implode(', ', $unknown)])]);
            }
            $data['specifications'] = collect(Arr::only($specs, $allowed))
                ->map(fn ($v) => ['en' => trim((string) ($v['en'] ?? '')), 'ar' => trim((string) ($v['ar'] ?? ''))])
                ->filter(fn ($v) => $v['en'] !== '' || $v['ar'] !== '')
                ->all() ?: null;
        }

        // Stable keys: existing keys are kept (bags and bookings refer to them), new ones come from the name.
        if (array_key_exists('options', $data)) {
            $data['options'] = $this->keyed($data['options'], 'options');
        }
        if (array_key_exists('choice_groups', $data)) {
            $groups = $this->keyed($data['choice_groups'], 'choice_groups');
            foreach ($groups as $i => $group) {
                $groups[$i]['required'] = (bool) ($group['required'] ?? false);
                $groups[$i]['options'] = $this->keyed($group['options'], "choice_groups.$i.options");
            }
            $data['choice_groups'] = $groups;
        }
        if (array_key_exists('inclusions', $data)) {
            $data['inclusions'] = array_values(array_map(fn ($i) => ['en' => trim($i['en']), 'ar' => trim((string) ($i['ar'] ?? ''))], $data['inclusions']));
        }

        return $data;
    }

    /** Gives every row a unique key (from its name when missing) and normalises prices to 3 decimals. */
    private function keyed(array $rows, string $field): array
    {
        $seen = [];
        $out = [];
        foreach (array_values($rows) as $i => $row) {
            $key = $row['key'] ?? null ?: (Str::slug($row['name'], '_') ?: 'item');
            $base = $key;
            for ($n = 2; in_array($key, $seen, true); $n++) {
                $key = $base.'_'.$n;
            }
            $seen[] = $key;
            $clean = ['key' => $key, 'name' => trim($row['name']), 'name_ar' => trim((string) ($row['name_ar'] ?? '')) ?: null];
            if (array_key_exists('price', $row)) {
                $clean['price'] = round((float) $row['price'], 3);
            }
            if (array_key_exists('required', $row)) {
                $clean['required'] = $row['required'];
            }
            if (array_key_exists('options', $row)) {
                $clean['options'] = $row['options'];
            }
            $out[] = $clean;
        }

        return $out;
    }

    private function fill(Service $service, array $data): void
    {
        $service->fill(Arr::only($data, [
            'category_id', 'name', 'name_ar', 'description', 'description_ar', 'price', 'pricing_method',
            'options', 'inclusions', 'specifications', 'choice_groups',
        ]));
    }

    /**
     * Occasions: the pivot keeps soft-deleted rows (unique service + occasion), so rows are
     * restored or soft-deleted rather than re-inserted. Hidden occasions are left untouched.
     */
    private function syncEventTypes(Service $service, array $ids): void
    {
        $activeIds = EventType::where('is_active', true)->pluck('id')->all();
        $wanted = array_values(array_intersect(array_map('intval', $ids), $activeIds));
        $now = now();

        DB::table('service_event_types')->where('service_id', $service->id)
            ->whereIn('event_type_id', $activeIds)->whereNotIn('event_type_id', $wanted)->whereNull('deleted_at')
            ->update(['deleted_at' => $now, 'updated_at' => $now]);

        foreach ($wanted as $eventTypeId) {
            $exists = DB::table('service_event_types')->where(['service_id' => $service->id, 'event_type_id' => $eventTypeId])->exists();
            $exists
                ? DB::table('service_event_types')->where(['service_id' => $service->id, 'event_type_id' => $eventTypeId])->update(['deleted_at' => null, 'updated_at' => $now])
                : DB::table('service_event_types')->insert(['service_id' => $service->id, 'event_type_id' => $eventTypeId, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    /** Active curated package lines that use these services: service id => original prices. */
    private function packagedPrices(array $serviceIds): array
    {
        return PackageItem::query()
            ->whereIn('service_id', $serviceIds)
            ->whereHas('package', fn ($q) => $q->curated())
            ->get(['service_id', 'original_price'])
            ->groupBy('service_id')
            ->map(fn ($rows) => $rows->pluck('original_price')->map(fn ($p) => (string) $p)->all())
            ->all();
    }

    /**
     * Whether customers can see the service, and why not.
     *  hidden_reason: inactive (the provider hid it) | category_inactive (Fiesta paused the category)
     *  warnings: package_price (a package that uses
     *  this service is hidden until Fiesta updates its price) | no_images
     */
    private function visibility(Service $service, array $packaged): array
    {
        $hidden = match (true) {
            ! $service->is_active => 'inactive',
            ! $service->category?->is_active => 'category_inactive',
            default => null,
        };
        $warnings = [];
        if (empty($service->images)) {
            $warnings[] = 'no_images';
        }
        foreach ($packaged[$service->id] ?? [] as $original) {
            if ((float) $original !== (float) $service->price) {
                $warnings[] = 'package_price';
                break;
            }
        }

        return ['public' => $hidden === null, 'hidden_reason' => $hidden, 'warnings' => $warnings];
    }

    private function summary(Service $s, array $packaged): array
    {
        return [
            'id' => $s->id,
            'name' => $s->name,
            'name_ar' => $s->name_ar,
            'price' => (string) $s->price,
            'pricing_method' => $s->pricing_method,
            'image' => $s->images[0] ?? null,
            'category' => $s->category ? ['id' => $s->category->id, 'slug' => $s->category->slug, 'name' => $s->category->name, 'name_ar' => $s->category->name_ar] : null,
            'is_active' => (bool) $s->is_active,
            'visibility' => $this->visibility($s, $packaged),
        ];
    }

    private function detail(Service $s): array
    {
        $s->loadMissing(['category', 'rule', 'eventTypes']);

        return $this->summary($s, $this->packagedPrices([$s->id])) + [
            'category_id' => $s->category_id,
            'description' => $s->description,
            'description_ar' => $s->description_ar,
            // Photos with their ids, primary first (managed through the images endpoints).
            'images' => $s->serviceImages->map(fn ($img) => ['id' => $img->id, 'url' => $img->url(), 'is_primary' => (bool) $img->is_primary])->values(),
            'options' => array_values($s->options ?? []),
            'inclusions' => array_values($s->inclusions ?? []),
            'specifications' => (object) ($s->specifications ?? []),
            'choice_groups' => array_values($s->choice_groups ?? []),
            'event_type_ids' => $s->eventTypes->where('is_active', true)->pluck('id')->values(),
            'min_quantity' => $s->rule?->min_quantity ?? 1,
            'max_quantity' => $s->rule?->max_quantity ?? 1,
        ];
    }

    /** Choices for the editor: categories with their detail fields, occasions and pricing methods. */
    private function form(): array
    {
        $specs = config('fiesta_services.specifications', []);

        return [
            'categories' => Category::where('is_active', true)->orderBy('sort_order')->get(['id', 'slug', 'name', 'name_ar'])
                ->map(fn (Category $c) => $c->only(['id', 'slug', 'name', 'name_ar']) + [
                    'specifications' => collect($specs[$c->slug] ?? [])->map(fn ($label, $key) => ['key' => $key, 'en' => $label['en'], 'ar' => $label['ar']])->values(),
                ])->values(),
            'event_types' => EventType::where('is_active', true)->orderBy('id')->get(['id', 'slug', 'name', 'name_ar']),
            'pricing_methods' => Service::PRICING_METHODS,
            'max_images' => self::MAX_IMAGES,
            'max_image_kb' => ServiceImageController::MAX_KB,
            'hourly_categories' => config('fiesta.hourly_categories', []),
        ];
    }
}
