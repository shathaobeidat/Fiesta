<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\CartItemRequest;
use App\Http\Requests\Customer\PackageCartRequest;
use App\Http\Resources\Catalog\ServiceCardResource;
use App\Models\CartItem;
use App\Models\User;
use App\Services\Booking\CartService;
use App\Services\Booking\PackageCartService;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The shopping bag. Each line becomes its own independent booking at checkout.
 * Prices shown here are recalculated live; nothing price-related is stored.
 */
class CartController extends Controller
{
    public function __construct(
        private readonly CartService $cart,
        private readonly PackageCartService $packages,
    ) {}

    /** GET /api/cart */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $items = $user->cartItems()
            ->with(['service' => fn ($q) => $q->withTrashed()->with(['category', 'vendor'])])
            ->latest()
            ->get();

        // A package is ONE line (its services are shown inside it and cannot be edited here).
        $lines = $items->map(fn (CartItem $item) => $item->item_type === 'package'
            ? $this->packageLine($item, $user)
            : $this->line($item));
        $totalFils = $lines->where('available', true)->sum(fn ($l) => Money::toFils($l['total']));

        return response()->json([
            'data' => $lines->values(),
            'meta' => [
                'count' => $lines->count(),
                'payable_count' => $lines->where('available', true)->count(),
                'total' => Money::format($totalFils),
                'currency' => config('fiesta.currency'),
            ],
        ]);
    }

    /** POST /api/cart */
    public function store(CartItemRequest $request): JsonResponse
    {
        // Same service + same choices already in the bag → its quantity grows (no duplicate line).
        [$item, $merged] = $this->cart->add($request->user(), $request->validated());

        return response()->json([
            'message' => $merged ? 'Your bag was updated.' : 'Added to your bag.',
            'data' => $this->line($item->load('service.category', 'service.vendor')),
            'meta' => ['merged' => $merged, 'cart_count' => $request->user()->cartItems()->count()],
        ], $merged ? 200 : 201);
    }

    /** POST /api/cart/packages — adds a whole package as one bag line. */
    public function storePackage(PackageCartRequest $request): JsonResponse
    {
        $data = $request->validated();
        $user = $request->user();

        // Customers add curated packages here; AI Planner packages are added by the Planner (later phase).
        $package = $this->packages->findPackage($data['package_id'], $user);
        abort_unless($package && $package->type === 'fiesta', 404);

        $dated = ! empty($data['event_date']);
        // With a date: fully checked now. Without (the usual case): its prices are checked now,
        // the date, time and area are chosen and checked at Checkout.
        $this->packages->quote($package, $dated ? $data : null);

        // The same package already waiting for Checkout is not added twice.
        if (! $dated) {
            $existing = $user->cartItems()->where('item_type', 'package')->where('package_id', $package->id)->whereNull('event_date')->first();
            if ($existing) {
                return response()->json([
                    'message' => 'This package is already in your bag.',
                    'data' => $this->packageLine($existing, $user),
                    'meta' => ['cart_count' => $user->cartItems()->count(), 'merged' => true],
                ]);
            }
        }

        $item = $user->cartItems()->create([
            'item_type' => 'package',
            'package_id' => $package->id,
            'event_date' => $dated ? $data['event_date'] : null,
            'start_time' => $dated ? $data['event_time'].':00' : null, // the event time; each service starts then
            'quantity' => 1,
            'guest_count' => $package->guest_count,
            'delivery_area' => $dated ? $data['delivery_area'] : null,
            'event_address' => $data['event_address'] ?? null, // optional: Checkout asks for the event location
            'notes' => $data['notes'] ?? null,
        ]);

        return response()->json([
            'message' => 'Package added to your bag.',
            'data' => $this->packageLine($item, $user),
            'meta' => ['cart_count' => $user->cartItems()->count(), 'merged' => false], // the header's bag count
        ], 201);
    }

    public function update(CartItemRequest $request, int $id): JsonResponse
    {
        $item = $request->user()->cartItems()->findOrFail($id);

        // A package is reviewed in the bag but never changed there (remove it and add it again instead).
        if ($item->item_type === 'package') {
            throw ValidationException::withMessages(['package' => __('A package cannot be changed in the bag. Remove it and add it again with new details.')]);
        }
        $data = $request->validated();

        $fields = $this->cart->lineFields($data);
        $this->cart->validateLine($item->service_id, $fields);
        $item->update($fields);

        return response()->json(['message' => 'Bag updated.', 'data' => $this->line($item->load('service.category', 'service.vendor'))]);
    }

    /** DELETE /api/cart/{id} */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $request->user()->cartItems()->findOrFail($id)->delete();

        return response()->json(['message' => 'Removed from your bag.']);
    }

    private function line(CartItem $item): array
    {
        $status = $this->cart->describe($item);

        return [
            'id' => $item->id,
            'type' => 'service',
            'service' => $item->service ? new ServiceCardResource($item->service) : null,
            // Empty until Checkout for lines added from the details page.
            'event_date' => $item->event_date?->toDateString(),
            'start_time' => $item->start_time ? substr((string) $item->start_time, 0, 5) : null,
            'end_time' => $status['end_time'],
            'quantity' => $item->quantity,
            'guest_count' => $item->guest_count,
            'options' => $item->options ?? [],
            'choices' => $item->choices ?? [],
            'delivery_area' => $item->delivery_area,
            'event_address' => $item->event_address,
            'notes' => $item->notes,
            'available' => $status['available'],
            'problem' => $status['problem'],
            'quote' => $status['quote'],
            'total' => $status['quote']['total'] ?? null,
        ];
    }

    private function packageLine(CartItem $item, User $user): array
    {
        $status = $this->packages->describe($item, $user);
        $package = $status['package'];
        $details = $status['quote'] ? $this->packages->present($status['quote']) : null;

        return [
            'id' => $item->id,
            'type' => 'package',
            'package' => $package ? [
                'id' => $package->id,
                'type' => $package->type,
                'name' => $package->name,
                'name_ar' => $package->name_ar,
                'image_url' => $package->image_url,
                'guest_count' => $package->guest_count,
            ] : null,
            // Empty until Checkout for packages added in one click.
            'event_date' => $item->event_date?->toDateString(),
            'event_time' => $item->start_time ? substr((string) $item->start_time, 0, 5) : null,
            'delivery_area' => $item->delivery_area,
            'event_address' => $item->event_address,
            'notes' => $item->notes,
            'available' => $status['available'],
            'problem' => $status['problem'],
            'services' => $details['services'] ?? [],
            'totals' => $details['totals'] ?? null,
            'total' => $details['totals']['total'] ?? null,
        ];
    }
}
