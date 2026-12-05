<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\CustomerResource;
use App\Http\Resources\OrderResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Customer accounts. Admins can view and enable/disable customers only.
 * There is no role change and no hard delete here (order history must be kept).
 */
class CustomerController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,disabled'],
        ] + $this->dateRangeRules());

        $query = User::customers()->withCount('checkouts');

        if ($request->filled('search')) {
            $term = $this->likeTerm($request->query('search'));
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('phone', 'like', $term);
            });
        }

        if ($request->filled('status')) {
            $query->where('is_active', $request->query('status') === 'active');
        }

        $this->applyDateRange($query, $request, 'created_at');

        return CustomerResource::collection(
            $query->latest()->paginate($this->perPage($request))->withQueryString()
        );
    }

    public function show(User $user): JsonResponse
    {
        $customer = $this->findCustomer($user);

        $checkouts = $customer->checkouts();

        return response()->json([
            'data' => new CustomerResource($customer->loadCount('checkouts')),
            'summary' => [
                'total_checkouts' => (clone $checkouts)->count(),
                'paid_checkouts' => (clone $checkouts)->where('payment_status', 'paid')->count(),
                'total_paid' => number_format((float) (clone $checkouts)->where('payment_status', 'paid')->sum('total_amount'), 2, '.', ''),
                'last_order_at' => (clone $checkouts)->max('created_at'),
                'reviews_count' => $customer->reviews()->count(),
            ],
            'recent_orders' => OrderResource::collection(
                (clone $checkouts)->with(['customer', 'vendor', 'item'])->latest()->limit(5)->get()
            ),
        ]);
    }

    public function updateStatus(Request $request, User $user): JsonResponse
    {
        $customer = $this->findCustomer($user);

        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $customer->is_active = $validated['is_active'];
        $customer->save();

        return response()->json([
            'message' => $customer->is_active ? 'Customer account activated.' : 'Customer account disabled.',
            'data' => new CustomerResource($customer),
        ]);
    }

    /** Route model binding finds any user; this page may only touch customers. */
    private function findCustomer(User $user): User
    {
        abort_unless($user->isCustomer(), 404, 'Customer not found.');

        return $user;
    }
}
