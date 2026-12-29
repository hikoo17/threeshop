@extends('errors.layout')

@section('title', 'Terjadi kesalahan server')
@section('code', '500')
@section('icon', 'triangle-alert')
@section('icon-class', 'bg-red-400/15 text-red-300')
@section('heading', 'Terjadi kesalahan di server')

@section('message')
    Permintaan Anda tidak dapat diselesaikan karena gangguan di sisi server. Tidak ada data toko Anda yang hilang.
    Coba muat ulang halaman beberapa saat lagi. Jika masih gagal, periksa log aplikasi di server.
@endsection
