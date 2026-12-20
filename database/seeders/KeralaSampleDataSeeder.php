<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Event;
use App\Models\Place;
use App\Models\Review;
use App\Models\SavedPlace;
use App\Models\User;
use App\Models\VerificationRecord;
use App\Models\VisitConfirmation;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class KeralaSampleDataSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            return;
        }

        $contributor = User::where('email', 'contributor@locora.test')->first();
        $admin = User::where('email', 'admin@locora.test')->first();
        $visitor = User::where('email', 'visitor@locora.test')->first();

        if (! $contributor || ! $admin || ! $visitor) {
            return;
        }

        $categories = Category::pluck('id', 'slug');

        $placesData = [
            // Hidden Places: Waterfalls, Viewpoints, Backwaters, Heritage
            [
                'slug' => 'thoompoormuzhi-secret-cascade',
                'name' => 'Thoompoormuzhi Secret Cascade',
                'category' => 'waterfalls',
                'listing_type' => Place::TYPE_PLACE,
                'district' => 'Thrissur',
                'address' => 'Near Athirappilly Forest Checkpost Road, Chalakudy',
                'latitude' => 10.2962,
                'longitude' => 76.4706,
                'entry_fee' => 20,
                'opening_hours' => '08:00 AM - 05:00 PM',
                'facilities' => ['Parking Nearby', 'Restrooms', 'Walking Trail', 'Drinking Water'],
                'best_time_to_visit' => 'September to January',
                'description' => 'A tranquil forest waterfall tucked away from the busy Chalakudy route, known for clear rock pools and butterfly sightings during post-monsoon mornings.',
                'verification_status' => Place::STATUS_APPROVED,
                'verified_days_ago' => 18,
                'is_featured' => true,
            ],
            [
                'slug' => 'meesapulimala-ridge-viewpoint',
                'name' => 'Kolukkumalai Lower Ridge Viewpoint',
                'category' => 'viewpoints',
                'listing_type' => Place::TYPE_PLACE,
                'district' => 'Idukki',
                'address' => 'Suryanelli Tea Estate Road, Munnar',
                'latitude' => 10.0758,
                'longitude' => 77.2225,
                'entry_fee' => 0,
                'opening_hours' => '05:00 AM - 06:00 PM',
                'facilities' => ['Sunrise Spot', '4x4 Access', 'Photography Point'],
                'best_time_to_visit' => 'October to March',
                'description' => 'A lesser-known ridge below Kolukkumalai offering uninterrupted cloud-bed sunrises over the Western Ghats without peak-hour jeep congestion.',
                'verification_status' => Place::STATUS_APPROVED,
                'verified_days_ago' => 12,
                'is_featured' => true,
            ],
            [
                'slug' => 'kumbalangi-mangrove-walk',
                'name' => 'Kumbalangi Quiet Mangrove Walk',
                'category' => 'backwaters-lakes',
                'listing_type' => Place::TYPE_PLACE,
                'district' => 'Ernakulam',
                'address' => 'South Kumbalangi Bund Road, Kochi',
                'latitude' => 9.8655,
                'longitude' => 76.2833,
                'entry_fee' => 0,
                'opening_hours' => '06:00 AM - 07:30 PM',
                'facilities' => ['Walking Trail', 'Chinese Fishing Nets', 'Sunset View'],
                'best_time_to_visit' => 'November to February',
                'description' => 'A peaceful waterside embankment lined with mangroves and traditional fishing nets, ideal for quiet evening walks and golden-hour photography.',
                'verification_status' => Place::STATUS_APPROVED,
                'verified_days_ago' => 30,
                'is_featured' => true,
            ],
            [
                'slug' => 'madayipara-cliff-waterfall',
                'name' => 'Madayipara Seasonal Falls & Laterite Plateau',
                'category' => 'waterfalls',
                'listing_type' => Place::TYPE_PLACE,
                'district' => 'Kannur',
                'address' => 'Pazhayangadi, Madayi',
                'latitude' => 12.0329,
                'longitude' => 75.2572,
                'entry_fee' => 0,
                'opening_hours' => '06:00 AM - 06:30 PM',
                'facilities' => ['Open Trail', 'Biodiversity Zone', 'Viewpoint'],
                'best_time_to_visit' => 'July to October',
                'description' => 'During monsoon months, small emerald streams spill off the flat laterite plateau surrounded by rare wildflowers and sweeping views toward the Arabian Sea.',
                'verification_status' => Place::STATUS_APPROVED,
                'verified_days_ago' => 45,
                'is_featured' => false,
            ],
            [
                'slug' => 'kappil-quiet-sandbar',
                'name' => 'Kappil North Sandbar Beach',
                'category' => 'hidden-beaches',
                'listing_type' => Place::TYPE_PLACE,
                'district' => 'Thiruvananthapuram',
                'address' => 'Edava-Kappil Coastal Road, Varkala',
                'latitude' => 8.7785,
                'longitude' => 76.6788,
                'entry_fee' => 0,
                'opening_hours' => 'Open 24 hours',
                'facilities' => ['Parking Nearby', 'Coastal Bridge', 'Sunset Point'],
                'best_time_to_visit' => 'October to March',
                'description' => 'A narrow golden sandbar separating the calm backwater lake from the ocean, far quieter than the main Varkala cliff stretch.',
                'verification_status' => Place::STATUS_APPROVED,
                'verified_days_ago' => 25,
                'is_featured' => false,
            ],
            [
                'slug' => 'cheeyappara-upper-viewpoint',
                'name' => 'Valara Upper Valley Viewpoint',
                'category' => 'viewpoints',
                'listing_type' => Place::TYPE_PLACE,
                'district' => 'Idukki',
                'address' => 'NH85 Near Valara, Adimali',
                'latitude' => 10.0456,
                'longitude' => 76.8261,
                'entry_fee' => 0,
                'opening_hours' => '06:00 AM - 06:00 PM',
                'facilities' => ['Roadside Pullout', 'Tea Stall Nearby'],
                'best_time_to_visit' => 'August to February',
                'description' => 'A newly submitted scenic hairpin bend overlooking dense mist-covered valleys. Awaiting administrator verification of safe parking access.',
                'verification_status' => Place::STATUS_PENDING,
                'verified_days_ago' => null,
                'is_featured' => false,
            ],

            // Local Businesses stored inside places with listing_type = 'business'
            [
                'slug' => 'kuttanad-kitchen-thattukada',
                'name' => 'Kuttanad Heritage Kitchen & Chaya Kada',
                'category' => 'food-shops',
                'listing_type' => Place::TYPE_BUSINESS,
                'district' => 'Alappuzha',
                'address' => 'Boat Jetty Link Road, Champakulam',
                'latitude' => 9.4126,
                'longitude' => 76.4102,
                'entry_fee' => 0,
                'opening_hours' => '07:00 AM - 09:30 PM',
                'facilities' => ['Dine-In', 'Takeaway', 'UPI Accepted', 'Family Seating'],
                'best_time_to_visit' => 'Lunch & Evening Tea',
                'contact_phone' => '+91 94470 11223',
                'price_range' => '₹100 - ₹300',
                'description' => 'Family-run riverside eatery serving appam, duck roast, karimeen pollichathu, and strong meter-chai brewed fresh all day.',
                'verification_status' => Place::STATUS_APPROVED,
                'verified_days_ago' => 9,
                'is_featured' => true,
            ],
            [
                'slug' => 'malabar-spices-street-bakery',
                'name' => 'Calicut Halwa & Sulaimani Corner',
                'category' => 'food-shops',
                'listing_type' => Place::TYPE_BUSINESS,
                'district' => 'Kozhikode',
                'address' => 'SM Street South Lane, Kozhikode',
                'latitude' => 11.2488,
                'longitude' => 75.7839,
                'entry_fee' => 0,
                'opening_hours' => '09:30 AM - 10:30 PM',
                'facilities' => ['Takeaway', 'UPI Accepted', 'Evening Snacks'],
                'contact_phone' => '+91 94470 22334',
                'price_range' => '₹50 - ₹250',
                'description' => 'Third-generation sweet shop known for warm black coconut halwa, unnakaya, and spiced Malabar sulaimani tea.',
                'verification_status' => Place::STATUS_APPROVED,
                'verified_days_ago' => 21,
                'is_featured' => false,
            ],
            [
                'slug' => 'fort-kochi-safe-park',
                'name' => 'Fort Kochi Heritage Safe Parking Hub',
                'category' => 'parking-facilities',
                'listing_type' => Place::TYPE_BUSINESS,
                'district' => 'Ernakulam',
                'address' => 'Bastian Street Junction, Fort Kochi',
                'latitude' => 9.9639,
                'longitude' => 76.2429,
                'entry_fee' => 40,
                'opening_hours' => '06:00 AM - 11:00 PM',
                'facilities' => ['CCTV', 'Car Parking', 'Bike Parking', 'EV Charging', 'Restrooms'],
                'contact_phone' => '+91 94470 33445',
                'price_range' => '₹20/hr Bike, ₹40/hr Car',
                'description' => 'Verified gated parking compound within 300m of Fort Kochi beach, offering shaded bike bays, CCTV monitoring, and clean washrooms.',
                'verification_status' => Place::STATUS_APPROVED,
                'verified_days_ago' => 7,
                'is_featured' => false,
            ],
            [
                'slug' => 'wayanad-pine-backpackers-hostel',
                'name' => 'Mist & Pine Backpackers Hostel',
                'category' => 'hostels-homestays',
                'listing_type' => Place::TYPE_BUSINESS,
                'district' => 'Wayanad',
                'address' => 'Meppadi Forest Lane, Kalpetta',
                'latitude' => 11.5542,
                'longitude' => 76.1337,
                'entry_fee' => 0,
                'opening_hours' => '24/7 Check-in',
                'facilities' => ['Free Wi-Fi', 'Dorm Beds', 'Private Rooms', 'Parking', 'Common Kitchen', 'Campfire'],
                'contact_phone' => '+91 94470 44556',
                'contact_email' => 'hello@mistandpine.example',
                'price_range' => '₹550 - ₹1,800/night',
                'description' => 'Cozy eco-hostel run by local trekkers offering bunk beds, homemade Kerala breakfast, route maps for hidden trails, and workspace Wi-Fi.',
                'verification_status' => Place::STATUS_APPROVED,
                'verified_days_ago' => 15,
                'is_featured' => true,
            ],
            [
                'slug' => 'kochi-pixel-arena-gaming-zone',
                'name' => 'Pixel Arena Kochi Gaming Zone',
                'category' => 'gaming-zones',
                'listing_type' => Place::TYPE_BUSINESS,
                'district' => 'Ernakulam',
                'address' => '2nd Floor, Edappally Toll Junction, Kochi',
                'latitude' => 10.0261,
                'longitude' => 76.3085,
                'entry_fee' => 100,
                'opening_hours' => '10:00 AM - 11:30 PM',
                'facilities' => ['High-Spec PCs', 'PS5 Lounge', 'VR Pods', 'AC', 'Snacks Bar', 'Parking'],
                'contact_phone' => '+91 94470 55667',
                'price_range' => '₹100 - ₹300/hr',
                'description' => 'Community gaming lounge featuring 240Hz RTX esports rigs, PS5 couch co-op booths, weekend Valorant tournaments, and chilled snacks.',
                'verification_status' => Place::STATUS_APPROVED,
                'verified_days_ago' => 5,
                'is_featured' => false,
            ],
            [
                'slug' => 'trivandrum-old-arcade-reverify',
                'name' => 'Capital Board Game & Console Hub',
                'category' => 'gaming-zones',
                'listing_type' => Place::TYPE_BUSINESS,
                'district' => 'Thiruvananthapuram',
                'address' => 'Statue Junction Lane, Palayam',
                'latitude' => 8.5008,
                'longitude' => 76.9482,
                'entry_fee' => 80,
                'opening_hours' => '11:00 AM - 10:00 PM',
                'facilities' => ['Board Games', 'PS5', 'AC', 'UPI Accepted'],
                'contact_phone' => '+91 94470 66778',
                'price_range' => '₹80 - ₹200/hr',
                'description' => 'Cozy student hangout for board games and consoles. Flagged for re-verification after reported opening-hours change.',
                'verification_status' => Place::STATUS_REVERIFICATION,
                'verified_days_ago' => 180,
                'is_featured' => false,
            ],
        ];

        $createdPlaces = [];

        foreach ($placesData as $item) {
            $verifiedAt = $item['verified_days_ago'] !== null
                ? Carbon::now()->subDays($item['verified_days_ago'])
                : null;

            $place = Place::updateOrCreate(
                ['slug' => $item['slug']],
                [
                    'contributor_id' => $contributor->id,
                    'category_id' => $categories[$item['category']],
                    'listing_type' => $item['listing_type'],
                    'name' => $item['name'],
                    'description' => $item['description'],
                    'district' => $item['district'],
                    'address' => $item['address'],
                    'latitude' => $item['latitude'],
                    'longitude' => $item['longitude'],
                    'entry_fee' => $item['entry_fee'],
                    'opening_hours' => $item['opening_hours'],
                    'facilities' => $item['facilities'],
                    'best_time_to_visit' => $item['best_time_to_visit'] ?? null,
                    'contact_phone' => $item['contact_phone'] ?? null,
                    'contact_email' => $item['contact_email'] ?? null,
                    'price_range' => $item['price_range'] ?? null,
                    'verification_status' => $item['verification_status'],
                    'verified_by' => $verifiedAt ? $admin->id : null,
                    'verified_at' => $verifiedAt,
                    'is_featured' => $item['is_featured'],
                ]
            );

            if ($place->wasRecentlyCreated && $verifiedAt) {
                VerificationRecord::create([
                    'verifiable_type' => Place::class,
                    'verifiable_id' => $place->id,
                    'admin_id' => $admin->id,
                    'action' => $item['verification_status'],
                    'previous_status' => Place::STATUS_PENDING,
                    'new_status' => $item['verification_status'],
                    'notes' => 'Seeded initial administrator verification record for local development.',
                ]);
            }

            $createdPlaces[$item['slug']] = $place;
        }

        // Seed sample reviews, visit confirmations, and saved places for Visitor
        $sampleReviews = [
            ['slug' => 'thoompoormuzhi-secret-cascade', 'rating' => 5, 'title' => 'Peaceful morning gem', 'comment' => 'Visited around 7:30 AM and had the entire viewpoint to ourselves. Clean water and easy trail.'],
            ['slug' => 'meesapulimala-ridge-viewpoint', 'rating' => 5, 'title' => 'Unbelievable sunrise', 'comment' => 'Carry a warm jacket. The ridge stays misty until 8 AM and the views are unforgettable.'],
            ['slug' => 'kumbalangi-mangrove-walk', 'rating' => 4, 'title' => 'Great sunset spot', 'comment' => 'Super calming evening walk with nice spots for photography near the fishing nets.'],
            ['slug' => 'kuttanad-kitchen-thattukada', 'rating' => 5, 'title' => 'Authentic homely food', 'comment' => 'Best karimeen pollichathu in Champakulam and very reasonable prices.'],
            ['slug' => 'wayanad-pine-backpackers-hostel', 'rating' => 4, 'title' => 'Warm hosts and great Wi-Fi', 'comment' => 'Stayed two nights, met awesome trekkers and got local trail tips from the staff.'],
            ['slug' => 'kochi-pixel-arena-gaming-zone', 'rating' => 4, 'title' => 'Smooth PCs and clean booths', 'comment' => 'Low ping, helpful staff, and chilled drinks. Weekend evenings can fill up fast.'],
        ];

        foreach ($sampleReviews as $rev) {
            $place = $createdPlaces[$rev['slug']] ?? null;
            if (! $place) {
                continue;
            }

            Review::updateOrCreate(
                ['place_id' => $place->id, 'user_id' => $visitor->id],
                [
                    'rating' => $rev['rating'],
                    'title' => $rev['title'],
                    'comment' => $rev['comment'],
                    'status' => 'published',
                ]
            );

            VisitConfirmation::updateOrCreate(
                ['place_id' => $place->id, 'user_id' => $visitor->id],
                [
                    'visited_at' => Carbon::now()->subDays(rand(2, 20)),
                    'latitude' => $place->latitude,
                    'longitude' => $place->longitude,
                    'notes' => 'Confirmed visit via LOCORA app.',
                ]
            );
        }

        foreach (['thoompoormuzhi-secret-cascade', 'meesapulimala-ridge-viewpoint', 'wayanad-pine-backpackers-hostel'] as $slug) {
            if (isset($createdPlaces[$slug])) {
                SavedPlace::firstOrCreate([
                    'user_id' => $visitor->id,
                    'place_id' => $createdPlaces[$slug]->id,
                ]);
            }
        }

        // Seed sample Events (upcoming, ongoing, past)
        $eventsData = [
            [
                'slug' => 'munnar-sunrise-photo-walk',
                'title' => 'Munnar Sunrise Ridge Photo Walk',
                'category' => 'treks-meetups',
                'place_slug' => 'meesapulimala-ridge-viewpoint',
                'district' => 'Idukki',
                'location_name' => 'Suryanelli Base Point',
                'latitude' => 10.0758,
                'longitude' => 77.2225,
                'start_date' => Carbon::today()->addDays(10)->toDateString(),
                'end_date' => Carbon::today()->addDays(10)->toDateString(),
                'start_time' => '05:00:00',
                'end_time' => '09:30:00',
                'entry_fee' => 150,
                'contact_phone' => '+91 98470 77001',
                'description' => 'Guided dawn photography meetup covering the lower ridge viewpoint, tea plantations, and local breakfast stop.',
                'verification_status' => Event::STATUS_APPROVED,
                'is_recommended' => true,
            ],
            [
                'slug' => 'kumbalangi-night-folk-fest',
                'title' => 'Kumbalangi Backwater Folk & Food Fest',
                'category' => 'local-festivals',
                'place_slug' => 'kumbalangi-mangrove-walk',
                'district' => 'Ernakulam',
                'location_name' => 'Kumbalangi Bund Cultural Grounds',
                'latitude' => 9.8655,
                'longitude' => 76.2833,
                'start_date' => Carbon::today()->subDays(1)->toDateString(),
                'end_date' => Carbon::today()->addDays(2)->toDateString(),
                'start_time' => '16:30:00',
                'end_time' => '21:30:00',
                'entry_fee' => 0,
                'contact_phone' => '+91 98470 77002',
                'description' => 'Three-day village showcase of traditional boats, acoustic folk music, handmade crafts, and coastal Kerala delicacies.',
                'verification_status' => Event::STATUS_APPROVED,
                'is_recommended' => true,
            ],
            [
                'slug' => 'kochi-weekend-esports-cup',
                'title' => 'LOCORA Kochi Community Esports Cup',
                'category' => 'treks-meetups',
                'place_slug' => 'kochi-pixel-arena-gaming-zone',
                'district' => 'Ernakulam',
                'location_name' => 'Pixel Arena Kochi, Edappally',
                'latitude' => 10.0261,
                'longitude' => 76.3085,
                'start_date' => Carbon::today()->addDays(18)->toDateString(),
                'end_date' => Carbon::today()->addDays(19)->toDateString(),
                'start_time' => '11:00:00',
                'end_time' => '20:00:00',
                'entry_fee' => 200,
                'contact_phone' => '+91 98470 77003',
                'description' => 'Friendly college-level Valorant and FC25 LAN tournament hosted for Kochi gamers and visitors.',
                'verification_status' => Event::STATUS_APPROVED,
                'is_recommended' => false,
            ],
            [
                'slug' => 'wayanad-trail-cleanup-drive',
                'title' => 'Wayanad Monsoon Trail Cleanup Drive',
                'category' => 'treks-meetups',
                'place_slug' => 'wayanad-pine-backpackers-hostel',
                'district' => 'Wayanad',
                'location_name' => 'Meppadi Forest Gate',
                'latitude' => 11.5542,
                'longitude' => 76.1337,
                'start_date' => Carbon::today()->subDays(15)->toDateString(),
                'end_date' => Carbon::today()->subDays(15)->toDateString(),
                'start_time' => '07:00:00',
                'end_time' => '12:00:00',
                'entry_fee' => 0,
                'contact_phone' => '+91 98470 77004',
                'description' => 'Completed community drive where 42 volunteers removed plastic waste from hiking routes near Meppadi.',
                'verification_status' => Event::STATUS_APPROVED,
                'is_recommended' => false,
            ],
            [
                'slug' => 'varkala-cliff-sunset-jam',
                'title' => 'Kappil Acoustic Sunset Jam',
                'category' => 'local-festivals',
                'place_slug' => 'kappil-quiet-sandbar',
                'district' => 'Thiruvananthapuram',
                'location_name' => 'Kappil North Sandbar',
                'latitude' => 8.7785,
                'longitude' => 76.6788,
                'start_date' => Carbon::today()->addDays(24)->toDateString(),
                'end_date' => Carbon::today()->addDays(24)->toDateString(),
                'start_time' => '17:00:00',
                'end_time' => '19:30:00',
                'entry_fee' => 0,
                'description' => 'Open acoustic evening near the sandbar. Submitted by local contributor, awaiting administrator verification.',
                'verification_status' => Event::STATUS_PENDING,
                'is_recommended' => false,
            ],
        ];

        foreach ($eventsData as $ev) {
            Event::updateOrCreate(
                ['slug' => $ev['slug']],
                [
                    'contributor_id' => $contributor->id,
                    'place_id' => isset($createdPlaces[$ev['place_slug']]) ? $createdPlaces[$ev['place_slug']]->id : null,
                    'category_id' => $categories[$ev['category']] ?? null,
                    'title' => $ev['title'],
                    'description' => $ev['description'],
                    'district' => $ev['district'],
                    'location_name' => $ev['location_name'],
                    'latitude' => $ev['latitude'],
                    'longitude' => $ev['longitude'],
                    'start_date' => $ev['start_date'],
                    'end_date' => $ev['end_date'],
                    'start_time' => $ev['start_time'],
                    'end_time' => $ev['end_time'],
                    'entry_fee' => $ev['entry_fee'],
                    'contact_phone' => $ev['contact_phone'] ?? null,
                    'verification_status' => $ev['verification_status'],
                    'verified_by' => $ev['verification_status'] === Event::STATUS_APPROVED ? $admin->id : null,
                    'verified_at' => $ev['verification_status'] === Event::STATUS_APPROVED ? Carbon::now()->subDays(3) : null,
                    'is_recommended' => $ev['is_recommended'],
                ]
            );
        }

        // Refresh cached ratings, review counts, visit counts, and save counts
        foreach ($createdPlaces as $place) {
            $place->refreshStats();
        }
    }
}
