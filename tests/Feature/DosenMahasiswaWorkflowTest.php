<?php

it('shares lecturer-created assignments with mahasiswa after switching roles', function () {
    $this->withSession([
        'auth_user' => [
            'name' => 'Dr. Rina Kartika',
            'nim' => '312020001',
            'role' => 'Dosen',
        ],
        'sia_role' => 'dosen',
        'sia_roles' => ['mahasiswa', 'dosen'],
    ])
        ->post(route('materi-tugas.store'), [
            'course_code' => 'IF201',
            'title' => 'Tugas Integrasi API Baru',
            'description' => '<script>alert(1)</script>',
            'deadline' => '2027-01-15',
        ])
        ->assertRedirect(route('materi-tugas.index', ['jenis' => 'tugas']));

    $this->post(route('role.switch'), ['role' => 'mahasiswa'])
        ->assertRedirect(route('dashboard'));

    $this->get(route('materi-tugas.index', ['jenis' => 'tugas']))
        ->assertOk()
        ->assertSee('Tugas Integrasi API Baru')
        ->assertSee('&lt;script&gt;', false)
        ->assertDontSee('<script>alert', false);
});

it('shows lecturer grade updates in the mahasiswa transcript and recalculates its summary', function () {
    $this->withSession([
        'auth_user' => [
            'name' => 'Dr. Rina Kartika',
            'nim' => '312020001',
            'role' => 'Dosen',
        ],
        'sia_role' => 'dosen',
        'sia_roles' => ['mahasiswa', 'dosen'],
    ])
        ->get(route('nilai.index'))
        ->assertOk()
        ->assertSee('Kelola Nilai Mahasiswa')
        ->assertSee('Budi Santoso');

    $this->put(route('nilai.update', ['studentNim' => '312020001', 'courseCode' => 'IF201']), [
        'grade' => 'A',
    ])->assertRedirect(route('nilai.index'));

    $this->post(route('role.switch'), ['role' => 'mahasiswa'])
        ->assertRedirect(route('dashboard'));

    $this->get(route('mahasiswa.transkrip'))
        ->assertOk()
        ->assertSee('20261 · Ganjil 2026/2027 · semester 3')
        ->assertSee('IF201')
        ->assertSee('Pemrograman Web')
        ->assertSee('3 SKS · IP 4,00')
        ->assertSee('3,49')
        ->assertSee('45');

    $this->get(route('nilai.index', ['tab' => 'transkrip']))
        ->assertOk()
        ->assertSee('157,00 ÷ 45 SKS = IPK 3,49');
});

it('shares session task and exam scores with the mahasiswa views', function () {
    $this->withSession([
        'auth_user' => [
            'name' => 'Dr. Rina Kartika',
            'nim' => '312020001',
            'role' => 'Dosen',
        ],
        'sia_role' => 'dosen',
        'sia_roles' => ['mahasiswa', 'dosen'],
    ])
        ->get(route('nilai.index'))
        ->assertOk()
        ->assertSee('Nilai tugas per sesi')
        ->assertSee('Nilai UTS dan UAS per mata kuliah')
        ->assertSee('Sesi ke 16')
        ->assertSee(route('nilai.session-task.update', [
            'studentNim' => '312020001',
            'courseCode' => 'IF201',
        ]))
        ->assertSee(route('nilai.exams.update', [
            'studentNim' => '312020001',
            'courseCode' => 'IF201',
        ]));

    $this->put(route('nilai.session-task.update', [
        'studentNim' => '312020001',
        'courseCode' => 'IF201',
    ]), [
        'session_number' => 7,
        'score' => 86.5,
    ])->assertRedirect(route('nilai.index'));

    $this->put(route('nilai.exams.update', [
        'studentNim' => '312020001',
        'courseCode' => 'IF201',
    ]), [
        'uts_score' => 78.5,
        'uas_score' => 91,
    ])->assertRedirect(route('nilai.index'));

    $this->post(route('role.switch'), ['role' => 'mahasiswa'])
        ->assertRedirect(route('dashboard'));

    $this->get(route('course-sessions.index', ['courseCode' => 'IF201']))
        ->assertOk()
        ->assertSee('Nilai tugas sesi ini')
        ->assertSee('86,50')
        ->assertSee('Belum dinilai');

    $this->get(route('nilai.index'))
        ->assertOk()
        ->assertSee('Nilai UTS dan UAS · Periode 20261')
        ->assertSee('78,50')
        ->assertSee('91,00');

    $this->get(route('mahasiswa.transkrip'))
        ->assertOk()
        ->assertSee('Nilai UTS dan UAS · Periode 20261')
        ->assertSee('78,50')
        ->assertSee('91,00');
});

it('includes failing grades in the transcript but not in passed credits', function () {
    $this->withSession([
        'auth_user' => [
            'name' => 'Dr. Rina Kartika',
            'nim' => '312020001',
            'role' => 'Dosen',
        ],
        'sia_role' => 'dosen',
        'sia_roles' => ['mahasiswa', 'dosen'],
    ]);

    $this->put(route('nilai.update', ['studentNim' => '312020001', 'courseCode' => 'IF201']), [
        'grade' => 'E',
    ])->assertRedirect(route('nilai.index'));

    $this->post(route('role.switch'), ['role' => 'mahasiswa']);

    $this->get(route('mahasiswa.transkrip'))
        ->assertOk()
        ->assertSee('IF201')
        ->assertSee('E')
        ->assertSee('3,22')
        ->assertSee('42');
});

it('rejects task and grade writes from non-lecturer roles', function () {
    $session = [
        'auth_user' => [
            'name' => 'Budi Santoso',
            'nim' => '312020001',
            'role' => 'Mahasiswa',
        ],
        'sia_role' => 'mahasiswa',
        'sia_roles' => ['mahasiswa', 'dosen'],
    ];

    $this->withSession($session)
        ->post(route('materi-tugas.store'), [
            'course_code' => 'IF201',
            'title' => 'Tugas tidak sah',
            'deadline' => '2027-01-15',
        ])
        ->assertForbidden();

    $this->withSession($session)
        ->put(route('nilai.update', ['studentNim' => '312020001', 'courseCode' => 'IF201']), [
            'grade' => 'A',
        ])
        ->assertForbidden();

    $this->withSession($session)
        ->put(route('nilai.session-task.update', ['studentNim' => '312020001', 'courseCode' => 'IF201']), [
            'session_number' => 1,
            'score' => 80,
        ])
        ->assertForbidden();

    $this->withSession($session)
        ->put(route('nilai.exams.update', ['studentNim' => '312020001', 'courseCode' => 'IF201']), [
            'uts_score' => 80,
            'uas_score' => 90,
        ])
        ->assertForbidden();
});

it('validates task courses and grade options before saving', function () {
    $session = [
        'auth_user' => [
            'name' => 'Dr. Rina Kartika',
            'nim' => '312020001',
            'role' => 'Dosen',
        ],
        'sia_role' => 'dosen',
        'sia_roles' => ['mahasiswa', 'dosen'],
    ];

    $this->withSession($session)
        ->post(route('materi-tugas.store'), [
            'course_code' => 'UNKNOWN',
            'title' => 'Tugas invalid',
            'deadline' => '2027-01-15',
        ])
        ->assertSessionHasErrors('course_code');

    $this->withSession($session)
        ->put(route('nilai.update', ['studentNim' => '312020001', 'courseCode' => 'IF201']), [
            'grade' => 'Z',
        ])
        ->assertSessionHasErrors('grade');

    $this->withSession($session)
        ->put(route('nilai.session-task.update', ['studentNim' => '312020001', 'courseCode' => 'IF201']), [
            'session_number' => 17,
            'score' => 101,
        ])
        ->assertSessionHasErrors(['session_number', 'score']);

    $this->withSession($session)
        ->put(route('nilai.exams.update', ['studentNim' => '312020001', 'courseCode' => 'IF201']), [
            'uts_score' => -1,
            'uas_score' => 101,
        ])
        ->assertSessionHasErrors(['uts_score', 'uas_score']);
});

it('clears session academic work when logging out', function () {
    $this->withSession([
        'auth_user' => [
            'name' => 'Dr. Rina Kartika',
            'nim' => '312020001',
            'role' => 'Dosen',
        ],
        'sia_role' => 'dosen',
        'sia_roles' => ['mahasiswa', 'dosen'],
    ])
        ->post(route('materi-tugas.store'), [
            'course_code' => 'IF201',
            'title' => 'Tugas untuk sesi lama',
            'deadline' => '2027-01-15',
        ]);

    $this->post(route('logout'))
        ->assertRedirect(route('login'));

    $this->withSession([
        'auth_user' => [
            'name' => 'Budi Santoso',
            'nim' => '312020001',
            'role' => 'Mahasiswa',
        ],
        'sia_role' => 'mahasiswa',
    ])
        ->get(route('materi-tugas.index'))
        ->assertOk()
        ->assertDontSee('Tugas untuk sesi lama');
});
