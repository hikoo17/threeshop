@extends('errors.layout')

@section('title', 'Terlalu banyak permintaan')
@section('code', '429')
@section('icon', 'clock')
@section('icon-class', 'bg-amber-400/15 text-amber-300')
@section('heading', 'Terlalu banyak permintaan')

@section('message')
    Anda mengirim terlalu banyak permintaan dalam waktu singkat. Ini adalah perlindungan agar akun dan koneksi marketplace tetap aman.
    Tunggu beberapa saat, lalu coba lagi.
@endsection
