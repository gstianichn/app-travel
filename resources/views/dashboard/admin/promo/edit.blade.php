@extends('layouts.admin')

@section('title', 'Edit Promo '.$promo->code.' - Admin Utama')
@section('page-title', 'Edit Promo '.$promo->code)
@section('page-subtitle', 'Perbarui aturan diskon, masa berlaku, kuota, atau status aktif promo.')

@section('content')
    @include('dashboard.admin.promo._form', [
        'action' => route('dashboard.admin.promo.update', $promo),
        'method' => 'PUT',
        'submitLabel' => 'Simpan Perubahan',
    ])
@endsection
