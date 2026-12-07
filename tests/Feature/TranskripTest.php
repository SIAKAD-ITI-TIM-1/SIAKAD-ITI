<?php

it('shows transcript summary and semester grades to mahasiswa', function () {
    $response = $this
        ->withSession([
            'auth_user' => [
                'name' => 'Budi Santoso',
                'nim' => '312020001',
                'program' => 'Teknik Informatika',
                'role' => 'Mahasiswa',
            ],
            'sia_role' => 'mahasiswa',
        ])
        ->get(route('mahasiswa.transkrip'));

    $response
        ->assertOk()
        ->assertSee('Transkrip Nilai')
        ->assertSee('IPK')
        ->assertSee('3,45')
        ->assertSee('Total SKS Lulus')
        ->assertSee('42')
        ->assertSee('Beban SKS Semester Ini')
        ->assertSee('18')
        ->assertSee('Kode MK')
        ->assertSee('Nama MK')
        ->assertSee('Nilai Huruf')
        ->assertSee('Bobot')
        ->assertSee('20251')
        ->assertSee('IF101')
        ->assertSee('Kalkulus I')
        ->assertSee(route('mahasiswa.transkrip'));
});

it('redirects guests to login before showing the transcript', function () {
    $this->get(route('mahasiswa.transkrip'))
        ->assertRedirect(route('login'));
});

it('forbids non-mahasiswa roles from viewing the transcript', function () {
    $this
        ->withSession([
            'auth_user' => [
                'name' => 'Dr. Rina Kartika',
                'role' => 'Dosen',
            ],
            'sia_role' => 'dosen',
        ])
        ->get(route('mahasiswa.transkrip'))
        ->assertForbidden();
});

it('keeps the transcript tab on the existing nilai page available', function () {
    $this
        ->withSession([
            'auth_user' => [
                'name' => 'Budi Santoso',
                'role' => 'Mahasiswa',
            ],
        ])
        ->get(route('nilai.index', ['tab' => 'transkrip']))
        ->assertOk()
        ->assertSee('Riwayat nilai')
        ->assertSee('IF101')
        ->assertSee('145,00 ÷ 42 SKS = IPK 3,45');
});
