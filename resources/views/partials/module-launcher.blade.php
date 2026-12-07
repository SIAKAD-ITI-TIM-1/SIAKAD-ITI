@php
    $roles = config('sia.roles', []);
    $activeRole = session('sia_role', 'mahasiswa');
    $activeRole = array_key_exists($activeRole, $roles) ? $activeRole : 'mahasiswa';
    $role = $roles[$activeRole] ?? $roles['mahasiswa'];
    $availableRoleKeys = array_values(array_intersect(
        session('sia_roles', []),
        array_keys($roles),
    ));
@endphp

<div class="sia-launcher-wrap">
    <button
        type="button"
        class="sia-icon-btn sia-launcher-btn"
        aria-label="Peluncur modul"
        aria-expanded="false"
        aria-controls="siaLauncherPop"
        data-module-toggle
    >
        <svg width="14" height="16" viewBox="0 0 14 16" fill="currentColor" aria-hidden="true">
            <circle cx="3.5" cy="3" r="1.4"/><circle cx="10.5" cy="3" r="1.4"/>
            <circle cx="3.5" cy="8" r="1.4"/><circle cx="10.5" cy="8" r="1.4"/>
            <circle cx="3.5" cy="13" r="1.4"/><circle cx="10.5" cy="13" r="1.4"/>
        </svg>
    </button>

    <div id="siaLauncherPop" class="sia-launcher-pop" data-module-dropdown>
        <div class="sia-launcher-title">{{ $role['heading'] }}</div>
        <div class="sia-launcher-grid">
            @foreach($role['modules'] as $module)
                <a
                    href="{{ route($module['route']) }}"
                    class="sia-launcher-item {{ request()->routeIs($module['active']) ? 'active' : '' }}"
                    @if(request()->routeIs($module['active'])) aria-current="page" @endif
                >
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        @switch($module['key'])
                            @case('home')
                                <path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20h14V9.5"/>
                                @break
                            @case('schedule')
                                <rect x="3" y="4" width="18" height="17" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>
                                @break
                            @case('classes')
                                <rect x="3" y="4" width="18" height="15" rx="2"/><path d="M8 21h8M12 19v2"/>
                                @break
                            @case('attendance')
                            @case('krs')
                                <rect x="4" y="3" width="16" height="18" rx="2"/><path d="m9 12 2 2 4-4"/>
                                @break
                            @case('grades')
                            @case('monitoring')
                                <path d="M18 20V10M12 20V4M6 20v-6"/>
                                @break
                            @case('transcript')
                                <path d="M8 4h8l4 4v12H4V4z"/><path d="M8 12h8M8 16h8M16 4v4h4"/>
                                @break
                            @case('materials')
                            @case('curriculum')
                            @case('courses')
                                <path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>
                                @break
                            @case('students')
                            @case('users')
                                <circle cx="9" cy="8" r="4"/><path d="M2 20a7 7 0 0 1 14 0M16 4a4 4 0 0 1 0 8M18 14a6 6 0 0 1 4 6"/>
                                @break
                            @case('roles')
                                <circle cx="12" cy="12" r="9"/><path d="M3.6 9h16.8M3.6 15h16.8M12 3a15 15 0 0 1 0 18M12 3a15 15 0 0 0 0 18"/>
                                @break
                            @default
                                <circle cx="12" cy="8" r="4"/><path d="M5 20a7 7 0 0 1 14 0"/>
                        @endswitch
                    </svg>
                    <span>{{ $module['label'] }}</span>
                </a>
            @endforeach
        </div>

        @if(count($availableRoleKeys) > 1)
            <div class="sia-launcher-divider"></div>
            @include('partials.role-switcher', [
                'availableRoleKeys' => $availableRoleKeys,
                'activeRole' => $activeRole,
                'roles' => $roles,
            ])
        @endif

        <div class="sia-launcher-divider"></div>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="sia-role-row sia-logout-button">
                <span class="sia-role-row-label">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/>
                    </svg>
                    <span>Keluar</span>
                </span>
            </button>
        </form>
    </div>
</div>
