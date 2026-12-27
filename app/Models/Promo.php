<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Promo extends Model
{
    /** @use HasFactory<\Database\Factories\PromoFactory> */
    use HasFactory;

    protected $fillable = [
        'code',
        'title',
        'description',
        'discount_type',
        'discount_value',
        'max_discount',
        'min_transaction',
        'applicable_route',
        'source',
        'show_on_home',
        'usage_limit',
        'used_count',
        'valid_days',
        'valid_from',
        'valid_until',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'discount_value' => 'decimal:2',
            'max_discount' => 'decimal:2',
            'min_transaction' => 'decimal:2',
            'show_on_home' => 'boolean',
            'usage_limit' => 'integer',
            'used_count' => 'integer',
            'valid_days' => 'integer',
            'valid_from' => 'datetime',
            'valid_until' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $promo): void {
            $promo->code = strtoupper(trim((string) $promo->code));
        });
    }

    /**
     * Filter hanya promo yang aktif, dalam masa berlaku, dan belum mencapai kuota.
     */
    public function scopeAvailable(Builder $query): Builder
    {
        $now = Carbon::now();

        return $query
            ->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('valid_from')->orWhere('valid_from', '<=', $now))
            ->where(fn (Builder $q) => $q->whereNull('valid_until')->orWhere('valid_until', '>=', $now))
            ->where(fn (Builder $q) => $q->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit'));
    }

    /**
     * Promo yang ditampilkan di kartu "Kode promo" pada Beranda penumpang.
     */
    public function scopeVisibleOnHome(Builder $query): Builder
    {
        return $query->available()->where('show_on_home', true)->latest('id');
    }

    public function isExpired(): bool
    {
        return $this->valid_until !== null && Carbon::now()->gt($this->valid_until);
    }

    public function isNotStarted(): bool
    {
        return $this->valid_from !== null && Carbon::now()->lt($this->valid_from);
    }

    public function isQuotaExhausted(): bool
    {
        return $this->usage_limit !== null && $this->used_count >= $this->usage_limit;
    }

    public function isAvailable(): bool
    {
        return $this->is_active && ! $this->isNotStarted() && ! $this->isExpired() && ! $this->isQuotaExhausted();
    }

    public function statusLabel(): string
    {
        if (! $this->is_active) {
            return 'Nonaktif';
        }

        if ($this->isQuotaExhausted()) {
            return 'Kuota Habis';
        }

        if ($this->isExpired()) {
            return 'Kedaluwarsa';
        }

        if ($this->isNotStarted()) {
            return 'Terjadwal';
        }

        return 'Aktif';
    }

    /**
     * Periksa apakah rute booking cocok dengan pembatasan applicable_route (dua arah).
     */
    public function matchesRoute(string $originText, string $destinationText): bool
    {
        return self::routeMatchesConstraint($this->applicable_route, $originText, $destinationText);
    }

    /**
     * Helper bersama untuk Promo dan UserVoucher.
     */
    public static function routeMatchesConstraint(?string $applicableRoute, string $originText, string $destinationText): bool
    {
        $constraint = trim((string) $applicableRoute);
        if ($constraint === '' || strtolower($constraint) === 'semua rute') {
            return true;
        }

        $origin = strtolower($originText);
        $destination = strtolower($destinationText);
        $parts = preg_split('/\s*(?:-|–|—|→|->|\bke\b)\s*/iu', $constraint) ?: [];
        $parts = array_values(array_filter(array_map(fn (string $part): string => strtolower(trim($part)), $parts)));

        if (count($parts) === 2) {
            [$first, $second] = $parts;

            return (str_contains($origin, $first) && str_contains($destination, $second))
                || (str_contains($origin, $second) && str_contains($destination, $first));
        }

        $needle = strtolower($constraint);

        return str_contains($origin.' '.$destination, $needle);
    }

    public function calculateDiscount(float $subtotal): float
    {
        if ($this->discount_type === 'percent') {
            $raw = $subtotal * ((float) $this->discount_value / 100);
            $capped = ($this->max_discount !== null && (float) $this->max_discount > 0)
                ? min((float) $this->max_discount, $raw)
                : $raw;

            return min($subtotal, max(0.0, $capped));
        }

        return min($subtotal, max(0.0, (float) $this->discount_value));
    }

    /**
     * Validasi kelayakan promo terhadap subtotal dan rute booking.
     *
     * @return array{valid: bool, discount: float, message: string}
     */
    public function validateForBooking(float $subtotal, string $originText, string $destinationText): array
    {
        if (! $this->is_active) {
            return ['valid' => false, 'discount' => 0.0, 'message' => "Kode voucer \"{$this->code}\" sedang tidak aktif."];
        }

        if ($this->isNotStarted()) {
            return ['valid' => false, 'discount' => 0.0, 'message' => "Promo {$this->code} belum mulai berlaku."];
        }

        if ($this->isExpired()) {
            return ['valid' => false, 'discount' => 0.0, 'message' => "Kode voucer \"{$this->code}\" sudah kedaluwarsa."];
        }

        if ($this->isQuotaExhausted()) {
            return ['valid' => false, 'discount' => 0.0, 'message' => "Kuota pemakaian promo {$this->code} sudah habis."];
        }

        if (! $this->matchesRoute($originText, $destinationText)) {
            $routeText = str_replace(' - ', ' ke ', (string) $this->applicable_route);

            return [
                'valid' => false,
                'discount' => 0.0,
                'message' => "Voucer {$this->code} hanya berlaku untuk rute {$routeText} atau sebaliknya.",
            ];
        }

        $minTransaction = (float) $this->min_transaction;
        if ($subtotal < $minTransaction) {
            return [
                'valid' => false,
                'discount' => 0.0,
                'message' => "Minimum transaksi untuk kode {$this->code} adalah Rp ".number_format($minTransaction, 0, ',', '.').'.',
            ];
        }

        $discount = $this->calculateDiscount($subtotal);

        return [
            'valid' => true,
            'discount' => $discount,
            'message' => "Voucer {$this->code} berhasil dipasang! Hemat Rp ".number_format($discount, 0, ',', '.'),
        ];
    }

    public function discountLabel(): string
    {
        if ($this->discount_type === 'percent') {
            return 'Diskon '.rtrim(rtrim(number_format((float) $this->discount_value, 2, '.', ''), '0'), '.').'%';
        }

        $value = (float) $this->discount_value;
        if ($value >= 1000 && fmod($value, 1000) === 0.0) {
            return 'Potongan Rp '.number_format($value / 1000, 0, ',', '.').'rb';
        }

        return 'Potongan Rp '.number_format($value, 0, ',', '.');
    }

    public function discountDetail(): string
    {
        if ($this->discount_type === 'percent') {
            $text = 'Diskon '.rtrim(rtrim(number_format((float) $this->discount_value, 2, '.', ''), '0'), '.').'%';
            if ($this->max_discount !== null && (float) $this->max_discount > 0) {
                $text .= ' (Maks. Rp '.number_format((float) $this->max_discount, 0, ',', '.').')';
            }

            return $text;
        }

        return 'Potongan Rp '.number_format((float) $this->discount_value, 0, ',', '.');
    }

    public function claimExpiresAt(): Carbon
    {
        if ($this->valid_days > 0) {
            return Carbon::now()->addDays($this->valid_days);
        }

        return $this->valid_until ? $this->valid_until->copy() : Carbon::now()->addDays(30);
    }

    /**
     * Format data untuk kartu promo pada Beranda penumpang.
     *
     * @return array{code: string, title: string, discount_label: string, valid_until: string, route: string, description: string}
     */
    public function toHomeCard(): array
    {
        $minText = (float) $this->min_transaction > 0
            ? ' dengan minimum transaksi Rp '.number_format((float) $this->min_transaction, 0, ',', '.').'.'
            : ' tanpa minimum transaksi.';

        $fallbackDescription = $this->discountDetail().' untuk perjalanan '.($this->applicable_route ? 'rute '.str_replace(' - ', ' ke ', $this->applicable_route) : 'semua rute').$minText;

        return [
            'code' => $this->code,
            'title' => $this->title,
            'discount_label' => $this->discountLabel(),
            'valid_until' => $this->valid_until
                ? $this->valid_until->locale('id')->isoFormat('D MMM YYYY')
                : 'Tanpa batas waktu',
            'route' => $this->applicable_route ? str_replace(' - ', ' ke ', $this->applicable_route) : 'Semua Rute',
            'description' => $this->description ?: $fallbackDescription,
        ];
    }
}
