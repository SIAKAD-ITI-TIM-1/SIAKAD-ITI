<?php

it('redirects guests to the login page', function () {
    $response = $this->get(route('materi-tugas.index'));

    $response->assertRedirect(route('login'));
});

it('shows materials and assignments to authenticated students', function () {
    $response = $this
        ->withSession([
            'auth_user' => [
                'name' => 'Noval Pramudia',
                'nim' => '312020001',
                'role' => 'Mahasiswa',
            ],
        ])
        ->get(route('materi-tugas.index'));

    $response
        ->assertOk()
        ->assertSee('Materi dan Tugas')
        ->assertSee('Pengenalan REST API')
        ->assertSee('Tugas 2: REST API Katalog Buku')
        ->assertSee('Materi contoh di daftar ini masih statis.')
        ->assertSee(route('materi-tugas.index'))
        ->assertDontSee('Tambah materi PDF per sesi')
        ->assertDontSee('Perbarui absensi per sesi');
});

it('filters assignments by course and hides materials when the task filter is selected', function () {
    $response = $this
        ->withSession([
            'auth_user' => [
                'name' => 'Noval Pramudia',
                'nim' => '312020001',
                'role' => 'Mahasiswa',
            ],
        ])
        ->get(route('materi-tugas.index', [
            'jenis' => 'tugas',
            'mata_kuliah' => 'IF203',
        ]));

    $response
        ->assertOk()
        ->assertSee('Laporan Praktikum 5: Normalisasi')
        ->assertDontSee('Pengenalan REST API')
        ->assertDontSee('Tugas 2: REST API Katalog Buku');
});

it('shows lecturers the material and attendance forms for all sixteen sessions', function () {
    $response = $this
        ->withSession([
            'auth_user' => [
                'name' => 'Dr. Rina Kartika',
                'role' => 'Dosen',
            ],
            'sia_role' => 'dosen',
        ])
        ->get(route('materi-tugas.index'));

    $response
        ->assertOk()
        ->assertSee('Tambah materi PDF per sesi')
        ->assertSee('Perbarui absensi per sesi')
        ->assertSee('Topik sesi (opsional)')
        ->assertSee(route('course-sessions.materials.selected.store'))
        ->assertSee(route('course-sessions.attendance.selected.update'))
        ->assertSee('value="16"', false)
        ->assertSee('Sesi 16');
});
