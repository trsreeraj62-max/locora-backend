<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Event;
use App\Models\Place;
use App\Models\PlaceImage;
use App\Models\Report;
use App\Models\Review;
use App\Models\Role;
use App\Models\Trip;
use App\Models\User;
use App\Models\VerificationRecord;
use App\Models\VisitConfirmation;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class AdminDashboardController extends Controller
{
    public static function formatAuditActionLabel(VerificationRecord $r): string
    {
        $rawType = class_basename($r->verifiable_type);
        $type = match ($rawType) {
            'PlaceImage' => 'Gallery Photo',
            'Event' => 'Event',
            'Place' => 'Place',
            default => $rawType ?: 'Item',
        };
        $id = $r->verifiable_id;

        return match ($r->action) {
            'approved' => $rawType === 'Place' ? "Verified Place #{$id}" : "Approved {$type} #{$id}",
            'published_directly' => "Published {$type} #{$id} directly",
            'rejected' => "Rejected {$type} #{$id}",
            'correction_requested' => "Requested Correction for {$type} #{$id}",
            'marked_outdated', 'auto_outdated_12m' => "Marked {$type} #{$id} as Outdated",
            'reverification_requested', 'auto_recheck_6m' => "Flagged {$type} #{$id} as Needs Re-check",
            'location_updated' => "Updated Coordinates for {$type} #{$id}",
            default => ucfirst(str_replace('_', ' ', (string) ($r->action ?: $r->new_status))) . " {$type} #{$id}",
        };
    }

    public function index(): JsonResponse
    {
        $now = Carbon::now();
        $today = Carbon::today()->toDateString();

        $usersByRole = User::query()
            ->join('roles', 'users.role_id', '=', 'roles.id')
            ->whereIn('roles.slug', [Role::VISITOR, Role::CONTRIBUTOR])
            ->select('roles.slug', DB::raw('COUNT(*) as count'))
            ->groupBy('roles.slug')
            ->pluck('count', 'slug');

        // Mutually exclusive place status counts from live MySQL/MariaDB
        $placeStatuses = Place::query()
            ->select('verification_status', DB::raw('COUNT(*) as count'))
            ->groupBy('verification_status')
            ->pluck('count', 'verification_status');

        $topDistricts = Place::query()
            ->select('district', DB::raw('COUNT(*) as count'))
            ->whereIn('verification_status', [
                Place::STATUS_APPROVED,
                Place::STATUS_REVERIFICATION,
                Place::STATUS_OUTDATED,
            ])
            ->groupBy('district')
            ->orderByDesc('count')
            ->limit(14)
            ->get();

        // Monthly verified submissions from actual verified_at timestamps (MySQL & SQLite compatible)
        $verifiedDates = Place::query()
            ->whereNotNull('verified_at')
            ->whereIn('verification_status', [
                Place::STATUS_APPROVED,
                Place::STATUS_REVERIFICATION,
                Place::STATUS_OUTDATED,
            ])
            ->pluck('verified_at');

        $monthlyMap = [];
        foreach ($verifiedDates as $ts) {
            $ym = Carbon::parse($ts)->format('Y-m');
            $monthlyMap[$ym] = ($monthlyMap[$ym] ?? 0) + 1;
        }
        ksort($monthlyMap);
        $monthlySlice = array_slice($monthlyMap, -12, 12, true);

        $monthlyPlaces = [];
        foreach ($monthlySlice as $ym => $count) {
            $dt = Carbon::createFromFormat('Y-m', $ym)->startOfMonth();
            $monthlyPlaces[] = [
                'ym' => $ym,
                'month' => $dt->format('M Y'),
                'short_month' => $dt->format('M'),
                'count' => (int) $count,
            ];
        }

        $growthPercent = null;
        $growthLabel = null;
        if (count($monthlyPlaces) >= 2) {
            $prev = $monthlyPlaces[count($monthlyPlaces) - 2]['count'];
            $curr = $monthlyPlaces[count($monthlyPlaces) - 1]['count'];
            if ($prev > 0) {
                $growthPercent = round((($curr - $prev) / $prev) * 100, 1);
                $sign = $growthPercent > 0 ? '+' : '';
                $growthLabel = "{$sign}{$growthPercent}% vs prev month";
            }
        }

        // Real category distribution across publicly active places + published events
        $activePlaceCats = Place::query()
            ->join('categories', 'places.category_id', '=', 'categories.id')
            ->whereIn('places.verification_status', [
                Place::STATUS_APPROVED,
                Place::STATUS_REVERIFICATION,
                Place::STATUS_OUTDATED,
            ])
            ->select('categories.slug', DB::raw('COUNT(*) as count'))
            ->groupBy('categories.slug')
            ->pluck('count', 'slug');

        $publishedEventsCount = Event::where('verification_status', Event::STATUS_APPROVED)->count();

        $buckets = [
            'Tourist Places' => ['color' => '#075B36', 'count' => 0],
            'Healthcare' => ['color' => '#DC2626', 'count' => 0],
            'Food Shops' => ['color' => '#D97706', 'count' => 0],
            'Transport & Services' => ['color' => '#0284C7', 'count' => 0],
            'Hostels & Stays' => ['color' => '#6D28D9', 'count' => 0],
            'Parking' => ['color' => '#0369A1', 'count' => 0],
            'Gaming Zones' => ['color' => '#0F766E', 'count' => 0],
            'Events' => ['color' => '#BE123C', 'count' => $publishedEventsCount],
            'Other Categories' => ['color' => '#64748B', 'count' => 0],
        ];

        $slugToBucket = [
            'waterfalls' => 'Tourist Places',
            'viewpoints' => 'Tourist Places',
            'hidden-beaches' => 'Tourist Places',
            'backwaters-lakes' => 'Tourist Places',
            'heritage-culture' => 'Tourist Places',
            'tourist-destinations' => 'Tourist Places',
            'hidden-places' => 'Tourist Places',
            'beaches' => 'Tourist Places',
            'hill-stations' => 'Tourist Places',
            'trekking-hiking' => 'Tourist Places',
            'forts-monuments' => 'Tourist Places',
            'religious-places' => 'Tourist Places',
            'parks' => 'Tourist Places',
            'food-shops' => 'Food Shops',
            'restaurants' => 'Food Shops',
            'cafes' => 'Food Shops',
            'bakeries' => 'Food Shops',
            'hostels-homestays' => 'Hostels & Stays',
            'hotels' => 'Hostels & Stays',
            'resorts' => 'Hostels & Stays',
            'lodges' => 'Hostels & Stays',
            'parking-facilities' => 'Parking',
            'gaming-zones' => 'Gaming Zones',
            'sports-facilities' => 'Gaming Zones',
            'hospitals' => 'Healthcare',
            'clinics' => 'Healthcare',
            'pharmacies' => 'Healthcare',
            'medical-labs' => 'Healthcare',
            'petrol-pumps' => 'Transport & Services',
            'ev-charging' => 'Transport & Services',
            'bus-stations' => 'Transport & Services',
            'railway-stations' => 'Transport & Services',
            'police-stations' => 'Transport & Services',
            'fire-rescue' => 'Transport & Services',
            'taxi-services' => 'Transport & Services',
            'vehicle-repair' => 'Transport & Services',
            'atms' => 'Transport & Services',
            'banks' => 'Transport & Services',
            'supermarkets' => 'Transport & Services',
            'shopping-markets' => 'Transport & Services',
            'public-facilities' => 'Transport & Services',
        ];

        foreach ($activePlaceCats as $slug => $cnt) {
            $bucket = $slugToBucket[$slug] ?? 'Other Categories';
            $buckets[$bucket]['count'] += (int) $cnt;
        }

        $totalActiveForChart = array_sum(array_column($buckets, 'count'));
        $categoryDistribution = [];
        foreach ($buckets as $label => $meta) {
            if ($meta['count'] === 0) {
                continue;
            }
            $categoryDistribution[] = [
                'label' => $label,
                'count' => $meta['count'],
                'value' => $totalActiveForChart > 0 ? round(($meta['count'] / $totalActiveForChart) * 100, 1) : 0,
                'color' => $meta['color'],
            ];
        }
        usort($categoryDistribution, fn ($a, $b) => $b['count'] <=> $a['count']);

        $recentActivity = VerificationRecord::with('admin')
            ->latest()
            ->limit(10)
            ->get()
            ->map(fn (VerificationRecord $r) => [
                'id' => $r->id,
                'action' => $r->action ?? $r->new_status,
                'action_label' => self::formatAuditActionLabel($r),
                'target_type' => class_basename($r->verifiable_type),
                'target_id' => $r->verifiable_id,
                'previous_status' => $r->previous_status,
                'new_status' => $r->new_status,
                'reason' => $r->reason,
                'notes' => $r->notes,
                'admin_name' => $r->admin?->name ?? 'Administrator',
                'created_at' => $r->created_at?->toISOString(),
            ]);

        $stats = [
            'last_updated' => $now->toISOString(),
            'users' => [
                'visitors' => (int) ($usersByRole[Role::VISITOR] ?? 0),
                'contributors' => (int) ($usersByRole[Role::CONTRIBUTOR] ?? 0),
            ],
            'places' => [
                'total' => Place::count(),
                'pending' => (int) ($placeStatuses[Place::STATUS_PENDING] ?? 0),
                'approved' => (int) ($placeStatuses[Place::STATUS_APPROVED] ?? 0),
                'requires_reverification' => (int) ($placeStatuses[Place::STATUS_REVERIFICATION] ?? 0),
                'outdated' => (int) ($placeStatuses[Place::STATUS_OUTDATED] ?? 0),
                'rejected' => (int) ($placeStatuses[Place::STATUS_REJECTED] ?? 0),
                'destinations' => Place::where('listing_type', Place::TYPE_PLACE)->count(),
                'businesses' => Place::where('listing_type', Place::TYPE_BUSINESS)->count(),
            ],
            'community' => [
                'reviews_total' => Review::count(),
                'reviews_published' => Review::where('status', 'published')->count(),
                'average_rating' => round((float) (Review::where('status', 'published')->avg('rating') ?? 0), 2),
                'visit_confirmations' => VisitConfirmation::count(),
                'trips_created' => Trip::count(),
                'categories_total' => Category::count(),
            ],
            'monthly_places' => $monthlyPlaces,
            'monthly_growth' => [
                'percent' => $growthPercent,
                'label' => $growthLabel,
                'total_verified_with_dates' => $verifiedDates->count(),
            ],
            'category_distribution' => $categoryDistribution,
            'category_total_active' => $totalActiveForChart,
            'top_districts' => $topDistricts,
            'recent_activity' => $recentActivity,
        ];

        return $this->successResponse(
            $stats,
            'Admin dashboard statistics retrieved successfully.'
        );
    }
}
