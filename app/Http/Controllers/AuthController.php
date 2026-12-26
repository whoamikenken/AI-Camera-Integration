<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditService;
use App\Services\SettingService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    /**
     * Authenticate user and issue Bearer token.
     */
    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
            'device_name' => 'nullable|string|max:64',
        ]);

        $throttleKey = Str::transliterate(Str::lower($request->email).'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return response()->json([
                'success' => false,
                'message' => "Too many login attempts. Please try again in {$seconds} seconds.",
            ], 429);
        }

        $user = User::where('email', $request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            RateLimiter::hit($throttleKey, 60);

            return response()->json([
                'success' => false,
                'message' => 'Invalid email or password.',
            ], 401);
        }

        if (! $user->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'Your account has been deactivated. Please contact an administrator.',
            ], 403);
        }

        RateLimiter::clear($throttleKey);

        $deviceName = $request->input('device_name', 'web-spa');
        $token = $user->createToken($deviceName)->plainTextToken;

        $user->load([
            'roles.permissions',
            'employee:id,user_id,employee_code,first_name,last_name,department_id,organization_id',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Login successful',
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'avatar' => $user->avatar,
                'organization_id' => $user->organization_id,
                'employee_id' => $user->employee?->id,
                'employee' => $user->employee,
                'roles' => $user->roles->pluck('slug'),
                'permissions' => $user->getAllPermissions(),
            ],
        ]);
    }

    /**
     * Revoke active access token.
     */
    public function logout(Request $request): JsonResponse
    {
        if ($request->user() && $request->user()->currentAccessToken()) {
            $request->user()->currentAccessToken()->delete();
        }

        return response()->json([
            'success' => true,
            'message' => 'Logged out successfully.',
        ]);
    }

    /**
     * Get current user profile.
     */
    public function profile(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user) {
            $user->load([
                'roles.permissions',
                'employee:id,user_id,employee_code,first_name,last_name,department_id,organization_id',
            ]);
        }

        return response()->json([
            'success' => true,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'avatar' => $user->avatar,
                'is_active' => $user->is_active,
                'organization_id' => $user->organization_id,
                'employee_id' => $user->employee?->id,
                'employee' => $user->employee,
                'roles' => $user->roles->pluck('slug'),
                'permissions' => $user->getAllPermissions(),
                'created_at' => $user->created_at,
            ],
        ]);
    }

    /**
     * Update user profile.
     */
    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'email' => 'sometimes|required|email|max:255|unique:users,email,'.$user->id,
            'phone' => 'nullable|string|max:32',
            'avatar' => 'nullable|string|max:255',
            'current_password' => 'required_with:password|string',
            'password' => 'nullable|string|min:8|confirmed',
        ]);

        if (! empty($validated['password'])) {
            if (! Hash::check($validated['current_password'], $user->password)) {
                return response()->json([
                    'success' => false,
                    'message' => 'The provided current password does not match our records.',
                    'errors' => ['current_password' => ['Incorrect current password.']],
                ], 422);
            }
            $user->password = Hash::make($validated['password']);
            $user->tokens()->delete();
        }

        if (isset($validated['name'])) {
            $user->name = $validated['name'];
        }
        if (isset($validated['email'])) {
            $user->email = $validated['email'];
        }
        if (array_key_exists('phone', $validated)) {
            $user->phone = $validated['phone'];
        }
        if (array_key_exists('avatar', $validated)) {
            $user->avatar = $validated['avatar'];
        }

        $user->save();

        return response()->json([
            'success' => true,
            'message' => 'Profile updated successfully.',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'avatar' => $user->avatar,
            ],
        ]);
    }

    /**
     * Change user password.
     */
    public function changePassword(Request $request): JsonResponse
    {
        $request->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $user = $request->user();

        if (! Hash::check($request->current_password, $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'The provided current password does not match our records.',
                'errors' => ['current_password' => ['Incorrect current password.']],
            ], 422);
        }

        $user->password = Hash::make($request->password);
        $user->save();
        $user->tokens()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Password updated successfully.',
        ]);
    }

    /**
     * Self-registration endpoint (gated by auth.allow_self_registration setting).
     */
    public function register(Request $request): JsonResponse
    {
        $allowed = filter_var(SettingService::get('auth.allow_self_registration', false), FILTER_VALIDATE_BOOLEAN);
        if (! $allowed) {
            return response()->json([
                'success' => false,
                'message' => 'Self-registration is currently disabled. Contact an administrator.',
            ], 403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:8|confirmed',
            'phone' => 'nullable|string|max:32',
            'device_name' => 'nullable|string|max:64',
        ]);

        $orgId = Organization::where('is_active', true)->value('id') ?? Organization::value('id');

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'phone' => $validated['phone'] ?? null,
            'organization_id' => $orgId,
            'is_active' => true,
        ]);

        $employeeRole = Role::where('slug', 'employee')->first();
        if ($employeeRole) {
            $user->syncRoles([$employeeRole->id]);
        }

        $user->load([
            'roles.permissions',
            'employee:id,user_id,employee_code,first_name,last_name,department_id,organization_id',
        ]);

        $token = $user->createToken($validated['device_name'] ?? 'web-spa')->plainTextToken;

        AuditService::log(
            'auth.register',
            $user,
            "User self-registered: {$user->email}",
            null,
            ['email' => $user->email],
            $user->organization_id
        );

        return response()->json([
            'success' => true,
            'message' => 'Account registered successfully.',
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'avatar' => $user->avatar,
                'organization_id' => $user->organization_id,
                'employee_id' => $user->employee?->id,
                'employee' => $user->employee,
                'roles' => $user->roles->pluck('slug'),
                'permissions' => $user->getAllPermissions(),
            ],
        ], 201);
    }

    /**
     * Issue password reset token into password_reset_tokens.
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => 'required|email',
        ]);

        $email = Str::lower(trim($validated['email']));
        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();

        if ($user && $user->is_active) {
            $plainToken = Str::random(64);
            DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $user->email],
                [
                    'token' => Hash::make($plainToken),
                    'created_at' => now(),
                ]
            );

            // Log safely without exposing secret token in production logs
            Log::info('Password reset requested.', [
                'user_id' => $user->id,
                'email' => $user->email,
                'token_preview' => app()->environment('local', 'testing') ? substr($plainToken, 0, 8).'...' : 'redacted',
            ]);

            AuditService::log(
                'auth.forgot_password',
                $user,
                "Password reset token issued for {$user->email}",
                null,
                null,
                $user->organization_id
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'If an account matches that email address, password reset instructions have been issued.',
        ]);
    }

    /**
     * Complete password reset using token from password_reset_tokens.
     */
    public function resetPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'token' => 'required|string',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $email = Str::lower(trim($validated['email']));
        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();

        $record = $user
            ? DB::table('password_reset_tokens')->where('email', $user->email)->first()
            : null;

        $isExpired = ! $record || ! $record->created_at || Carbon::parse($record->created_at)->lte(now()->subMinutes(60));
        if (! $user || ! $record || $isExpired || ! Hash::check($validated['token'], $record->token)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid or expired password reset token.',
                'errors' => ['token' => ['Invalid or expired password reset token.']],
            ], 422);
        }

        $user->password = Hash::make($validated['password']);
        $user->save();
        $user->tokens()->delete();

        DB::table('password_reset_tokens')->where('email', $user->email)->delete();

        AuditService::log(
            'auth.reset_password',
            $user,
            "Password reset completed for {$user->email}",
            null,
            null,
            $user->organization_id
        );

        return response()->json([
            'success' => true,
            'message' => 'Password has been reset successfully. Please sign in with your new password.',
        ]);
    }

    /**
     * List user permissions.
     */
    public function permissions(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'roles' => $request->user()->roles->pluck('slug'),
            'permissions' => $request->user()->getAllPermissions(),
        ]);
    }
}
