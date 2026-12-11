<?php

namespace App\Http\Controllers\Api\Vendor;

use App\Http\Controllers\Controller;
use App\Models\BlockedDate;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Service;
use App\Models\ServiceRule;
use App\Services\Booking\AvailabilityService;
use App\Services\Vendor\VendorBookings;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The provider's availability: advance notice, service and provider booking limits, and
 * blocked dates. The public calendar and checkout read the same rules through
 * AvailabilityService, so a change here reaches customers at once. Weekly times were removed
 * on 2026-12-11: every day is open within Fiesta's working hours unless it is blocked.
 *
 * Blocked dates are stored one of two ways (enforced by a database check):
 *  - provider-wide: vendor_id set, service_id empty → every service of the provider
 *  - one service:   service_id set, vendor_id empty → that service only
 * and either once (one date) or every month (repeat_monthly: the same day of every month from
 * that date onward; months without that day, like the 31st in April, are skipped).
 *
 * Every change accepts preview=true: nothing is saved and the response lists the paid
 * bookings the change would affect. Paid bookings are never moved or cancelled by a change.
 */
class AvailabilityController extends Controller
{
    /** GET /api/vendor/availability?month=YYYY-MM&service_id= */
    public function index(Request $request, AvailabilityService $availability): JsonResponse
    {
        $data = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'service_id' => ['nullable', 'integer'],
        ]);
        $vendor = $request->user();
        $month = isset($data['month']) ? CarbonImmutable::createFromFormat('!Y-m', $data['month'], config('fiesta.timezone')) : VendorBookings::today()->startOfMonth();
        $from = $month->startOfMonth()->toDateString();
        $to = $month->endOfMonth()->toDateString();

        $services = $vendor->services()->with('rule')->orderByDesc('is_active')->orderBy('name')->get();
        $selected = isset($data['service_id']) ? $services->firstWhere('id', (int) $data['service_id']) : null;
        if (isset($data['service_id']) && ! $selected) {
            abort(404);
        }

        return response()->json(['data' => [
            'month' => $month->format('Y-m'),
            'today' => VendorBookings::today()->toDateString(),
            'week_starts_on' => 'sat',
            'hours' => AvailabilityService::hours(),
            // The "All services" rule: combined limits and an advance notice for every service.
            'limits' => ['max_daily_bookings' => $vendor->max_daily_bookings, 'max_weekly_bookings' => $vendor->max_weekly_bookings, 'advance_notice_days' => $vendor->advance_notice_days],
            'services' => $services->map(fn (Service $s) => [
                'id' => $s->id, 'name' => $s->name, 'name_ar' => $s->name_ar, 'is_active' => (bool) $s->is_active,
                'rule' => $this->rule($s->rule),
            ])->values(),
            // Blocked days of this month (one-time dates and the month's days of monthly rules),
            // and every monthly rule, for the list the provider manages.
            'blocks' => $this->blocks($vendor->id, $services->pluck('id')->all(), $month),
            'recurring' => $this->recurring($vendor->id, $services->pluck('id')->all()),
            'bookings' => $this->bookings($vendor->id, $from, $to)->map(fn ($b) => [
                'id' => $b->order_id, 'reference' => $b->reference, 'date' => $b->date, 'start_time' => $b->start,
                'service_id' => $b->service_id, 'service' => $b->service, 'status' => $b->status,
            ])->values(),
            // What customers see for the chosen service this month (same evaluator as the public calendar).
            'calendar' => $selected ? $availability->forMonth($selected, $month)['days'] : null,
        ]]);
    }

    /**
     * PATCH /api/vendor/availability/limits { max_daily_bookings, max_weekly_bookings, advance_notice_days, preview }
     * The "All services" rule. All three empty removes it.
     */
    public function updateLimits(Request $request): JsonResponse
    {
        $data = $request->validate([
            'max_daily_bookings' => ['present', 'nullable', 'integer', 'min:1', 'max:1000'],
            'max_weekly_bookings' => ['present', 'nullable', 'integer', 'min:1', 'max:5000'],
            'advance_notice_days' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:365'],
            'preview' => ['sometimes', 'boolean'],
        ]);
        $this->weeklyAtLeastDaily($data['max_daily_bookings'], $data['max_weekly_bookings'], 'max_weekly_bookings');

        $vendor = $request->user();
        $impact = $this->limitImpact($this->bookings($vendor->id, VendorBookings::today()->toDateString()), $data['max_daily_bookings'], $data['max_weekly_bookings'], 'provider');

        if (! ($data['preview'] ?? false)) {
            $vendor->forceFill(['max_daily_bookings' => $data['max_daily_bookings'], 'max_weekly_bookings' => $data['max_weekly_bookings']]
                + (array_key_exists('advance_notice_days', $data) ? ['advance_notice_days' => $data['advance_notice_days']] : []))->save();
        }

        return response()->json([
            'data' => ['max_daily_bookings' => $vendor->max_daily_bookings, 'max_weekly_bookings' => $vendor->max_weekly_bookings, 'advance_notice_days' => $vendor->advance_notice_days],
            'impact' => $impact,
            'saved' => ! ($data['preview'] ?? false),
        ]);
    }

    /** PATCH /api/vendor/services/{id}/availability { advance_notice_days, daily_limit, weekly_limit, preview } */
    public function updateService(Request $request, int $id): JsonResponse
    {
        $service = $request->user()->services()->with('rule')->findOrFail($id);
        $data = $request->validate([
            'advance_notice_days' => ['required', 'integer', 'min:0', 'max:365'],
            'daily_limit' => ['present', 'nullable', 'integer', 'min:1', 'max:1000'],
            'weekly_limit' => ['present', 'nullable', 'integer', 'min:1', 'max:5000'],
            'preview' => ['sometimes', 'boolean'],
        ]);
        $this->weeklyAtLeastDaily($data['daily_limit'], $data['weekly_limit'], 'weekly_limit');

        $future = $this->bookings($request->user()->id, VendorBookings::today()->toDateString())->where('service_id', $service->id);
        $impact = $this->limitImpact($future, $data['daily_limit'], $data['weekly_limit'], 'service');

        if (! ($data['preview'] ?? false)) {
            $rule = $service->rule ?? new ServiceRule(['service_id' => $service->id, 'min_quantity' => 1, 'max_quantity' => 1]);
            $rule->fill([
                'advance_notice_days' => $data['advance_notice_days'],
                'daily_limit' => $data['daily_limit'],
                'weekly_limit' => $data['weekly_limit'],
            ])->save();
            $service->setRelation('rule', $rule);
        }

        return response()->json(['data' => ['service_id' => $service->id, 'rule' => $this->rule($service->rule)], 'impact' => $impact, 'saved' => ! ($data['preview'] ?? false)]);
    }

    /**
     * POST /api/vendor/availability/blocks { date, repeat_monthly, service_id (empty = every service), reason, preview }
     * Duplicates are refused: the same date (or a date a monthly rule already covers), or a second
     * monthly rule for the same day. Paid bookings on the blocked days are listed in "impact" and
     * stay booked; the provider decides what to do with them.
     */
    public function storeBlock(Request $request): JsonResponse
    {
        $vendor = $request->user();
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.VendorBookings::today()->toDateString()],
            'repeat_monthly' => ['sometimes', 'boolean'],
            'service_id' => ['nullable', 'integer'],
            'reason' => ['nullable', 'string', 'max:500'],
            'preview' => ['sometimes', 'boolean'],
        ]);
        $serviceId = $data['service_id'] ?? null;
        if ($serviceId !== null && ! $vendor->services()->whereKey($serviceId)->exists()) {
            abort(404);
        }
        $monthly = (bool) ($data['repeat_monthly'] ?? false);
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $data['date'], config('fiesta.timezone'));

        return DB::transaction(function () use ($vendor, $data, $serviceId, $monthly, $date) {
            $scope = fn ($q) => $serviceId
                ? $q->where('service_id', $serviceId)
                : $q->where('vendor_id', $vendor->id)->whereNull('service_id');
            $rules = BlockedDate::where($scope)->where('repeat_monthly', true)->lockForUpdate()->get();
            $sameDayRule = $rules->first(fn (BlockedDate $b) => $b->blocked_date->day === $date->day);

            if ($monthly && $sameDayRule) {
                throw ValidationException::withMessages(['date' => __('Day :day is already blocked every month.', ['day' => $date->day])]);
            }
            if (! $monthly) {
                if ($sameDayRule && $sameDayRule->blocked_date->toDateString() <= $date->toDateString()) {
                    throw ValidationException::withMessages(['date' => __('This date is already blocked by a monthly rule (day :day).', ['day' => $date->day])]);
                }
                if (BlockedDate::where($scope)->where('repeat_monthly', false)->whereDate('blocked_date', $date->toDateString())->exists()) {
                    throw ValidationException::withMessages(['date' => __('This date is already blocked.')]);
                }
            }

            // Paid bookings on the day(s) this block covers: once, or that day of every month from now on.
            $impact = $this->bookings($vendor->id, $date->toDateString(), $monthly ? null : $date->toDateString())
                ->when($serviceId, fn ($c) => $c->where('service_id', $serviceId))
                ->filter(fn ($b) => ! $monthly || (int) substr($b->date, 8, 2) === $date->day)
                ->map(fn ($b) => $this->impactRow('blocked_date', $b))
                ->values()->all();

            $block = null;
            if (! ($data['preview'] ?? false)) {
                $block = BlockedDate::create([
                    'vendor_id' => $serviceId ? null : $vendor->id,
                    'service_id' => $serviceId,
                    'blocked_date' => $date->toDateString(),
                    'repeat_monthly' => $monthly,
                    'reason' => isset($data['reason']) && trim($data['reason']) !== '' ? trim($data['reason']) : null,
                ]);
            }

            return response()->json([
                'data' => $block ? $this->presentBlock($block->load('service:id,name,name_ar')) : null,
                'impact' => $impact,
                'saved' => $block !== null,
            ], $block ? 201 : 200);
        });
    }

    /** DELETE /api/vendor/availability/blocks/{id} — only this provider's own blocks. */
    public function destroyBlock(Request $request, int $id): JsonResponse
    {
        $vendor = $request->user();
        $block = BlockedDate::where(fn ($q) => $q->where('vendor_id', $vendor->id)
            ->orWhereIn('service_id', Service::where('vendor_id', $vendor->id)->select('id')))
            ->findOrFail($id);
        $block->delete();

        return response()->json(['data' => ['id' => $id, 'deleted' => true]]);
    }

    // ---------------------------------------------------------------------

    private function rule(?ServiceRule $rule): ?array
    {
        return $rule ? [
            'advance_notice_days' => $rule->advance_notice_days,
            'daily_limit' => $rule->daily_limit,
            'weekly_limit' => $rule->weekly_limit,
            'min_quantity' => $rule->min_quantity,
            'max_quantity' => $rule->max_quantity,
        ] : null;
    }

    private function weeklyAtLeastDaily(?int $daily, ?int $weekly, string $field): void
    {
        if ($daily !== null && $weekly !== null && $weekly < $daily) {
            throw ValidationException::withMessages([$field => __('The weekly limit cannot be lower than the daily limit.')]);
        }
    }

    /** The blocked days of one month: one-time dates, plus each monthly rule's day in this month. */
    private function blocks(int $vendorId, array $serviceIds, CarbonImmutable $month): Collection
    {
        $from = $month->startOfMonth()->toDateString();
        $to = $month->endOfMonth()->toDateString();
        $rows = BlockedDate::with('service:id,name,name_ar')
            ->where(fn ($q) => $q->where('vendor_id', $vendorId)->orWhereIn('service_id', $serviceIds ?: [0]))
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('repeat_monthly', false)->whereBetween('blocked_date', [$from, $to]))
                ->orWhere(fn ($q) => $q->where('repeat_monthly', true)->where('blocked_date', '<=', $to)))
            ->get();

        $list = collect();
        foreach ($rows as $b) {
            if (! $b->repeat_monthly) {
                $list->push($this->presentBlock($b));
                continue;
            }
            $day = $b->blocked_date->day;
            if ($day > $month->daysInMonth) {
                continue; // e.g. the 31st in a 30-day month
            }
            $date = $month->startOfMonth()->setDay($day)->toDateString();
            if ($date >= $b->blocked_date->toDateString()) {
                $list->push(['date' => $date] + $this->presentBlock($b));
            }
        }

        return $list->sortBy(fn ($b) => $b['date'].' '.($b['repeat_monthly'] ? 0 : 1).' '.$b['id'])->values();
    }

    /** Every monthly rule of the provider and its services. */
    private function recurring(int $vendorId, array $serviceIds): Collection
    {
        return BlockedDate::with('service:id,name,name_ar')
            ->where(fn ($q) => $q->where('vendor_id', $vendorId)->orWhereIn('service_id', $serviceIds ?: [0]))
            ->where('repeat_monthly', true)
            ->get()
            ->sortBy(fn (BlockedDate $b) => sprintf('%02d %s', $b->blocked_date->day, $b->service_id ? 1 : 0))
            ->map(fn (BlockedDate $b) => $this->presentBlock($b))
            ->values();
    }

    private function presentBlock(BlockedDate $b): array
    {
        return [
            'id' => $b->id,
            'date' => $b->blocked_date->toDateString(),
            'repeat_monthly' => (bool) $b->repeat_monthly,
            'day' => $b->blocked_date->day, // for monthly rules: the day of every month
            'since' => $b->blocked_date->toDateString(),
            'scope' => $b->service_id ? 'service' : 'provider',
            'service_id' => $b->service_id,
            'service' => $b->service ? ['name' => $b->service->name, 'name_ar' => $b->service->name_ar] : null,
            'reason' => $b->reason,
        ];
    }

    /** This provider's paid bookings that hold capacity, between two dates (open-ended without $to). */
    private function bookings(int $vendorId, string $from, ?string $to = null): Collection
    {
        return OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereNull('orders.deleted_at')
            ->where('orders.vendor_id', $vendorId)
            ->whereIn('orders.status', Order::FULFILLMENT_STAGES)
            ->where('orders.payment_status', 'paid')
            ->where('order_items.event_date', '>=', $from)
            ->when($to, fn ($q) => $q->where('order_items.event_date', '<=', $to))
            ->orderBy('order_items.event_date')->orderBy('order_items.start_time')
            ->get(['order_items.order_id', 'order_items.service_id', 'order_items.service_name_snapshot', 'order_items.event_date', 'order_items.start_time', 'orders.order_reference', 'orders.status'])
            ->map(fn ($i) => (object) [
                'order_id' => $i->order_id,
                'service_id' => $i->service_id,
                'service' => $i->service_name_snapshot,
                'reference' => $i->order_reference,
                'status' => $i->status,
                'date' => $i->event_date->toDateString(),
                'start' => substr((string) $i->start_time, 0, 5),
            ]);
    }

    private function impactRow(string $type, object $booking, array $extra = []): array
    {
        return ['type' => $type, 'booking_id' => $booking->order_id, 'reference' => $booking->reference, 'service' => $booking->service,
            'date' => $booking->date, 'start_time' => $booking->start] + $extra;
    }

    /** Bookings on days or weeks (Saturday → Friday) that already exceed the new limits. */
    private function limitImpact(Collection $bookings, ?int $daily, ?int $weekly, string $scope): array
    {
        $impact = [];
        if ($daily !== null) {
            foreach ($bookings->groupBy('date') as $date => $day) {
                if ($day->count() > $daily) {
                    foreach ($day as $b) {
                        $impact[] = $this->impactRow($scope.'_daily_limit', $b, ['booked' => $day->count(), 'limit' => $daily]);
                    }
                }
            }
        }
        if ($weekly !== null) {
            $weeks = $bookings->groupBy(fn ($b) => CarbonImmutable::parse($b->date)->startOfWeek(CarbonImmutable::SATURDAY)->toDateString());
            foreach ($weeks as $week) {
                if ($week->count() > $weekly) {
                    foreach ($week as $b) {
                        $impact[] = $this->impactRow($scope.'_weekly_limit', $b, ['booked' => $week->count(), 'limit' => $weekly]);
                    }
                }
            }
        }

        return $impact;
    }

}
