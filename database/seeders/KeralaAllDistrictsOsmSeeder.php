<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Location;
use App\Models\Place;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Idempotently imports real OpenStreetMap Nominatim listings for Kerala's
 * districts from database/seeders/data/kerala_all_districts_osm.json.
 * ZERO fabricated fields — every external listing stays clearly tagged.
 */
class KeralaAllDistrictsOsmSeeder extends Seeder
{
    public function run(): void
    {
        $jsonPath = database_path('seeders/data/kerala_all_districts_osm.json');
        if (! file_exists($jsonPath)) {
            $this->command?->warn("Missing {$jsonPath} — skipping Kerala OSM import.");
            return;
        }

        $rows = json_decode((string) file_get_contents($jsonPath), true);
        if (! is_array($rows) || empty($rows)) {
            return;
        }

        $owner = User::whereHas('role', fn ($q) => $q->where('slug', Role::ADMIN))->first() ?? User::first();
        if (! $owner) {
            return;
        }

        $categories = Category::all()->keyBy('slug');
        foreach ($rows as $row) {
            $cat = $categories->get($row['category_slug'] ?? '');
            if (! $cat || empty($row['external_id']) || empty($row['district'])) {
                continue;
            }

            if (Place::withTrashed()
                ->where('external_source', $row['external_source'] ?? 'openstreetmap_nominatim')
                ->where('external_id', $row['external_id'])
                ->exists()) {
                continue;
            }

            $locality = $row['locality'] ?: $row['district'];
            $loc = Location::firstOrCreate(
                [
                    'state' => 'Kerala',
                    'district' => $row['district'],
                    'slug' => Str::slug($locality) ?: Str::slug($row['district']),
                ],
                [
                    'name' => $locality,
                    'local_body_type' => 'locality',
                    'source' => 'openstreetmap_nominatim',
                    'is_active' => true,
                ]
            );

            $baseSlug = Str::slug("{$row['district']}-{$row['name']}") ?: 'kerala-place';
            $slug = Str::limit($baseSlug, 175, '');
            $c = 1;
            while (Place::withTrashed()->where('slug', $slug)->exists()) {
                $slug = Str::limit($baseSlug, 170, '') . '-' . $c++;
            }

            Place::create([
                'contributor_id' => $owner->id,
                'category_id' => $cat->id,
                'listing_type' => $cat->type === 'business' ? Place::TYPE_BUSINESS : Place::TYPE_PLACE,
                'name' => Str::limit($row['name'], 180, ''),
                'slug' => $slug,
                'short_description' => "{$cat->name} in {$locality}, {$row['district']} District. Sourced from OpenStreetMap.",
                'description' => "External map listing sourced from OpenStreetMap for {$row['name']} in {$locality}, {$row['district']} District, Kerala. Confirm hours, phone, and access directly before visiting.",
                'state' => 'Kerala',
                'district' => $row['district'],
                'location_id' => $loc->id,
                'locality' => $locality,
                'local_body_type' => $loc->local_body_type,
                'address' => Str::limit((string) ($row['address'] ?? "{$locality}, {$row['district']}, Kerala"), 250, ''),
                'postal_code' => isset($row['postal_code']) && preg_match('/^\d{6}$/', (string) $row['postal_code']) ? $row['postal_code'] : null,
                'latitude' => (float) $row['latitude'],
                'longitude' => (float) $row['longitude'],
                'entry_fee_type' => 'unknown',
                'hours_status' => 'unknown',
                'verification_status' => Place::STATUS_APPROVED,
                'data_source' => 'external_osm',
                'external_source' => $row['external_source'] ?? 'openstreetmap_nominatim',
                'external_id' => $row['external_id'],
            ]);
        }
    }
}
