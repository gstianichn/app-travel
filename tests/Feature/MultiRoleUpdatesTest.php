<?php

use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\CsConversation;
use App\Models\CustomerComplaint;
use App\Models\Location;
use App\Models\Payment;
use App\Models\Route as TravelRoute;
use App\Models\Schedule;
use App\Models\User;
use App\Models\Vehicle;
use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->admin = User::factory()->create([
        'name' => 'Admin Utama Test',
        'email' => 'admin.multi@travel.test',
        'role' => 'admin_utama',
        'status' => 'active',
        'phone' => '081234567890',
        'password' => Hash::make('password123'),
    ]);

    $this->cs = User::factory()->create([
        'name' => 'CS Agen Test',
        'email' => 'cs.multi@travel.test',
        'role' => 'cs',
        'status' => 'active',
        'phone' => '081234567891',
        'password' => Hash::make('password123'),
    ]);

    $this->user = User::factory()->create([
        'name' => 'Penumpang Multi Test',
        'email' => 'user.multi@travel.test',
        'role' => 'user',
        'status' => 'active',
        'phone' => '081234567892',
        'password' => Hash::make('password123'),
    ]);

    $origin = Location::create([
        'name' => 'Pool Dipatiukur (Bandung)',
        'code' => 'BDG-MR',
        'city' => 'Bandung',
        'type' => 'pool',
        'is_active' => true,
    ]);

    $destination = Location::create([
        'name' => 'Semanggi (Jakarta)',
        'code' => 'JKT-MR',
        'city' => 'Jakarta',
        'type' => 'pool',
        'is_active' => true,
    ]);

    $this->route = TravelRoute::create([
        'origin_id' => $origin->id,
        'destination_id' => $destination->id,
        'price' => 150000,
        'duration' => '3 Jam',
        'is_active' => true,
    ]);

    $this->vehicle = Vehicle::create([
        'plate_number' => 'D 9090 MR',
        'name' => 'HiAce Premio Multi',
        'type' => 'Minibus',
        'capacity' => 10,
        'status' => 'siap_jalan',
    ]);
    $this->vehicle->ensureSeatsExist();
});

test('1 & 4. admin dashboard menampilkan daftar penumpang booking hari ini & besok serta total pendapatan semua transaksi masuk', function () {
    $todaySchedule = Schedule::create([
        'route_id' => $this->route->id,
        'vehicle_id' => $this->vehicle->id,
        'departure_date' => Carbon::today()->toDateString(),
        'departure_time' => '15:00:00',
        'price' => 150000,
        'available_seats' => 9,
        'status' => 'Scheduled',
    ]);

    $tomorrowSchedule = Schedule::create([
        'route_id' => $this->route->id,
        'vehicle_id' => $this->vehicle->id,
        'departure_date' => Carbon::tomorrow()->toDateString(),
        'departure_time' => '09:00:00',
        'price' => 200000,
        'available_seats' => 9,
        'status' => 'Scheduled',
    ]);

    $seats = $this->vehicle->seats()->take(2)->get();

    // Transaksi kemarin yang sudah lunas tetap terhitung di Total Pendapatan
    $pastBooking = Booking::create([
        'booking_code' => 'TRV-PAST-100',
        'user_id' => $this->user->id,
        'schedule_id' => $todaySchedule->id,
        'total_passenger' => 1,
        'subtotal' => 150000,
        'total_price' => 150000,
        'status' => 'confirmed',
        'created_at' => Carbon::yesterday(),
    ]);
    BookingPassenger::create([
        'booking_id' => $pastBooking->id,
        'seat_id' => $seats[0]->id,
        'name' => 'Siti Penumpang Hari Ini',
        'phone' => '081299990001',
    ]);
    Payment::create([
        'booking_id' => $pastBooking->id,
        'order_id' => 'ORD-PAST-100',
        'payment_method' => 'Virtual Account BCA',
        'gross_amount' => 150000,
        'status' => 'paid',
        'paid_at' => Carbon::yesterday(),
    ]);

    // Transaksi besok yang lunas
    $tomorrowBooking = Booking::create([
        'booking_code' => 'TRV-TMR-200',
        'user_id' => $this->user->id,
        'schedule_id' => $tomorrowSchedule->id,
        'total_passenger' => 1,
        'subtotal' => 200000,
        'total_price' => 200000,
        'status' => 'Paid',
    ]);
    BookingPassenger::create([
        'booking_id' => $tomorrowBooking->id,
        'seat_id' => $seats[1]->id,
        'name' => 'Andi Penumpang Besok',
        'phone' => '081299990002',
    ]);

    $response = $this->actingAs($this->admin)->get(route('dashboard.admin.index'));

    $response->assertOk()
        ->assertSee('Total Pendapatan')
        ->assertSee('Rp 350.000')
        ->assertSee('Total Tiket Terjual')
        ->assertSee('Booking &amp; Daftar Penumpang (Hari Ini &amp; Besok)', false)
        ->assertSee('Siti Penumpang Hari Ini')
        ->assertSee('TRV-PAST-100')
        ->assertSee('Andi Penumpang Besok')
        ->assertSee('TRV-TMR-200');
});

test('2. eskalasi dari CS mengirim notifikasi ke admin dan muncul di polling serta halaman admin', function () {
    $complaint = CustomerComplaint::create([
        'ticket_code' => 'KND-ESC-999',
        'reported_by' => $this->cs->id,
        'customer_name' => 'Pelanggan Eskalasi',
        'customer_phone' => '081234567899',
        'category' => 'lainnya',
        'description' => 'Butuh persetujuan refund mendesak.',
        'status' => 'baru_masuk',
    ]);

    $this->actingAs($this->cs)
        ->post(route('dashboard.customer-service.complaints.escalate', $complaint), [
            'escalation_reason' => 'Memerlukan persetujuan refund oleh Admin Utama.',
        ])
        ->assertRedirect();

    expect($this->admin->fresh()->unreadNotifications()->count())->toBe(1);

    $this->actingAs($this->admin)
        ->getJson(route('dashboard.admin.notifications.poll'))
        ->assertOk()
        ->assertJsonPath('unread_count', 1)
        ->assertJsonFragment(['title' => 'Eskalasi CS: KND-ESC-999 — Lainnya']);

    $this->actingAs($this->admin)
        ->get(route('dashboard.admin.index'))
        ->assertOk()
        ->assertSee('Notifikasi Eskalasi CS')
        ->assertSee('Eskalasi CS: KND-ESC-999');
});

test('3. saat user menghubungi CS, semua akun CS menerima notifikasi dan muncul di polling serta topbar CS', function () {
    $this->actingAs($this->user)
        ->post(route('dashboard.user.bantuan-cs.store'), [
            'subject' => 'Butuh bantuan jadwal',
            'message' => 'Halo CS, saya butuh bantuan mengenai jadwal keberangkatan saya.',
        ])
        ->assertRedirect();

    $conversation = CsConversation::latest()->first();
    expect($conversation)->not->toBeNull();
    expect($this->cs->fresh()->unreadNotifications()->count())->toBe(1);

    $this->actingAs($this->cs)
        ->getJson(route('dashboard.customer-service.notifications.poll'))
        ->assertOk()
        ->assertJsonPath('unread_count', 1);

    $this->actingAs($this->cs)
        ->get(route('dashboard.customer-service.index'))
        ->assertOk()
        ->assertSee('Notifikasi Bantuan Pelanggan')
        ->assertSee('Bantuan Baru dari Penumpang Multi Test');
});

test('5 & 6. validasi nomor telepon wajib diawali 08 dan berjumlah 11 sampai 13 digit', function () {
    $schedule = Schedule::create([
        'route_id' => $this->route->id,
        'vehicle_id' => $this->vehicle->id,
        'departure_date' => Carbon::tomorrow()->toDateString(),
        'departure_time' => '10:00:00',
        'price' => 150000,
        'available_seats' => 9,
        'status' => 'Scheduled',
    ]);
    $seat = $this->vehicle->seats()->first();
    $booking = Booking::create([
        'booking_code' => 'TRV-PHONE-001',
        'user_id' => $this->user->id,
        'schedule_id' => $schedule->id,
        'total_passenger' => 1,
        'subtotal' => 150000,
        'total_price' => 150000,
        'status' => 'pending',
        'expired_at' => Carbon::now()->addMinutes(15),
    ]);
    $passenger = BookingPassenger::create([
        'booking_id' => $booking->id,
        'seat_id' => $seat->id,
        'name' => 'Penumpang',
    ]);

    // 1. Tidak diawali 08 -> ditolak
    $this->actingAs($this->user)->post(route('dashboard.user.booking.save-passenger', $booking), [
        'booker_name' => 'Budi',
        'booker_phone' => '628123456789',
        'booker_email' => 'budi@travel.test',
        'payment_channel' => 'bca',
        'passengers' => [['id' => $passenger->id, 'name' => 'Budi', 'phone' => '021123456789']],
    ])->assertSessionHasErrors(['booker_phone', 'passengers.0.phone']);

    // 2. Kurang dari 11 digit (10 digit) -> ditolak
    $this->actingAs($this->user)->post(route('dashboard.user.booking.save-passenger', $booking), [
        'booker_name' => 'Budi',
        'booker_phone' => '0812345678',
        'booker_email' => 'budi@travel.test',
        'payment_channel' => 'bca',
        'passengers' => [['id' => $passenger->id, 'name' => 'Budi']],
    ])->assertSessionHasErrors(['booker_phone']);

    // 3. Lebih dari 13 digit (14 digit) -> ditolak
    $this->actingAs($this->user)->post(route('dashboard.user.booking.save-passenger', $booking), [
        'booker_name' => 'Budi',
        'booker_phone' => '08123456789012',
        'booker_email' => 'budi@travel.test',
        'payment_channel' => 'bca',
        'passengers' => [['id' => $passenger->id, 'name' => 'Budi']],
    ])->assertSessionHasErrors(['booker_phone']);

    // 4. Valid: diawali 08 dan 12 digit -> diterima
    $this->actingAs($this->user)->post(route('dashboard.user.booking.save-passenger', $booking), [
        'booker_name' => 'Budi',
        'booker_phone' => '081234567890',
        'booker_email' => 'budi@travel.test',
        'payment_channel' => 'bca',
        'passengers' => [['id' => $passenger->id, 'name' => 'Budi', 'phone' => '0812345678901']],
    ])->assertRedirect(route('dashboard.user.booking.pembayaran', $booking));
});
