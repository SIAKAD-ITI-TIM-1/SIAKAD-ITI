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
        ->assertSee(route('materi-tugas.index'));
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
