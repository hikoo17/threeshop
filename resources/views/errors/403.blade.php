@extends('errors.layout')

@section('title', 'Akses ditolak')
@section('code', '403')
@section('icon', 'shield-alert')
@section('icon-class', 'bg-amber-400/15 text-amber-300')
@section('heading', 'Anda tidak memiliki akses ke halaman ini')

@section('message')
    Halaman atau data yang Anda coba buka bukan milik akun Anda, atau tindakan tersebut tidak diizinkan.
    Setiap akun Tutax Solutions hanya dapat melihat dan mengelola toko serta koneksi miliknya sendiri.
@endsection
