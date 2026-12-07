<?php

it('renders the current role modules and available role choices', function () {
    $availableRoles = array_keys(config('sia.roles'));

    $response = $this
        ->withSession([
            'auth_user' => [
                'name' => 'Budi Santoso',
                'role' => 'Mahasiswa',
            ],
            'sia_role' => 'mahasiswa',
            'sia_roles' => $availableRoles,
        ])
        ->get(route('dashboard'));

    $response
        ->assertOk()
        ->assertSee('Peluncur modul')
        ->assertSee('Masuk sebagai')
        ->assertSee('Admin Sistem')
        ->assertSee(route('krs.index'))
        ->assertSee(route('materi-tugas.index'));
});

it('logs the administrator into the Admin Sistem role with all demo role choices', function () {
    $response = $this->post(route('login.submit'), [
        'email' => 'admin@iti.ac.id',
        'password' => 'password123',
    ]);

    $response
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('sia_role', 'admin_sistem')
        ->assertSessionHas('sia_roles', [
            'mahasiswa',
            'dosen',
            'dosen_pa',
            'kaprodi',
            'baak',
            'admin_sistem',
        ]);

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Dashboard Admin Sistem');
});

it('switches to the BAAK role and opens its student management module', function () {
    $availableRoles = array_keys(config('sia.roles'));

    $switchResponse = $this
        ->withSession([
            'auth_user' => [
                'name' => 'Budi Santoso',
                'role' => 'Mahasiswa',
            ],
            'sia_role' => 'mahasiswa',
            'sia_roles' => $availableRoles,
        ])
        ->post(route('role.switch'), ['role' => 'baak']);

    $switchResponse
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('sia_role', 'baak')
        ->assertSessionHas('auth_user.role', 'Admin Akademik');

    $this->get(route('mahasiswa.index'))
        ->assertOk()
        ->assertSee('BAAK / Admin akademik')
        ->assertSee(route('mata-kuliah.index'));
});

it('switches to Admin Sistem and opens the role management module', function () {
    $availableRoles = array_keys(config('sia.roles'));

    $switchResponse = $this
        ->withSession([
            'auth_user' => [
                'name' => 'Budi Santoso',
                'role' => 'Mahasiswa',
            ],
            'sia_role' => 'mahasiswa',
            'sia_roles' => $availableRoles,
        ])
        ->post(route('role.switch'), ['role' => 'admin_sistem']);

    $switchResponse
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('sia_role', 'admin_sistem')
        ->assertSessionHas('auth_user.role', 'Admin Sistem');

    $this->get(route('roles.index'))
        ->assertOk()
        ->assertSee('Role dan Hak Akses');
});

it('forbids switching to a role that is not available in the session', function () {
    $response = $this
        ->withSession([
            'auth_user' => [
                'name' => 'Budi Santoso',
                'role' => 'Mahasiswa',
            ],
            'sia_role' => 'mahasiswa',
            'sia_roles' => ['dosen', 'dosen_pa'],
        ])
        ->post(route('role.switch'), ['role' => 'admin_sistem']);

    $response
        ->assertForbidden()
        ->assertSessionHas('sia_role', 'mahasiswa')
        ->assertSessionHas('auth_user.role', 'Mahasiswa');
});
