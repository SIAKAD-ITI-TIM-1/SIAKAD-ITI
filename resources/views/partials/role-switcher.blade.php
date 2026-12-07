<div class="sia-role-switcher">
    <button
        type="button"
        class="sia-role-row"
        aria-expanded="false"
        aria-controls="siaRoleMenu"
        data-role-toggle
    >
        <span class="sia-role-row-label">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <circle cx="12" cy="12" r="9"/><path d="M3.6 9h16.8M3.6 15h16.8"/><path d="M12 3a15 15 0 0 1 0 18M12 3a15 15 0 0 0 0 18"/>
            </svg>
            <span>Masuk sebagai <strong>{{ $roles[$activeRole]['label'] }}</strong></span>
        </span>
        <span aria-hidden="true">⌄</span>
    </button>

    <div id="siaRoleMenu" class="sia-role-menu" data-role-menu>
        <div class="sia-role-menu-heading">Pilih role</div>
        @foreach($availableRoleKeys as $roleKey)
            <form method="POST" action="{{ route('role.switch') }}">
                @csrf
                <input type="hidden" name="role" value="{{ $roleKey }}">
                <button
                    type="submit"
                    class="sia-role-opt {{ $activeRole === $roleKey ? 'selected' : '' }}"
                    @if($activeRole === $roleKey) aria-current="true" @endif
                >
                    <span>{{ $roles[$roleKey]['label'] }}</span>
                    @if($activeRole === $roleKey)<span class="sia-role-check" aria-hidden="true">✓</span>@endif
                </button>
            </form>
        @endforeach
    </div>
</div>
