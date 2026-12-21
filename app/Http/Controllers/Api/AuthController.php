<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\DeclarationAcceptance;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class AuthController extends Controller
{
    public const SESSION_HOURS = 72;

    public function register(RegisterRequest $request): JsonResponse
    {
        $roleSlug = $request->validated('role', Role::VISITOR);
        $role = Role::where('slug', $roleSlug)->firstOrFail();

        $user = User::create([
            'role_id' => $role->id,
            'name' => $request->validated('name'),
            'email' => $request->validated('email'),
            'password' => Hash::make($request->validated('password')),
            'phone' => $request->validated('phone'),
            'district' => $request->validated('district'),
            'bio' => $request->validated('bio'),
            'status' => 'active',
            'last_login_at' => now(),
        ]);

        $user->load('role');

        // Securely record declaration acceptance using server-derived user ID & role.
        DeclarationAcceptance::create([
            'user_id' => $user->id,
            'declaration_version' => $request->validated('declaration_version') ?: DeclarationAcceptance::CURRENT_VERSION,
            'accepted' => true,
            'accepted_at' => now(),
            'role_at_acceptance' => $role->slug,
        ]);

        $tokenName = $request->validated('device_name') ?: 'locora-web';
        $expiresAt = now()->addHours(self::SESSION_HOURS);
        $token = $user->createToken($tokenName, ['*'], $expiresAt)->plainTextToken;

        return $this->successResponse([
            'user' => new UserResource($user),
            'token' => $token,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt->toISOString(),
            'session_duration_hours' => self::SESSION_HOURS,
        ], 'Registration successful.', 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::with('role')->where('email', $request->validated('email'))->first();

        if (! $user || ! Hash::check($request->validated('password'), $user->password)) {
            Log::warning('auth.login_failed', [
                'email' => $request->validated('email'),
                'ip' => $request->ip(),
            ]);

            return $this->errorResponse('Invalid email or password.', 401);
        }

        if ($user->status !== 'active') {
            return $this->errorResponse(
                'Your account is suspended. Please contact an administrator.',
                403
            );
        }

        // Remove any already-expired tokens for this user.
        $cutoff = now()->subHours(self::SESSION_HOURS);
        $user->tokens()
            ->where(function ($q) use ($cutoff) {
                $q->where(function ($sq) {
                    $sq->whereNotNull('expires_at')->where('expires_at', '<=', now());
                })->orWhere('created_at', '<=', $cutoff);
            })
            ->delete();

        $user->forceFill(['last_login_at' => now()])->save();

        $tokenName = $request->validated('device_name') ?: 'locora-web';
        $expiresAt = now()->addHours(self::SESSION_HOURS);
        $token = $user->createToken($tokenName, ['*'], $expiresAt)->plainTextToken;

        Log::info('auth.login_succeeded', [
            'user_id' => $user->id,
            'role' => $user->role?->slug,
            'ip' => $request->ip(),
        ]);

        return $this->successResponse([
            'user' => new UserResource($user),
            'token' => $token,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt->toISOString(),
            'session_duration_hours' => self::SESSION_HOURS,
        ], 'Login successful.');
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('role');
        $currentToken = $user->currentAccessToken();
        $expiresAt = $currentToken?->expires_at
            ?? ($currentToken?->created_at?->copy()->addHours(self::SESSION_HOURS));

        return response()->json([
            'success' => true,
            'message' => 'Authenticated user retrieved successfully.',
            'data' => new UserResource($user),
            'meta' => [
                'expires_at' => $expiresAt?->toISOString(),
                'session_duration_hours' => self::SESSION_HOURS,
            ],
        ]);
    }

    public function declaration(): JsonResponse
    {
        return $this->successResponse([
            'version' => DeclarationAcceptance::CURRENT_VERSION,
            'title' => DeclarationAcceptance::TITLE,
            'checkbox_label' => DeclarationAcceptance::CHECKBOX_LABEL,
            'points' => DeclarationAcceptance::declarationPoints(),
        ], 'Declaration retrieved successfully.');
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($request->boolean('all')) {
            $user->tokens()->delete();
            $message = 'Logged out from all devices successfully.';
        } else {
            $user->currentAccessToken()?->delete();
            $message = 'Logged out successfully.';
        }

        Log::info('auth.logout', [
            'user_id' => $user->id,
            'all_devices' => $request->boolean('all'),
            'ip' => $request->ip(),
        ]);

        return $this->successResponse(null, $message);
    }
}
