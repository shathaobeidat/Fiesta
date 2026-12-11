<?php

namespace App\Http\Controllers\Api;

use App\Services\Media\ImageStore;
use App\Http\Controllers\Controller;
use App\Http\Resources\Customer\CustomerResource;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Customer sign-up / sign-in for the React app.
 *
 * Laravel Sanctum "SPA authentication": the React app first calls
 * GET /sanctum/csrf-cookie, then these routes start a normal Laravel session
 * stored in an HttpOnly cookie (no token is kept in the browser's JavaScript).
 */
class AuthController extends Controller
{
    /** POST /api/auth/register */
    public function register(Request $request): JsonResponse
    {
        $this->ensureSession($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9 ]{7,20}$/'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ]);

        $user = new User($data);
        // role / is_active are not mass-assignable: a sign-up can only ever create a customer.
        $user->forceFill(['role' => User::ROLE_CUSTOMER, 'is_active' => true])->save();

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return response()->json(['message' => 'Account created.', 'data' => new CustomerResource($user)], 201);
    }

    /** POST /api/auth/login */
    /**
     * POST /api/auth/register-provider — a provider applies to sell on Fiesta (2026-12-08).
     * The account is created as a provider with approval "pending" and is NOT signed in:
     * it can use the provider workspace only after an admin approves it (Admin → Vendors →
     * Applications). Fiesta emails the decision to the provider.
     */
    public function registerProvider(Request $request): JsonResponse
    {
        $this->ensureSession($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^\+?[0-9 ]{7,20}$/'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
            'business_name' => ['required', 'string', 'max:255'],
            'business_name_ar' => ['nullable', 'string', 'max:255'],
            'business_city' => ['required', 'string', 'max:100'],
            'business_description' => ['nullable', 'string', 'max:3000'],
        ]);

        $user = new User($data);
        // role, is_active and approval are set here only, never from the request.
        $user->forceFill(['role' => User::ROLE_VENDOR, 'is_active' => true, 'vendor_approval_status' => 'pending'])->save();

        return response()->json([
            'message' => __('Thank you! Your application was sent to Fiesta. We will email you once it is reviewed.'),
            'data' => ['email' => $user->email, 'approval_status' => 'pending'],
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $this->ensureSession($request);

        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'remember' => ['sometimes', 'boolean'],
        ]);

        // One generic message for every failure, so the response never reveals which emails exist.
        // Customers, and approved providers (vendor dashboard, 2026-12-05). Admins sign in on the admin page.
        $attempt = [
            'email' => $credentials['email'],
            'password' => $credentials['password'],
            'is_active' => true,
            fn ($query) => $query->where(fn ($q) => $q->where('role', User::ROLE_CUSTOMER)
                ->orWhere(fn ($v) => $v->where('role', User::ROLE_VENDOR)->where('vendor_approval_status', 'approved'))),
        ];

        if (! Auth::guard('web')->attempt($attempt, $request->boolean('remember'))) {
            // A provider whose application is not approved yet: say so, but only once the password
            // is proven correct (otherwise the message would reveal which emails have applied).
            $applicant = User::where('email', $credentials['email'])->where('role', User::ROLE_VENDOR)->where('is_active', true)->first();
            if ($applicant && in_array($applicant->vendor_approval_status, ['pending', 'rejected'], true) && Hash::check($credentials['password'], $applicant->password)) {
                throw ValidationException::withMessages(['email' => $applicant->vendor_approval_status === 'pending'
                    ? __('Your provider application is waiting for Fiesta\'s approval. We will email you once it is reviewed.')
                    : __('Your provider application was not approved. Please contact Fiesta for details.')]);
            }
            throw ValidationException::withMessages(['email' => __('The email or password is incorrect.')]);
        }

        $request->session()->regenerate(); // prevents session fixation

        return response()->json(['message' => 'Signed in.', 'data' => new CustomerResource($request->user())]);
    }

    /** POST /api/auth/logout */
    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Signed out.']);
    }

    /** GET /api/auth/me — the signed-in customer and the bag count for the header. */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'data' => new CustomerResource($user),
            'meta' => [
                'cart_count' => $user->cartItems()->count(),
                'favorites_count' => $user->favorites()->count(),
            ],
        ]);
    }

    /** PUT /api/me/profile */
    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9 ]{7,20}$/'],
        ]);

        $user->update($data);

        return response()->json(['message' => 'Profile updated.', 'data' => new CustomerResource($user)]);
    }

    /**
     * POST /api/me/avatar (multipart: image) — the signed-in user's own profile picture
     * (customers at /api/me/avatar, providers at /api/vendor/me/avatar). Stored in avatars/{id};
     * the previous file is deleted when nothing else uses it.
     */
    public function updateAvatar(Request $request): JsonResponse
    {
        $request->validate(['image' => ImageStore::rules()]);
        $user = $request->user();
        $old = $user->avatar;
        $user->forceFill(['avatar' => ImageStore::store($request->file('image'), "avatars/{$user->id}")])->save();
        ImageStore::deleteIfUnused($old);

        return response()->json(['data' => new CustomerResource($user)]);
    }

    /** DELETE /api/me/avatar */
    public function destroyAvatar(Request $request): JsonResponse
    {
        $user = $request->user();
        $old = $user->avatar;
        $user->forceFill(['avatar' => null])->save();
        ImageStore::deleteIfUnused($old);

        return response()->json(['data' => new CustomerResource($user)]);
    }

    /** PUT /api/me/password */
    public function updatePassword(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', 'different:current_password', Password::min(8)->letters()->numbers()],
        ]);

        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => __('The current password is incorrect.')]);
        }

        $user->update(['password' => $data['password']]);
        Auth::guard('web')->logoutOtherDevices($data['password']);

        return response()->json(['message' => 'Password updated.']);
    }

    /**
     * POST /api/auth/forgot-password { email }
     * Emails a reset link to an active customer account. The answer is the same whether or not the
     * email exists (no account enumeration). Links expire after config('auth.passwords.users.expire') minutes.
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);

        PasswordBroker::broker()->sendResetLink([
            'email' => $data['email'],
            'role' => User::ROLE_CUSTOMER,
            'is_active' => true,
        ]);

        return response()->json(['message' => __('If an account exists for this email, we have sent a link to reset the password.')]);
    }

    /**
     * POST /api/auth/reset-password { token, email, password, password_confirmation }
     * Sets a new password with a valid link (same password rule as sign-up). Signs out "remember me"
     * sessions by rotating the remember token; the customer then logs in with the new password.
     */
    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ]);

        $status = PasswordBroker::broker()->reset(
            [
                'email' => $data['email'],
                'password' => $data['password'],
                'password_confirmation' => $request->input('password_confirmation'),
                'token' => $data['token'],
                'role' => User::ROLE_CUSTOMER,
                'is_active' => true,
            ],
            function (User $user, string $password) {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                event(new PasswordReset($user));
            },
        );

        if ($status !== PasswordBroker::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __('This reset link is invalid or has expired. Please request a new one.')]);
        }

        return response()->json(['message' => __('Your password has been changed. You can log in now.')]);
    }

    /** Sessions only exist for requests from the Fiesta frontend (a Sanctum "stateful" domain). */
    private function ensureSession(Request $request): void
    {
        abort_unless($request->hasSession(), 400, 'Sign in from the Fiesta website.');
    }
}
