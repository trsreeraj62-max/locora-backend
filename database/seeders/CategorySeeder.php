<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['name' => 'Waterfalls', 'slug' => 'waterfalls', 'type' => 'place', 'icon' => 'droplets', 'description' => 'Hidden cascades and forest waterfalls across Kerala.'],
            ['name' => 'Viewpoints', 'slug' => 'viewpoints', 'type' => 'place', 'icon' => 'mountain', 'description' => 'Misty hilltops, sunrise ridges, and scenic valley outlooks.'],
            ['name' => 'Hidden Beaches', 'slug' => 'hidden-beaches', 'type' => 'place', 'icon' => 'waves', 'description' => 'Quiet coastal stretches and sunset points away from crowds.'],
            ['name' => 'Backwaters & Lakes', 'slug' => 'backwaters-lakes', 'type' => 'place', 'icon' => 'compass', 'description' => 'Calm canals, reservoirs, and lesser-known kayaking lagoons.'],
            ['name' => 'Heritage & Culture', 'slug' => 'heritage-culture', 'type' => 'place', 'icon' => 'landmark', 'description' => 'Historic shrines, colonial alleys, forts, and art spaces.'],
            ['name' => 'Food Shops', 'slug' => 'food-shops', 'type' => 'business', 'icon' => 'utensils', 'description' => 'Local chaya kada, toddy-style kitchens, bakeries, and authentic eateries.'],
            ['name' => 'Parking Facilities', 'slug' => 'parking-facilities', 'type' => 'business', 'icon' => 'car', 'description' => 'Verified safe car and bike parking near trailheads and towns.'],
            ['name' => 'Hostels & Homestays', 'slug' => 'hostels-homestays', 'type' => 'business', 'icon' => 'bed', 'description' => 'Budget backpacker hostels, eco-lodges, and family homestays.'],
            ['name' => 'Gaming Zones', 'slug' => 'gaming-zones', 'type' => 'business', 'icon' => 'gamepad-2', 'description' => 'PC cafes, console lounges, VR hubs, and indoor turf/board game spots.'],
            ['name' => 'Local Festivals', 'slug' => 'local-festivals', 'type' => 'event', 'icon' => 'sparkles', 'description' => 'Village festivals, temple poorams, art biennales, and cultural nights.'],
            ['name' => 'Treks & Meetups', 'slug' => 'treks-meetups', 'type' => 'event', 'icon' => 'footprints', 'description' => 'Community cleanups, sunrise hikes, photography walks, and workshops.'],
        ];

        foreach ($categories as $category) {
            Category::updateOrCreate(['slug' => $category['slug']], $category);
        }
    }
}
