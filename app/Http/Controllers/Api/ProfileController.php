<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\UpdatePasswordRequest;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Services\ImageUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class ProfileController extends Controller
{
    public function __construct(private ImageUploadService $imageService)
    {
    }

    public function show(Request $request): JsonResponse
    {
        $user = $request->user()->load('role');

        return $this->successResponse(
            new UserResource($user),
            'Profile retrieved successfully.'
        );
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $user->update($request->validated());
        $user->load('role');

        return $this->successResponse(
            new UserResource($user),
            'Profile updated successfully.'
        );
    }

    public function updatePassword(UpdatePasswordRequest $request): JsonResponse
    {
        $user = $request->user();

        if (! Hash::check($request->validated('current_password'), $user->password)) {
            return $this->errorResponse('Current password is incorrect.', 422, [
                'current_password' => ['The current password is incorrect.'],
            ]);
        }

        $user->update([
            'password' => Hash::make($request->validated('password')),
        ]);

        // Revoke all other tokens while keeping the current active session token alive.
        $currentTokenId = $user->currentAccessToken()?->id;
        $user->tokens()->when($currentTokenId, fn ($q) => $q->where('id', '!=', $currentTokenId))->delete();

        return $this->successResponse(null, 'Password updated successfully.');
    }

    public function uploadAvatar(Request $request): JsonResponse
    {
        $request->validate([
            'avatar' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $user = $request->user();
        $oldPath = $user->avatar_path;

        $path = $this->imageService->store($request->file('avatar'), 'avatars');
        $user->update(['avatar_path' => $path]);

        if ($oldPath) {
            $this->imageService->delete($oldPath);
        }

        $user->load('role');

        return $this->successResponse(
            new UserResource($user),
            'Profile image updated successfully.'
        );
    }
}
