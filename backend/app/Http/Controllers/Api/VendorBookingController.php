<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Vendor\VendorBookingResource;
use App\Models\FinancialTransaction;
use App\Models\Order;
use App\Services\Booking\CancellationService;
use App\Services\Vendor\VendorBookings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Provider bookings. The provider moves each paid booking forward one stage at a time
 * (Prepare → Ready → Delivered; delivered on or after the event day)
 * and can cancel one that has not started (the customer always gets a full refund).
 */
class VendorBookingController extends Controller
{
    /**
     * GET /api/vendor/bookings?view=active|delivered|cancelled
     *
     * Without page/per_page the response is unchanged for existing callers: every booking of
     * the view. With page or per_page it is paginated and accepts search (reference or service
     * name), status (one stage of the view) and date_from / date_to (event date). Active bookings
     * come soonest first; delivered and cancelled ones most recent event first.
     *
     * meta.counts: this provider's bookings per view, without search or date filters.
     * meta.earnings: this provider's vendor_earning totals (pending / available; failed rows excluded).
     */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'view' => ['nullable', 'in:active,delivered,cancelled'],
            'search' => ['nullable', 'string', 'max:100'],
            // One stage inside the view (e.g. active + confirmed = waiting to be prepared).
            'status' => ['nullable', 'in:'.implode(',', array_merge(...array_values(VendorBookings::VIEWS)))],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:50'],
        ]);
        $view = $data['view'] ?? 'active';
        $vendorId = $request->user()->id;

        $query = VendorBookings::withItem(VendorBookings::inView($vendorId, $view), $view === 'active' ? 'asc' : 'desc')
            ->with(VendorBookings::WITH);

        if (! empty($data['status'])) {
            if (! in_array($data['status'], VendorBookings::VIEWS[$view], true)) {
                throw ValidationException::withMessages(['status' => __('This stage is not part of the chosen list.')]);
            }
            $query->where('orders.status', $data['status']);
        }
        if ($search = trim((string) ($data['search'] ?? ''))) {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn ($q) => $q->where('orders.order_reference', 'like', $like)->orWhere('order_items.service_name_snapshot', 'like', $like));
        }
        if (! empty($data['date_from'])) {
            $query->where('order_items.event_date', '>=', $data['date_from']);
        }
        if (! empty($data['date_to'])) {
            $query->where('order_items.event_date', '<=', $data['date_to']);
        }

        $meta = [
            'view' => $view,
            'counts' => VendorBookings::counts($vendorId),
            'earnings' => [
                'pending' => VendorBookings::earnings($vendorId, 'pending'),
                'available' => VendorBookings::earnings($vendorId, 'available'),
            ],
        ];

        if (! isset($data['page']) && ! isset($data['per_page'])) {
            return response()->json(['data' => VendorBookingResource::collection($query->get())->resolve(), 'meta' => $meta]);
        }

        $page = $query->paginate($data['per_page'] ?? 15)->withQueryString();

        return response()->json([
            'data' => VendorBookingResource::collection($page->getCollection())->resolve(),
            'meta' => $meta + [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(), // results for this view with the search and date filters
            ],
        ]);
    }

    /** GET /api/vendor/bookings/{id} — one of this provider's visible bookings (404 otherwise). */
    public function show(Request $request, int $id): JsonResponse
    {
        $order = VendorBookings::base($request->user()->id)->with(VendorBookings::WITH)->findOrFail($id);

        return response()->json(['data' => (new VendorBookingResource($order))->detailed()->resolve()]);
    }

    /** PATCH /api/vendor/bookings/{id}/status { status } — the next stage only. */
    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['status' => ['required', 'in:'.implode(',', VendorBookingResource::NEXT)]]);

        $order = DB::transaction(function () use ($request, $id, $data) {
            $order = Order::with('item')->where('vendor_id', $request->user()->id)->lockForUpdate()->findOrFail($id);
            $next = VendorBookingResource::nextAction($order);

            if ($next === null || $next['status'] !== $data['status']) {
                throw ValidationException::withMessages(['status' => __('This booking cannot move to that stage now.')]);
            }
            // The service starts and ends on the event day, never earlier.
            if (! $next['available']) {
                throw ValidationException::withMessages(['status' => __('This can only be done on the day of the event.')]);
            }

            $order->forceFill(['status' => $data['status'], Order::STAGE_TIMESTAMPS[$data['status']] => now()])->save();

            // Delivered: the provider's earning and Fiesta's commission become available (same as the automatic delivery).
            if ($data['status'] === Order::STATUS_DELIVERED) {
                $order->transactions()
                    ->whereIn('type', [FinancialTransaction::TYPE_PLATFORM_COMMISSION, FinancialTransaction::TYPE_VENDOR_EARNING])
                    ->where('status', 'pending')
                    ->update(['status' => 'available', 'updated_at' => now()]);
            }

            return $order;
        });

        return response()->json(['data' => (new VendorBookingResource($order->load(VendorBookings::WITH)))->detailed()->resolve()]);
    }

    /**
     * POST /api/vendor/bookings/{id}/cancel { reason } — full refund to the customer.
     * The booking is cancelled at once; refund_status says whether Stripe already returned
     * the money ("refunded") or the refund is still "pending" (Fiesta retries it).
     */
    public function cancel(Request $request, int $id, CancellationService $cancellations): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $order = Order::where('vendor_id', $request->user()->id)->findOrFail($id);

        $order = $cancellations->cancel($order, $request->user(), $data['reason']);

        return response()->json(['data' => (new VendorBookingResource($order->load(VendorBookings::WITH)))->detailed()->resolve()]);
    }
}
