<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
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

        $tokenName = $request->validated('device_name') ?: 'locora-web';
        $token = $user->createToken($tokenName)->plainTextToken;

        return $this->successResponse([
            'user' => new UserResource($user),
            'token' => $token,
            'token_type' => 'Bearer',
        ], 'Registration successful.', 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::with('role')->where('email', $request->validated('email'))->first();

        if (! $user || ! Hash::check($request->validated('password'), $user->password)) {
            return $this->errorResponse('Invalid email or password.', 401);
        }

        if ($user->status !== 'active') {
            return $this->errorResponse(
                'Your account is suspended. Please contact an administrator.',
                403
            );
        }

        $user->forceFill(['last_login_at' => now()])->save();

        $tokenName = $request->validated('device_name') ?: 'locora-web';
        $token = $user->createToken($tokenName)->plainTextToken;

        return $this->successResponse([
            'user' => new UserResource($user),
            'token' => $token,
            'token_type' => 'Bearer',
        ], 'Login successful.');
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('role');

        return $this->successResponse(
            new UserResource($user),
            'Authenticated user retrieved successfully.'
        );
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

        return $this->successResponse(null, $message);
    }
}
