<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Place;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Imports genuine OpenStreetMap Nominatim listings from
 * database/seeders/data/kannur_osm_listings.json into `places` with:
 * - district = 'Kannur'
 * - area = 'kannur' | 'payyanur' | 'cherupuzha'
 * - data_source = 'external_osm'
 * - external_source = 'openstreetmap_nominatim'
 * - NO fabricated ratings, phones, opening hours, entry fees, or stock photos.
 */
class KannurAreasDataSeeder extends Seeder
{
    public function run(): void
    {
        $jsonPath = database_path('seeders/data/kannur_osm_listings.json');
        if (! file_exists($jsonPath)) {
            $this->command?->warn("Missing {$jsonPath} — skipping Kannur OSM import.");
            return;
        }

        $rows = json_decode((string) file_get_contents($jsonPath), true);
        if (! is_array($rows) || empty($rows)) {
            $this->command?->warn('No records in kannur_osm_listings.json.');
            return;
        }

        $owner = User::whereHas('role', fn ($q) => $q->where('slug', Role::ADMIN))->first()
            ?? User::first();

        if (! $owner) {
            $this->command?->error('No user account found to associate imported external listings.');
            return;
        }

        $categories = Category::all()->keyBy('slug');
        $inserted = 0;

        foreach ($rows as $row) {
            $cat = $categories->get($row['category_slug'] ?? '');
            if (! $cat) {
                continue;
            }

            $externalId = $row['external_id'] ?? null;
            $externalSource = $row['external_source'] ?? 'openstreetmap_nominatim';
            if (! $externalId) {
                continue;
            }

            $existing = Place::withTrashed()
                ->where('external_source', $externalSource)
                ->where('external_id', $externalId)
                ->first();

            if ($existing) {
                continue;
            }

            $baseSlug = Str::slug(($row['area'] ?? 'kannur') . '-' . ($row['name'] ?? 'place')) ?: 'kannur-place';
            $slug = Str::limit($baseSlug, 175, '');
            $counter = 1;
            while (Place::withTrashed()->where('slug', $slug)->exists()) {
                $slug = Str::limit($baseSlug, 170, '') . '-' . $counter;
                $counter++;
            }

            $areaLabel = match ($row['area'] ?? 'kannur') {
                'payyanur' => 'Payyanur',
                'cherupuzha' => 'Cherupuzha',
                default => 'Kannur',
            };

            Place::create([
                'contributor_id' => $owner->id,
                'category_id' => $cat->id,
                'listing_type' => $cat->type === 'business' ? Place::TYPE_BUSINESS : Place::TYPE_PLACE,
                'name' => Str::limit($row['name'], 180, ''),
                'slug' => $slug,
                'short_description' => "{$cat->name} in {$row['locality']}, {$areaLabel} (Kannur District). Sourced from OpenStreetMap.",
                'description' => "External map listing sourced from OpenStreetMap for {$row['name']} in {$row['locality']}, Kannur District. Please verify opening hours, contact details, and access directly before visiting.",
                'district' => 'Kannur',
                'area' => $row['area'] ?? 'kannur',
                'locality' => Str::limit($row['locality'] ?? $areaLabel, 120, ''),
                'address' => Str::limit($row['address'] ?? "{$areaLabel}, Kannur, Kerala", 255, ''),
                'postal_code' => $row['postal_code'] ?? null,
                'latitude' => (float) $row['latitude'],
                'longitude' => (float) $row['longitude'],
                'entry_fee_type' => 'unknown',
                'entry_fee' => null,
                'hours_status' => 'unknown',
                'weekly_hours' => null,
                'verification_status' => Place::STATUS_APPROVED,
                'data_source' => 'external_osm',
                'external_source' => $externalSource,
                'external_id' => $externalId,
                'verified_by' => null,
                'verified_at' => null,
            ]);
            $inserted++;
        }

        // Also assign existing Kannur-district community place (Madayipara) to Payyanur area cleanly
        Place::where('district', 'Kannur')
            ->whereNull('area')
            ->where('slug', 'like', '%madayipara%')
            ->update([
                'area' => 'payyanur',
                'locality' => 'Madayipara',
            ]);

        $this->command?->info("Imported {$inserted} genuine OpenStreetMap listings for Kannur, Payyanur, and Cherupuzha.");
    }
}
