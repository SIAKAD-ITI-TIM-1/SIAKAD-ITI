@extends('layouts.app')

@section('title', 'Dashboard Admin Sistem')

@section('content')
@php
    $modules = config('sia.roles.admin_sistem.modules', []);
    $name = $user['name'] ?? 'Administrator SIA';
@endphp

<div class="sia-page">
    <div class="sia-page-header">
        <div>
            <h1>Dashboard Admin Sistem</h1>
            <p>{{ $name }} · Pengelolaan akun dan hak akses sistem.</p>
        </div>
    </div>

    <div class="sia-card">
        <h2>Modul administrasi</h2>
        <p>Pilih modul untuk mengelola pengguna dan hak akses.</p>
        <nav aria-label="Modul administrasi">
            @foreach($modules as $module)
                @if($module['route'] !== 'dashboard' && $module['route'] !== 'profile.show')
                    <a href="{{ route($module['route']) }}">{{ $module['label'] }}</a>
                @endif
            @endforeach
        </nav>
    </div>
</div>
@endsection
