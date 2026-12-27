<?php

namespace Database\Seeders;

use App\Models\Promo;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class PromoSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $promos = [
            [
                'code' => 'HEMATLIBURAN',
                'title' => 'Liburan Hemat Minibus',
                'description' => 'Diskon 25% hingga Rp 50.000 untuk perjalanan rute Bandung ke Jakarta dengan minimum transaksi Rp 100.000.',
                'discount_type' => 'percent',
                'discount_value' => 25,
                'max_discount' => 50000,
                'min_transaction' => 100000,
                'applicable_route' => 'Bandung - Jakarta',
                'source' => 'claim_promo',
                'show_on_home' => true,
                'usage_limit' => null,
                'valid_days' => 90,
                'valid_from' => Carbon::now()->subDay(),
                'valid_until' => Carbon::now()->addMonths(3)->endOfDay(),
                'is_active' => true,
            ],
            [
                'code' => 'TRAVELHEMAT',
                'title' => 'Potongan Rute Eksekutif',
                'description' => 'Potongan harga langsung Rp 20.000 tanpa batas kuota armada untuk transaksi minimal Rp 100.000.',
                'discount_type' => 'fixed',
                'discount_value' => 20000,
                'max_discount' => null,
                'min_transaction' => 100000,
                'applicable_route' => null,
                'source' => 'claim_promo',
                'show_on_home' => true,
                'usage_limit' => null,
                'valid_days' => 60,
                'valid_from' => Carbon::now()->subDay(),
                'valid_until' => Carbon::now()->addMonths(3)->endOfDay(),
                'is_active' => true,
            ],
            [
                'code' => 'KOMPENSASI50',
                'title' => 'Kompensasi Keterlambatan Shuttle Rp 50.000',
                'description' => 'Voucher kompensasi keterlambatan perjalanan dengan potongan langsung Rp 50.000.',
                'discount_type' => 'fixed',
                'discount_value' => 50000,
                'max_discount' => null,
                'min_transaction' => 50000,
                'applicable_route' => null,
                'source' => 'compensation',
                'show_on_home' => false,
                'usage_limit' => null,
                'valid_days' => 180,
                'valid_from' => Carbon::now()->subDay(),
                'valid_until' => null,
                'is_active' => true,
            ],
            [
                'code' => 'WELCOME2026',
                'title' => 'Voucher Pengguna Baru Fast Travel Rp 20.000',
                'description' => 'Hadiah selamat datang untuk pengguna baru dengan potongan Rp 20.000.',
                'discount_type' => 'fixed',
                'discount_value' => 20000,
                'max_discount' => null,
                'min_transaction' => 75000,
                'applicable_route' => null,
                'source' => 'welcome_gift',
                'show_on_home' => false,
                'usage_limit' => null,
                'valid_days' => 30,
                'valid_from' => Carbon::now()->subDay(),
                'valid_until' => null,
                'is_active' => true,
            ],
            [
                'code' => 'SUPERDISCOUNT',
                'title' => 'Promo Super Hemat 30%',
                'description' => 'Promo super hemat diskon 30% hingga Rp 60.000 dengan minimum transaksi Rp 150.000.',
                'discount_type' => 'percent',
                'discount_value' => 30,
                'max_discount' => 60000,
                'min_transaction' => 150000,
                'applicable_route' => null,
                'source' => 'claim_promo',
                'show_on_home' => false,
                'usage_limit' => null,
                'valid_days' => 45,
                'valid_from' => Carbon::now()->subDay(),
                'valid_until' => null,
                'is_active' => true,
            ],
        ];

        foreach ($promos as $promo) {
            Promo::updateOrCreate(['code' => $promo['code']], $promo);
        }
    }
}
