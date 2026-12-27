<?php

use App\Models\Booking;
use App\Models\Location;
use App\Models\Route as TravelRoute;
use App\Models\Schedule;
use App\Models\User;

function dropdownLocation(string $code, string $name, string $city, string $type = 'pool', bool $isActive = true): Location
{
    return Location::create([
        'code' => $code,
        'name' => $name,
        'city' => $city,
        'address' => 'Jl. Dropdown No. 1',
        'type' => $type,
        'is_active' => $isActive,
    ]);
}

test('search ticket dropdown handles empty locations and routes safely', function () {
    $response = $this->get(route('home'));

    $response->assertOk()
        ->assertSee('Titik keberangkatan belum diisi oleh admin')
        ->assertSee('data-recent-routes="[]"', false)
        ->assertSee('Rute terakhir dipilih')
        ->assertSee('List lokasi lainnya')
        ->assertDontSee('data-combo-section="popular"', false);
});

test('guest sees popular routes and filtered location lists on public pages', function () {
    $bandung = dropdownLocation('BDG-DD', 'Dipatiukur (Bandung)', 'Bandung', 'pool');
    $jakarta = dropdownLocation('JKT-DD', 'Semanggi (Jakarta)', 'Jakarta', 'pool');
    $cirebonDrop = dropdownLocation('CRB-DRP', 'Drop Point Cirebon', 'Cirebon', 'drop_point');

    $popularRoute = TravelRoute::create([
        'origin_id' => $bandung->id,
        'destination_id' => $jakarta->id,
        'price' => 125000,
        'duration' => '3 Jam',
        'is_active' => true,
    ]);
    $secondaryRoute = TravelRoute::create([
        'origin_id' => $jakarta->id,
        'destination_id' => $cirebonDrop->id,
        'price' => 80000,
        'duration' => '3 Jam',
        'is_active' => true,
    ]);

    $popularSchedule = Schedule::create([
        'route_id' => $popularRoute->id,
        'departure_date' => now()->addDay()->toDateString(),
        'departure_time' => '08:00',
        'available_seats' => 10,
        'status' => 'Scheduled',
    ]);
    $user = User::factory()->create(['role' => 'user', 'status' => 'active']);
    Booking::create([
        'booking_code' => 'TRV-DD-POP',
        'user_id' => $user->id,
        'schedule_id' => $popularSchedule->id,
        'total_passenger' => 6,
        'subtotal' => 750000,
        'total_price' => 750000,
        'status' => 'paid',
    ]);

    foreach ([route('home'), route('search')] as $url) {
        $response = $this->get($url);

        $response->assertOk()
            ->assertSee('data-recent-routes="[]"', false)
            ->assertSee('Rute terakhir dipilih')
            ->assertSee('Rute populer')
            ->assertSee('List lokasi lainnya')
            ->assertSee('Favorit &middot; 6 penumpang', false)
            ->assertSee('data-pair-origin="'.$popularRoute->origin_id.'"', false)
            ->assertSee('data-pair-destination="'.$popularRoute->destination_id.'"', false)
            ->assertSee('data-pair-origin="'.$secondaryRoute->origin_id.'"', false);

        // Origin panel excludes drop_point; destination panel includes drop_point.
        $content = $response->getContent();
        $originSection = str($content)->between('id="combo-panel-origin"', 'id="combo-panel-destination"')->toString();
        $destSection = str($content)->after('id="combo-panel-destination"')->before('data-date-offset')->toString();

        expect($originSection)->not->toContain('data-select-location="'.$cirebonDrop->id.'"');
        expect($destSection)->toContain('data-select-location="'.$cirebonDrop->id.'"');
        expect(strpos($originSection, 'data-pair-origin="'.$popularRoute->origin_id.'"'))
            ->toBeLessThan(strpos($originSection, 'data-pair-origin="'.$secondaryRoute->origin_id.'"'));
    }
});

test('authenticated user receives deduplicated valid recent booking routes on dashboard pages', function () {
    $bandung = dropdownLocation('BDG-UR', 'Pasteur (Bandung)', 'Bandung', 'pool');
    $jakarta = dropdownLocation('JKT-UR', 'Tebet (Jakarta)', 'Jakarta', 'pool');
    $solo = dropdownLocation('SOC-UR', 'Tirtonadi (Solo)', 'Solo', 'pool');
    $inactiveCity = dropdownLocation('OFF-UR', 'Pool Nonaktif', 'Garut', 'pool', false);
    $dropOrigin = dropdownLocation('DRP-UR', 'Drop Point Asal', 'Cimahi', 'drop_point', true);

    $route1 = TravelRoute::create(['origin_id' => $bandung->id, 'destination_id' => $jakarta->id, 'price' => 120000, 'duration' => '3 Jam', 'is_active' => true]);
    $route2 = TravelRoute::create(['origin_id' => $jakarta->id, 'destination_id' => $solo->id, 'price' => 250000, 'duration' => '7 Jam', 'is_active' => true]);
    $cancelledRoute = TravelRoute::create(['origin_id' => $solo->id, 'destination_id' => $bandung->id, 'price' => 240000, 'duration' => '8 Jam', 'is_active' => true]);
    $inactiveRoute = TravelRoute::create(['origin_id' => $inactiveCity->id, 'destination_id' => $jakarta->id, 'price' => 100000, 'duration' => '4 Jam', 'is_active' => true]);
    $dropRoute = TravelRoute::create(['origin_id' => $dropOrigin->id, 'destination_id' => $jakarta->id, 'price' => 110000, 'duration' => '3 Jam', 'is_active' => true]);

    $schedule1 = Schedule::create(['route_id' => $route1->id, 'departure_date' => now()->addDay()->toDateString(), 'departure_time' => '08:00', 'available_seats' => 10, 'status' => 'Scheduled']);
    $schedule2 = Schedule::create(['route_id' => $route2->id, 'departure_date' => now()->addDay()->toDateString(), 'departure_time' => '09:00', 'available_seats' => 10, 'status' => 'Scheduled']);
    $cancelledSchedule = Schedule::create(['route_id' => $cancelledRoute->id, 'departure_date' => now()->addDay()->toDateString(), 'departure_time' => '10:00', 'available_seats' => 10, 'status' => 'Scheduled']);
    $inactiveSchedule = Schedule::create(['route_id' => $inactiveRoute->id, 'departure_date' => now()->addDay()->toDateString(), 'departure_time' => '11:00', 'available_seats' => 10, 'status' => 'Scheduled']);
    $dropSchedule = Schedule::create(['route_id' => $dropRoute->id, 'departure_date' => now()->addDay()->toDateString(), 'departure_time' => '12:00', 'available_seats' => 10, 'status' => 'Scheduled']);

    $user = User::factory()->create(['role' => 'user', 'status' => 'active']);
    $otherUser = User::factory()->create(['role' => 'user', 'status' => 'active']);

    // Older booking for route 1
    Booking::forceCreate(['booking_code' => 'TRV-REC-1', 'user_id' => $user->id, 'schedule_id' => $schedule1->id, 'total_passenger' => 1, 'subtotal' => 120000, 'total_price' => 120000, 'status' => 'completed', 'created_at' => now()->subDays(5), 'updated_at' => now()->subDays(5)]);
    // Newer booking for route 2
    Booking::forceCreate(['booking_code' => 'TRV-REC-2', 'user_id' => $user->id, 'schedule_id' => $schedule2->id, 'total_passenger' => 1, 'subtotal' => 250000, 'total_price' => 250000, 'status' => 'paid', 'created_at' => now()->subDays(2), 'updated_at' => now()->subDays(2)]);
    // Newest valid booking (route 1 again) -> should appear first and deduplicated
    Booking::forceCreate(['booking_code' => 'TRV-REC-3', 'user_id' => $user->id, 'schedule_id' => $schedule1->id, 'total_passenger' => 1, 'subtotal' => 120000, 'total_price' => 120000, 'status' => 'paid', 'created_at' => now()->subDay(), 'updated_at' => now()->subDay()]);
    // Excluded bookings: cancelled, inactive location, drop_point origin, other user
    Booking::create(['booking_code' => 'TRV-REC-C', 'user_id' => $user->id, 'schedule_id' => $cancelledSchedule->id, 'total_passenger' => 1, 'subtotal' => 240000, 'total_price' => 240000, 'status' => 'cancelled']);
    Booking::create(['booking_code' => 'TRV-REC-I', 'user_id' => $user->id, 'schedule_id' => $inactiveSchedule->id, 'total_passenger' => 1, 'subtotal' => 100000, 'total_price' => 100000, 'status' => 'paid']);
    Booking::create(['booking_code' => 'TRV-REC-D', 'user_id' => $user->id, 'schedule_id' => $dropSchedule->id, 'total_passenger' => 1, 'subtotal' => 110000, 'total_price' => 110000, 'status' => 'paid']);
    Booking::create(['booking_code' => 'TRV-REC-O', 'user_id' => $otherUser->id, 'schedule_id' => $cancelledSchedule->id, 'total_passenger' => 1, 'subtotal' => 240000, 'total_price' => 240000, 'status' => 'paid']);

    foreach ([route('dashboard.user.index'), route('dashboard.user.search')] as $url) {
        $response = $this->actingAs($user)->get($url);

        $response->assertOk();

        $rawAttr = str($response->getContent())->betweenFirst('data-recent-routes="', '"')->toString();
        $recent = json_decode(html_entity_decode($rawAttr, ENT_QUOTES | ENT_HTML5), true);

        expect($recent)->toBeArray()->toHaveCount(2);
        expect($recent[0]['origin_id'])->toBe($bandung->id)
            ->and($recent[0]['destination_id'])->toBe($jakarta->id)
            ->and($recent[0]['source'])->toBe('booking');
        expect($recent[1]['origin_id'])->toBe($jakarta->id)
            ->and($recent[1]['destination_id'])->toBe($solo->id);
    }
});
