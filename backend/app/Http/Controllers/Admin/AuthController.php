<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\AdminResource;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;


class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        // Sanctum only starts a session for requests coming from the admin pages
        // (a configured "stateful" domain). Anything else cannot sign in here.
        if (! $request->hasSession()) {
            return response()->json(['message' => 'Sign in from the Fiesta admin login page.'], 400);
        }

        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'remember' => ['sometimes', 'boolean'],
        ]);

        // Only active admin accounts can sign in here. The same generic message is
        // used for every failure so the response does not reveal which accounts exist.
        $attempt = [
            'email' => $credentials['email'],
            'password' => $credentials['password'],
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ];

        if (! Auth::guard('web')->attempt($attempt, $request->boolean('remember'))) {
            throw ValidationException::withMessages([
                'email' => 'These credentials do not match an active admin account.',
            ]);
        }

        // Prevent session fixation.
        $request->session()->regenerate();

        return response()->json([
            'message' => 'Signed in.',
            'data' => new AdminResource($request->user()),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Signed out.']);
    }

    /** The signed-in admin plus small counts used by the navigation badges. */
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'data' => new AdminResource($request->user()),
            'meta' => [
                'pending_vendor_applications' => User::vendors()->where('vendor_approval_status', 'pending')->count(),
                // Paid bookings not completed yet (one order = one booking).
                'orders_needing_follow_up' => Order::where('payment_status', 'paid')
                    ->whereIn('status', [Order::STATUS_CONFIRMED, Order::STATUS_PREPARING, Order::STATUS_READY, Order::STATUS_IN_PROGRESS])
                    ->count(),
                'currency' => config('fiesta.currency'),
            ],
        ]);
    }
}
