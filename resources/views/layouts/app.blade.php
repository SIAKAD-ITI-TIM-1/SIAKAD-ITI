<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') - SIA ITI</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="app-body">

<header class="sia-topbar">
    <a href="{{ route('dashboard') }}" class="sia-topbar-brand">
        <span class="sia-topbar-brand-title">SIA ITI</span>
        <span class="sia-topbar-brand-subtitle">Institut Teknologi Indonesia</span>
    </a>

    @php
        $periodOptions = [
            '20261' => ['label' => '20261', 'status' => 'Aktif'],
            '20252' => ['label' => '20252', 'status' => 'Selesai'],
            '20251' => ['label' => '20251', 'status' => 'Selesai'],
        ];
        $requestedPeriod = request()->query('periode', session('sia_periode', '20261'));
        $activePeriod = is_string($requestedPeriod) && array_key_exists($requestedPeriod, $periodOptions)
            ? $requestedPeriod
            : '20261';
        $currentPeriod = $periodOptions[$activePeriod];
    @endphp

    <div class="sia-topbar-tools">
        <div class="sia-period-picker">
            <span class="sia-period-icon" aria-hidden="true">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="3" y="4" width="18" height="17" rx="2" />
                    <path d="M16 2v4M8 2v4M3 10h18" />
                </svg>
            </span>
            <span class="sia-period-label">Periode</span>
            <span class="sia-period-code">{{ $currentPeriod['label'] }}</span>
            <span class="sia-period-status">• {{ $currentPeriod['status'] }}</span>
            <span class="sia-period-caret" aria-hidden="true">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="m6 9 6 6 6-6" />
                </svg>
            </span>
            <select class="sia-period-select" aria-label="Pilih periode akademik" onchange="window.location.href=this.value">
                @foreach($periodOptions as $code => $option)
                    <option value="{{ request()->fullUrlWithQuery(['periode' => $code]) }}" {{ $activePeriod === $code ? 'selected' : '' }}>
                        Periode {{ $option['label'] }} ({{ $option['status'] }})
                    </option>
                @endforeach
            </select>
        </div>

        <div class="sia-topbar-right sia-header-actions">
            <button type="button" class="sia-icon-btn sia-header-icon" aria-label="Bantuan">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <circle cx="12" cy="12" r="9" />
                    <path d="M9.8 9a2.3 2.3 0 1 1 3.8 1.7c-1 .9-1.6 1.2-1.6 2.8M12 17h.01" />
                </svg>
            </button>

            <button type="button" class="sia-icon-btn sia-header-icon" aria-label="Notifikasi">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>
                </svg>
            </button>

            @include('partials.module-launcher')

            <a href="{{ route('profile.show') }}"
               class="sia-icon-btn sia-header-icon sia-profile-icon"
               aria-label="Profil">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <circle cx="12" cy="8" r="4"/>
                    <path d="M4 21a8 8 0 0 1 16 0"/>
                </svg>
            </a>
        </div>
    </div>
</header>

<main class="page-wrap">

    @if(session('success'))
        <div class="alert alert-success">
            {{ session('success') }}
            <button type="button" data-dismiss aria-label="Tutup">×</button>
        </div>
    @endif

    @if(session('error'))
        <div class="alert alert-error">
            {{ session('error') }}
            <button type="button" data-dismiss aria-label="Tutup">×</button>
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-error">
            <b>Periksa kembali data:</b>
            <ul>
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @yield('content')

</main>

<footer class="sia-footer">
    <div>
        <strong>SIA ITI</strong>
        <small>Institut Teknologi Indonesia</small>
    </div>
</footer>

</body>
</html>
