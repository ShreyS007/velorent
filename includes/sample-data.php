<?php
/**
 * VeloRent Phase 2 Sample Fleet Dataset & Modular Data Access Layer
 *
 * Field names match the Phase 1 MySQL schema (velorent_db) so Phase 3
 * can swap these array providers with PDO queries without changing page templates.
 */

declare(strict_types=1);

/**
 * Return vehicle categories matching `categories` table columns.
 */
function vr_get_categories(): array
{
    return [
        [
            'category_id'   => 1,
            'category_name' => 'Cars',
            'slug'          => 'cars',
            'description'   => 'Executive sedans, city hatchbacks, SUVs, and electric crossovers engineered for highway touring and urban comfort.',
            'image'         => 'assets/images/category-cars.svg',
        ],
        [
            'category_id'   => 2,
            'category_name' => 'Bikes',
            'slug'          => 'bikes',
            'description'   => 'Performance streetfighters, highway cruisers, and adventure motorcycles built for spirited weekend rides and commuting.',
            'image'         => 'assets/images/category-bikes.svg',
        ],
        [
            'category_id'   => 3,
            'category_name' => 'Scooters',
            'slug'          => 'scooters',
            'description'   => 'Nimble automatic and electric scooters tailored for effortless short-distance urban mobility and traffic navigation.',
            'image'         => 'assets/images/category-scooters.svg',
        ],
    ];
}

/**
 * Return pickup locations matching `locations` table columns.
 */
function vr_get_locations(): array
{
    return [
        [
            'location_id'   => 1,
            'location_name' => 'Indiranagar Flagship Hub',
            'city'          => 'Bengaluru',
            'address'       => '100 Feet Road, HAL 2nd Stage, Indiranagar, Bengaluru 560038',
            'phone'         => '+91-80-41001001',
            'is_active'     => 1,
        ],
        [
            'location_id'   => 2,
            'location_name' => 'Kempegowda Airport Desk',
            'city'          => 'Bengaluru',
            'address'       => 'Arrival Terminal Forecourt, Devanahalli, Bengaluru 560300',
            'phone'         => '+91-80-41001002',
            'is_active'     => 1,
        ],
        [
            'location_id'   => 3,
            'location_name' => 'Bandra Kurla Mobility Hub',
            'city'          => 'Mumbai',
            'address'       => 'G Block, Bandra Kurla Complex, Bandra East, Mumbai 400051',
            'phone'         => '+91-22-42002001',
            'is_active'     => 1,
        ],
        [
            'location_id'   => 4,
            'location_name' => 'Connaught Place Studio',
            'city'          => 'New Delhi',
            'address'       => 'Outer Circle, Block M, Connaught Place, New Delhi 110001',
            'phone'         => '+91-11-43003001',
            'is_active'     => 1,
        ],
        [
            'location_id'   => 5,
            'location_name' => 'HITEC City Station',
            'city'          => 'Hyderabad',
            'address'       => 'Madhapur Main Road, Cyber Towers Circle, Hyderabad 500081',
            'phone'         => '+91-40-44004001',
            'is_active'     => 1,
        ],
        [
            'location_id'   => 6,
            'location_name' => 'Koregaon Park Lounge',
            'city'          => 'Pune',
            'address'       => 'Lane 7, Koregaon Park, Pune 411001',
            'phone'         => '+91-20-45005001',
            'is_active'     => 1,
        ],
    ];
}

/**
 * Return enriched sample vehicles (5 Cars, 5 Bikes, 5 Scooters = 15 units).
 * Column names mirror `vehicles` joined with `categories` and `locations`.
 */
function vr_get_vehicles(): array
{
    $categoriesById = [];
    foreach (vr_get_categories() as $cat) {
        $categoriesById[$cat['category_id']] = $cat;
    }

    $locationsById = [];
    foreach (vr_get_locations() as $loc) {
        $locationsById[$loc['location_id']] = $loc;
    }

    $rawVehicles = [
        // CARS (5)
        [
            'vehicle_id'          => 1,
            'category_id'         => 1,
            'location_id'         => 1,
            'vehicle_name'        => 'Hyundai Creta SX(O) Turbo',
            'brand'               => 'Hyundai',
            'model'               => 'Creta SX(O)',
            'model_year'          => 2025,
            'registration_number' => 'KA-01-VR-1001',
            'description'         => 'Panoramic sunroof, ventilated leatherette seats, Level-2 ADAS suite, and crisp 1.5L turbo-petrol performance tailored for effortless highway cruising.',
            'price_per_day'       => 3600.00,
            'fuel_type'           => 'Petrol',
            'transmission'        => 'Automatic',
            'seating_capacity'    => 5,
            'image'               => 'assets/images/vehicles/car-creta.jpg',
            'status'              => 'available',
            'is_featured'         => 1,
        ],
        [
            'vehicle_id'          => 2,
            'category_id'         => 1,
            'location_id'         => 1,
            'vehicle_name'        => 'Tata Nexon.ev Empowered+',
            'brand'               => 'Tata',
            'model'               => 'Nexon.ev LR',
            'model_year'          => 2025,
            'registration_number' => 'KA-01-VR-1002',
            'description'         => 'Zero-emission electric SUV offering up to 465 km certified range, rapid DC charging compatibility, and an intuitive digital cockpit.',
            'price_per_day'       => 3200.00,
            'fuel_type'           => 'Electric',
            'transmission'        => 'Automatic',
            'seating_capacity'    => 5,
            'image'               => 'assets/images/vehicles/car-nexon-ev.jpg',
            'status'              => 'available',
            'is_featured'         => 1,
        ],
        [
            'vehicle_id'          => 3,
            'category_id'         => 1,
            'location_id'         => 2,
            'vehicle_name'        => 'Toyota Innova Hycross ZX',
            'brand'               => 'Toyota',
            'model'               => 'Innova Hycross',
            'model_year'          => 2025,
            'registration_number' => 'KA-03-VR-1003',
            'description'         => 'Executive self-charging hybrid 7-seater featuring ottoman second-row captain chairs, ideal for corporate transfers and extended family journeys.',
            'price_per_day'       => 4800.00,
            'fuel_type'           => 'Hybrid',
            'transmission'        => 'CVT',
            'seating_capacity'    => 7,
            'image'               => 'assets/images/vehicles/car-hycross.jpg',
            'status'              => 'available',
            'is_featured'         => 1,
        ],
        [
            'vehicle_id'          => 5,
            'category_id'         => 1,
            'location_id'         => 3,
            'vehicle_name'        => 'Mahindra XUV700 AX7L AWD',
            'brand'               => 'Mahindra',
            'model'               => 'XUV700 AX7L',
            'model_year'          => 2025,
            'registration_number' => 'MH-02-VR-2001',
            'description'         => 'Flagship 7-seat all-wheel-drive SUV with dual HD displays, Sony 3D acoustic staging, and adaptive cruise control for confident long-haul travel.',
            'price_per_day'       => 4600.00,
            'fuel_type'           => 'Diesel',
            'transmission'        => 'Automatic',
            'seating_capacity'    => 7,
            'image'               => 'assets/images/vehicles/car-xuv700.jpg',
            'status'              => 'available',
            'is_featured'         => 0,
        ],
        [
            'vehicle_id'          => 10,
            'category_id'         => 1,
            'location_id'         => 4,
            'vehicle_name'        => 'Kia Seltos GTX+ Diesel',
            'brand'               => 'Kia',
            'model'               => 'Seltos GTX+',
            'model_year'          => 2024,
            'registration_number' => 'DL-01-VR-3003',
            'description'         => 'Bold touring SUV featuring a 360-degree surround camera, Bose acoustics, and torque-rich diesel automatic refinement.',
            'price_per_day'       => 3550.00,
            'fuel_type'           => 'Diesel',
            'transmission'        => 'Automatic',
            'seating_capacity'    => 5,
            'image'               => 'assets/images/vehicles/car-seltos.jpg',
            'status'              => 'maintenance',
            'is_featured'         => 0,
        ],

        // BIKES (5)
        [
            'vehicle_id'          => 15,
            'category_id'         => 2,
            'location_id'         => 1,
            'vehicle_name'        => 'Royal Enfield Himalayan 450',
            'brand'               => 'Royal Enfield',
            'model'               => 'Himalayan 450',
            'model_year'          => 2025,
            'registration_number' => 'KA-01-VR-6001',
            'description'         => 'Liquid-cooled Sherpa 450 adventure tourer equipped with Tripper Dash navigation and long-travel Showa suspension for mountain passes.',
            'price_per_day'       => 1650.00,
            'fuel_type'           => 'Petrol',
            'transmission'        => 'Manual',
            'seating_capacity'    => 2,
            'image'               => 'assets/images/vehicles/bike-himalayan.jpg',
            'status'              => 'available',
            'is_featured'         => 1,
        ],
        [
            'vehicle_id'          => 16,
            'category_id'         => 2,
            'location_id'         => 1,
            'vehicle_name'        => 'KTM 390 Duke Gen-3',
            'brand'               => 'KTM',
            'model'               => '390 Duke',
            'model_year'          => 2025,
            'registration_number' => 'KA-01-VR-6002',
            'description'         => 'Razor-sharp naked streetfighter featuring cornering ABS, bidirectional quickshifter, and a responsive 399cc LC4c single-cylinder engine.',
            'price_per_day'       => 1750.00,
            'fuel_type'           => 'Petrol',
            'transmission'        => 'Manual',
            'seating_capacity'    => 2,
            'image'               => 'assets/images/vehicles/bike-duke390.jpg',
            'status'              => 'available',
            'is_featured'         => 1,
        ],
        [
            'vehicle_id'          => 18,
            'category_id'         => 2,
            'location_id'         => 3,
            'vehicle_name'        => 'Triumph Speed 400',
            'brand'               => 'Triumph',
            'model'               => 'Speed 400',
            'model_year'          => 2025,
            'registration_number' => 'MH-02-VR-6004',
            'description'         => 'Modern British roadster with gold USD forks, ride-by-wire throttle, and balanced chassis geometry for urban and coastal rides.',
            'price_per_day'       => 1600.00,
            'fuel_type'           => 'Petrol',
            'transmission'        => 'Manual',
            'seating_capacity'    => 2,
            'image'               => 'assets/images/vehicles/bike-speed400.jpg',
            'status'              => 'available',
            'is_featured'         => 0,
        ],
        [
            'vehicle_id'          => 21,
            'category_id'         => 2,
            'location_id'         => 4,
            'vehicle_name'        => 'Bajaj Dominar 400 Touring',
            'brand'               => 'Bajaj',
            'model'               => 'Dominar 400',
            'model_year'          => 2024,
            'registration_number' => 'DL-01-VR-6007',
            'description'         => 'Factory-equipped touring motorcycle featuring tall windscreen, rear luggage rack, and steady 40 PS highway cruising capability.',
            'price_per_day'       => 1250.00,
            'fuel_type'           => 'Petrol',
            'transmission'        => 'Manual',
            'seating_capacity'    => 2,
            'image'               => 'assets/images/vehicles/bike-dominar.jpg',
            'status'              => 'maintenance',
            'is_featured'         => 0,
        ],
        [
            'vehicle_id'          => 24,
            'category_id'         => 2,
            'location_id'         => 6,
            'vehicle_name'        => 'Ultraviolette F77 Mach 2',
            'brand'               => 'Ultraviolette',
            'model'               => 'F77 Mach 2',
            'model_year'          => 2025,
            'registration_number' => 'MH-12-VR-6010',
            'description'         => 'Aerospace-inspired electric performance motorcycle delivering 323 km IDC range, dynamic stability control, and multi-level regen braking.',
            'price_per_day'       => 2100.00,
            'fuel_type'           => 'Electric',
            'transmission'        => 'Single-Speed',
            'seating_capacity'    => 2,
            'image'               => 'assets/images/vehicles/bike-f77.jpg',
            'status'              => 'available',
            'is_featured'         => 0,
        ],

        // SCOOTERS (5)
        [
            'vehicle_id'          => 25,
            'category_id'         => 3,
            'location_id'         => 1,
            'vehicle_name'        => 'Ather 450X Pro Pack 3.7kWh',
            'brand'               => 'Ather',
            'model'               => '450X Gen-3',
            'model_year'          => 2025,
            'registration_number' => 'KA-01-VR-7001',
            'description'         => 'Performance electric urban scooter with integrated Google Maps navigation, Warp ride mode, auto-hold hill assist, and rapid charging.',
            'price_per_day'       => 750.00,
            'fuel_type'           => 'Electric',
            'transmission'        => 'Single-Speed',
            'seating_capacity'    => 2,
            'image'               => 'assets/images/vehicles/scooter-ather450x.jpg',
            'status'              => 'available',
            'is_featured'         => 1,
        ],
        [
            'vehicle_id'          => 26,
            'category_id'         => 3,
            'location_id'         => 1,
            'vehicle_name'        => 'Honda Activa 6G H-Smart',
            'brand'               => 'Honda',
            'model'               => 'Activa 6G',
            'model_year'          => 2025,
            'registration_number' => 'KA-01-VR-7002',
            'description'         => 'Dependable daily commuter scooter with silent ACG starter, keyless smart fob, telescopic front suspension, and spacious under-seat storage.',
            'price_per_day'       => 500.00,
            'fuel_type'           => 'Petrol',
            'transmission'        => 'CVT',
            'seating_capacity'    => 2,
            'image'               => 'assets/images/vehicles/scooter-activa.jpg',
            'status'              => 'available',
            'is_featured'         => 0,
        ],
        [
            'vehicle_id'          => 28,
            'category_id'         => 3,
            'location_id'         => 3,
            'vehicle_name'        => 'Vespa VXL 150 Matte Edition',
            'brand'               => 'Vespa',
            'model'               => 'VXL 150',
            'model_year'          => 2024,
            'registration_number' => 'MH-02-VR-7004',
            'description'         => 'Iconic Italian steel-monocoque scooter blending timeless boulevard styling with crisp 150cc three-valve fuel-injected responsiveness.',
            'price_per_day'       => 850.00,
            'fuel_type'           => 'Petrol',
            'transmission'        => 'CVT',
            'seating_capacity'    => 2,
            'image'               => 'assets/images/vehicles/scooter-vespa.jpg',
            'status'              => 'available',
            'is_featured'         => 0,
        ],
        [
            'vehicle_id'          => 30,
            'category_id'         => 3,
            'location_id'         => 5,
            'vehicle_name'        => 'Yamaha Aerox 155 Version S',
            'brand'               => 'Yamaha',
            'model'               => 'Aerox 155',
            'model_year'          => 2025,
            'registration_number' => 'TS-09-VR-7006',
            'description'         => 'Maxi-sport scooter powered by a liquid-cooled 155cc Variable Valve Actuation engine with traction control and twin rear shock absorbers.',
            'price_per_day'       => 900.00,
            'fuel_type'           => 'Petrol',
            'transmission'        => 'CVT',
            'seating_capacity'    => 2,
            'image'               => 'assets/images/vehicles/scooter-aerox.jpg',
            'status'              => 'available',
            'is_featured'         => 0,
        ],
        [
            'vehicle_id'          => 32,
            'category_id'         => 3,
            'location_id'         => 6,
            'vehicle_name'        => 'Aprilia SXR 160 Touring',
            'brand'               => 'Aprilia',
            'model'               => 'SXR 160',
            'model_year'          => 2024,
            'registration_number' => 'MH-12-VR-7008',
            'description'         => 'Continental maxi-scooter ergonomics featuring plush dual-step seating, digital cluster, and single-channel ABS disc braking.',
            'price_per_day'       => 880.00,
            'fuel_type'           => 'Petrol',
            'transmission'        => 'CVT',
            'seating_capacity'    => 2,
            'image'               => 'assets/images/vehicles/scooter-sxr160.jpg',
            'status'              => 'maintenance',
            'is_featured'         => 0,
        ],
    ];

    $enriched = [];
    foreach ($rawVehicles as $v) {
        $cat = $categoriesById[$v['category_id']] ?? ['category_name' => 'Vehicle', 'slug' => 'other'];
        $loc = $locationsById[$v['location_id']] ?? ['location_name' => 'Main Hub', 'city' => 'Bengaluru', 'address' => '', 'phone' => ''];

        $v['category_name'] = $cat['category_name'];
        $v['category_slug'] = $cat['slug'];
        $v['location_name'] = $loc['location_name'];
        $v['city']          = $loc['city'];
        $v['address']       = $loc['address'];
        $v['hub_phone']     = $loc['phone'];

        $enriched[] = $v;
    }

    return $enriched;
}

/**
 * Return featured vehicles for the homepage.
 */
function vr_get_featured_vehicles(int $limit = 6): array
{
    $featured = array_values(array_filter(vr_get_vehicles(), static fn(array $v): bool => (int) $v['is_featured'] === 1));
    return array_slice($featured, 0, $limit);
}

/**
 * Find a single vehicle by ID, or return null if invalid/missing.
 */
function vr_get_vehicle_by_id(int $vehicleId): ?array
{
    if ($vehicleId <= 0) {
        return null;
    }
    foreach (vr_get_vehicles() as $vehicle) {
        if ((int) $vehicle['vehicle_id'] === $vehicleId) {
            return $vehicle;
        }
    }
    return null;
}

/**
 * Filter and sort vehicles cleanly using URL/form criteria.
 * Designed so Phase 3 can swap implementation to PDO SQL queries seamlessly.
 */
function vr_filter_vehicles(array $filters = []): array
{
    $vehicles = vr_get_vehicles();

    $search       = trim((string) ($filters['q'] ?? ''));
    $category     = trim((string) ($filters['category'] ?? ''));
    $location     = trim((string) ($filters['location'] ?? ''));
    $priceRange   = trim((string) ($filters['price_range'] ?? ''));
    $availability = trim((string) ($filters['availability'] ?? ''));
    $sort         = trim((string) ($filters['sort'] ?? 'featured'));

    $filtered = array_filter($vehicles, static function (array $v) use ($search, $category, $location, $priceRange, $availability): bool {
        if ($search !== '') {
            $haystack = strtolower($v['vehicle_name'] . ' ' . $v['brand'] . ' ' . $v['model'] . ' ' . $v['fuel_type']);
            if (strpos($haystack, strtolower($search)) === false) {
                return false;
            }
        }

        if ($category !== '' && $category !== 'all') {
            if (strtolower($v['category_slug']) !== strtolower($category) && (string) $v['category_id'] !== $category) {
                return false;
            }
        }

        if ($location !== '' && $location !== 'all') {
            if ((string) $v['location_id'] !== $location && strtolower($v['city']) !== strtolower($location)) {
                return false;
            }
        }

        $price = (float) $v['price_per_day'];
        if ($priceRange === 'under-1000' && $price >= 1000) {
            return false;
        } elseif ($priceRange === '1000-2500' && ($price < 1000 || $price > 2500)) {
            return false;
        } elseif ($priceRange === 'above-2500' && $price <= 2500) {
            return false;
        }

        if ($availability !== '' && $availability !== 'all') {
            if (strtolower($v['status']) !== strtolower($availability)) {
                return false;
            }
        }

        return true;
    });

    $result = array_values($filtered);

    usort($result, static function (array $a, array $b) use ($sort): int {
        return match ($sort) {
            'price_asc'  => (float) $a['price_per_day'] <=> (float) $b['price_per_day'],
            'price_desc' => (float) $b['price_per_day'] <=> (float) $a['price_per_day'],
            'name_asc'   => strcasecmp($a['vehicle_name'], $b['vehicle_name']),
            default      => ((int) $b['is_featured'] <=> (int) $a['is_featured'])
                ?: ((int) $a['vehicle_id'] <=> (int) $b['vehicle_id']),
        };
    });

    return $result;
}
