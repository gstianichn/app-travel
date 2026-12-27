<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Route extends Model
{
    use HasFactory;

    public const POPULAR_MIN_PASSENGERS = 5;

    protected $fillable = [
        'origin_id',
        'destination_id',
        'price',
        'weekend_price',
        'holiday_price',
        'duration',
        'distance_km',
        'notes',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'weekend_price' => 'decimal:2',
            'holiday_price' => 'decimal:2',
            'distance_km' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function origin(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'origin_id');
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'destination_id');
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(Schedule::class);
    }

    public function activeSchedules(): HasMany
    {
        return $this->hasMany(Schedule::class)
            ->whereDate('departure_date', '>=', now()->toDateString())
            ->whereNotIn('status', ['Cancelled', 'cancelled', 'Completed', 'completed']);
    }

    public function routeTitle(): string
    {
        $orig = $this->origin?->name ?? 'Asal';
        $dest = $this->destination?->name ?? 'Tujuan';

        return "{$orig} → {$dest}";
    }

    public function formattedPrice(): string
    {
        return 'Rp '.number_format($this->price ?? 0, 0, ',', '.');
    }

    public function formattedWeekendPrice(): string
    {
        $wk = $this->weekend_price ?: $this->price;

        return 'Rp '.number_format($wk ?? 0, 0, ',', '.');
    }

    public function getPriceForDate($date = null): float
    {
        if (! $date) {
            return (float) ($this->price ?? 100000);
        }

        $carbonDate = $date instanceof Carbon ? $date : Carbon::parse($date);

        // Jika Sabtu (6) atau Minggu (0) dan ada weekend_price
        if ($carbonDate->isWeekend() && ! empty($this->weekend_price) && $this->weekend_price > 0) {
            return (float) $this->weekend_price;
        }

        return (float) ($this->price ?? 100000);
    }

    /**
     * Active routes with both endpoints, cheapest first, keeping one route per city pair
     * (several pools can serve the same two cities).
     *
     * @return Collection<int, Route>
     */
    public static function cheapestPerCityPair(?int $originId = null): Collection
    {
        return static::query()
            ->with(['origin', 'destination'])
            ->where(fn ($query) => $query->where('is_active', true)->orWhereNull('is_active'))
            ->when($originId, fn ($query) => $query->where('origin_id', $originId))
            ->orderBy('price')
            ->get()
            ->filter(fn (Route $route) => $route->origin
                && $route->destination
                && $route->origin->is_active !== false
                && $route->destination->is_active !== false
                && $route->origin->type !== 'drop_point')
            ->unique(fn (Route $route) => ($route->origin->city ?: $route->origin->name).'|'.($route->destination->city ?: $route->destination->name))
            ->values();
    }

    /**
     * Active routes grouped per city pair, promoting routes booked by at least
     * $minPassengers passengers to the front (most booked first), while routes
     * below the threshold keep the default cheapest-first order.
     *
     * @return Collection<int, Route>
     */
    public static function popularPerCityPair(int $minPassengers = self::POPULAR_MIN_PASSENGERS): Collection
    {
        $paidBookingStatuses = [
            'Paid', 'paid',
            'Confirmed', 'confirmed',
            'Success', 'success',
            'Lunas', 'lunas',
            'Completed', 'completed',
            'checked_in', 'Checked_in',
        ];
        $paidPaymentStatuses = [
            'paid', 'Paid',
            'success', 'Success',
            'settlement', 'Settlement',
            'lunas', 'Lunas',
        ];
        $excludedBookingStatuses = [
            'cancelled', 'Cancelled',
            'batal', 'Batal',
            'expired', 'Expired',
            'failed', 'Failed',
            'refund_pending', 'Refund_pending',
        ];

        $passengerCountsByRoute = DB::table('bookings')
            ->join('schedules', 'schedules.id', '=', 'bookings.schedule_id')
            ->where(function ($query) use ($paidBookingStatuses, $paidPaymentStatuses) {
                $query->whereIn('bookings.status', $paidBookingStatuses)
                    ->orWhereExists(function ($paymentQuery) use ($paidPaymentStatuses) {
                        $paymentQuery->select(DB::raw(1))
                            ->from('payments')
                            ->whereColumn('payments.booking_id', 'bookings.id')
                            ->whereIn('payments.status', $paidPaymentStatuses);
                    });
            })
            ->whereNotIn('bookings.status', $excludedBookingStatuses)
            ->groupBy('schedules.route_id')
            ->selectRaw('schedules.route_id, COALESCE(SUM(CASE WHEN bookings.total_passenger > 0 THEN bookings.total_passenger ELSE 1 END), 0) as passenger_count')
            ->pluck('passenger_count', 'route_id');

        return static::query()
            ->with(['origin', 'destination'])
            ->where(fn ($query) => $query->where('is_active', true)->orWhereNull('is_active'))
            ->orderBy('price')
            ->orderBy('id')
            ->get()
            ->filter(fn (Route $route) => $route->origin
                && $route->destination
                && $route->origin->is_active !== false
                && $route->destination->is_active !== false
                && $route->origin->type !== 'drop_point')
            ->groupBy(fn (Route $route) => ($route->origin->city ?: $route->origin->name).'|'.($route->destination->city ?: $route->destination->name))
            ->map(function (Collection $routesInPair) use ($passengerCountsByRoute, $minPassengers): Route {
                /** @var Route $cheapestRoute */
                $cheapestRoute = $routesInPair->first();
                $totalPassengers = (int) $routesInPair->sum(
                    fn (Route $route): int => (int) ($passengerCountsByRoute[$route->id] ?? 0)
                );

                $cheapestRoute->setAttribute('booked_passengers_count', $totalPassengers);
                $cheapestRoute->setAttribute('is_favorite_route', $totalPassengers >= $minPassengers);

                return $cheapestRoute;
            })
            ->sort(function (Route $a, Route $b): int {
                $aFav = (bool) $a->getAttribute('is_favorite_route');
                $bFav = (bool) $b->getAttribute('is_favorite_route');

                if ($aFav !== $bFav) {
                    return $bFav <=> $aFav;
                }

                if ($aFav) {
                    $countCompare = ((int) $b->getAttribute('booked_passengers_count'))
                        <=> ((int) $a->getAttribute('booked_passengers_count'));
                    if ($countCompare !== 0) {
                        return $countCompare;
                    }
                }

                $priceCompare = ((float) $a->price) <=> ((float) $b->price);
                if ($priceCompare !== 0) {
                    return $priceCompare;
                }

                return $a->id <=> $b->id;
            })
            ->values();
    }
}
