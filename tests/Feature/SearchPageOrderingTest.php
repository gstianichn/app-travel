<?php

use App\Models\Location;
use App\Models\Route as TravelRoute;
use App\Models\Schedule;
use App\Models\User;
use App\Models\Vehicle;

test('public and user search results are ordered chronologically without sort dropdown', function () {
    $origin = Location::create([
        'code' => 'BDG-ORD',
        'name' => 'Dipati Ukur',
        'city' => 'Bandung',
        'address' => 'Jl. Dipati Ukur No. 1',
        'type' => 'pool',
        'is_active' => true,
    ]);
    $destination = Location::create([
        'code' => 'CMH-ORD',
        'name' => 'Baros',
        'city' => 'Cimahi',
        'address' => 'Jl. Baros No. 2',
        'type' => 'pool',
        'is_active' => true,
    ]);
    $route = TravelRoute::create([
        'origin_id' => $origin->id,
        'destination_id' => $destination->id,
        'price' => 35000,
        'duration' => '35 Menit',
        'is_active' => true,
    ]);
    $premio = Vehicle::create([
        'plate_number' => 'D 1001 TK',
        'name' => 'HiAce Premio',
        'type' => 'Toyota HiAce Premio',
        'capacity' => 10,
        'status' => 'siap_jalan',
    ]);
    $commuter = Vehicle::create([
        'plate_number' => 'D 1002 TK',
        'name' => 'HiAce Commuter',
        'type' => 'Toyota HiAce Commuter',
        'capacity' => 14,
        'status' => 'siap_jalan',
    ]);

    $date = now()->addDays(2)->toDateString();

    // Inserted intentionally out of chronological order; 10:00 has more seats than 07:00.
    Schedule::create([
        'route_id' => $route->id,
        'vehicle_id' => $commuter->id,
        'departure_date' => $date,
        'departure_time' => '10:00',
        'available_seats' => 14,
        'status' => 'Scheduled',
    ]);
    Schedule::create([
        'route_id' => $route->id,
        'vehicle_id' => $premio->id,
        'departure_date' => $date,
        'departure_time' => '18:30',
        'available_seats' => 10,
        'status' => 'Scheduled',
    ]);
    Schedule::create([
        'route_id' => $route->id,
        'vehicle_id' => $premio->id,
        'departure_date' => $date,
        'departure_time' => '7:00',
        'available_seats' => 10,
        'status' => 'Scheduled',
    ]);
    Schedule::create([
        'route_id' => $route->id,
        'vehicle_id' => $premio->id,
        'departure_date' => $date,
        'departure_time' => '14:00',
        'available_seats' => 10,
        'status' => 'Scheduled',
    ]);

    $params = [
        'origin' => $origin->id,
        'destination' => $destination->id,
        'departure_date' => $date,
    ];

    $publicResponse = $this->get(route('search', $params));
    $publicResponse->assertOk()
        ->assertDontSee('data-trip-sort', false)
        ->assertDontSee('Kursi paling banyak')
        ->assertDontSee('Harga termurah')
        ->assertSeeInOrder(['07:00', '10:00', '14:00', '18:30']);

    $user = User::factory()->create(['role' => 'user', 'status' => 'active']);
    $userResponse = $this->actingAs($user)->get(route('dashboard.user.search', $params));
    $userResponse->assertOk()
        ->assertSeeInOrder(['07:00', '10:00', '14:00', '18:30']);
});
