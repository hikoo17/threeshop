@extends('errors.layout')

@section('title', 'Halaman tidak ditemukan')
@section('code', '404')
@section('icon', 'compass')
@section('icon-class', 'bg-white/10 text-zest-300')
@section('heading', 'Halaman atau data tidak ditemukan')

@section('message')
    Tautan yang Anda ikuti mungkin sudah kedaluwarsa, salah ketik, atau data sudah tidak tersedia untuk akun Anda.
    Kembali ke dashboard untuk melanjutkan mengelola toko marketplace Anda.
@endsection
