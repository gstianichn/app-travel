@extends('layouts.admin')

@section('title', 'Tambah Promo Baru - Admin Utama')
@section('page-title', 'Tambah Promo Baru')
@section('page-subtitle', 'Buat kode promo atau voucher baru yang dapat langsung dipakai penumpang.')

@section('content')
    @include('dashboard.admin.promo._form', [
        'action' => route('dashboard.admin.promo.store'),
        'method' => 'POST',
        'submitLabel' => 'Simpan Promo',
    ])
@endsection
