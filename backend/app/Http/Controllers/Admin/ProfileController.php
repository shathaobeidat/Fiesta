<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\AdminResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;


class ProfileController extends Controller
{
    public function update(Request $request): JsonResponse
    {
        $admin = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($admin->id)],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s()]{6,30}$/'],
        ], [
            'phone.regex' => 'Use digits and + - ( ) only.',
        ]);

        $admin->fill($validated)->save();

        return response()->json([
            'message' => 'Profile updated.',
            'data' => new AdminResource($admin),
        ]);
    }

    public function updatePassword(Request $request): JsonResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password:web'],
            'password' => ['required', 'confirmed', 'different:current_password', Password::min(8)->letters()->mixedCase()->numbers()],
        ], [
            'current_password.current_password' => 'Your current password is incorrect.',
            'password.different' => 'Choose a password different from your current one.',
        ]);

        $admin = $request->user();
        $admin->password = $request->input('password'); // hashed by the model cast
        $admin->save();

        // Sign out other browsers that were using the old password, keep this session.
        Auth::guard('web')->logoutOtherDevices($request->input('password'));
        $request->session()->regenerate();

        return response()->json(['message' => 'Password changed. Other sessions have been signed out.']);
    }
}
