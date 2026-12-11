<?php

namespace App\Http\Controllers\Admin;

use App\Notifications\ProviderApplicationDecision;
use App\Http\Controllers\Controller;
use App\Http\Resources\VendorResource;
use App\Models\FinancialTransaction;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

/**
 * Vendor applications and approved vendors. Every action first checks the
 * account really has the vendor role.
 */
class VendorController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'approval' => ['nullable', 'in:pending,approved,rejected'],
            'status' => ['nullable', 'in:active,disabled'],
            'search' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
        ]);

        $query = User::vendors()->withCount('services');

        if ($request->filled('approval')) {
            $query->where('vendor_approval_status', $request->query('approval'));
        }

        if ($request->filled('status')) {
            $query->where('is_active', $request->query('status') === 'active');
        }

        if ($request->filled('search')) {
            $term = $this->likeTerm($request->query('search'));
            $query->where(function ($q) use ($term) {
                $q->where('business_name', 'like', $term)
                    ->orWhere('name', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('business_city', 'like', $term);
            });
        }

        // Applications are reviewed oldest first; vendor lists show newest first.
        $request->query('approval') === 'pending'
            ? $query->oldest()
            : $query->latest();

        return VendorResource::collection(
            $query->paginate($this->perPage($request))->withQueryString()
        );
    }

    /** Lightweight list for filter dropdowns (e.g. Finance > vendor filter). */
    public function options(): JsonResponse
    {
        $vendors = User::vendors()
            ->orderBy('business_name')
            ->get(['id', 'name', 'business_name'])
            ->map(fn (User $vendor) => [
                'id' => $vendor->id,
                'label' => $vendor->business_name ?: $vendor->name,
            ]);

        return response()->json(['data' => $vendors]);
    }

    public function show(User $user): JsonResponse
    {
        $vendor = $this->findVendor($user);

        $earnings = FinancialTransaction::where('vendor_id', $vendor->id);

        return response()->json([
            'data' => new VendorResource($vendor->loadCount('services')),
            'summary' => [
                'active_services' => $vendor->services()->where('is_active', true)->count(),
                'suborders' => $vendor->vendorOrders()->count(),
                'completed_suborders' => $vendor->vendorOrders()->where('status', \App\Models\Order::STATUS_DELIVERED)->count(),
                'earnings_total' => number_format((float) (clone $earnings)->where('type', 'vendor_earning')->sum('amount'), 2, '.', ''),
                'payouts_paid' => number_format((float) (clone $earnings)->where('type', 'vendor_payout')->where('status', 'paid')->sum('amount'), 2, '.', ''),
            ],
        ]);
    }

    /** Approve or reject a vendor application. */
    public function updateApproval(Request $request, User $user): JsonResponse
    {
        $vendor = $this->findVendor($user);

        $validated = $request->validate([
            'approval_status' => ['required', 'in:approved,rejected'],
        ]);

        $allowed = [
            'pending' => ['approved', 'rejected'],
            'rejected' => ['approved'],      // a rejected application can be reconsidered
            'approved' => [],                // approved vendors are disabled, not "rejected"
        ];

        if (! in_array($validated['approval_status'], $allowed[$vendor->vendor_approval_status] ?? [], true)) {
            throw ValidationException::withMessages([
                'approval_status' => "This vendor is already {$vendor->vendor_approval_status}; that change is not allowed.",
            ]);
        }

        $vendor->vendor_approval_status = $validated['approval_status'];
        $vendor->save();

        // Tell the applicant (they cannot sign in until approved). A mail failure never undoes the decision.
        try {
            $vendor->notify(new ProviderApplicationDecision($vendor->vendor_approval_status === 'approved'));
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json([
            'message' => $vendor->vendor_approval_status === 'approved'
                ? 'Vendor application approved.'
                : 'Vendor application rejected.',
            'data' => new VendorResource($vendor),
        ]);
    }

    /** Disable or reactivate an approved vendor account. */
    public function updateStatus(Request $request, User $user): JsonResponse
    {
        $vendor = $this->findVendor($user);

        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        if ($vendor->vendor_approval_status !== 'approved') {
            throw ValidationException::withMessages([
                'is_active' => 'Only approved vendors can be disabled or reactivated. Review the application instead.',
            ]);
        }

        $vendor->is_active = $validated['is_active'];
        $vendor->save();

        return response()->json([
            'message' => $vendor->is_active ? 'Vendor account reactivated.' : 'Vendor account disabled.',
            'data' => new VendorResource($vendor),
        ]);
    }

    private function findVendor(User $user): User
    {
        abort_unless($user->isVendor(), 404, 'Vendor not found.');

        return $user;
    }
}
