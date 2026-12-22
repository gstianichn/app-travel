@extends('layouts.admin')

@section('title', 'Beranda admin')

@section('page-title', 'Halo, '.\Illuminate\Support\Str::before($user->name ?? 'Admin', ' ').'.')

@section('page-subtitle', now()->translatedFormat('l, d F Y'))

@php
    $cityOf = fn ($location) => $location?->city ?: $location?->name ?: '-';
    $documentAlerts = $expiringDrivers->count() + $expiringVehicles->count() + $maintenanceVehicles->count();
@endphp

@section('content')
<div class="ds">

    {{-- Today's numbers. Revenue leads because it is the one figure the admin reports upward. --}}
    <dl class="ds-stats" aria-label="Ringkasan pendapatan dan operasional">
        <div class="ds-stat ds-stat--lead">
            <dt>Total Pendapatan</dt>
            <dd>Rp {{ number_format($totalRevenue, 0, ',', '.') }}<small>{{ number_format($totalPaidTransactions, 0, ',', '.') }} transaksi masuk &middot; Hari ini Rp {{ number_format($revenueToday, 0, ',', '.') }}</small></dd>
        </div>
        <div class="ds-stat">
            <dt>Total Tiket Terjual</dt>
            <dd>{{ number_format($totalTicketsSold, 0, ',', '.') }}<small>kursi dari semua transaksi &middot; Hari ini {{ number_format($ticketsSoldToday, 0, ',', '.') }}</small></dd>
        </div>
        <div class="ds-stat">
            <dt>Armada terjadwal</dt>
            <dd>{{ $activeFleetCount }}<small>dari {{ $totalVehicles }} unit</small></dd>
        </div>
        <div class="ds-stat">
            <dt>Kursi kosong</dt>
            <dd>{{ number_format($emptySeatsToday, 0, ',', '.') }}<small>di jadwal hari ini</small></dd>
        </div>
    </dl>

    {{-- Things that need a decision come before things that are only informative --}}
    @if ($totalPendingRefunds > 0 || $documentAlerts > 0)
        <div class="ds-grid-2">
            <section class="ds-panel" aria-labelledby="refund-menunggu">
                <div class="ds-panel-head">
                    <h2 id="refund-menunggu">Refund menunggu keputusan</h2>
                    <a href="{{ route('dashboard.admin.refund.index') }}" class="ds-link">Buka refund</a>
                </div>
                @if ($pendingRefunds->isEmpty())
                    <p class="ds-empty"><b>Tidak ada refund yang menunggu.</b></p>
                @else
                    <ul class="ds-list">
                        @foreach ($pendingRefunds as $refund)
                            <li>
                                <b>{{ $refund->booking?->booking_code ?? 'Booking #'.$refund->booking_id }}, {{ $refund->user?->name ?? 'Penumpang' }}</b>
                                <span class="ds-sub">
                                    Rp {{ number_format((float) ($refund->amount ?? $refund->original_amount ?? 0), 0, ',', '.') }}.
                                    Diajukan {{ $refund->created_at?->diffForHumans() }}.
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="ds-panel" aria-labelledby="dokumen">
                <div class="ds-panel-head">
                    <h2 id="dokumen">Dokumen dan armada</h2>
                    <p>SIM, KIR, dan STNK yang habis dalam 30 hari.</p>
                </div>
                @if ($documentAlerts === 0)
                    <p class="ds-empty"><b>Semua dokumen masih berlaku.</b></p>
                @else
                    <ul class="ds-list">
                        @foreach ($expiringDrivers as $driver)
                            <li>
                                <b>SIM {{ $driver->user?->name ?? 'Driver #'.$driver->id }}</b>
                                <span class="ds-sub">Berlaku sampai {{ $driver->license_expired_at ? \Illuminate\Support\Carbon::parse($driver->license_expired_at)->translatedFormat('d M Y') : '-' }}</span>
                            </li>
                        @endforeach
                        @foreach ($expiringVehicles as $vehicle)
                            <li>
                                <b>{{ $vehicle->name }}, {{ $vehicle->plate_number }}</b>
                                <span class="ds-sub">
                                    KIR {{ $vehicle->kir_expiry_date?->translatedFormat('d M Y') ?? '-' }},
                                    STNK {{ $vehicle->stnk_tax_due_date?->translatedFormat('d M Y') ?? '-' }}
                                </span>
                            </li>
                        @endforeach
                        @foreach ($maintenanceVehicles as $vehicle)
                            <li>
                                <b>{{ $vehicle->name }} masuk bengkel</b>
                                <span class="ds-sub">{{ $vehicle->plate_number }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    @endif

    {{-- Booking & Daftar Penumpang Hari Ini dan Besok --}}
    <section class="ds-panel" aria-labelledby="booking-hari-ini-besok">
        <div class="ds-panel-head" style="flex-wrap: wrap; gap: 12px;">
            <div>
                <h2 id="booking-hari-ini-besok">Booking &amp; Daftar Penumpang (Hari Ini &amp; Besok)</h2>
                <p>Daftar lengkap penumpang yang terjadwal berangkat hari ini ({{ now()->translatedFormat('d M Y') }}) dan besok ({{ now()->addDay()->translatedFormat('d M Y') }}).</p>
            </div>
            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                <button type="button"
                        class="ds-btn ds-btn--primary"
                        id="tab-btn-today"
                        onclick="switchAdminBookingTab('today')"
                        style="cursor: pointer;">
                    Hari Ini ({{ $todayBookings->count() }} booking &middot; {{ $todayPassengerCount }} penumpang)
                </button>
                <button type="button"
                        class="ds-btn ds-btn--secondary"
                        id="tab-btn-tomorrow"
                        onclick="switchAdminBookingTab('tomorrow')"
                        style="cursor: pointer;">
                    Besok ({{ $tomorrowBookings->count() }} booking &middot; {{ $tomorrowPassengerCount }} penumpang)
                </button>
                <a href="{{ route('dashboard.admin.pemesanan.index') }}" class="ds-link" style="margin-left: 6px;">Semua pemesanan</a>
            </div>
        </div>

        @foreach (['today' => ['label' => 'hari ini', 'items' => $todayBookings], 'tomorrow' => ['label' => 'besok', 'items' => $tomorrowBookings]] as $tabKey => $tabGroup)
            <div id="admin-bookings-panel-{{ $tabKey }}" style="{{ $tabKey === 'tomorrow' ? 'display: none;' : '' }}">
                @if ($tabGroup['items']->isEmpty())
                    <p class="ds-empty"><b>Belum ada booking untuk keberangkatan {{ $tabGroup['label'] }}.</b></p>
                @else
                    <div style="overflow-x: auto;">
                        <table style="width: 100%; border-collapse: collapse; font-size: 13px;">
                            <thead>
                                <tr style="border-bottom: 1.5px solid #e2eae6; text-align: left; color: #5c6862; font-size: 11px; text-transform: uppercase; letter-spacing: 0.04em;">
                                    <th style="padding: 10px 12px;">Jam &amp; Rute</th>
                                    <th style="padding: 10px 12px;">Kode Booking</th>
                                    <th style="padding: 10px 12px;">Daftar Penumpang &amp; Kursi</th>
                                    <th style="padding: 10px 12px;">Status</th>
                                    <th style="padding: 10px 12px; text-align: right;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($tabGroup['items'] as $bk)
                                    @php
                                        $depTime = $bk->schedule?->departureCarbon()?->format('H:i') ?? '-';
                                        $originCity = $cityOf($bk->schedule?->route?->origin);
                                        $destCity = $cityOf($bk->schedule?->route?->destination);
                                        $isPaid = $bk->isPaid();
                                    @endphp
                                    <tr style="border-bottom: 1px solid #eef2ef; vertical-align: top;">
                                        <td style="padding: 12px;">
                                            <div style="font-weight: 800; color: #0c392f;">{{ $depTime }} WIB</div>
                                            <div style="font-weight: 600; color: #17221d; margin-top: 2px;">{{ $originCity }} &rarr; {{ $destCity }}</div>
                                            @if ($bk->schedule?->vehicle)
                                                <div style="font-size: 11.5px; color: #68766f; margin-top: 2px;">{{ $bk->schedule->vehicle->name }} ({{ $bk->schedule->vehicle->plate_number }})</div>
                                            @endif
                                        </td>
                                        <td style="padding: 12px;">
                                            <div style="font-family: monospace; font-weight: 800; color: #087f55;">{{ $bk->booking_code }}</div>
                                            <div style="font-size: 11.5px; color: #68766f; margin-top: 2px;">Pemesan: {{ $bk->contact_name ?: ($bk->user?->name ?? '-') }}</div>
                                            <div style="font-size: 11.5px; color: #0c392f; font-weight: 700; margin-top: 2px;">Rp {{ number_format((float) $bk->total_price, 0, ',', '.') }}</div>
                                        </td>
                                        <td style="padding: 12px;">
                                            @if ($bk->passengers->isNotEmpty())
                                                <ul style="list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 4px;">
                                                    @foreach ($bk->passengers as $passenger)
                                                        <li style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                                                            <span style="display: inline-block; padding: 1px 7px; border-radius: 999px; background: #e3f5ee; color: #066b47; font-size: 11px; font-weight: 800;">
                                                                Kursi {{ $passenger->seat?->seat_number ?? '-' }}
                                                            </span>
                                                            <strong style="color: #17221d;">{{ $passenger->name ?: 'Belum diisi' }}</strong>
                                                            @if ($passenger->phone)
                                                                <span style="font-size: 11.5px; color: #68766f;">({{ $passenger->phone }})</span>
                                                            @endif
                                                        </li>
                                                    @endforeach
                                                </ul>
                                            @else
                                                <span style="color: #68766f;">{{ $bk->contact_name ?: ($bk->user?->name ?? '-') }} ({{ $bk->total_passenger }} penumpang)</span>
                                            @endif
                                        </td>
                                        <td style="padding: 12px;">
                                            <span class="ds-badge ds-badge--{{ $isPaid ? 'info' : 'muted' }}">
                                                {{ $isPaid ? 'Lunas' : ucfirst((string) $bk->status) }}
                                            </span>
                                        </td>
                                        <td style="padding: 12px; text-align: right;">
                                            <a href="{{ route('dashboard.admin.pemesanan.show', $bk->id) }}" class="ds-btn ds-btn--secondary">Detail</a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @endforeach
    </section>

    <section class="ds-panel" aria-labelledby="jadwal-terdekat">
        <div class="ds-panel-head">
            <div>
                <h2 id="jadwal-terdekat">Jadwal terdekat</h2>
                <p>Termasuk yang baru berangkat 30 menit terakhir.</p>
            </div>
            <a href="{{ route('dashboard.admin.rute.jadwal') }}" class="ds-link">Kelola jadwal</a>
        </div>

        @if ($upcomingSchedules->isEmpty())
            <p class="ds-empty"><b>Belum ada jadwal mendatang.</b> Buat jadwal di menu Rute Perjalanan.</p>
        @else
            <ol class="ds-departures">
                @foreach ($upcomingSchedules as $schedule)
                    @php
                        $capacity = $schedule->vehicle?->capacity ?: 10;
                        $filled = max(0, $capacity - (int) $schedule->available_seats);
                        $percent = (int) min(100, round($filled / max(1, $capacity) * 100));
                        $departureAt = $schedule->departureCarbon();
                    @endphp
                    <li class="ds-departure">
                        <p class="ds-time">{{ $departureAt->format('H:i') }}<small>{{ $departureAt->isToday() ? 'hari ini' : $departureAt->translatedFormat('d M') }}</small></p>
                        <div class="ds-route">
                            <b>{{ $schedule->route?->origin?->name ?? '-' }}</b> <span>ke</span> <b>{{ $schedule->route?->destination?->name ?? '-' }}</b>
                            <p class="ds-sub">{{ $schedule->vehicle?->name ?? 'Kendaraan belum ditugaskan' }}{{ $schedule->vehicle ? ', '.$schedule->vehicle->plate_number : '' }}. Sopir: {{ $schedule->driver?->user?->name ?? 'belum ditugaskan' }}</p>
                        </div>
                        <div class="ds-seats">
                            <span>{{ $filled }} dari {{ $capacity }} kursi terisi</span>
                            <span class="ds-meter" aria-hidden="true"><span style="width: {{ $percent }}%"></span></span>
                        </div>
                        <span class="ds-badge ds-badge--{{ $departureAt->isPast() ? 'info' : 'muted' }}">{{ $departureAt->isPast() ? 'Sudah berangkat' : 'Terjadwal' }}</span>
                        <div class="ds-actions">
                            <a href="{{ route('dashboard.admin.pemesanan.index') }}" class="ds-btn ds-btn--secondary">Pesanan</a>
                        </div>
                    </li>
                @endforeach
            </ol>
        @endif
    </section>

    <div class="ds-grid-2">
        <section class="ds-panel" aria-labelledby="penumpang-baru">
            <div class="ds-panel-head">
                <h2 id="penumpang-baru">Penumpang baru</h2>
                <a href="{{ route('dashboard.admin.kelola-user.index') }}" class="ds-link">Semua {{ $totalUsers }} akun</a>
            </div>
            @if ($recentUsers->isEmpty())
                <p class="ds-empty"><b>Belum ada akun penumpang.</b></p>
            @else
                <ul class="ds-list">
                    @foreach ($recentUsers as $recentUser)
                        <li>
                            <b>{{ $recentUser->name }}</b>
                            <span class="ds-sub">{{ $recentUser->email }}, daftar {{ $recentUser->created_at?->diffForHumans() }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <nav aria-label="Menu admin">
            <ul class="ds-nav">
                <li><a href="{{ route('dashboard.admin.pemesanan.index') }}"><b>Pemesanan</b><span>{{ number_format($totalBookings, 0, ',', '.') }} pesanan tercatat</span></a></li>
                <li><a href="{{ route('dashboard.admin.pembayaran.index') }}"><b>Pembayaran</b><span>Verifikasi transfer</span></a></li>
                <li><a href="{{ route('dashboard.admin.rute.index') }}"><b>Rute perjalanan</b><span>Tarif dan jadwal</span></a></li>
                <li><a href="{{ route('dashboard.admin.kelola-driver.index') }}"><b>Kelola driver</b><span>{{ $totalDrivers }} driver</span></a></li>
                <li><a href="{{ route('dashboard.admin.memantau-kendaraan.index') }}"><b>Armada</b><span>{{ $totalVehicles }} unit</span></a></li>
                <li><a href="{{ route('dashboard.admin.laporan.index') }}"><b>Laporan</b><span>Ekspor Excel atau PDF</span></a></li>
            </ul>
        </nav>
    </div>
</div>

@push('scripts')
<script>
    function switchAdminBookingTab(tab) {
        const todayPanel = document.getElementById('admin-bookings-panel-today');
        const tomorrowPanel = document.getElementById('admin-bookings-panel-tomorrow');
        const todayBtn = document.getElementById('tab-btn-today');
        const tomorrowBtn = document.getElementById('tab-btn-tomorrow');
        if (!todayPanel || !tomorrowPanel || !todayBtn || !tomorrowBtn) return;

        const isToday = tab === 'today';
        todayPanel.style.display = isToday ? '' : 'none';
        tomorrowPanel.style.display = isToday ? 'none' : '';

        todayBtn.className = isToday ? 'ds-btn ds-btn--primary' : 'ds-btn ds-btn--secondary';
        tomorrowBtn.className = isToday ? 'ds-btn ds-btn--secondary' : 'ds-btn ds-btn--primary';
    }
</script>
@endpush
@endsection
