<?php

it('shows the Dosen PA dashboard after switching roles', function () {
    $roleSwitchResponse = $this
        ->withSession([
            'auth_user' => [
                'name' => 'Budi Santoso',
                'nim' => '312020001',
                'role' => 'Mahasiswa',
            ],
            'sia_role' => 'mahasiswa',
            'sia_roles' => ['dosen', 'dosen_pa', 'kaprodi'],
        ])
        ->post(route('role.switch'), ['role' => 'Dosen PA']);

    $roleSwitchResponse
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('sia_role', 'dosen_pa');

    $response = $this->get(route('dashboard'));

    $response
        ->assertOk()
        ->assertSee('Dosen PA')
        ->assertSee('KRS menunggu persetujuan')
        ->assertSee('Siti Nurhaliza')
        ->assertSee('Mahasiswa bimbingan')
        ->assertDontSee('Kelas periode 20261');
});

it('keeps the student dashboard for the student role', function () {
    $response = $this
        ->withSession([
            'auth_user' => [
                'name' => 'Budi Santoso',
                'nim' => '312020001',
                'role' => 'Mahasiswa',
            ],
            'sia_role' => 'mahasiswa',
        ])
        ->get(route('dashboard'));

    $response
        ->assertOk()
        ->assertSee('Kelas periode 20261')
        ->assertSee('Budi Santoso');
});
