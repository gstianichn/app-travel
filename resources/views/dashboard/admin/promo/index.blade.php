@extends('layouts.admin')

@section('title', 'Kelola Promo & Voucher - Admin Utama')
@section('page-title', 'Kelola Promo & Voucher')
@section('page-subtitle', 'Atur kode promo, besaran diskon, batas kuota, masa berlaku, dan tampilan promo di Beranda penumpang.')

@section('content')
<style>
    .promo-page { display: flex; flex-direction: column; gap: 22px; width: 100%; }
    .promo-header { display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; }
    .promo-header h1 { margin: 0 0 4px; font-size: 24px; font-weight: 800; color: #17221d; }
    .promo-header p { margin: 0; font-size: 13px; color: #6a7972; }
    .promo-btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; padding: 10px 18px; border-radius: 10px; font-size: 13px; font-weight: 700; text-decoration: none; border: 1px solid transparent; cursor: pointer; transition: all 0.15s ease; }
    .promo-btn--primary { background: #087f55; color: #fff; box-shadow: 0 2px 6px rgba(8, 127, 85, 0.25); }
    .promo-btn--primary:hover { background: #066b47; }
    .promo-btn--ghost { background: #fff; color: #334155; border-color: #d7e3dd; }
    .promo-btn--ghost:hover { background: #f8faf9; }
    .promo-btn--danger { background: #fff1f2; color: #be123c; border-color: #fecdd3; }
    .promo-btn--danger:hover { background: #ffe4e6; }
    .promo-btn--sm { padding: 6px 12px; font-size: 12px; border-radius: 8px; }
    .promo-metrics { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; }
    .promo-metric { background: #fff; border: 1px solid #e2eae6; border-radius: 14px; padding: 16px 18px; }
    .promo-metric span { display: block; font-size: 12px; font-weight: 600; color: #68766f; }
    .promo-metric strong { display: block; margin-top: 4px; font-size: 24px; font-weight: 800; color: #17221d; }
    .promo-alert { padding: 12px 16px; border-radius: 12px; font-size: 13.5px; font-weight: 600; border: 1px solid #bbf7d0; background: #f0fdf4; color: #166534; }
    .promo-card { background: #fff; border: 1px solid #e2eae6; border-radius: 16px; overflow: hidden; }
    .promo-toolbar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; padding: 16px 18px; border-bottom: 1px solid #e2eae6; background: #fafcfb; }
    .promo-filters { display: flex; flex-wrap: wrap; gap: 6px; }
    .promo-tab { display: inline-flex; align-items: center; padding: 7px 12px; border-radius: 999px; font-size: 12.5px; font-weight: 700; color: #475569; text-decoration: none; border: 1px solid #d7e3dd; background: #fff; }
    .promo-tab.is-active { background: #087f55; color: #fff; border-color: #087f55; }
    .promo-search { display: flex; gap: 8px; flex-wrap: wrap; }
    .promo-search input { height: 38px; min-width: 240px; padding: 0 12px; border-radius: 9px; border: 1px solid #cbd5e1; font-size: 13px; color: #17221d; background: #fff; }
    .promo-table-wrap { overflow-x: auto; }
    .promo-table { width: 100%; border-collapse: collapse; font-size: 13px; }
    .promo-table th { text-align: left; padding: 12px 16px; font-size: 11.5px; font-weight: 800; letter-spacing: 0.04em; text-transform: uppercase; color: #64748b; background: #f8faf9; border-bottom: 1px solid #e2eae6; white-space: nowrap; }
    .promo-table td { padding: 14px 16px; border-bottom: 1px solid #eef2f0; vertical-align: top; color: #1e293b; }
    .promo-table tr:last-child td { border-bottom: 0; }
    .promo-code { display: inline-block; font-family: ui-monospace, SFMono-Regular, monospace; font-size: 13px; font-weight: 800; color: #087f55; background: #e3f5ee; padding: 3px 9px; border-radius: 7px; letter-spacing: 0.03em; }
    .promo-badge { display: inline-flex; align-items: center; padding: 3px 9px; border-radius: 999px; font-size: 11.5px; font-weight: 700; white-space: nowrap; }
    .promo-badge--active { background: #dcfce7; color: #166534; }
    .promo-badge--inactive { background: #f1f5f9; color: #475569; }
    .promo-badge--expired, .promo-badge--quota { background: #ffe4e6; color: #9f1239; }
    .promo-badge--scheduled { background: #fef3c7; color: #92400e; }
    .promo-badge--home { background: #dbeafe; color: #1e40af; margin-top: 4px; }
    .promo-actions { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
    .promo-empty { padding: 48px 24px; text-align: center; color: #64748b; }
</style>

<div class="promo-page">
    <div class="promo-header">
        <div>
            <h1>Kelola Promo &amp; Voucher</h1>
            <p>Semua kode promo yang dibuat di sini langsung dipakai pada Beranda penumpang, Dompet Voucher, dan checkout.</p>
        </div>
        <a href="{{ route('dashboard.admin.promo.create') }}" class="promo-btn promo-btn--primary">+ Tambah Promo</a>
    </div>

    @if (session('success'))
        <div class="promo-alert" role="status">{{ session('success') }}</div>
    @endif

    <div class="promo-metrics">
        <div class="promo-metric">
            <span>Total Promo</span>
            <strong>{{ $summary['total'] }}</strong>
        </div>
        <div class="promo-metric">
            <span>Promo Aktif</span>
            <strong>{{ $summary['active'] }}</strong>
        </div>
        <div class="promo-metric">
            <span>Tampil di Beranda</span>
            <strong>{{ $summary['home'] }}</strong>
        </div>
        <div class="promo-metric">
            <span>Total Pemakaian</span>
            <strong>{{ $summary['used'] }}</strong>
        </div>
    </div>

    <div class="promo-card">
        <div class="promo-toolbar">
            <div class="promo-filters">
                @foreach ([
                    'all' => 'Semua',
                    'active' => 'Aktif',
                    'inactive' => 'Nonaktif',
                    'expired' => 'Kedaluwarsa',
                    'quota_full' => 'Kuota Habis',
                ] as $key => $label)
                    <a href="{{ route('dashboard.admin.promo.index', ['status' => $key, 'q' => $search]) }}"
                       class="promo-tab {{ $status === $key ? 'is-active' : '' }}">{{ $label }}</a>
                @endforeach
            </div>

            <form method="GET" action="{{ route('dashboard.admin.promo.index') }}" class="promo-search">
                <input type="hidden" name="status" value="{{ $status }}">
                <input type="search" name="q" value="{{ $search }}" placeholder="Cari kode, judul, atau rute...">
                <button type="submit" class="promo-btn promo-btn--ghost promo-btn--sm">Cari</button>
            </form>
        </div>

        @if ($promos->isEmpty())
            <div class="promo-empty">
                <p style="font-weight: 800; color: #17221d; margin-bottom: 4px;">Belum ada promo yang sesuai.</p>
                <p style="font-size: 13px;">Tambahkan promo baru untuk mulai menawarkan diskon kepada penumpang.</p>
            </div>
        @else
            <div class="promo-table-wrap">
                <table class="promo-table">
                    <thead>
                        <tr>
                            <th>Kode &amp; Judul</th>
                            <th>Diskon</th>
                            <th>Syarat Rute &amp; Min. Transaksi</th>
                            <th>Masa Berlaku &amp; Kuota</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($promos as $promo)
                            @php
                                $statusLabel = $promo->statusLabel();
                                $badgeClass = match ($statusLabel) {
                                    'Aktif' => 'promo-badge--active',
                                    'Nonaktif' => 'promo-badge--inactive',
                                    'Terjadwal' => 'promo-badge--scheduled',
                                    'Kuota Habis' => 'promo-badge--quota',
                                    default => 'promo-badge--expired',
                                };
                            @endphp
                            <tr>
                                <td>
                                    <span class="promo-code">{{ $promo->code }}</span>
                                    <div style="font-weight: 700; margin-top: 6px; color: #17221d;">{{ $promo->title }}</div>
                                    @if ($promo->show_on_home)
                                        <span class="promo-badge promo-badge--home">Tampil di Beranda</span>
                                    @endif
                                </td>
                                <td>
                                    <div style="font-weight: 700; color: #087f55;">{{ $promo->discountDetail() }}</div>
                                    <div style="font-size: 12px; color: #64748b; margin-top: 2px;">Tipe: {{ $promo->discount_type === 'percent' ? 'Persentase' : 'Nominal Tetap' }}</div>
                                </td>
                                <td>
                                    <div style="font-weight: 600;">{{ $promo->applicable_route ?: 'Semua Rute' }}</div>
                                    <div style="font-size: 12px; color: #64748b; margin-top: 2px;">
                                        Min. Rp {{ number_format((float) $promo->min_transaction, 0, ',', '.') }}
                                    </div>
                                </td>
                                <td>
                                    <div style="font-size: 12.5px;">
                                        @if ($promo->valid_until)
                                            s/d <strong>{{ $promo->valid_until->locale('id')->isoFormat('D MMM YYYY') }}</strong>
                                        @else
                                            Tanpa batas tanggal
                                        @endif
                                    </div>
                                    <div style="font-size: 12px; color: #64748b; margin-top: 2px;">
                                        Dipakai: <strong>{{ $promo->used_count }}</strong> / {{ $promo->usage_limit ?? '∞' }}
                                    </div>
                                </td>
                                <td>
                                    <span class="promo-badge {{ $badgeClass }}">{{ $statusLabel }}</span>
                                </td>
                                <td>
                                    <div class="promo-actions">
                                        <a href="{{ route('dashboard.admin.promo.edit', $promo) }}" class="promo-btn promo-btn--ghost promo-btn--sm">Edit</a>
                                        <form method="POST" action="{{ route('dashboard.admin.promo.toggle-status', $promo) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="promo-btn promo-btn--ghost promo-btn--sm">
                                                {{ $promo->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('dashboard.admin.promo.destroy', $promo) }}" onsubmit="return confirm('Hapus promo {{ $promo->code }}? Tindakan ini tidak bisa dibatalkan.')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="promo-btn promo-btn--danger promo-btn--sm">Hapus</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($promos->hasPages())
                <div style="padding: 14px 18px; border-top: 1px solid #e2eae6;">
                    {{ $promos->links() }}
                </div>
            @endif
        @endif
    </div>
</div>
@endsection
