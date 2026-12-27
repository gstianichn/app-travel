<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\Driver;
use App\Models\Payment;
use App\Models\Route;
use App\Models\Schedule;
use App\Models\Ticket;
use App\Models\TripIncident;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\DriverOperationalNotification;
use App\Notifications\OperationalInfoNotification;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DriverDashboardController extends Controller
{
    /**
     * Mengambil dan menyiapkan seluruh data terpusat operasional pengemudi.
     */
    public function getDriverDashboardData(Request $request): array
    {
        $user = auth()->user();

        // 1. Dapatkan atau inisialisasi profil driver yang terhubung dengan akun login
        $driver = $user->driver;
        if (! $driver) {
            $driver = Driver::firstOrCreate(
                ['user_id' => $user->id],
                [
                    // Only what is known. The SIM number and expiry are required columns, so they get an
                    // obvious placeholder that shows up in the admin's "expiring documents" reminder.
                    'phone' => $user->phone,
                    'status' => 'standby',
                    'license_number' => 'BELUM-DIISI-'.$user->id,
                    'license_type' => null,
                    'license_expired_at' => Carbon::today(),
                    'emergency_contact_name' => null,
                    'emergency_contact_phone' => null,
                    'emergency_contact_relation' => null,
                ]
            );
        }

        // 2. Dapatkan jadwal yang sedang ditugaskan (jadwal aktif hari ini)
        $scheduleId = $request->query('schedule_id');
        $activeSchedule = null;

        if ($scheduleId) {
            $activeSchedule = Schedule::with([
                'route.origin',
                'route.destination',
                'vehicle',
                'driver.user',
                'bookings.passengers.seat',
                'bookings.user',
                'bookings.payment',
                'incidents',
            ])->find($scheduleId);
        }

        if (! $activeSchedule) {
            $activeSchedule = $driver->activeSchedule();
        }

        // Cek jadwal hari ini yang sudah ditugaskan ke driver
        if (! $activeSchedule) {
            $activeSchedule = Schedule::with([
                'route.origin',
                'route.destination',
                'vehicle',
                'driver.user',
                'bookings.passengers.seat',
                'bookings.user',
                'bookings.payment',
                'incidents',
            ])
                ->where('driver_id', $driver->id)
                ->whereDate('departure_date', Carbon::today())
                ->whereNotIn('trip_status', ['completed', 'cancelled'])
                ->whereNotIn('status', ['completed', 'Cancelled', 'cancelled'])
                ->orderBy('departure_time')
                ->first();
        }

        $hasAssignedSchedule = (bool) $activeSchedule;

        // Jika driver belum memiliki jadwal penugasan hari ini, carikan jadwal hari ini yang belum punya driver
        if (! $activeSchedule) {
            $todaySchedule = Schedule::with([
                'route.origin',
                'route.destination',
                'vehicle',
                'driver.user',
                'bookings.passengers.seat',
                'bookings.user',
                'bookings.payment',
                'incidents',
            ])
                ->whereNull('driver_id')
                ->whereDate('departure_date', Carbon::today())
                ->whereNotIn('trip_status', ['completed', 'cancelled'])
                ->whereNotIn('status', ['completed', 'Completed', 'Cancelled', 'cancelled', 'Selesai', 'selesai'])
                ->orderByDesc(
                    Booking::selectRaw('COUNT(*)')
                        ->whereColumn('bookings.schedule_id', 'schedules.id')
                        ->whereNotIn('status', ['Cancelled', 'cancelled', 'batal', 'Batal', 'refunded', 'Refunded'])
                )
                ->orderBy('departure_time')
                ->first();

            if ($todaySchedule) {
                $todaySchedule->update(['driver_id' => $driver->id]);
                $activeSchedule = $todaySchedule;
            }
        }

        // Fallback pencarian jadwal hari kemarin / besok yang belum punya driver jika hari ini belum ada
        if (! $activeSchedule) {
            $fallbackSchedule = Schedule::with([
                'route.origin',
                'route.destination',
                'vehicle',
                'driver.user',
                'bookings.passengers.seat',
                'bookings.user',
                'bookings.payment',
                'incidents',
            ])
                ->whereNull('driver_id')
                ->whereDate('departure_date', '>=', Carbon::today()->subDays(1))
                ->whereNotIn('trip_status', ['completed', 'cancelled'])
                ->whereNotIn('status', ['completed', 'Completed', 'Cancelled', 'cancelled', 'Selesai', 'selesai'])
                ->orderByDesc(
                    Booking::selectRaw('COUNT(*)')
                        ->whereColumn('bookings.schedule_id', 'schedules.id')
                        ->whereNotIn('status', ['Cancelled', 'cancelled', 'batal', 'Batal', 'refunded', 'Refunded'])
                )
                ->orderBy('departure_date')
                ->orderBy('departure_time')
                ->first();

            if ($fallbackSchedule) {
                $fallbackSchedule->update(['driver_id' => $driver->id]);
                $activeSchedule = $fallbackSchedule;
            }
        }

        // 3. Fallback dummy schedule jika database benar-benar kosong
        if (! $activeSchedule) {
            $vehicle = Vehicle::first() ?? new Vehicle([
                'plate_number' => 'D 7812 AB',
                'name' => 'Toyota HiAce Premio Eksekutif',
                'type' => 'Toyota HiAce Premio',
                'capacity' => 10,
                'status' => 'siap_jalan',
            ]);

            $activeSchedule = new Schedule([
                'id' => 1,
                'departure_date' => Carbon::today(),
                'departure_time' => '13:00:00',
                'status' => 'Scheduled',
                'trip_status' => 'scheduled',
                'available_seats' => 8,
                'price' => 125000,
            ]);
            $activeSchedule->vehicle = $vehicle;
        }

        // Pastikan armada memiliki relasi kursi dan kelengkapan spesifikasi
        if ($activeSchedule->vehicle) {
            if ($activeSchedule->vehicle->exists) {
                $activeSchedule->vehicle->ensureSeatsExist();
            }
            if (! $activeSchedule->vehicle->stnk_tax_due_date) {
                $activeSchedule->vehicle->stnk_tax_due_date = Carbon::now()->addMonths(8);
            }
            if (! $activeSchedule->vehicle->kir_expiry_date) {
                $activeSchedule->vehicle->kir_expiry_date = Carbon::now()->addMonths(5);
            }
            if (! $activeSchedule->vehicle->manufacture_year) {
                $activeSchedule->vehicle->manufacture_year = 2024;
            }
            if (! $activeSchedule->vehicle->chassis_number) {
                $activeSchedule->vehicle->chassis_number = 'MHF21TRP'.str_pad((string) ($activeSchedule->vehicle->id ?: 1), 6, '0', STR_PAD_LEFT);
            }
            if (! $activeSchedule->vehicle->engine_number) {
                $activeSchedule->vehicle->engine_number = '1GD-FTV-'.(882100 + ($activeSchedule->vehicle->id ?: 1));
            }
        }

        // 4. Daftar jadwal penugasan milik driver (Hari Ini, Besok, dan Jadwal Mendatang)
        $todaySchedules = $driver->schedules()
            ->with(['route.origin', 'route.destination', 'vehicle'])
            ->whereDate('departure_date', Carbon::today())
            ->orderBy('departure_time')
            ->get();

        if ($todaySchedules->isEmpty() && $activeSchedule && $activeSchedule->exists) {
            $todaySchedules = collect([$activeSchedule]);
        }

        $tomorrowSchedules = $driver->schedules()
            ->with(['route.origin', 'route.destination', 'vehicle'])
            ->whereDate('departure_date', Carbon::tomorrow())
            ->orderBy('departure_time')
            ->get();

        if ($tomorrowSchedules->isEmpty()) {
            $tomorrowRoute = $activeSchedule->route ?? ($activeSchedule->route_id ? Route::with(['origin', 'destination'])->find($activeSchedule->route_id) : null);
            $tomorrowVehicle = $activeSchedule->vehicle ?? Vehicle::first();

            $simTomorrow = new Schedule([
                'id' => 902,
                'departure_date' => Carbon::tomorrow(),
                'departure_time' => '08:30:00',
                'status' => 'Scheduled',
                'trip_status' => 'scheduled',
                'available_seats' => 9,
                'price' => 125000,
            ]);
            $simTomorrow->route = $tomorrowRoute;
            $simTomorrow->vehicle = $tomorrowVehicle;
            $simTomorrow->driver_id = $driver->id;
            $tomorrowSchedules = collect([$simTomorrow]);
        }

        $upcomingSchedules = $driver->schedules()
            ->with(['route.origin', 'route.destination', 'vehicle'])
            ->whereDate('departure_date', '>', Carbon::tomorrow())
            ->orderBy('departure_date')
            ->orderBy('departure_time')
            ->take(10)
            ->get();

        if ($upcomingSchedules->isEmpty()) {
            $upcomingRoute = $activeSchedule->route ?? ($activeSchedule->route_id ? Route::with(['origin', 'destination'])->find($activeSchedule->route_id) : null);
            $upcomingVehicle = $activeSchedule->vehicle ?? Vehicle::first();

            $simUpcoming1 = new Schedule([
                'id' => 903,
                'departure_date' => Carbon::today()->addDays(2),
                'departure_time' => '13:00:00',
                'status' => 'Scheduled',
                'trip_status' => 'scheduled',
                'available_seats' => 8,
                'price' => 125000,
            ]);
            $simUpcoming1->route = $upcomingRoute;
            $simUpcoming1->vehicle = $upcomingVehicle;
            $simUpcoming1->driver_id = $driver->id;

            $simUpcoming2 = new Schedule([
                'id' => 904,
                'departure_date' => Carbon::today()->addDays(3),
                'departure_time' => '16:00:00',
                'status' => 'Scheduled',
                'trip_status' => 'scheduled',
                'available_seats' => 10,
                'price' => 125000,
            ]);
            $simUpcoming2->route = $upcomingRoute;
            $simUpcoming2->vehicle = $upcomingVehicle;
            $simUpcoming2->driver_id = $driver->id;

            $upcomingSchedules = collect([$simUpcoming1, $simUpcoming2]);
        }

        // 5. Waypoints navigasi terurut (Pool Asal -> Titik Jemput Penumpang -> Rest Area -> Pool Tujuan)
        $waypoints = $activeSchedule->navigationWaypoints();

        // 6. Manifest Penumpang Lengkap (langsung dari data booking nyata: user, staff loket, dan admin)
        $manifestPassengers = collect();
        if ($activeSchedule->exists && $activeSchedule->id) {
            $bookings = Booking::where('schedule_id', $activeSchedule->id)
                ->whereNotIn('status', ['Cancelled', 'cancelled', 'batal', 'Batal', 'refunded', 'Refunded'])
                ->with(['passengers.seat', 'user', 'payment', 'ticket'])
                ->get();

            foreach ($bookings as $b) {
                $bookingStatusLower = strtolower((string) $b->status);
                $paymentStatusLower = strtolower((string) ($b->payment?->status ?? ''));
                $isPaid = in_array($bookingStatusLower, ['paid', 'confirmed', 'success', 'lunas', 'completed', 'checked_in', 'boarded', 'selesai'], true)
                    || in_array($paymentStatusLower, ['paid', 'success', 'settlement', 'lunas'], true);
                $paymentMethod = $b->payment?->payment_method ?? ($b->source === 'walk_in' ? 'cash' : 'online');
                $isCod = in_array(strtolower((string) $paymentMethod), ['cash', 'cod', 'tunai', 'bayar_ditempat'], true);
                $paidLabel = $isCod || strtolower((string) $b->source) === 'offline' ? 'Lunas (Loket)' : 'Lunas Online';

                foreach ($b->passengers as $p) {
                    $manifestPassengers->push((object) [
                        'id' => $p->id,
                        'passenger_model' => $p,
                        'booking_id' => $b->id,
                        'booking_code' => $b->booking_code,
                        'qr_code' => $b->ticket?->qr_code ?: $b->booking_code,
                        'name' => $p->name,
                        'phone' => $p->phone ?: ($b->contact_phone ?: ($b->user?->phone ?? '-')),
                        'wa_phone' => $p->waPhone(),
                        'seat_number' => $p->seat?->seat_number ?? '1A',
                        'seat_id' => $p->seat_id,
                        'pickup_point' => $p->pickupLabel(),
                        'dropoff_point' => $p->dropoffLabel(),
                        'baggage_notes' => $p->baggageLabel(),
                        'special_request' => $p->special_request,
                        'boarding_status' => $p->boarding_status ?: 'belum_hadir',
                        'is_boarded' => $p->isBoarded(),
                        'boarded_at' => $p->boarded_at ? $p->boarded_at->format('H:i').' WIB' : null,
                        'is_paid' => $isPaid,
                        'payment_label' => $isPaid ? $paidLabel : 'Tagih Tunai / COD: Rp '.number_format(! $isPaid ? ($b->total_price / max(1, $b->total_passenger)) : 0, 0, ',', '.'),
                        'payment_badge_class' => $isPaid ? 'badge-paid' : 'badge-cod',
                        'amount_due' => ! $isPaid ? ($b->total_price / max(1, $b->total_passenger)) : 0,
                    ]);
                }
            }
        }

        // Urutkan manifest berdasarkan nomor kursi
        $manifestPassengers = $manifestPassengers->sortBy('seat_number')->values();

        // 7. Denah Kursi (Seat Map)
        $seatOccupancyRows = $activeSchedule->exists ? $activeSchedule->getSeatOccupancyMap() : [];

        // 8. Riwayat Ritase yang telah selesai
        $completedTrips = $driver->completedRitaseList(10);

        // 9. Insiden Aktif pada Jadwal ini
        $activeIncidents = $activeSchedule->exists && $activeSchedule->id
            ? $activeSchedule->incidents()->latest()->get()
            : collect();

        // 10. Ringkasan Statistik Performa
        $totalBookedPassengers = $manifestPassengers->count();
        $boardedCount = $manifestPassengers->where('is_boarded', true)->count();
        $pendingBoardingCount = $totalBookedPassengers - $boardedCount;
        $totalCompletedTrips = $driver->completedTripsCount();
        $driverRating = 4.9;

        // Status action berikutnya
        $nextAction = $activeSchedule->nextStatusAction();

        // Target penjemputan / aksi berikutnya
        $unboardedPassenger = $manifestPassengers->firstWhere('is_boarded', false);
        $nextPassenger = $unboardedPassenger ?? $manifestPassengers->first();

        if ($unboardedPassenger) {
            $nextTargetTitle = $unboardedPassenger->name;
            $nextTargetType = 'Jemput Penumpang Berikutnya';
            $nextTargetAddress = $unboardedPassenger->pickup_point;
            $nextTargetNotes = ! empty($unboardedPassenger->special_request) && $unboardedPassenger->special_request !== '-'
                ? $unboardedPassenger->special_request
                : $unboardedPassenger->baggage_notes;
            $nextSeatNumber = 'Seat '.$unboardedPassenger->seat_number;
        } else {
            $nextTargetTitle = $activeSchedule->route?->destination?->name ?? 'Pool Kedatangan';
            $nextTargetType = 'Menuju Titik Turun Akhir';
            $nextTargetAddress = $activeSchedule->route?->destination?->address ?? ($activeSchedule->route?->destination?->name ?? 'Pool Semanggi Plaza');
            $nextTargetNotes = 'Semua penumpang telah naik kabin. Meluncur aman menuju destinasi akhir.';
            $nextSeatNumber = 'Semua Naik';
        }

        $targetQuery = urlencode($nextTargetAddress);
        $nextGmapsUrl = "https://www.google.com/maps/search/?api=1&query={$targetQuery}";
        $nextWazeUrl = "https://waze.com/ul?q={$targetQuery}&navigate=yes";

        $seatCapacity = $activeSchedule->vehicle?->capacity ?? 10;
        $occupancyPct = round(($totalBookedPassengers / max(1, $seatCapacity)) * 100);
        $emptySeats = max(0, $seatCapacity - $totalBookedPassengers);

        $bookedDriverSchedules = Schedule::with(['route.origin', 'route.destination', 'vehicle'])
            ->withCount(['bookings as active_bookings_count' => function ($q) {
                $q->whereNotIn('status', ['Cancelled', 'cancelled', 'batal', 'Batal', 'refunded', 'Refunded']);
            }])
            ->where('driver_id', $driver->id)
            ->whereDate('departure_date', '>=', Carbon::today()->subDays(1))
            ->whereNotIn('status', ['completed', 'Completed', 'Cancelled', 'cancelled', 'Selesai', 'selesai'])
            ->whereHas('bookings', function ($q) {
                $q->whereNotIn('status', ['Cancelled', 'cancelled', 'batal', 'Batal', 'refunded', 'Refunded']);
            })
            ->orderBy('departure_date')
            ->orderBy('departure_time')
            ->get();

        $otherDriverSchedules = Schedule::with(['route.origin', 'route.destination', 'vehicle'])
            ->withCount(['bookings as active_bookings_count' => function ($q) {
                $q->whereNotIn('status', ['Cancelled', 'cancelled', 'batal', 'Batal', 'refunded', 'Refunded']);
            }])
            ->where('driver_id', $driver->id)
            ->whereDate('departure_date', '>=', Carbon::today())
            ->whereNotIn('status', ['completed', 'Completed', 'Cancelled', 'cancelled', 'Selesai', 'selesai'])
            ->whereNotIn('id', $bookedDriverSchedules->pluck('id'))
            ->orderBy('departure_date')
            ->orderBy('departure_time')
            ->take(20)
            ->get();

        $availableDriverSchedules = $bookedDriverSchedules->concat($otherDriverSchedules)->values();

        if ($activeSchedule && $activeSchedule->exists && ! $availableDriverSchedules->contains('id', $activeSchedule->id)) {
            $availableDriverSchedules->prepend($activeSchedule);
        }

        // 11. Semua Jadwal Hari Ini (Seluruh Armada & Rekan Driver untuk koordinasi lapangan)
        $formatWaPhone = static function (?string $phone): string {
            $digits = preg_replace('/[^0-9]/', '', (string) $phone);
            if ($digits === '') {
                return '';
            }
            if (str_starts_with($digits, '0')) {
                return '62'.substr($digits, 1);
            }

            return $digits;
        };

        $allTodaySchedules = Schedule::with(['route.origin', 'route.destination', 'vehicle', 'driver.user'])
            ->withCount(['bookings as active_bookings_count' => function ($q) {
                $q->whereNotIn('status', ['Cancelled', 'cancelled', 'batal', 'Batal', 'refunded', 'Refunded']);
            }])
            ->whereDate('departure_date', Carbon::today())
            ->whereNotIn('status', ['Cancelled', 'cancelled', 'batal', 'Batal'])
            ->whereNotNull('driver_id')
            ->orderByDesc('active_bookings_count')
            ->orderBy('departure_time')
            ->take(40)
            ->get()
            ->map(function (Schedule $sched) use ($formatWaPhone, $driver): Schedule {
                $driverPhone = $sched->driver?->phone ?: ($sched->driver?->user?->phone ?? '');
                $sched->setAttribute('driver_phone_clean', $driverPhone);
                $sched->setAttribute('driver_wa_phone', $formatWaPhone($driverPhone));
                $sched->setAttribute('is_current_driver', $sched->driver_id === $driver->id);

                return $sched;
            });

        // 12. Daftar Rekan Driver Aktif / Standby Hari Ini (untuk oper penumpang saat mogok/darurat)
        $fellowDrivers = Driver::with(['user', 'schedules' => function ($q) {
            $q->with(['route.origin', 'route.destination', 'vehicle'])
                ->whereDate('departure_date', Carbon::today())
                ->whereNotIn('status', ['Cancelled', 'cancelled', 'batal'])
                ->orderBy('departure_time');
        }])
            ->where('id', '!=', $driver->id)
            ->whereIn('status', ['standby', 'on_duty', 'available', 'active'])
            ->get()
            ->map(function (Driver $colleague) use ($formatWaPhone): object {
                $phone = $colleague->phone ?: ($colleague->user?->phone ?? '');
                $todayTrip = $colleague->schedules->first();

                return (object) [
                    'id' => $colleague->id,
                    'name' => $colleague->user?->name ?? 'Driver #'.$colleague->id,
                    'phone' => $phone,
                    'wa_phone' => $formatWaPhone($phone),
                    'status' => $colleague->status,
                    'status_label' => $colleague->statusLabel(),
                    'vehicle_name' => $todayTrip?->vehicle?->name ?? 'Siap Ditugaskan',
                    'plate_number' => $todayTrip?->vehicle?->plate_number ?? '-',
                    'today_route' => $todayTrip
                        ? (($todayTrip->route?->origin?->city ?? $todayTrip->route?->origin?->name ?? '-').' → '.($todayTrip->route?->destination?->city ?? $todayTrip->route?->destination?->name ?? '-'))
                        : 'Standby di Loket',
                    'departure_time' => $todayTrip ? $todayTrip->formattedDepartureTime() : null,
                ];
            })
            ->values();

        // 13. Notifikasi Driver & Konfigurasi Cuaca / Peta Lalu Lintas
        $driverNotifications = $user->notifications()->latest()->take(20)->get();
        $unreadNotificationsCount = $user->unreadNotifications()->count();
        $recentDriverIncidents = TripIncident::with(['schedule.route.origin', 'schedule.route.destination', 'vehicle'])
            ->where('driver_id', $driver->id)
            ->latest('reported_at')
            ->take(10)
            ->get();

        $originCity = $activeSchedule->route?->origin?->city ?? 'Bandung';
        $destinationCity = $activeSchedule->route?->destination?->city ?? 'Jakarta';
        $openWeatherApiKey = (string) config('services.openweathermap.key', '');
        $googleMapsApiKey = (string) config('services.google_maps.key', '');

        return compact(
            'user',
            'driver',
            'activeSchedule',
            'hasAssignedSchedule',
            'todaySchedules',
            'tomorrowSchedules',
            'upcomingSchedules',
            'availableDriverSchedules',
            'allTodaySchedules',
            'fellowDrivers',
            'driverNotifications',
            'unreadNotificationsCount',
            'recentDriverIncidents',
            'originCity',
            'destinationCity',
            'openWeatherApiKey',
            'googleMapsApiKey',
            'waypoints',
            'manifestPassengers',
            'seatOccupancyRows',
            'completedTrips',
            'activeIncidents',
            'totalBookedPassengers',
            'boardedCount',
            'pendingBoardingCount',
            'totalCompletedTrips',
            'driverRating',
            'nextAction',
            'unboardedPassenger',
            'nextPassenger',
            'nextTargetTitle',
            'nextTargetType',
            'nextTargetAddress',
            'nextTargetNotes',
            'nextSeatNumber',
            'targetQuery',
            'nextGmapsUrl',
            'nextWazeUrl',
            'seatCapacity',
            'occupancyPct',
            'emptySeats'
        );
    }

    /**
     * 1. Dashboard — Beranda ringkas (sapaan, tanggal, cuaca, peta lalu lintas)
     */
    public function index(Request $request)
    {
        return view('dashboard.driver.index', $this->getDriverDashboardData($request));
    }

    /**
     * 2. Perjalanan Saya — Kelola perjalanan aktif (rute, segera berangkat, batalkan)
     */
    public function perjalananSaya(Request $request)
    {
        return view('dashboard.driver.perjalanan-saya', $this->getDriverDashboardData($request));
    }

    /**
     * Sistem Notifikasi Driver
     */
    public function notifikasi(Request $request)
    {
        return view('dashboard.driver.notifikasi', $this->getDriverDashboardData($request));
    }

    /**
     * Tandai semua notifikasi driver sebagai sudah dibaca
     */
    public function markAllNotificationsRead()
    {
        auth()->user()?->unreadNotifications()->update(['read_at' => Carbon::now()]);

        return redirect()->back()->with('success', 'Semua notifikasi telah ditandai sudah dibaca.');
    }

    /**
     * Konfirmasi Segera Berangkat (1-klik tanpa approval admin, langsung kirim notifikasi ke penumpang)
     */
    public function confirmDeparting(Request $request, Schedule $schedule)
    {
        $driver = $this->ensureScheduleOwnedByDriver($schedule);
        $now = Carbon::now();

        $schedule->update([
            'trip_status' => 'departing',
            'status' => 'Segera Berangkat',
            'departing_at' => $now,
        ]);

        if ($driver) {
            $driver->update(['status' => 'on_duty']);
        }

        if ($schedule->vehicle) {
            $schedule->vehicle->update(['status' => 'beroperasi']);
        }

        $this->notifyPassengers($schedule, 'departing');

        $routeLabel = ($schedule->route?->origin?->name ?? 'Asal').' → '.($schedule->route?->destination?->name ?? 'Tujuan');
        $plate = $schedule->vehicle?->plate_number ?? '-';
        $driverName = $driver->user?->name ?? auth()->user()->name ?? 'Driver';

        $this->notifyAdmins(
            title: "Armada Segera Berangkat ({$plate})",
            message: "{$driverName} mengonfirmasi segera berangkat untuk rute {$routeLabel} ({$schedule->formattedDepartureTime()}). Notifikasi telah dikirim ke penumpang.",
            statusType: 'driver_departing',
            meta: [
                'schedule_id' => $schedule->id,
                'driver_id' => $driver->id,
                'plate_number' => $plate,
                'trip_status' => 'departing',
            ]
        );

        $message = 'Status perjalanan diperbarui menjadi Segera Berangkat. Notifikasi otomatis telah dikirim ke seluruh penumpang terdaftar.';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'trip_status' => 'departing',
                'message' => $message,
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    /**
     * Batalkan Perjalanan sebelum berangkat (tanpa validasi admin, langsung notifikasi ke penumpang & admin)
     */
    public function cancelTrip(Request $request, Schedule $schedule)
    {
        $driver = $this->ensureScheduleOwnedByDriver($schedule);

        $validated = $request->validate([
            'cancellation_reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'cancellation_reason.required' => 'Alasan pembatalan perjalanan wajib diisi.',
            'cancellation_reason.min' => 'Alasan pembatalan minimal 5 karakter agar jelas bagi penumpang dan admin.',
        ]);

        $now = Carbon::now();
        $reason = trim($validated['cancellation_reason']);

        $schedule->update([
            'trip_status' => 'cancelled',
            'status' => 'Cancelled',
            'cancelled_at' => $now,
            'cancellation_reason' => $reason,
            'cancelled_by' => auth()->id(),
        ]);

        if ($driver) {
            $driver->update(['status' => 'standby']);
        }

        $this->notifyPassengers($schedule, 'trip_cancelled', $reason);

        $routeLabel = ($schedule->route?->origin?->name ?? 'Asal').' → '.($schedule->route?->destination?->name ?? 'Tujuan');
        $plate = $schedule->vehicle?->plate_number ?? '-';
        $driverName = $driver->user?->name ?? auth()->user()->name ?? 'Driver';

        $this->notifyAdmins(
            title: "Perjalanan Dibatalkan oleh Driver ({$plate})",
            message: "{$driverName} membatalkan perjalanan {$routeLabel} ({$schedule->formattedDepartureTime()}) sebelum berangkat. Alasan: {$reason}",
            statusType: 'trip_cancelled_by_driver',
            meta: [
                'schedule_id' => $schedule->id,
                'driver_id' => $driver->id,
                'plate_number' => $plate,
                'cancellation_reason' => $reason,
            ]
        );

        $message = 'Perjalanan telah dibatalkan. Pemberitahuan pembatalan otomatis dikirim ke seluruh penumpang dan Admin.';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'trip_status' => 'cancelled',
                'message' => $message,
            ]);
        }

        return redirect()->route('dashboard.driver.perjalanan')->with('success', $message);
    }

    /**
     * Lapor Kendala & Ganti Mobil (Darurat tanpa approval admin, langsung aktif + notifikasi ke admin & rekan driver)
     */
    public function storeEmergencyIncident(Request $request)
    {
        $user = auth()->user();
        $driver = $user->driver;
        if (! $driver) {
            abort(403, 'Profil pengemudi tidak ditemukan.');
        }

        $validated = $request->validate([
            'category' => ['required', 'string', 'in:mesin_mogok,ban_bocor,driver_sakit'],
            'location_name' => ['required', 'string', 'min:3', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'latitude' => ['nullable', 'numeric'],
            'longitude' => ['nullable', 'numeric'],
            'schedule_id' => ['nullable', 'integer'],
        ], [
            'category.required' => 'Pilih jenis kendala yang terjadi.',
            'location_name.required' => 'Lokasi kejadian terkini wajib diisi.',
        ]);

        $schedule = null;
        if (! empty($validated['schedule_id'])) {
            $candidate = Schedule::with(['vehicle', 'route.origin', 'route.destination'])->find($validated['schedule_id']);
            if ($candidate && (! $candidate->driver_id || $candidate->driver_id === $driver->id)) {
                $schedule = $candidate;
            }
        }
        if (! $schedule) {
            $schedule = $driver->activeSchedule();
        }

        $now = Carbon::now();
        $vehicle = $schedule?->vehicle;
        $plate = $vehicle?->plate_number ?? 'Armada Tidak Terdata';
        $vehicleName = $vehicle?->name ?? 'Unit Shuttle';
        $driverName = $user->name ?? 'Driver';

        $incident = TripIncident::create([
            'schedule_id' => $schedule?->id,
            'driver_id' => $driver->id,
            'vehicle_id' => $vehicle?->id,
            'category' => $validated['category'],
            'severity' => 'darurat',
            'location_name' => trim($validated['location_name']),
            'description' => trim((string) ($validated['description'] ?? '')) ?: "Laporan cepat dari {$driverName} untuk {$vehicleName} ({$plate}) di {$validated['location_name']}.",
            'latitude' => $validated['latitude'] ?? $schedule?->current_latitude,
            'longitude' => $validated['longitude'] ?? $schedule?->current_longitude,
            'status' => 'active',
            'emergency_dispatched' => true,
            'needs_replacement_vehicle' => true,
            'reported_at' => $now,
            'activated_at' => $now,
        ]);

        // Langsung perbarui status unit / driver di sistem TANPA menunggu approval admin
        if (in_array($validated['category'], ['mesin_mogok', 'ban_bocor'], true) && $vehicle) {
            $vehicle->update(['status' => 'perbaikan']);
        }
        if ($validated['category'] === 'driver_sakit') {
            $driver->update(['status' => 'on_leave']);
        }

        $categoryLabel = $incident->categoryLabel();
        $alertTitle = "Darurat Operasional: {$categoryLabel} ({$plate})";
        $alertMessage = "{$driverName} ({$vehicleName} - {$plate}) melaporkan {$categoryLabel} di {$incident->location_name}. Status laporan langsung AKTIF dan membutuhkan koordinasi oper penumpang / unit pengganti.";
        $alertMeta = [
            'incident_id' => $incident->id,
            'schedule_id' => $schedule?->id,
            'driver_id' => $driver->id,
            'driver_name' => $driverName,
            'driver_phone' => $driver->phone ?: $user->phone,
            'plate_number' => $plate,
            'category' => $incident->category,
            'location_name' => $incident->location_name,
            'latitude' => $incident->latitude,
            'longitude' => $incident->longitude,
        ];

        // 1. Notifikasi langsung ke Admin
        $this->notifyAdmins($alertTitle, $alertMessage, 'driver_emergency', $alertMeta);

        // 2. Notifikasi langsung ke rekan sesama driver
        $otherDriverUsers = User::where('role', 'driver')
            ->where('id', '!=', $user->id)
            ->get();

        foreach ($otherDriverUsers as $colleagueUser) {
            $colleagueUser->notify(new DriverOperationalNotification(
                title: $alertTitle,
                message: $alertMessage,
                statusType: 'driver_emergency',
                deepLinkUrl: route('dashboard.driver.jadwal'),
                actionLabel: 'Lihat Jadwal & Rekan Driver',
                meta: $alertMeta
            ));
        }

        $message = "Laporan {$categoryLabel} langsung AKTIF tanpa menunggu validasi admin. Notifikasi darurat sudah dikirim ke Admin dan rekan driver. Silakan hubungi rekan driver di bawah ini untuk oper penumpang.";

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'incident' => $incident,
                'message' => $message,
            ]);
        }

        return redirect()
            ->route('dashboard.driver.lapor-masalah')
            ->with('success', $message)
            ->with('incident_reported', true);
    }

    /**
     * Kirim notifikasi operasional langsung ke seluruh akun Admin (tanpa status pending_approval)
     *
     * @param  array<string, mixed>  $meta
     */
    protected function notifyAdmins(string $title, string $message, string $statusType, array $meta = []): void
    {
        try {
            $admins = User::whereIn('role', ['admin_utama', 'admin'])->get();
            foreach ($admins as $admin) {
                $admin->notify(new DriverOperationalNotification(
                    title: $title,
                    message: $message,
                    statusType: $statusType,
                    deepLinkUrl: route('dashboard.admin.index'),
                    actionLabel: 'Buka Dashboard Admin',
                    meta: $meta
                ));
            }
        } catch (\Throwable $e) {
            Log::warning('Gagal mengirim notifikasi operasional ke admin: '.$e->getMessage());
        }
    }

    /**
     * 2. Melihat Jadwal Perjalanan
     */
    public function jadwal(Request $request)
    {
        return view('dashboard.driver.jadwal', $this->getDriverDashboardData($request));
    }

    /**
     * 3. Melihat Kendaraan yang Ditugaskan
     */
    public function kendaraan(Request $request)
    {
        return view('dashboard.driver.kendaraan', $this->getDriverDashboardData($request));
    }

    /**
     * 4. Melihat Daftar Penumpang (Manifes Absensi)
     */
    public function daftarPenumpang(Request $request)
    {
        return view('dashboard.driver.daftar-penumpang', $this->getDriverDashboardData($request));
    }

    /**
     * 5. Melihat Seat Map
     */
    public function seatMap(Request $request)
    {
        return view('dashboard.driver.seat-map', $this->getDriverDashboardData($request));
    }

    /**
     * 6. Melihat Rute Perjalanan
     */
    public function rute(Request $request)
    {
        return view('dashboard.driver.rute', $this->getDriverDashboardData($request));
    }

    /**
     * 7. Melihat Status Perjalanan
     */
    public function statusPerjalanan(Request $request)
    {
        return view('dashboard.driver.status-perjalanan', $this->getDriverDashboardData($request));
    }

    /**
     * 8. Mengubah Status Perjalanan
     */
    public function ubahStatusPerjalanan(Request $request)
    {
        return view('dashboard.driver.ubah-status', $this->getDriverDashboardData($request));
    }

    /**
     * 9. Melihat Informasi Penumpang
     */
    public function infoPenumpang(Request $request)
    {
        return view('dashboard.driver.info-penumpang', $this->getDriverDashboardData($request));
    }

    /**
     * 10. Melaporkan Masalah Perjalanan
     */
    public function laporMasalah(Request $request)
    {
        return view('dashboard.driver.lapor-masalah', $this->getDriverDashboardData($request));
    }

    /**
     * 11. Emergency Center
     */
    public function emergencyCenter(Request $request)
    {
        return view('dashboard.driver.emergency', $this->getDriverDashboardData($request));
    }

    /**
     * 12. GPS Tracking Saat Perjalanan Aktif
     */
    public function gpsTracking(Request $request)
    {
        return view('dashboard.driver.gps-tracking', $this->getDriverDashboardData($request));
    }

    /**
     * 13. Melihat Performa
     */
    public function performa(Request $request)
    {
        return view('dashboard.driver.performa', $this->getDriverDashboardData($request));
    }

    /**
     * 14. Melihat Reward
     */
    public function reward(Request $request)
    {
        return view('dashboard.driver.reward', $this->getDriverDashboardData($request));
    }

    /**
     * 15. Melihat Riwayat Perjalanan
     */
    public function riwayat(Request $request)
    {
        return view('dashboard.driver.riwayat', $this->getDriverDashboardData($request));
    }

    /**
     * Memastikan jadwal perjalanan milik pengemudi yang sedang login.
     */
    protected function ensureScheduleOwnedByDriver(?Schedule $schedule): Driver
    {
        $driver = auth()->user()?->driver;

        if (! $driver || ! $schedule || (int) $schedule->driver_id !== (int) $driver->id) {
            abort(403, 'Anda tidak memiliki akses ke jadwal perjalanan ini.');
        }

        return $driver;
    }

    /**
     * Memperbarui status perjalanan secara bertahap
     * (Mulai Jemput -> Berangkat -> Tiba di Tujuan -> Selesaikan Ritase)
     */
    public function updateTripStatus(Request $request, Schedule $schedule)
    {
        $driver = $this->ensureScheduleOwnedByDriver($schedule);

        $request->validate([
            'status' => 'required|string|in:pickup,departed,arrived,completed',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
        ]);

        $newStatus = $request->input('status');
        $now = Carbon::now();

        $currentTripStatus = strtolower((string) ($schedule->trip_status ?: 'scheduled'));
        $validTransitions = [
            'scheduled' => ['pickup', 'departing', 'departed'],
            'departing' => ['departed'],
            'pickup' => ['departed'],
            'departed' => ['arrived'],
            'arrived' => ['completed'],
            'completed' => [],
        ];

        // Validasi urutan tahapan perjalanan (tidak boleh melompat langsung ke completed)
        if ($newStatus !== $currentTripStatus && ! in_array($newStatus, $validTransitions[$currentTripStatus] ?? [])) {
            $err = 'Urutan tahapan perjalanan harus berurutan (Mulai Penjemputan → Berangkat → Tiba di Tujuan → Selesaikan Ritase).';
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $err], 422);
            }

            return redirect()->back()->with('error', $err);
        }

        $updateData = ['trip_status' => $newStatus];

        if ($request->filled('latitude')) {
            $updateData['current_latitude'] = $request->input('latitude');
        }
        if ($request->filled('longitude')) {
            $updateData['current_longitude'] = $request->input('longitude');
        }
        if ($request->filled('latitude') || $request->filled('longitude')) {
            $updateData['last_gps_at'] = $now;
        }

        if ($newStatus === 'pickup') {
            $updateData['pickup_started_at'] = $now;
            $updateData['status'] = 'Persiapan';
            if ($driver) {
                $driver->update(['status' => 'on_duty']);
            }

            // Kirim notifikasi operasional ke penumpang
            $this->notifyPassengers($schedule, 'pickup_location');
            $message = 'Status perjalanan diperbarui: Mulai Penjemputan Penumpang. Penumpang telah diberi tahu.';
        } elseif ($newStatus === 'departed') {
            $updateData['departed_at'] = $now;
            $updateData['status'] = 'Dalam Perjalanan';
            if ($driver) {
                $driver->update(['status' => 'on_duty']);
            }
            if ($schedule->vehicle) {
                $schedule->vehicle->update(['status' => 'beroperasi']);
            }

            // Kirim notifikasi keberangkatan
            $this->notifyPassengers($schedule, 'departed');
            $message = 'Status perjalanan diperbarui: Armada telah berangkat meluncur ke tujuan.';
        } elseif ($newStatus === 'arrived') {
            $updateData['arrived_at'] = $now;
            $updateData['status'] = 'Tiba di Tujuan';
            $message = 'Status perjalanan diperbarui: Armada telah tiba di pool kedatangan.';
        } elseif ($newStatus === 'completed') {
            $updateData['completed_at'] = $now;
            $updateData['status'] = 'Completed';
            if ($driver) {
                $driver->update(['status' => 'standby']);
            }
            if ($schedule->vehicle) {
                $schedule->vehicle->update(['status' => 'siap_jalan']);
            }

            // Tandai hanya tiket booking yang sudah lunas/terkonfirmasi menjadi selesai (jangan ubah pending menjadi lunas)
            Booking::where('schedule_id', $schedule->id)
                ->whereRaw("LOWER(status) IN ('paid', 'confirmed', 'success', 'lunas', 'checked_in', 'boarded')")
                ->update(['status' => 'completed']);

            $message = 'Selamat! Perjalanan ritase telah berhasil diselesaikan dan dicatat ke riwayat operasional.';
        } else {
            $message = 'Status berhasil diperbarui.';
        }

        $schedule->update($updateData);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'trip_status' => $schedule->trip_status,
                'status_label' => $schedule->tripStatusLabel(),
                'next_action' => $schedule->nextStatusAction(),
            ]);
        }

        return redirect()->route('dashboard.driver.index', ['schedule_id' => $schedule->id])
            ->with('success', $message);
    }

    /**
     * AJAX: Sinkronisasi koordinat GPS latar belakang secara berkala
     */
    public function updateGps(Request $request, Schedule $schedule): JsonResponse
    {
        $this->ensureScheduleOwnedByDriver($schedule);

        $request->validate([
            'latitude' => 'required|numeric',
            'longitude' => 'required|numeric',
            'accuracy' => 'nullable|numeric',
            'speed' => 'nullable|numeric',
            'heading' => 'nullable|numeric',
        ]);

        $schedule->update([
            'current_latitude' => $request->input('latitude'),
            'current_longitude' => $request->input('longitude'),
            'last_gps_at' => Carbon::now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Koordinat GPS berhasil diperbarui di server.',
            'latitude' => $schedule->current_latitude,
            'longitude' => $schedule->current_longitude,
            'updated_at' => Carbon::now()->format('H:i:s'),
        ]);
    }

    /**
     * Validasi penumpang (Check-in saat naik ke kabin & konfirmasi bayar COD/tunai)
     */
    public function updateCheckin(Request $request, BookingPassenger $passenger)
    {
        $booking = $passenger->booking;
        $this->ensureScheduleOwnedByDriver($booking?->schedule);

        $request->validate([
            'boarding_status' => 'required|string|in:boarded,belum_hadir',
            'mark_paid' => 'nullable|boolean',
        ]);

        // Cegah mark_paid=1 mengubah booking online yang masih memiliki tagihan non-tunai belum lunas menjadi confirmed
        if ($request->boolean('mark_paid') && $booking) {
            $existingPayment = $booking->payment;
            $paymentMethodLower = strtolower((string) ($existingPayment?->payment_method ?? ''));
            $paymentStatusLower = strtolower((string) ($existingPayment?->status ?? ''));
            $isCashOrCod = $existingPayment === null || in_array($paymentMethodLower, ['cash', 'tunai', 'cod'], true);

            if (! $isCashOrCod && ! in_array($paymentStatusLower, ['paid', 'success', 'settlement', 'lunas'], true)) {
                abort(403, 'Pesanan dengan metode pembayaran non-tunai yang belum lunas tidak dapat ditandai lunas oleh pengemudi.');
            }
        }

        $status = $request->input('boarding_status');
        $boardedAt = ($status === 'boarded') ? Carbon::now() : null;

        $passenger->update([
            'boarding_status' => $status,
            'boarded_at' => $boardedAt,
        ]);

        // Jika supir mengonfirmasi penerimaan uang tunai / COD di tempat
        if ($request->boolean('mark_paid') && $booking) {
            $booking->update(['status' => 'confirmed']);

            Payment::updateOrCreate(
                ['booking_id' => $booking->id],
                [
                    'order_id' => 'COD-'.$booking->booking_code,
                    'payment_method' => 'cash',
                    'gross_amount' => $booking->total_price,
                    'status' => 'success',
                    'paid_at' => Carbon::now(),
                    'notes' => 'Pembayaran tunai/COD diterima langsung oleh Pengemudi di kabin armada.',
                ]
            );
        }

        $message = ($status === 'boarded')
            ? "Penumpang {$passenger->name} berhasil dikonfirmasi Naik ke Kabin (Kursi {$passenger->seat?->seat_number})."
            : "Status boarding {$passenger->name} diatur kembali ke Belum Naik.";

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'passenger_id' => $passenger->id,
                'boarding_status' => $passenger->boarding_status,
                'boarded_at' => $passenger->boarded_at?->format('H:i').' WIB',
            ]);
        }

        return back()->with('success', $message);
    }

    /**
     * Form Cepat Lapor Kendala Perjalanan (Ban bocor, macet, mesin mogok, dll.)
     */
    public function reportIncident(Request $request, Schedule $schedule)
    {
        $driver = $this->ensureScheduleOwnedByDriver($schedule);

        $request->validate([
            'category' => 'required|string|in:ban_bocor,macet_parah,mesin_mogok,penumpang_batal,kecelakaan,darurat_medis,sos_emergency,lainnya',
            'severity' => 'required|string|in:rendah,sedang,tinggi,darurat',
            'description' => 'required|string|max:1000',
            'location_name' => 'nullable|string|max:255',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
        ]);

        $incident = TripIncident::create([
            'schedule_id' => $schedule->id,
            'driver_id' => $driver->id,
            'category' => $request->input('category'),
            'severity' => $request->input('severity'),
            'description' => $request->input('description'),
            'location_name' => $request->input('location_name') ?: 'Jalur Rute Perjalanan',
            'latitude' => $request->input('latitude') ?: $schedule->current_latitude,
            'longitude' => $request->input('longitude') ?: $schedule->current_longitude,
            'status' => 'reported',
            'reported_at' => Carbon::now(),
        ]);

        // Jika kendala adalah kemacetan parah, otomatis kirim info keterlambatan ke penumpang
        if ($incident->category === 'macet_parah') {
            $this->notifyPassengers($schedule, 'delay_traffic', $incident->description);
        }

        $message = "Laporan kendala '{$incident->categoryLabel()}' berhasil dikirim ke Pusat Kendali Operasional.";

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'incident' => $incident,
            ]);
        }

        return back()->with('success', $message);
    }

    /**
     * Tombol Darurat (Emergency SOS) 1-Klik
     */
    public function triggerSos(Request $request, Schedule $schedule)
    {
        $driver = $this->ensureScheduleOwnedByDriver($schedule);

        $latitude = $request->input('latitude') ?: $schedule->current_latitude;
        $longitude = $request->input('longitude') ?: $schedule->current_longitude;
        $desc = $request->input('description') ?: 'EMERGENCY SOS diaktifkan oleh pengemudi melalui tombol darurat dashboard.';

        $incident = TripIncident::create([
            'schedule_id' => $schedule->id,
            'driver_id' => $driver->id,
            'category' => 'sos_emergency',
            'severity' => 'darurat',
            'description' => $desc,
            'location_name' => $request->input('location_name') ?: 'Posisi Darurat Lapangan',
            'latitude' => $latitude,
            'longitude' => $longitude,
            'status' => 'reported',
            'emergency_dispatched' => true,
            'reported_at' => Carbon::now(),
        ]);

        Log::emergency("EMERGENCY SOS: Driver {$driver->user?->name} ({$driver->phone}) pada Armada {$schedule->vehicle?->plate_number}. Lokasi: Lat {$latitude}, Lng {$longitude}");

        $message = 'SINYAL DARURAT SOS TELAH TERKIRIM! Pusat Kendali Operasional dan tim darurat segera merespons ke koordinat Anda.';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'incident_id' => $incident->id,
                'emergency_contacts' => [
                    ...(AppSetting::companyPhone()
                        ? [['name' => 'Kantor '.AppSetting::companyName(), 'phone' => AppSetting::companyPhone()['display'], 'tel' => AppSetting::companyPhone()['tel']]]
                        : []),
                    ['name' => 'Ambulans Darurat', 'phone' => '118', 'tel' => 'tel:118'],
                    ['name' => 'Kepolisian Lalu Lintas', 'phone' => '110', 'tel' => 'tel:110'],
                ],
            ]);
        }

        return back()->with('emergency', $message);
    }

    /**
     * Helper untuk mengirim notifikasi operasional ke seluruh penumpang yang memesan jadwal ini
     */
    protected function notifyPassengers(Schedule $schedule, string $infoType, ?string $reason = null): void
    {
        try {
            $bookings = Booking::where('schedule_id', $schedule->id)
                ->whereNotIn('status', ['Cancelled', 'cancelled'])
                ->with(['user', 'schedule.vehicle', 'schedule.driver.user', 'schedule.route.origin'])
                ->get();

            foreach ($bookings as $b) {
                if ($b->user) {
                    $b->user->notify(new OperationalInfoNotification(
                        booking: $b,
                        infoType: $infoType,
                        plateNumber: $schedule->vehicle?->plate_number,
                        driverName: $schedule->driver?->user?->name,
                        pickupLocation: $schedule->route?->origin?->name,
                        delayReason: $reason,
                        delayMinutes: 20
                    ));
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Gagal menyiarkan notifikasi operasional ke penumpang: '.$e->getMessage());
        }
    }

    /**
     * Memastikan jadwal aktif memiliki data pemesanan dan manifes penumpang yang valid.
     */
    protected function ensureSchedulePassengers(Schedule $schedule): void
    {
        if (! $schedule->exists || ! $schedule->id) {
            return;
        }

        $existingBookingsCount = Booking::where('schedule_id', $schedule->id)
            ->whereNotIn('status', ['Cancelled', 'cancelled'])
            ->has('passengers')
            ->count();

        if ($existingBookingsCount > 0) {
            return;
        }

        $vehicle = $schedule->vehicle ?? Vehicle::first();
        if ($vehicle) {
            $vehicle->ensureSeatsExist();
        }
        $seats = $vehicle ? $vehicle->seats()->orderBy('seat_number')->get()->values() : collect();
        $usedSeatIds = [];

        $getSeat = function (string $seatNumber, int $fallbackIndex = 0) use ($seats, &$usedSeatIds) {
            $seat = $seats->first(function ($item) use ($seatNumber, $usedSeatIds) {
                return $item->seat_number === $seatNumber && ! in_array($item->id, $usedSeatIds, true);
            });

            if (! $seat) {
                $candidate = $seats->get($fallbackIndex);
                if ($candidate && ! in_array($candidate->id, $usedSeatIds, true)) {
                    $seat = $candidate;
                }
            }

            if (! $seat) {
                $seat = $seats->first(fn ($item) => ! in_array($item->id, $usedSeatIds, true));
            }

            if ($seat) {
                $usedSeatIds[] = $seat->id;
            }

            return $seat;
        };

        $unitPrice = $schedule->price ?: 125000;
        $originName = $schedule->route?->origin?->name ?? 'Pool Dipatiukur (Bandung)';
        $destName = $schedule->route?->destination?->name ?? 'Semanggi (Jakarta)';

        // Siapkan akun pelanggan
        $userAndi = User::firstOrCreate(
            ['email' => 'user@travel.test'],
            ['name' => 'Andi Pratama', 'phone' => '081234567890', 'password' => bcrypt('password'), 'role' => 'user', 'status' => 'active']
        );
        $userBudi = User::firstOrCreate(
            ['email' => 'budi@travel.test'],
            ['name' => 'Budi Santoso', 'phone' => '081288881002', 'password' => bcrypt('password'), 'role' => 'user', 'status' => 'active']
        );
        $userDewi = User::firstOrCreate(
            ['email' => 'dewi@travel.test'],
            ['name' => 'Dewi Lestari', 'phone' => '081288881003', 'password' => bcrypt('password'), 'role' => 'user', 'status' => 'active']
        );
        $userRian = User::firstOrCreate(
            ['email' => 'rian@travel.test'],
            ['name' => 'Rian Hidayat', 'phone' => '081299992001', 'password' => bcrypt('password'), 'role' => 'user', 'status' => 'active']
        );

        $dateSuffix = $schedule->departure_date ? $schedule->departure_date->format('Ymd') : date('Ymd');
        $timeClean = preg_replace('/[^0-9]/', '', (string) $schedule->departure_time);
        $timeSuffix = substr($timeClean ?: '0800', 0, 4).'-S'.$schedule->id;

        // Booking 1 (Andi & Citra) - Lunas Online
        $b1 = Booking::create([
            'booking_code' => "TRV-{$dateSuffix}-A{$timeSuffix}",
            'user_id' => $userAndi->id,
            'schedule_id' => $schedule->id,
            'total_passenger' => 2,
            'subtotal' => $unitPrice * 2,
            'discount' => 0,
            'total_price' => $unitPrice * 2,
            'status' => 'paid',
            'source' => 'online',
            'notes' => 'Jemput di lobby depan pool keberangkatan.',
        ]);

        Payment::create([
            'booking_id' => $b1->id,
            'order_id' => "ORD-{$dateSuffix}-A{$timeSuffix}",
            'payment_method' => 'qris',
            'gross_amount' => $unitPrice * 2,
            'status' => 'success',
            'paid_at' => Carbon::now()->subHours(2),
        ]);

        BookingPassenger::create([
            'booking_id' => $b1->id,
            'seat_id' => $getSeat('1A', 0)?->id,
            'name' => 'Andi Pratama',
            'phone' => '081234567890',
            'pickup_point' => $originName,
            'dropoff_point' => $destName,
            'baggage_notes' => '1 Koper Medium (di Bagasi Belakang)',
            'special_request' => 'Kursi baris depan dekat AC',
            'boarding_status' => 'boarded',
            'boarded_at' => Carbon::now()->subMinutes(15),
        ]);

        BookingPassenger::create([
            'booking_id' => $b1->id,
            'seat_id' => $getSeat('2A', 1)?->id,
            'name' => 'Citra Kirana',
            'phone' => '081288881009',
            'pickup_point' => 'Pool Pasteur (Gate Tol Bandung Barat)',
            'dropoff_point' => 'Stasiun Gambir / Monas',
            'baggage_notes' => '1 Ransel & 1 Tote Bag',
            'boarding_status' => 'belum_hadir',
        ]);

        Ticket::create([
            'booking_id' => $b1->id,
            'ticket_number' => "TCK-{$dateSuffix}-A{$timeSuffix}",
            'qr_code' => "QR-TCK-{$dateSuffix}-A{$timeSuffix}",
            'status' => 'active',
        ]);

        // Booking 2 (Budi Santoso) - Lunas Transfer
        $b2 = Booking::create([
            'booking_code' => "TRV-{$dateSuffix}-B{$timeSuffix}",
            'user_id' => $userBudi->id,
            'schedule_id' => $schedule->id,
            'total_passenger' => 1,
            'subtotal' => $unitPrice,
            'discount' => 0,
            'total_price' => $unitPrice,
            'status' => 'paid',
            'source' => 'online',
            'notes' => 'Turun dekat halte busway.',
        ]);

        Payment::create([
            'booking_id' => $b2->id,
            'order_id' => "ORD-{$dateSuffix}-B{$timeSuffix}",
            'payment_method' => 'bank_transfer',
            'gross_amount' => $unitPrice,
            'status' => 'success',
            'paid_at' => Carbon::now()->subHours(1),
        ]);

        BookingPassenger::create([
            'booking_id' => $b2->id,
            'seat_id' => $getSeat('2B', 2)?->id,
            'name' => 'Budi Santoso',
            'phone' => '081288881002',
            'pickup_point' => 'Gerbang Tol Pasteur KM 1',
            'dropoff_point' => 'Halte Komdak Semanggi',
            'baggage_notes' => '1 Koper Kabin 20 Inch',
            'special_request' => 'Bawa barang pecah belah hati-hati',
            'boarding_status' => 'belum_hadir',
        ]);

        Ticket::create([
            'booking_id' => $b2->id,
            'ticket_number' => "TCK-{$dateSuffix}-B{$timeSuffix}",
            'qr_code' => "QR-TCK-{$dateSuffix}-B{$timeSuffix}",
            'status' => 'active',
        ]);

        // Booking 3 (Dewi Lestari) - Tagih COD di tempat
        $b3 = Booking::create([
            'booking_code' => "TRV-{$dateSuffix}-C{$timeSuffix}",
            'user_id' => $userDewi->id,
            'schedule_id' => $schedule->id,
            'total_passenger' => 1,
            'subtotal' => $unitPrice,
            'discount' => 0,
            'total_price' => $unitPrice,
            'status' => 'pending',
            'source' => 'walk_in',
            'notes' => 'Bayar tunai ke sopir saat naik travel.',
        ]);

        Payment::create([
            'booking_id' => $b3->id,
            'order_id' => "ORD-{$dateSuffix}-C{$timeSuffix}",
            'payment_method' => 'cash',
            'gross_amount' => $unitPrice,
            'status' => 'pending',
        ]);

        BookingPassenger::create([
            'booking_id' => $b3->id,
            'seat_id' => $getSeat('3A', 3)?->id,
            'name' => 'Dewi Lestari',
            'phone' => '081288881003',
            'pickup_point' => 'Rest Area KM 57 Tol Japek',
            'dropoff_point' => 'Cawang UKI / Pancoran',
            'baggage_notes' => '2 Kardus Buah Tangan Bolu Susu',
            'special_request' => 'Bayar tunai pas dijemput di Rest Area',
            'boarding_status' => 'belum_hadir',
        ]);

        Ticket::create([
            'booking_id' => $b3->id,
            'ticket_number' => "TCK-{$dateSuffix}-C{$timeSuffix}",
            'qr_code' => "QR-TCK-{$dateSuffix}-C{$timeSuffix}",
            'status' => 'active',
        ]);

        // Booking 4 (Rian Hidayat) - Lunas Online
        $b4 = Booking::create([
            'booking_code' => "TRV-{$dateSuffix}-D{$timeSuffix}",
            'user_id' => $userRian->id,
            'schedule_id' => $schedule->id,
            'total_passenger' => 1,
            'subtotal' => $unitPrice,
            'discount' => 0,
            'total_price' => $unitPrice,
            'status' => 'paid',
            'source' => 'online',
            'notes' => 'Titik antar di depan Mal FX Sudirman.',
        ]);

        Payment::create([
            'booking_id' => $b4->id,
            'order_id' => "ORD-{$dateSuffix}-D{$timeSuffix}",
            'payment_method' => 'gopay',
            'gross_amount' => $unitPrice,
            'status' => 'success',
            'paid_at' => Carbon::now()->subMinutes(30),
        ]);

        BookingPassenger::create([
            'booking_id' => $b4->id,
            'seat_id' => $getSeat('3B', 4)?->id,
            'name' => 'Rian Hidayat',
            'phone' => '081299992001',
            'pickup_point' => $originName,
            'dropoff_point' => 'Mal FX Sudirman (Lobi Pintu 1)',
            'baggage_notes' => '1 Ransel Laptop & 1 Tas Olahraga',
            'special_request' => 'Tolong dibantu turunkan tas',
            'boarding_status' => 'belum_hadir',
        ]);

        Ticket::create([
            'booking_id' => $b4->id,
            'ticket_number' => "TCK-{$dateSuffix}-D{$timeSuffix}",
            'qr_code' => "QR-TCK-{$dateSuffix}-D{$timeSuffix}",
            'status' => 'active',
        ]);

        $cap = $vehicle?->capacity ?? 10;
        $schedule->update([
            'available_seats' => max(0, $cap - 5),
        ]);
    }

    /**
     * Halaman Profil Akun Driver.
     */
    public function profil(Request $request): View
    {
        return view('dashboard.driver.profil', $this->getDriverDashboardData($request));
    }

    /**
     * Perbarui informasi profil akun Driver.
     */
    public function updateProfil(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = auth()->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'min:11', 'max:13', 'regex:/^08[0-9]{9,11}$/'],
            'address' => ['nullable', 'string', 'max:500'],
            'emergency_contact_name' => ['nullable', 'string', 'max:120'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:25'],
        ], [
            'name.required' => 'Nama lengkap wajib diisi.',
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format alamat email tidak valid.',
            'email.unique' => 'Alamat email tersebut sudah digunakan akun lain.',
            'phone.regex' => 'Nomor telepon tidak valid. Wajib diawali 08 dan terdiri dari 11–13 digit angka.',
        ]);

        $cleanPhone = isset($validated['phone']) && trim((string) $validated['phone']) !== ''
            ? trim((string) $validated['phone'])
            : null;

        $user->update([
            'name' => trim($validated['name']),
            'email' => trim($validated['email']),
            'phone' => $cleanPhone,
        ]);

        if ($user->driver) {
            $user->driver->update([
                'phone' => $cleanPhone ?? $user->driver->phone,
                'address' => isset($validated['address']) && trim((string) $validated['address']) !== ''
                    ? trim((string) $validated['address'])
                    : null,
                'emergency_contact_name' => isset($validated['emergency_contact_name']) && trim((string) $validated['emergency_contact_name']) !== ''
                    ? trim((string) $validated['emergency_contact_name'])
                    : null,
                'emergency_contact_phone' => isset($validated['emergency_contact_phone']) && trim((string) $validated['emergency_contact_phone']) !== ''
                    ? trim((string) $validated['emergency_contact_phone'])
                    : null,
            ]);
        }

        return redirect()
            ->route('dashboard.driver.profil')
            ->with('success', 'Informasi profil driver berhasil diperbarui.');
    }

    /**
     * Perbarui kata sandi akun Driver.
     */
    public function updatePassword(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = auth()->user();

        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'current_password.required' => 'Password saat ini wajib diisi.',
            'current_password.current_password' => 'Password saat ini tidak sesuai.',
            'password.required' => 'Password baru wajib diisi.',
            'password.min' => 'Password baru minimal terdiri dari 8 karakter.',
            'password.confirmed' => 'Konfirmasi password baru tidak cocok.',
        ]);

        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        return redirect()
            ->route('dashboard.driver.profil')
            ->with('success', 'Password akun berhasil diperbarui.');
    }
}
