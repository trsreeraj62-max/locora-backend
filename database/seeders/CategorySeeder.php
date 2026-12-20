<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            // Existing categories (preserved exactly)
            ['name' => 'Waterfalls', 'slug' => 'waterfalls', 'type' => 'place', 'icon' => 'droplets', 'description' => 'Cascades and forest waterfalls.'],
            ['name' => 'Viewpoints', 'slug' => 'viewpoints', 'type' => 'place', 'icon' => 'mountain', 'description' => 'Hilltops, sunrise ridges, and scenic outlooks.'],
            ['name' => 'Hidden Beaches', 'slug' => 'hidden-beaches', 'type' => 'place', 'icon' => 'waves', 'description' => 'Quiet coastal stretches and sunset points.'],
            ['name' => 'Backwaters & Lakes', 'slug' => 'backwaters-lakes', 'type' => 'place', 'icon' => 'compass', 'description' => 'Rivers, canals, lagoons, and lakes.'],
            ['name' => 'Heritage & Culture', 'slug' => 'heritage-culture', 'type' => 'place', 'icon' => 'landmark', 'description' => 'Historic shrines, forts, monuments, and art spaces.'],
            ['name' => 'Food Shops', 'slug' => 'food-shops', 'type' => 'business', 'icon' => 'utensils', 'description' => 'Local eateries, bakeries, and food shops.'],
            ['name' => 'Parking Facilities', 'slug' => 'parking-facilities', 'type' => 'business', 'icon' => 'car', 'description' => 'Car and bike parking areas.'],
            ['name' => 'Hostels & Homestays', 'slug' => 'hostels-homestays', 'type' => 'business', 'icon' => 'bed', 'description' => 'Hostels, eco-lodges, and homestays.'],
            ['name' => 'Gaming Zones', 'slug' => 'gaming-zones', 'type' => 'business', 'icon' => 'gamepad-2', 'description' => 'Gaming centres, cafes, and console lounges.'],
            ['name' => 'Local Festivals', 'slug' => 'local-festivals', 'type' => 'event', 'icon' => 'sparkles', 'description' => 'Village festivals, temple poorams, and cultural nights.'],
            ['name' => 'Treks & Meetups', 'slug' => 'treks-meetups', 'type' => 'event', 'icon' => 'footprints', 'description' => 'Community cleanups, sunrise hikes, and workshops.'],

            // Tourism & Nature
            ['name' => 'Tourist Destinations', 'slug' => 'tourist-destinations', 'type' => 'place', 'icon' => 'map-pin', 'description' => 'Popular and local tourist destinations.'],
            ['name' => 'Hidden Places', 'slug' => 'hidden-places', 'type' => 'place', 'icon' => 'compass', 'description' => 'Lesser-known local gems.'],
            ['name' => 'Beaches', 'slug' => 'beaches', 'type' => 'place', 'icon' => 'waves', 'description' => 'Beaches and coastal viewpoints.'],
            ['name' => 'Hill Stations', 'slug' => 'hill-stations', 'type' => 'place', 'icon' => 'mountain', 'description' => 'Highland and hill station spots.'],
            ['name' => 'Trekking & Hiking', 'slug' => 'trekking-hiking', 'type' => 'place', 'icon' => 'footprints', 'description' => 'Trekking routes and nature trails.'],
            ['name' => 'Forts & Monuments', 'slug' => 'forts-monuments', 'type' => 'place', 'icon' => 'landmark', 'description' => 'Forts, historical places, and monuments.'],
            ['name' => 'Religious & Cultural Places', 'slug' => 'religious-places', 'type' => 'place', 'icon' => 'landmark', 'description' => 'Temples, mosques, churches, and cultural shrines.'],

            // Healthcare & Emergency Services
            ['name' => 'Hospitals', 'slug' => 'hospitals', 'type' => 'business', 'icon' => 'hospital', 'description' => 'Hospitals and medical centres.'],
            ['name' => 'Clinics', 'slug' => 'clinics', 'type' => 'business', 'icon' => 'stethoscope', 'description' => 'Local medical clinics and doctors.'],
            ['name' => 'Pharmacies', 'slug' => 'pharmacies', 'type' => 'business', 'icon' => 'pill', 'description' => 'Medical stores and pharmacies.'],
            ['name' => 'Medical Laboratories', 'slug' => 'medical-labs', 'type' => 'business', 'icon' => 'flask', 'description' => 'Diagnostic and clinical labs.'],
            ['name' => 'Police Stations', 'slug' => 'police-stations', 'type' => 'business', 'icon' => 'shield', 'description' => 'Local police stations.'],
            ['name' => 'Fire & Rescue Stations', 'slug' => 'fire-rescue', 'type' => 'business', 'icon' => 'flame', 'description' => 'Fire and rescue service stations.'],

            // Transport & Vehicle Services
            ['name' => 'Petrol & Fuel Stations', 'slug' => 'petrol-pumps', 'type' => 'business', 'icon' => 'fuel', 'description' => 'Petrol, diesel, and fuel stations.'],
            ['name' => 'EV Charging Stations', 'slug' => 'ev-charging', 'type' => 'business', 'icon' => 'zap', 'description' => 'Electric vehicle charging points.'],
            ['name' => 'Bus Stations', 'slug' => 'bus-stations', 'type' => 'business', 'icon' => 'bus', 'description' => 'Bus stands and transit hubs.'],
            ['name' => 'Railway Stations', 'slug' => 'railway-stations', 'type' => 'business', 'icon' => 'train', 'description' => 'Railway stations and halts.'],
            ['name' => 'Taxi & Vehicle Services', 'slug' => 'taxi-services', 'type' => 'business', 'icon' => 'car', 'description' => 'Taxi stands, rentals, and vehicle services.'],
            ['name' => 'Vehicle Repair Centres', 'slug' => 'vehicle-repair', 'type' => 'business', 'icon' => 'wrench', 'description' => 'Car and bike workshops and service centres.'],

            // Food & Accommodation
            ['name' => 'Restaurants', 'slug' => 'restaurants', 'type' => 'business', 'icon' => 'utensils', 'description' => 'Restaurants and dining places.'],
            ['name' => 'Cafes', 'slug' => 'cafes', 'type' => 'business', 'icon' => 'coffee', 'description' => 'Coffee shops and cafes.'],
            ['name' => 'Bakeries', 'slug' => 'bakeries', 'type' => 'business', 'icon' => 'cake', 'description' => 'Local bakeries and sweet shops.'],
            ['name' => 'Hotels', 'slug' => 'hotels', 'type' => 'business', 'icon' => 'bed', 'description' => 'Hotels and city stays.'],
            ['name' => 'Resorts', 'slug' => 'resorts', 'type' => 'business', 'icon' => 'palm-tree', 'description' => 'Beach, hill, and backwater resorts.'],
            ['name' => 'Lodges', 'slug' => 'lodges', 'type' => 'business', 'icon' => 'bed', 'description' => 'Budget lodges and guest houses.'],

            // Entertainment & Recreation
            ['name' => 'Parks & Recreation', 'slug' => 'parks', 'type' => 'place', 'icon' => 'trees', 'description' => 'Public parks, playgrounds, and recreation centres.'],
            ['name' => 'Sports Facilities', 'slug' => 'sports-facilities', 'type' => 'business', 'icon' => 'trophy', 'description' => 'Stadiums, turfs, and sports complexes.'],
            ['name' => 'Shopping & Markets', 'slug' => 'shopping-markets', 'type' => 'business', 'icon' => 'shopping-bag', 'description' => 'Markets, malls, and shopping centres.'],

            // Other Useful Facilities
            ['name' => 'ATMs', 'slug' => 'atms', 'type' => 'business', 'icon' => 'credit-card', 'description' => 'Cash withdrawal ATMs.'],
            ['name' => 'Banks', 'slug' => 'banks', 'type' => 'business', 'icon' => 'landmark', 'description' => 'Commercial and cooperative bank branches.'],
            ['name' => 'Supermarkets', 'slug' => 'supermarkets', 'type' => 'business', 'icon' => 'shopping-cart', 'description' => 'Supermarkets and grocery stores.'],
            ['name' => 'Public Facilities', 'slug' => 'public-facilities', 'type' => 'business', 'icon' => 'building', 'description' => 'Libraries, post offices, and civic services.'],
        ];

        foreach ($categories as $category) {
            Category::updateOrCreate(['slug' => $category['slug']], $category);
        }
    }
}
