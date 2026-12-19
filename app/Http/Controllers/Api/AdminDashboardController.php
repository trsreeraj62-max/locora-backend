<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Event;
use App\Models\Place;
use App\Models\Report;
use App\Models\Review;
use App\Models\Role;
use App\Models\Trip;
use App\Models\User;
use App\Models\VisitConfirmation;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class AdminDashboardController extends Controller
{
    public function index(): JsonResponse
    {
        $today = Carbon::today()->toDateString();

        $usersByRole = User::query()
            ->join('roles', 'users.role_id', '=', 'roles.id')
            ->select('roles.slug', DB::raw('COUNT(*) as count'))
            ->groupBy('roles.slug')
            ->pluck('count', 'slug');

        $topDistricts = Place::query()
            ->select('district', DB::raw('COUNT(*) as count'))
            ->where('verification_status', Place::STATUS_APPROVED)
            ->groupBy('district')
            ->orderByDesc('count')
            ->limit(8)
            ->get();

        $stats = [
            'users' => [
                'total' => User::count(),
                'active' => User::where('status', 'active')->count(),
                'suspended' => User::where('status', 'suspended')->count(),
                'visitors' => (int) ($usersByRole[Role::VISITOR] ?? 0),
                'contributors' => (int) ($usersByRole[Role::CONTRIBUTOR] ?? 0),
                'moderators' => (int) ($usersByRole[Role::MODERATOR] ?? 0),
                'admins' => (int) ($usersByRole[Role::ADMIN] ?? 0),
            ],
            'places' => [
                'total' => Place::count(),
                'approved' => Place::where('verification_status', Place::STATUS_APPROVED)->count(),
                'pending' => Place::where('verification_status', Place::STATUS_PENDING)->count(),
                'rejected' => Place::where('verification_status', Place::STATUS_REJECTED)->count(),
                'requires_reverification' => Place::where('verification_status', Place::STATUS_REVERIFICATION)->count(),
                'destinations' => Place::where('listing_type', Place::TYPE_PLACE)->count(),
                'businesses' => Place::where('listing_type', Place::TYPE_BUSINESS)->count(),
            ],
            'events' => [
                'total' => Event::count(),
                'approved' => Event::where('verification_status', Event::STATUS_APPROVED)->count(),
                'pending' => Event::where('verification_status', Event::STATUS_PENDING)->count(),
                'upcoming' => Event::where('verification_status', Event::STATUS_APPROVED)->whereDate('start_date', '>', $today)->count(),
                'ongoing' => Event::where('verification_status', Event::STATUS_APPROVED)
                    ->whereDate('start_date', '<=', $today)
                    ->whereRaw('COALESCE(end_date, start_date) >= ?', [$today])
                    ->count(),
                'past' => Event::where('verification_status', Event::STATUS_APPROVED)
                    ->whereRaw('COALESCE(end_date, start_date) < ?', [$today])
                    ->count(),
            ],
            'community' => [
                'reviews_total' => Review::count(),
                'reviews_published' => Review::where('status', 'published')->count(),
                'average_rating' => round((float) (Review::where('status', 'published')->avg('rating') ?? 0), 2),
                'visit_confirmations' => VisitConfirmation::count(),
                'trips_created' => Trip::count(),
                'categories_total' => Category::count(),
            ],
            'reports' => [
                'total' => Report::count(),
                'open' => Report::where('status', 'open')->count(),
                'reviewing' => Report::where('status', 'reviewing')->count(),
                'resolved' => Report::where('status', 'resolved')->count(),
            ],
            'top_districts' => $topDistricts,
        ];

        return $this->successResponse(
            $stats,
            'Admin dashboard statistics retrieved successfully.'
        );
    }
}
