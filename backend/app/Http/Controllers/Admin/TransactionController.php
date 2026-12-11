<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\TransactionResource;
use App\Models\FinancialTransaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Finance records from financial_transactions.
 *
 * No payment or payout provider is connected. The only write action is
 * recording a vendor payout that was ALREADY transferred outside Fiesta
 * (business rule: a payout is marked paid only with its transfer reference).
 */
class TransactionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'type' => ['nullable', Rule::in(FinancialTransaction::TYPES)],
            'status' => ['nullable', Rule::in(FinancialTransaction::STATUSES)],
            'vendor_id' => ['nullable', 'integer', 'exists:users,id'],
            'search' => ['nullable', 'string', 'max:100'],
        ] + $this->dateRangeRules());

        // Filters shared by the table and the totals strip.
        $base = FinancialTransaction::query();

        if ($request->filled('status')) {
            $base->where('status', $request->query('status'));
        }
        if ($request->filled('vendor_id')) {
            $base->where('vendor_id', $request->integer('vendor_id'));
        }
        if ($request->filled('search')) {
            $term = $this->likeTerm($request->query('search'));
            $base->where(function ($q) use ($term) {
                $q->where('transaction_reference', 'like', $term)
                    ->orWhereHas('order', fn ($o) => $o->where('order_reference', 'like', $term))
                    ->orWhereHas('vendor', fn ($v) => $v->where('business_name', 'like', $term)->orWhere('name', 'like', $term));
            });
        }
        $this->applyDateRange($base, $request, 'created_at');

        // Totals per type for the current filters (ignoring the type filter itself).
        // Failed movements are left out unless the admin filters by status explicitly,
        // so a failed card payment never inflates "Customer payments".
        $totalsQuery = (clone $base)->when(! $request->filled('status'), fn ($q) => $q->where('status', '!=', 'failed'));
        $totals = collect(FinancialTransaction::TYPES)->mapWithKeys(fn ($type) => [
            $type => number_format((float) (clone $totalsQuery)->where('type', $type)->sum('amount'), 2, '.', ''),
        ]);

        $list = (clone $base)->with(['order.customer', 'order.item', 'vendor']);
        if ($request->filled('type')) {
            $list->where('type', $request->query('type'));
        }

        $page = $list->latest()->paginate($this->perPage($request))->withQueryString();

        return TransactionResource::collection($page)
            ->additional(['totals' => $totals])
            ->response();
    }

    /** GET /api/admin/transactions/{id} — one transaction (the payout page). */
    public function show(FinancialTransaction $transaction): TransactionResource
    {
        return new TransactionResource($transaction->load(['order.customer', 'order.item', 'vendor']));
    }

    /**
     * POST /api/admin/transactions/{earning}/pay-out — record the bank transfer of an AVAILABLE
     * vendor earning (2026-12-11). Fiesta collects the full payment and the admin pays each
     * provider later, outside Fiesta; this records that transfer:
     *  - a vendor_payout row (same order, vendor and amount) marked paid, with method, date and reference;
     *  - the earning becomes paid, so it leaves the vendor's "available" total.
     * Locked, so the same earning can never be paid out twice. Pending earnings (service not
     * delivered yet) and failed ones (cancelled bookings) cannot be paid out.
     */
    public function payOutEarning(Request $request, FinancialTransaction $transaction): JsonResponse
    {
        if ($transaction->type !== FinancialTransaction::TYPE_VENDOR_EARNING) {
            abort(422, 'Only vendor earnings can be paid out here.');
        }

        $validated = $request->validate([
            'payment_method' => ['required', 'string', 'max:100'],
            'transaction_reference' => ['required', 'string', 'max:255', Rule::unique('financial_transactions', 'transaction_reference')],
            'paid_at' => ['required', 'date', 'before_or_equal:now'],
            'confirm_transfer_completed' => ['accepted'],
        ], [
            'transaction_reference.required' => 'Enter the bank or transfer reference for the completed payout.',
            'transaction_reference.unique' => 'This transfer reference has already been recorded.',
            'paid_at.required' => 'Enter the date the transfer was completed.',
            'payment_method.required' => 'Enter how the payout was sent.',
            'confirm_transfer_completed.accepted' => 'Confirm that the transfer has actually been completed.',
        ]);

        $payout = DB::transaction(function () use ($transaction, $validated) {
            $earning = FinancialTransaction::whereKey($transaction->id)->lockForUpdate()->first();
            if ($earning->status !== 'available') {
                throw ValidationException::withMessages(['status' => $earning->status === 'paid'
                    ? 'This earning has already been paid out.'
                    : 'Only an available earning can be paid out (the booking must be delivered first).']);
            }

            $payout = new FinancialTransaction;
            $payout->forceFill([
                'order_id' => $earning->order_id,
                'vendor_id' => $earning->vendor_id,
                'type' => FinancialTransaction::TYPE_VENDOR_PAYOUT,
                'amount' => $earning->amount,
                'currency' => $earning->currency,
                'status' => 'paid',
                'payment_method' => $validated['payment_method'],
                'transaction_reference' => $validated['transaction_reference'],
                'paid_at' => $validated['paid_at'],
            ])->save();

            $earning->forceFill(['status' => 'paid', 'paid_at' => $validated['paid_at']])->save();

            return $payout;
        });

        return response()->json([
            'message' => 'Transfer recorded: the earning is now paid out.',
            'data' => new TransactionResource($payout->fresh(['order', 'vendor'])),
        ], 201);
    }

    public function recordPayout(Request $request, FinancialTransaction $transaction): JsonResponse
    {
        if ($transaction->type !== 'vendor_payout') {
            abort(422, 'Only vendor payout records can be updated here.');
        }

        if (! in_array($transaction->status, ['pending', 'available'], true)) {
            throw ValidationException::withMessages([
                'status' => 'This payout has already been closed and cannot be changed.',
            ]);
        }

        $validated = $request->validate([
            'status' => ['required', 'in:paid,failed'],
            'payment_method' => ['required_if:status,paid', 'nullable', 'string', 'max:100'],
            'transaction_reference' => [
                'required_if:status,paid', 'nullable', 'string', 'max:255',
                Rule::unique('financial_transactions', 'transaction_reference')->ignore($transaction->id),
            ],
            'paid_at' => ['required_if:status,paid', 'nullable', 'date', 'before_or_equal:now'],
            'confirm_transfer_completed' => ['required_if:status,paid', 'accepted_if:status,paid'],
        ], [
            'transaction_reference.required_if' => 'Enter the bank or transfer reference for the completed payout.',
            'paid_at.required_if' => 'Enter the date the transfer was completed.',
            'payment_method.required_if' => 'Enter how the payout was sent.',
            'confirm_transfer_completed.accepted_if' => 'Confirm that the transfer has actually been completed.',
            'confirm_transfer_completed.required_if' => 'Confirm that the transfer has actually been completed.',
        ]);

        DB::transaction(function () use ($transaction, $validated) {
            // Lock the row so two admins cannot record the same payout at once.
            $locked = FinancialTransaction::whereKey($transaction->id)->lockForUpdate()->first();

            if (! in_array($locked->status, ['pending', 'available'], true)) {
                throw ValidationException::withMessages(['status' => 'This payout was just updated by someone else.']);
            }

            $locked->status = $validated['status'];
            if ($validated['status'] === 'paid') {
                $locked->payment_method = $validated['payment_method'];
                $locked->transaction_reference = $validated['transaction_reference'];
                $locked->paid_at = $validated['paid_at'];
            }
            $locked->save();
        });

        return response()->json([
            'message' => $validated['status'] === 'paid' ? 'Payout recorded as paid.' : 'Payout marked as failed.',
            'data' => new TransactionResource($transaction->fresh(['order', 'vendor'])),
        ]);
    }
}
