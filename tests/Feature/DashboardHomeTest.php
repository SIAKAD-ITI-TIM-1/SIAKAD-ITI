<?php

it('renders role-specific dashboard content and valid shortcuts', function (
    string $activeRole,
    string $authRole,
    string $expectedMetric,
    string $expectedActivityHeading,
    string $expectedShortcutHeading,
    string $expectedActivity,
    string $shortcutRoute
) {
    $response = $this
        ->withSession([
            'auth_user' => [
                'name' => 'Budi Santoso',
                'role' => $authRole,
            ],
            'sia_role' => $activeRole,
        ])
        ->get(route('dashboard'));

    $response
        ->assertOk()
        ->assertSee($expectedMetric)
        ->assertSee($expectedActivityHeading)
        ->assertSee($expectedShortcutHeading)
        ->assertSee($expectedActivity)
        ->assertSee(route($shortcutRoute))
        ->assertDontSee('href="#"');
})->with([
    ['mahasiswa', 'Mahasiswa', 'Kelas periode 20261', 'Jadwal pekan ini', 'Perlu dikerjakan', 'Tugas 2: REST API Katalog Buku', 'mahasiswa.transkrip'],
    ['dosen', 'Dosen', 'Kelas diampu', 'Aktivitas perkuliahan terbaru', 'Pengelolaan perkuliahan', 'Presensi Pemrograman Web diperbarui', 'jadwal.index'],
    ['dosen_pa', 'Dosen PA', 'KRS menunggu persetujuan', 'Aktivitas perwalian terbaru', 'Layanan perwalian', 'KRS Siti Nurhaliza menunggu persetujuan', 'nilai.index'],
    ['kaprodi', 'Kaprodi', 'Kurikulum aktif', 'Aktivitas program studi terbaru', 'Pengelolaan program studi', 'Kurikulum Teknik Informatika diperbarui', 'kurikulum.index'],
    ['baak', 'Admin Akademik', 'Mahasiswa', 'Aktivitas akademik terbaru', 'Kelola master data', 'Periode 20261 diaktifkan', 'mahasiswa.index'],
    ['admin_sistem', 'Admin Sistem', 'Pengguna terdaftar', 'Aktivitas sistem terbaru', 'Administrasi sistem', 'Role Admin Sistem diperiksa', 'users.index'],
]);

it('shows student identity, class details, weekly schedule, and pending tasks', function () {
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
        ->get(route('dashboard'));

    $response
        ->assertOk()
        ->assertSee('Budi Santoso · NIM 312020001 · Teknik Informatika')
        ->assertSee('Kelas periode 20261')
        ->assertSee('Lihat jadwal')
        ->assertSee('Pemrograman Web')
        ->assertSee('Senin, 07.30–10.00')
        ->assertSee('R. 204')
        ->assertSee('Dr. Rina Kartika, M.Kom.')
        ->assertSee('Hadir 12/16')
        ->assertSee('KRS disetujui Dr. Rina Kartika, M.Kom. (Dosen PA)')
        ->assertSee('aria-valuemax="16"', false)
        ->assertSee('aria-valuenow="12"', false)
        ->assertSee(route('course-sessions.index', ['courseCode' => 'IF201', 'periode' => '20261']))
        ->assertSee('Jadwal pekan ini')
        ->assertSee('Sen')
        ->assertSee('Min')
        ->assertSee('Perlu dikerjakan')
        ->assertSee('Tugas 2: REST API Katalog Buku')
        ->assertSee('Tenggat Senin, 2 Nov 2026')
        ->assertSee(route('jadwal.index', ['view' => 'daftar', 'periode' => '20261']))
        ->assertSee(route('materi-tugas.index', ['jenis' => 'tugas', 'periode' => '20261']))
        ->assertSee('aria-label="Peluncur modul"', false)
        ->assertDontSee('aria-label="Navigasi modul"', false)
        ->assertDontSee('IPK')
        ->assertDontSee('Kelola master data');
});

it('shows the selected date and its schedule with related links', function () {
    $response = $this
        ->withSession([
            'auth_user' => [
                'name' => 'Budi Santoso',
                'role' => 'Mahasiswa',
            ],
            'sia_role' => 'mahasiswa',
        ])
        ->get(route('dashboard', ['periode' => '20261', 'day' => 'Sel']));

    $response
        ->assertOk()
        ->assertSee('Selasa, 3 Nov 2026')
        ->assertSee('aria-current="date"', false)
        ->assertSee('data-selected-day="Sel"', false)
        ->assertSee('bg-blue-900 text-white', false)
        ->assertSee('aria-label="Senin 2, ada jadwal"', false)
        ->assertSee('aria-label="Selasa 3, ada jadwal"', false)
        ->assertSee('aria-label="Rabu 4, ada jadwal"', false)
        ->assertSee('aria-label="Kamis 5, ada jadwal"', false)
        ->assertSee('aria-label="Sabtu 7, ada jadwal"', false)
        ->assertSee('aria-label="Jumat 6, tidak ada jadwal"', false)
        ->assertSee(route('dashboard', ['periode' => '20261', 'day' => 'Sen']))
        ->assertSee('Jaringan Komputer')
        ->assertSee(route('jadwal.index', ['view' => 'daftar', 'periode' => '20261']))
        ->assertSee(route('materi-tugas.index', [
            'jenis' => 'tugas',
            'mata_kuliah' => 'IF209',
            'periode' => '20261',
        ]))
        ->assertSeeInOrder([
            'data-selected-day="Sel"',
            'aria-label="Lihat jadwal Jaringan Komputer"',
            '>Jaringan Komputer</span>',
            '>08.00–10.30 · R. 208</span>',
        ], false);
});

it('keeps the selected Wednesday date visible inside its blue circle', function () {
    $response = $this
        ->withSession([
            'auth_user' => [
                'name' => 'Budi Santoso',
                'role' => 'Mahasiswa',
            ],
            'sia_role' => 'mahasiswa',
        ])
        ->get(route('dashboard', ['periode' => '20261', 'day' => 'Rab']));

    $response
        ->assertOk()
        ->assertSee('Rabu, 4 Nov 2026')
        ->assertSee('aria-current="date"', false)
        ->assertSee('bg-blue-900 text-white">4</span>', false)
        ->assertSee('Interaksi Manusia dan Komputer');
});

it('shows an empty schedule for a selected day without classes', function () {
    $response = $this
        ->withSession([
            'auth_user' => [
                'name' => 'Budi Santoso',
                'role' => 'Mahasiswa',
            ],
            'sia_role' => 'mahasiswa',
        ])
        ->get(route('dashboard', ['periode' => '20261', 'day' => 'Jum']));

    $response
        ->assertOk()
        ->assertSee('Jumat, 6 Nov 2026')
        ->assertSee('data-selected-day="Jum"', false)
        ->assertSee('Belum ada jadwal');
});

it('uses the selected academic period for the calendar and hides unavailable fixtures', function () {
    $response = $this
        ->withSession([
            'auth_user' => [
                'name' => 'Budi Santoso',
                'role' => 'Mahasiswa',
            ],
            'sia_role' => 'mahasiswa',
        ])
        ->get(route('dashboard', ['periode' => '20252']));

    $response
        ->assertOk()
        ->assertSee('Periode 20252 · Genap 2025/2026')
        ->assertSee('Senin, 4 Mei 2026')
        ->assertSee('Belum ada jadwal')
        ->assertDontSee('Pemrograman Web')
        ->assertDontSee('Tugas 2: REST API Katalog Buku');
});

it('falls back to the default period and day for invalid selections', function () {
    $response = $this
        ->withSession([
            'auth_user' => [
                'name' => 'Budi Santoso',
                'role' => 'Mahasiswa',
            ],
            'sia_role' => 'mahasiswa',
        ])
        ->get(route('dashboard', ['periode' => 'invalid', 'day' => 'invalid']));

    $response
        ->assertOk()
        ->assertSee('Periode 20261 · Ganjil 2026/2027')
        ->assertSee('Senin, 2 Nov 2026')
        ->assertSee('data-selected-day="Sen"', false)
        ->assertSee('Pemrograman Web');
});

it('renders the BAAK dashboard after switching the active role', function () {
    $this->withSession([
        'auth_user' => [
            'name' => 'Budi Santoso',
            'role' => 'Mahasiswa',
        ],
        'sia_role' => 'mahasiswa',
        'sia_roles' => array_keys(config('sia.roles')),
    ])
        ->post(route('role.switch'), ['role' => 'baak'])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('sia_role', 'baak');

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Dashboard BAAK / Admin Akademik')
        ->assertSee('Kelola master data')
        ->assertSee('Aktivitas akademik terbaru')
        ->assertSee('Periode 20261 diaktifkan')
        ->assertSee(route('mahasiswa.index'))
        ->assertDontSee('IPK');
});
