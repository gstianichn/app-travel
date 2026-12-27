<?php

namespace App\Providers;

use App\Models\AppSetting;
use App\Models\Booking;
use App\Models\Route;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as ViewInstance;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Web requests only: in the console this limit would also stop `php artisan serve` after two minutes.
        if (app()->isLocal() && ! app()->runningInConsole()) {
            @ini_set('max_execution_time', '120');
        }

        // Dates in the UI are written for Indonesian readers (Senin, 12 Oktober), whatever the app locale is.
        Carbon::setLocale('id');

        View::composer('components.footer', function (ViewInstance $view): void {
            $view->with([
                'footerContact' => [
                    'phone' => AppSetting::companyPhone(),
                    'whatsapp' => AppSetting::whatsappUrl(),
                    'email' => AppSetting::get('company_email'),
                    'address' => AppSetting::get('company_address'),
                ],
            ]);
        });

        View::composer('components.search-ticket', function (ViewInstance $view): void {
            $data = $view->getData();

            if (! array_key_exists('popularRoutes', $data)) {
                $popularRoutes = Route::popularPerCityPair()
                    ->take(6)
                    ->map(fn (Route $route): array => [
                        'origin_id' => $route->origin->id,
                        'origin_name' => $route->origin->name,
                        'origin_city' => $route->origin->city ?: $route->origin->name,
                        'destination_id' => $route->destination->id,
                        'destination_name' => $route->destination->name,
                        'destination_city' => $route->destination->city ?: $route->destination->name,
                        'duration' => $route->duration,
                        'formatted_price' => $route->formattedPrice(),
                        'passengers_count' => (int) ($route->getAttribute('booked_passengers_count') ?? 0),
                        'is_favorite' => (bool) ($route->getAttribute('is_favorite_route') ?? false),
                    ])
                    ->values();

                $view->with('popularRoutes', $popularRoutes);
            }

            if (! array_key_exists('recentUserRoutes', $data)) {
                $recentUserRoutes = collect();

                if (Auth::check()) {
                    $excludedStatuses = [
                        'cancelled', 'Cancelled',
                        'batal', 'Batal',
                        'expired', 'Expired',
                        'failed', 'Failed',
                    ];

                    $recentUserRoutes = Booking::query()
                        ->select(['id', 'user_id', 'schedule_id', 'status', 'created_at'])
                        ->with([
                            'schedule:id,route_id',
                            'schedule.route:id,origin_id,destination_id,duration,price',
                            'schedule.route.origin:id,name,city,type,is_active',
                            'schedule.route.destination:id,name,city,type,is_active',
                        ])
                        ->where('user_id', Auth::id())
                        ->whereNotIn('status', $excludedStatuses)
                        ->latest()
                        ->take(15)
                        ->get()
                        ->map(fn (Booking $booking): ?Route => $booking->schedule?->route)
                        ->filter(fn (?Route $route): bool => $route !== null
                            && $route->origin !== null
                            && $route->destination !== null
                            && $route->origin->is_active !== false
                            && $route->destination->is_active !== false
                            && $route->origin->type !== 'drop_point')
                        ->unique(fn (Route $route): string => "{$route->origin_id}|{$route->destination_id}")
                        ->take(5)
                        ->map(fn (Route $route): array => [
                            'origin_id' => $route->origin->id,
                            'origin_name' => $route->origin->name,
                            'origin_city' => $route->origin->city ?: $route->origin->name,
                            'destination_id' => $route->destination->id,
                            'destination_name' => $route->destination->name,
                            'destination_city' => $route->destination->city ?: $route->destination->name,
                            'source' => 'booking',
                        ])
                        ->values();
                }

                $view->with('recentUserRoutes', $recentUserRoutes);
            }
        });
    }
}
