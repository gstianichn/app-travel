<?php

use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\CsConversation;
use App\Models\CsMessage;
use App\Models\Location;
use App\Models\Route as TravelRoute;
use App\Models\Schedule;
use App\Models\Seat;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->cs = User::firstOrCreate(
        ['email' => 'cs.dashboardtest@travel.test'],
        [
            'name' => 'Customer Service Test',
            'phone' => '081234567877',
            'role' => 'cs',
            'status' => 'active',
            'password' => Hash::make('password'),
        ]
    );
});

test('customer service can access dashboard index with all modular components loaded', function () {
    $response = $this->actingAs($this->cs)
        ->get(route('dashboard.customer-service.index'));

    $response->assertOk();

    // Sidebar and topbar
    $response->assertSee('TravelKu');
    $response->assertSee('Dashboard');
    $response->assertSee('Logout');
    $response->assertSee('Customer service');

    // Home built from monthly complaint statistics
    $response->assertSee('Halo, Customer.');
    $response->assertSee('Cari pesanan');
    $response->assertSee('Statistik Kendala Bulan');
    $response->assertSee('Total Kendala');
    $response->assertSee('Baru Masuk');
    $response->assertSee('Sedang Dicek');
    $response->assertSee('Selesai');
    $response->assertSee('Dieskalasi');

    // The invented feed, satisfaction score and escalation cases are gone
    $response->assertDontSee('98.4%');
    $response->assertDontSee('Pertanyaan pelanggan berhasil ditangani');
});

test('customer service can look up a booking by code or passenger phone', function () {
    $origin = Location::create(['code' => 'CS-A', 'name' => 'Pool Pasteur (Bandung)', 'city' => 'Bandung', 'is_active' => true]);
    $destination = Location::create(['code' => 'CS-B', 'name' => 'Tebet (Jakarta)', 'city' => 'Jakarta', 'is_active' => true]);
    $route = TravelRoute::create(['origin_id' => $origin->id, 'destination_id' => $destination->id, 'price' => 125000, 'duration' => '2 Jam 30 Menit', 'is_active' => true]);
    $vehicle = Vehicle::create(['name' => 'HiAce CS', 'type' => 'HiAce Premio', 'plate_number' => 'D 9999 CS', 'capacity' => 10, 'status' => 'Available']);
    $seat1 = Seat::create(['vehicle_id' => $vehicle->id, 'seat_number' => '1A', 'seat_row' => '1', 'seat_column' => 1, 'status' => 'Available']);
    $seat2 = Seat::create(['vehicle_id' => $vehicle->id, 'seat_number' => '1B', 'seat_row' => '1', 'seat_column' => 2, 'status' => 'Available']);
    $schedule = Schedule::create(['route_id' => $route->id, 'vehicle_id' => $vehicle->id, 'departure_date' => now()->addDay()->toDateString(), 'departure_time' => '08:00', 'available_seats' => 9, 'status' => 'Scheduled']);
    $passenger = User::create(['name' => 'Dewi Lestari', 'email' => 'dewi.cs@travel.test', 'phone' => '081299990000', 'role' => 'user', 'status' => 'active', 'password' => Hash::make('password')]);
    $booking = Booking::create([
        'booking_code' => 'TRV-CS-LOOKUP',
        'user_id' => $passenger->id,
        'contact_name' => 'Dewi Lestari',
        'contact_phone' => '081299990000',
        'schedule_id' => $schedule->id,
        'total_passenger' => 1,
        'subtotal' => 125000,
        'discount' => 0,
        'total_price' => 125000,
        'status' => 'paid',
    ]);
    BookingPassenger::create([
        'booking_id' => $booking->id,
        'seat_id' => $seat1->id,
        'name' => 'Dewi Lestari',
        'phone' => '081299990000',
    ]);

    // Lookup by booking code
    $byCode = $this->actingAs($this->cs)->get(route('dashboard.customer-service.cek-tiket', ['q' => 'CS-LOOKUP']));
    $byCode->assertOk();
    $byCode->assertSee('TRV-CS-LOOKUP');
    $byCode->assertSee('Dewi Lestari');
    $byCode->assertSee('Bandung ke Jakarta');
    $byCode->assertSee('Lunas');

    // Lookup by phone
    $byPhone = $this->actingAs($this->cs)->get(route('dashboard.customer-service.cek-tiket', ['q' => '081299990000']));
    $byPhone->assertSee('TRV-CS-LOOKUP');

    // Lookup by user name
    $byName = $this->actingAs($this->cs)->get(route('dashboard.customer-service.cek-tiket', ['q' => 'Dewi Lestari']));
    $byName->assertOk();
    $byName->assertSee('TRV-CS-LOOKUP');
    $byName->assertSee('Dewi Lestari');

    // Lookup by passenger name when different from booker
    $guestBooking = Booking::create([
        'booking_code' => 'TRV-GUEST-NAME',
        'contact_name' => 'Pemesan Walkin',
        'contact_phone' => '081311112222',
        'schedule_id' => $schedule->id,
        'total_passenger' => 1,
        'subtotal' => 125000,
        'discount' => 0,
        'total_price' => 125000,
        'status' => 'paid',
    ]);
    BookingPassenger::create([
        'booking_id' => $guestBooking->id,
        'seat_id' => $seat2->id,
        'name' => 'Siti Khadijah',
        'phone' => '081311112222',
    ]);

    $byPassengerName = $this->actingAs($this->cs)->get(route('dashboard.customer-service.cek-tiket', ['q' => 'Siti Khadijah']));
    $byPassengerName->assertOk();
    $byPassengerName->assertSee('TRV-GUEST-NAME');
    $byPassengerName->assertSee('Siti Khadijah');

    // Lookup by contact name
    $byContactName = $this->actingAs($this->cs)->get(route('dashboard.customer-service.cek-tiket', ['q' => 'Pemesan Walkin']));
    $byContactName->assertOk();
    $byContactName->assertSee('TRV-GUEST-NAME');
    $byContactName->assertSee('Pemesan Walkin');

    $noMatch = $this->actingAs($this->cs)->get(route('dashboard.customer-service.cek-tiket', ['q' => 'TIDAK-ADA']));
    $noMatch->assertSee('Tidak ada pesanan yang cocok');
});

test('customer service can access live chat queue with 3 tabs and departure urgency features', function () {
    $response = $this->actingAs($this->cs)
        ->get(route('dashboard.customer-service.live-chat'));

    $response->assertOk();
    $response->assertSee('Live Chat &amp; SLA', false);
    $response->assertSee('Aktif (');
    $response->assertSee('Belum Diambil (');
    $response->assertSee('Ditangani Saya (');
    $response->assertSee('Selesai (');
    $response->assertSee('Konteks Booking Otomatis');
    $response->assertSee('+ Catat Pesan Masuk');
});

test('customer service live chat displays complete Melihat Konteks Booking panel and quick actions', function () {
    $customer = User::factory()->create(['name' => 'Rina Penumpang', 'role' => 'user']);
    $origin = Location::create(['name' => 'Bandung', 'code' => 'BDG-LC', 'city' => 'Bandung', 'type' => 'pool', 'is_active' => true]);
    $destination = Location::create(['name' => 'Jakarta', 'code' => 'JKT-LC', 'city' => 'Jakarta', 'type' => 'pool', 'is_active' => true]);
    $route = TravelRoute::create(['origin_id' => $origin->id, 'destination_id' => $destination->id, 'price' => 150000, 'duration' => '3 Jam', 'is_active' => true]);
    $vehicle = Vehicle::create(['name' => 'HiAce Premio', 'type' => 'Minibus', 'plate_number' => 'D 9101 LC', 'capacity' => 8, 'status' => 'siap_jalan']);
    $vehicle->ensureSeatsExist();
    $seat = $vehicle->seats()->first();
    $schedule = Schedule::create([
        'route_id' => $route->id,
        'vehicle_id' => $vehicle->id,
        'departure_date' => now()->toDateString(),
        'departure_time' => now()->addHours(2)->format('H:i:s'),
        'price' => 150000,
        'available_seats' => 7,
        'status' => 'Scheduled',
    ]);
    $booking = Booking::create([
        'booking_code' => 'TRV-LC-001',
        'user_id' => $customer->id,
        'schedule_id' => $schedule->id,
        'total_passenger' => 1,
        'subtotal' => 150000,
        'total_price' => 150000,
        'status' => 'Paid',
    ]);
    BookingPassenger::create([
        'booking_id' => $booking->id,
        'seat_id' => $seat->id,
        'name' => 'Rina Penumpang',
        'phone' => '081234567800',
    ]);

    $conversation = CsConversation::create([
        'conversation_code' => 'CHAT-LC-001',
        'booking_id' => $booking->id,
        'user_id' => $customer->id,
        'customer_name' => 'Rina Penumpang',
        'customer_phone' => '081234567800',
        'status' => 'open',
        'last_customer_message_at' => now(),
        'last_message_at' => now(),
    ]);
    CsMessage::create([
        'conversation_id' => $conversation->id,
        'sender_type' => 'customer',
        'body' => 'Halo CS, mobil saya berangkat jam berapa ya?',
    ]);

    $response = $this->actingAs($this->cs)
        ->get(route('dashboard.customer-service.live-chat', ['conversation' => $conversation->id]));

    $response->assertOk();
    $response->assertSee('Konteks Booking Otomatis');
    $response->assertSee('TRV-LC-001');
    $response->assertSee('Rute &amp; Jadwal', false);
    $response->assertSee('Kursi &amp; Penumpang', false);
    $response->assertSee('Kursi '.$seat->seat_number);
    $response->assertSee('Armada &amp; Kontak Sopir', false);
    $response->assertSee('D 9101 LC');
    $response->assertSee('Template Balasan Cepat');
    $response->assertSee('Kirim E-Tiket (1-Klik)');
});

test('customer service can open dedicated Melihat Konteks Booking page directly from sidebar', function () {
    $response = $this->actingAs($this->cs)
        ->get(route('dashboard.customer-service.booking-context'));

    $response->assertOk();
    $response->assertSee('Melihat Konteks Booking');
    $response->assertSee('Antrean Booking Pelanggan');
    $response->assertSee('Identitas Tiket');
    $response->assertSee('Detail Kursi &amp; Armada', false);
    $response->assertSee('Titik Jemput &amp; Turun', false);
    $response->assertSee('Status Pembayaran');
    $response->assertSee('Tombol Aksi Cepat (Quick Action)');
    $response->assertSee('Ubah Kursi');
    $response->assertSee('Reschedule');
    $response->assertSee('Ajukan Pembatalan');
});

test('customer service can open dedicated Melihat Riwayat Chat page with keyword search, internal notes, and agent handover logs', function () {
    $response = $this->actingAs($this->cs)
        ->get(route('dashboard.customer-service.chat-history'));

    $response->assertOk();
    $response->assertSee('Melihat Riwayat Chat');
    $response->assertSee('Rekam jejak komunikasi agar CS tidak perlu menanyakan hal yang sama berulang kali');
    $response->assertSee('Pencarian Kata Kunci (Search in Chat)');
    $response->assertSee('Catatan Internal (Warna Kuning Khusus Antar-CS)');
    $response->assertSee('Log Pergantian Agen');
    $response->assertSee('bawa lansia');
    $response->assertSee('nomor rekening');
    $response->assertSee('Total Riwayat Percakapan');
    $response->assertSee('Catatan Internal Antar-CS');
});

test('customer service live chat includes search in chat and internal notes switch features', function () {
    $conversation = CsConversation::create([
        'conversation_code' => 'CHAT-LC-002',
        'customer_name' => 'Dedi Pelanggan',
        'customer_phone' => '081234567899',
        'status' => 'open',
        'last_customer_message_at' => now(),
        'last_message_at' => now(),
    ]);
    CsMessage::create([
        'conversation_id' => $conversation->id,
        'sender_type' => 'customer',
        'body' => 'Saya butuh bantuan untuk perjalanan hari ini.',
    ]);

    $response = $this->actingAs($this->cs)
        ->get(route('dashboard.customer-service.live-chat', ['conversation' => $conversation->id]));

    $response->assertOk();
    $response->assertSee('Cari nama / kode booking...');
    $response->assertSee('Simpan sebagai Catatan Internal');
    $response->assertSee('Template Balasan Cepat');
    $response->assertSee('Kirim Pesan');
    $response->assertSee('is_internal_note');
});

test('customer service can open dedicated Mengirim Gambar / File page with JPG PNG PDF support, compression, and ticket generator', function () {
    $response = $this->actingAs($this->cs)
        ->get(route('dashboard.customer-service.send-file'));

    $response->assertOk();
    $response->assertSee('Mengirim Gambar / File');
    $response->assertSee('Format yang didukung: Gambar (JPG, PNG) dan dokumen (PDF)', false);
    $response->assertSee('Kompresi Otomatis');
    $response->assertSee('Generator Tiket Instan');
    $response->assertSee('generator tiket instan');
    $response->assertSee('Bukti Transfer / Rekening');
    $response->assertSee('TRV-2026-0925');
    $response->assertSee('Official Boarding Pass &amp; E-Ticket', false);
    $response->assertSee('Kirim E-Tiket Instan (PDF) ke Chat');
});

test('customer service can open dedicated Melakukan Eskalasi ke Admin page with 3 PRD categories, severity levels, mandatory root cause form, and status tracker', function () {
    $response = $this->actingAs($this->cs)
        ->get(route('dashboard.customer-service.escalation'));

    $response->assertOk();
    $response->assertSee('Melakukan Eskalasi ke Admin');
    $response->assertSee('Jalur pengalihan masalah yang melampaui wewenang CS garis depan');
    $response->assertSee('Pengajuan Refund / Keuangan');
    $response->assertSee('Armada Rusak / Ganti Mobil (Operasional)');
    $response->assertSee('Komplain Khusus (Sopir ugal-ugalan / Pelecehan / Barang hilang)');
    $response->assertSee('Prioritas Kendala (Severity Level)');
    $response->assertSee('Low');
    $response->assertSee('Medium');
    $response->assertSee('High/Emergency');
    $response->assertSee('Form Ringkasan Masalah');
    $response->assertSee('Akar Masalah (Root Cause)');
    $response->assertSee('Data Pendukung');
    $response->assertSee('Pelacakan Status Eskalasi');
    $response->assertSee('Pending di Admin');
    $response->assertSee('Diproses');
    $response->assertSee('Selesai');
});

test('customer service live chat escalation modal includes 3 PRD categories, severity level, and mandatory root cause fields', function () {
    $conversation = CsConversation::create([
        'conversation_code' => 'CHAT-LC-003',
        'customer_name' => 'Siti Pelanggan',
        'customer_phone' => '081234567811',
        'status' => 'open',
        'last_customer_message_at' => now(),
        'last_message_at' => now(),
    ]);

    $response = $this->actingAs($this->cs)
        ->get(route('dashboard.customer-service.live-chat', ['conversation' => $conversation->id]));

    $response->assertOk();
    $response->assertSee('Eskalasi ke Admin');
    $response->assertSee('Pengajuan Refund / Keuangan');
    $response->assertSee('Barang Hilang / Tertinggal');
    $response->assertSee('Armada Mogok / Ganti Mobil');
    $response->assertSee('Kendala Khusus Lainnya');
    $response->assertSee('Ringkasan Kasus');
});
