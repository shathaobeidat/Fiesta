<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Purchase lifecycle (approved 2026-12-11): a booking exists only once it is paid.
 *
 *  - Unpaid checkouts are no longer bookings. A payment page is a "checkout attempt" that holds
 *    the planned bookings; the bag keeps its lines until Stripe confirms the payment, and only
 *    then are the bookings created (confirmed, or cancelled + refunded if the time was taken).
 *  - "Awaiting payment" (pending_payment), "Not paid" (expired) and "In progress" are removed.
 *    Fulfilment is now: confirmed → preparing → ready → completed (or cancelled).
 *
 * Existing data (nothing is lost):
 *  - Every unpaid booking is copied in full (order, service line, payment attempts) into
 *    checkout_attempts.archive, then removed from the bookings tables.
 *  - Unpaid bookings for today or later whose service / package is still offered go back to
 *    their customer's bag, unless the same line is already there.
 *  - Expired bookings that were paid and refunded become "cancelled" with their reason.
 *  - "In progress" bookings become "ready" (they complete automatically after their end time).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('checkout_attempts', function (Blueprint $table) {
            $table->id();
            $table->uuid('checkout_group')->index();
            $table->foreignId('customer_id')->constrained('users');
            $table->string('stripe_session_id')->nullable()->unique();
            $table->enum('status', ['open', 'paid', 'expired', 'failed'])->default('open');
            $table->decimal('amount', 10, 3);
            $table->string('currency', 3);
            $table->json('cart_item_ids')->nullable();
            $table->json('bookings')->nullable();   // the planned bookings (prices and times) for this page
            $table->json('archive')->nullable();    // unpaid bookings moved here by this migration
            $table->string('failure_reason', 500)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['customer_id', 'status']);
        });

        $this->moveUnpaidBookings();

        // Expired bookings that were paid and then refunded (the time had been taken): cancelled.
        DB::table('orders')->where('status', 'expired')->whereIn('payment_status', ['paid', 'refunded'])->update([
            'status' => 'cancelled',
            'cancelled_at' => DB::raw('COALESCE(cancelled_at, updated_at)'),
            'cancellation_reason' => DB::raw("COALESCE(cancellation_reason, 'The time was booked by another customer before this payment completed.')"),
        ]);
        DB::table('orders')->where('status', 'pending_payment')->where('payment_status', 'paid')->update(['status' => 'confirmed']);
        DB::table('orders')->where('status', 'in_progress')->update(['status' => 'ready']);

        DB::statement("ALTER TABLE orders MODIFY status ENUM('confirmed','preparing','ready','completed','cancelled') NOT NULL DEFAULT 'confirmed'");
        DB::statement("ALTER TABLE orders MODIFY payment_status ENUM('paid','refunded') NOT NULL DEFAULT 'paid'");

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['expires_at', 'in_progress_at']);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('in_progress_at')->nullable();
        });
        DB::statement("ALTER TABLE orders MODIFY status ENUM('pending_payment','confirmed','preparing','ready','in_progress','completed','expired','cancelled') NOT NULL DEFAULT 'pending_payment'");
        DB::statement("ALTER TABLE orders MODIFY payment_status ENUM('pending','paid','failed','refunded') NOT NULL DEFAULT 'pending'");
        // The archived unpaid bookings stay readable in checkout_attempts.archive until the table is dropped.
        Schema::dropIfExists('checkout_attempts');
    }

    private function moveUnpaidBookings(): void
    {
        $unpaid = DB::table('orders')
            ->whereIn('status', ['pending_payment', 'expired'])
            ->whereIn('payment_status', ['pending', 'failed'])
            ->get();
        if ($unpaid->isEmpty()) {
            return;
        }

        $today = CarbonImmutable::now(config('fiesta.timezone', 'Asia/Amman'))->toDateString();
        $now = now();

        foreach ($unpaid->groupBy(fn ($o) => $o->checkout_group.'|'.$o->customer_id) as $orders) {
            $ids = $orders->pluck('id')->all();
            $items = DB::table('order_items')->whereIn('order_id', $ids)->get()->keyBy('order_id');
            $transactions = DB::table('financial_transactions')->whereIn('order_id', $ids)->get();
            $first = $orders->first();

            DB::table('checkout_attempts')->insert([
                'checkout_group' => $first->checkout_group,
                'customer_id' => $first->customer_id,
                'status' => 'expired',
                'amount' => number_format($orders->sum(fn ($o) => (float) $o->total_amount), 3, '.', ''),
                'currency' => $transactions->first()->currency ?? 'JOD',
                'archive' => json_encode(['orders' => $orders->values(), 'order_items' => $items->values(), 'financial_transactions' => $transactions->values()]),
                'failure_reason' => 'Unpaid checkout moved out of bookings (2026-12-11).',
                'expires_at' => $first->expires_at,
                'created_at' => $first->created_at,
                'updated_at' => $now,
            ]);

            $this->restoreToBag($orders, $items, $today, $now);

            DB::table('financial_transactions')->whereIn('order_id', $ids)->delete();
            DB::table('order_items')->whereIn('order_id', $ids)->delete();
            DB::table('orders')->whereIn('id', $ids)->delete();
        }
    }

    /** Future unpaid lines whose service or package is still offered go back to the customer's bag. */
    private function restoreToBag($orders, $items, string $today, $now): void
    {
        $bookableService = fn ($id) => DB::table('services')
            ->join('categories', 'categories.id', '=', 'services.category_id')
            ->join('users', 'users.id', '=', 'services.vendor_id')
            ->where('services.id', $id)->whereNull('services.deleted_at')
            ->where('services.is_active', true)->where('categories.is_active', true)
            ->where('users.is_active', true)->where('users.vendor_approval_status', 'approved')
            ->exists();

        $future = $orders->filter(fn ($o) => ($items[$o->id]->event_date ?? '0000-00-00') >= $today);

        // Packages: one bag line per package of this checkout.
        foreach ($future->filter(fn ($o) => $items[$o->id]->package_id)->groupBy(fn ($o) => $items[$o->id]->package_id) as $packageId => $group) {
            // A curated package, or the customer's own AI Planner package (the same rule as the bag).
            $offered = DB::table('packages')->where('id', $packageId)->where('is_active', true)->whereNull('deleted_at')
                ->where(fn ($q) => $q->where('type', 'fiesta')->orWhere(fn ($ai) => $ai->where('type', 'ai')->where('customer_id', $group->first()->customer_id)))
                ->exists();
            $lines = $group->map(fn ($o) => $items[$o->id]);
            $date = $lines->first()->event_date;
            $exists = DB::table('cart_items')->where('user_id', $group->first()->customer_id)->where('item_type', 'package')
                ->where('package_id', $packageId)->whereDate('event_date', $date)->whereNull('deleted_at')->exists();
            if (! $offered || $exists) {
                continue;
            }
            DB::table('cart_items')->insert([
                'user_id' => $group->first()->customer_id, 'item_type' => 'package', 'package_id' => $packageId,
                'event_date' => $date, 'start_time' => $lines->min('start_time'), 'quantity' => 1,
                'guest_count' => $lines->first()->guest_count, 'delivery_area' => $group->first()->delivery_area,
                'event_address' => $group->first()->event_address, 'notes' => $group->first()->notes,
                'options' => json_encode([]), 'choices' => json_encode([]),
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        // Services: a dateless line (the date and place are chosen again at Checkout).
        foreach ($future->filter(fn ($o) => ! $items[$o->id]->package_id) as $order) {
            $item = $items[$order->id];
            if (! $item->service_id || ! $bookableService($item->service_id)) {
                continue;
            }
            $options = [];
            $choices = [];
            foreach (json_decode((string) $item->options_snapshot, true) ?: [] as $opt) {
                $key = (string) ($opt['key'] ?? '');
                if (str_contains($key, ':')) {
                    [$group, $choice] = explode(':', $key, 2);
                    $choices[$group] = $choice;
                } elseif ($key !== '') {
                    $options[] = $key;
                }
            }
            sort($options);
            ksort($choices);

            $same = DB::table('cart_items')->where('user_id', $order->customer_id)->where('item_type', 'service')
                ->where('service_id', $item->service_id)->whereNull('event_date')->whereNull('deleted_at')->get()
                ->contains(fn ($c) => (json_decode((string) $c->options, true) ?: []) == $options
                    && (json_decode((string) $c->choices, true) ?: []) == $choices
                    && trim((string) $c->notes) === trim((string) $order->notes));
            if ($same) {
                continue;
            }

            $perUnit = in_array($item->pricing_method_snapshot, ['per_item', 'duration'], true);
            DB::table('cart_items')->insert([
                'user_id' => $order->customer_id, 'item_type' => 'service', 'service_id' => $item->service_id,
                'quantity' => $perUnit ? (int) $item->quantity : 1,
                'guest_count' => $item->pricing_method_snapshot === 'per_person' ? $item->guest_count : null,
                'options' => json_encode(array_values($options)), 'choices' => json_encode((object) $choices),
                'notes' => $order->notes, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }
};
