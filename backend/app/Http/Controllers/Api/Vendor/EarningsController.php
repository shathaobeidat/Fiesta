<?php

namespace App\Http\Controllers\Api\Vendor;

use App\Http\Controllers\Controller;
use App\Models\FinancialTransaction;
use App\Services\Vendor\VendorBookings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/vendor/earnings — the provider's money, read-only, from FinancialTransaction rows.
 *
 * Earnings (type vendor_earning, one per paid booking):
 *   pending   = earned on a booking that is not completed yet
 *   available = the booking is completed; Fiesta owes this amount to the provider
 *   failed    = voided because the booking was cancelled (never counted in the totals)
 * "Available" is what Fiesta owes, not a balance the provider can withdraw from the site.
 *
 * Payouts (type vendor_payout) are transfers Fiesta made outside the site and recorded by an
 * admin: pending = recorded, transfer not confirmed yet; paid = transferred (with a reference).
 */
class EarningsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', 'in:pending,available,paid,failed'], // paid = transferred by Fiesta
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:50'],
        ]);
        $vendorId = $request->user()->id;

        $ledger = FinancialTransaction::query()
            ->where('vendor_id', $vendorId)
            ->where('type', FinancialTransaction::TYPE_VENDOR_EARNING)
            ->when($data['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->with(['order' => fn ($q) => $q->select('id', 'order_reference', 'status', 'vendor_id')->with('item:id,order_id,service_name_snapshot,event_date')])
            ->latest('id')
            ->paginate($data['per_page'] ?? 15)
            ->withQueryString();

        $payouts = FinancialTransaction::query()
            ->where('vendor_id', $vendorId)
            ->where('type', FinancialTransaction::TYPE_VENDOR_PAYOUT)
            ->latest('id')
            ->limit(50)
            ->get();

        $sum = fn ($rows, string $status) => number_format((float) $rows->where('status', $status)->sum('amount'), 3, '.', '');

        return response()->json([
            'data' => [
                'currency' => 'JOD',
                'totals' => [
                    'pending' => VendorBookings::earnings($vendorId, 'pending'),
                    'available' => VendorBookings::earnings($vendorId, 'available'),
                    'paid_out' => $sum($payouts, 'paid'),
                    'payouts_pending' => $sum($payouts, 'pending'),
                ],
                'ledger' => $ledger->getCollection()->map(fn (FinancialTransaction $t) => [
                    'id' => $t->id,
                    'amount' => (string) $t->amount,
                    'status' => $t->status,
                    'booking' => $t->order ? [
                        'id' => $t->order->id,
                        'reference' => $t->order->order_reference,
                        'status' => $t->order->status,
                        'service' => $t->order->item?->service_name_snapshot,
                        'event_date' => $t->order->item?->event_date?->toDateString(),
                    ] : null,
                    'created_at' => $t->created_at?->toIso8601String(),
                ])->values(),
                'payouts' => $payouts->map(fn (FinancialTransaction $t) => [
                    'id' => $t->id,
                    'amount' => (string) $t->amount,
                    'status' => $t->status,
                    'reference' => $t->transaction_reference,
                    'method' => $t->payment_method,
                    'paid_at' => $t->paid_at?->toIso8601String(),
                    'created_at' => $t->created_at?->toIso8601String(),
                ])->values(),
            ],
            'meta' => [
                'current_page' => $ledger->currentPage(),
                'last_page' => $ledger->lastPage(),
                'per_page' => $ledger->perPage(),
                'total' => $ledger->total(),
                'status_meanings' => [
                    'pending' => 'Earned on a booking that is not completed yet.',
                    'available' => 'Booking completed; Fiesta owes this amount to the provider (paid by transfer outside the site).',
                    'failed' => 'Voided because the booking was cancelled; not counted in the totals.',
                ],
            ],
        ]);
    }
}
