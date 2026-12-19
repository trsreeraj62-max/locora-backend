<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = User::with('role')->latest();

        if ($search = $request->query('q')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('district', 'like', "%{$search}%");
            });
        }

        if ($roleSlug = $request->query('role')) {
            $query->whereHas('role', fn ($q) => $q->where('slug', $roleSlug));
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $perPage = min(50, max(1, (int) $request->query('per_page', 15)));
        $users = $query->paginate($perPage);

        return $this->paginatedResponse(
            $users,
            UserResource::collection($users->getCollection()),
            'Users retrieved successfully.'
        );
    }

    public function show(User $user): JsonResponse
    {
        $user->load('role');

        return $this->successResponse(
            new UserResource($user),
            'User retrieved successfully.'
        );
    }

    public function updateStatus(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(['active', 'suspended'])],
        ]);

        if ($user->id === $request->user()->id && $validated['status'] === 'suspended') {
            return $this->errorResponse('You cannot suspend your own account.', 422);
        }

        $user->update(['status' => $validated['status']]);

        if ($validated['status'] === 'suspended') {
            $user->tokens()->delete();
        }

        $user->load('role');

        return $this->successResponse(
            new UserResource($user),
            "User status updated to {$validated['status']}."
        );
    }

    public function updateRole(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'role' => ['required', 'string', Rule::in([
                Role::VISITOR,
                Role::CONTRIBUTOR,
                Role::MODERATOR,
                Role::ADMIN,
            ])],
        ]);

        if ($user->id === $request->user()->id && $validated['role'] !== Role::ADMIN) {
            return $this->errorResponse('You cannot remove your own administrator role.', 422);
        }

        $role = Role::where('slug', $validated['role'])->firstOrFail();
        $user->update(['role_id' => $role->id]);
        $user->load('role');

        return $this->successResponse(
            new UserResource($user),
            "User role updated to {$role->name}."
        );
    }
}
