@extends('adminlte::page')

@section('title', 'Dashboard')

@section('content_header')
    <h1 class="m-0">Dashboard</h1>
@stop

@section('content')
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Selamat Datang</h3>
                </div>
                <div class="card-body">
                    <p class="mb-3">
                        Halo, <strong>{{ Auth::user()->name }}</strong>! Anda berhasil login Laravel Breeze &amp; AdminLTE v4.
                    </p>
                    <a href="{{ route('chat.index') }}" class="btn btn-primary">
                        <i class="bi bi-chat-dots me-1"></i> Buka AI Chat
                    </a>
                </div>
            </div>
        </div>
    </div>
@stop

@section('css')
    {{-- Tambahkan CSS khusus halaman dashboard di sini jika diperlukan --}}
@stop

@section('js')
    {{-- Tambahkan JS khusus halaman dashboard di sini jika diperlukan --}}
@stop