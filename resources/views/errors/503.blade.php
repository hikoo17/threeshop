@extends('errors.layout')

@section('title', 'Layanan sedang dalam pemeliharaan')
@section('code', '503')
@section('icon', 'wrench')
@section('icon-class', 'bg-amber-400/15 text-amber-300')
@section('heading', 'Layanan sedang dalam pemeliharaan')

@section('message')
    Tutax Solutions sedang diperbarui atau dijalankan dalam mode pemeliharaan. Semua koneksi dan data toko tetap aman.
    Silakan kembali beberapa saat lagi.
@endsection
