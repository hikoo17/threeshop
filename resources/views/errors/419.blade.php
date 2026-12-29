@extends('errors.layout')

@section('title', 'Sesi kedaluwarsa')
@section('code', '419')
@section('icon', 'timer')
@section('icon-class', 'bg-amber-400/15 text-amber-300')
@section('heading', 'Sesi halaman sudah kedaluwarsa')

@section('message')
    Halaman ini terbuka terlalu lama atau sesi login Anda telah berakhir, sehingga permintaan tidak dapat diverifikasi.
    Muat ulang halaman tujuan lalu coba lagi. Jika Anda terlanjur keluar, silakan masuk kembali.
@endsection
