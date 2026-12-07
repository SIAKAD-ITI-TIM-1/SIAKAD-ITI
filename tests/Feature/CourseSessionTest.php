<?php

use App\Services\AcademicWorkService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('shares per-session materials and attendance between lecturers and students', function () {
    Storage::fake('local');

    $this->withSession([
        'auth_user' => [
            'name' => 'Dr. Rina Kartika',
            'nim' => '312020001',
            'role' => 'Dosen',
        ],
        'sia_role' => 'dosen',
        'sia_roles' => ['dosen', 'mahasiswa'],
    ])
        ->get(route('course-sessions.index', ['courseCode' => 'IF201', 'periode' => '20261']))
        ->assertOk()
        ->assertSee('Sesi ke 1')
        ->assertSee('Hadir 12/16 sesi')
        ->assertSee('Sesi ke 16')
        ->assertSee('- Tidak ada topik -')
        ->assertSee('Belum ada bahan pembelajaran dibagikan')
        ->assertSee('Senin, 07.30–10.00')
        ->assertSee('R. 204')
        ->assertSee('Dosen Pengajar')
        ->assertSee('Dr. Rina Kartika, M.Kom.')
        ->assertSee('Topik/judul sesi')
        ->assertSee('Simpan absensi');

    $this->post(route('course-sessions.materials.store', [
        'courseCode' => 'IF201',
        'sessionNumber' => 1,
        'periode' => '20261',
    ]), [
        'session_name' => 'Pertemuan 01: REST API',
        'topic' => 'REST API dengan Laravel',
        'title' => 'Panduan REST API',
        'file' => UploadedFile::fake()->createWithContent(
            'panduan-api.pdf',
            "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF",
        ),
    ])
        ->assertRedirectToRoute('course-sessions.index', [
            'courseCode' => 'IF201',
            'periode' => '20261',
        ])
        ->assertSessionHas('success', 'Materi PDF berhasil diunggah.');

    $material = app(AcademicWorkService::class)->sessionMaterial('IF201', 1, session('sia_academic_work')['sessions']['IF201'][0]['materials'][0]['id']);
    expect($material)->not->toBeNull();
    Storage::disk('local')->assertExists($material['path']);

    $this->put(route('course-sessions.attendance.update', [
        'courseCode' => 'IF201',
        'sessionNumber' => 1,
        'periode' => '20261',
    ]), [
        'attendance_status' => 'Tidak Hadir',
    ])->assertRedirectToRoute('course-sessions.index', [
        'courseCode' => 'IF201',
        'periode' => '20261',
    ]);

    $this->post(route('role.switch'), ['role' => 'mahasiswa'])
        ->assertRedirect(route('dashboard'));

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Hadir 11/16')
        ->assertSee(route('course-sessions.index', ['courseCode' => 'IF201', 'periode' => '20261']));

    $this->get(route('course-sessions.index', ['courseCode' => 'IF201', 'periode' => '20261']))
        ->assertOk()
        ->assertSee('Pertemuan 01: REST API')
        ->assertSee('REST API dengan Laravel')
        ->assertSee('Panduan REST API')
        ->assertSee('Tidak Hadir')
        ->assertSee('Hadir 11/16 sesi')
        ->assertDontSee('Topik/judul sesi')
        ->assertDontSee('Simpan absensi');

    $this->get(route('course-sessions.materials.download', [
        'courseCode' => 'IF201',
        'sessionNumber' => 1,
        'materialId' => $material['id'],
        'periode' => '20261',
    ]))
        ->assertOk()
        ->assertDownload('panduan-api.pdf');

    $this->post(route('logout'))
        ->assertRedirect(route('login'));
    Storage::disk('local')->assertMissing($material['path']);
});

it('lets lecturers manage materials and attendance for sessions 1 through 16', function () {
    Storage::fake('local');

    $this->withSession([
        'auth_user' => [
            'name' => 'Dr. Rina Kartika',
            'nim' => '312020001',
            'role' => 'Dosen',
        ],
        'sia_role' => 'dosen',
        'sia_roles' => ['dosen', 'mahasiswa'],
    ])
        ->get(route('materi-tugas.index'))
        ->assertOk()
        ->assertSee('Tambah materi PDF per sesi')
        ->assertSee('Perbarui absensi per sesi')
        ->assertSee('Sesi 16')
        ->assertSee(route('course-sessions.materials.selected.store'));

    $this->post(route('course-sessions.materials.selected.store'), [
        'material_course_code' => 'IF203',
        'material_session_number' => 16,
        'material_topic' => 'Penutup basis data',
        'material_title' => 'Materi sesi penutup',
        'material_file' => UploadedFile::fake()->createWithContent(
            'sesi-16.pdf',
            "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF",
        ),
    ])
        ->assertRedirectToRoute('materi-tugas.index', ['periode' => '20261'])
        ->assertSessionHas('success', 'Materi PDF berhasil diunggah.');

    $this->put(route('course-sessions.attendance.selected.update'), [
        'attendance_course_code' => 'IF203',
        'attendance_session_number' => 16,
        'attendance_status' => 'Hadir',
    ])->assertRedirectToRoute('materi-tugas.index', ['periode' => '20261']);

    $material = app(AcademicWorkService::class)->courseSession('IF203', 16)['materials'][0];
    Storage::disk('local')->assertExists($material['path']);

    $this->post(route('role.switch'), ['role' => 'mahasiswa'])
        ->assertRedirect(route('dashboard'));

    $this->get(route('course-sessions.index', ['courseCode' => 'IF203']))
        ->assertOk()
        ->assertSee('Sesi ke 16')
        ->assertSee('Penutup basis data')
        ->assertSee('Materi sesi penutup')
        ->assertSee('Hadir 14/16 sesi');
});

it('extends existing session data to sixteen sessions without losing saved records', function () {
    $service = app(AcademicWorkService::class);
    $sessions = $service->sessions('IF201');
    $sessions[0]['materials'][] = [
        'id' => 'saved-material',
        'title' => 'Materi tersimpan',
        'original_name' => 'materi.pdf',
        'path' => 'course-materials/materi.pdf',
        'uploaded_at' => '2 Nov 2026',
    ];
    $storedSessions = session('sia_academic_work');
    $storedSessions['sessions']['IF201'] = array_slice($sessions, 0, 14);
    session(['sia_academic_work' => $storedSessions]);

    $expandedSessions = $service->sessions('IF201');

    expect($expandedSessions)->toHaveCount(16)
        ->and($expandedSessions[0]['materials'][0]['title'])->toBe('Materi tersimpan')
        ->and($expandedSessions[15]['number'])->toBe(16)
        ->and($expandedSessions[15]['attendance_status'])->toBe('Belum diisi')
        ->and($service->attendanceSummaries()['IF201'])->toBe(['present' => 12, 'total' => 16]);
});

it('validates PDF uploads, session details, and attendance statuses', function () {
    Storage::fake('local');

    $session = [
        'auth_user' => [
            'name' => 'Dr. Rina Kartika',
            'nim' => '312020001',
            'role' => 'Dosen',
        ],
        'sia_role' => 'dosen',
    ];

    $this->withSession($session)
        ->post(route('course-sessions.materials.store', [
            'courseCode' => 'IF201',
            'sessionNumber' => 1,
        ]), [
            'session_name' => 'Pertemuan 1',
            'title' => 'Catatan bukan PDF',
            'file' => UploadedFile::fake()->create('catatan.txt', 10, 'text/plain'),
        ])
        ->assertSessionHasErrors('file');

    Storage::disk('local')->assertDirectoryEmpty('course-materials');

    $this->post(route('course-sessions.materials.store', [
        'courseCode' => 'IF201',
        'sessionNumber' => 1,
    ]), [])
        ->assertSessionHasErrors(['session_name', 'title', 'file']);

    $this->put(route('course-sessions.attendance.update', [
        'courseCode' => 'IF201',
        'sessionNumber' => 1,
    ]), [
        'attendance_status' => 'Hadir palsu',
    ])->assertSessionHasErrors('attendance_status');
});

it('validates selected material and attendance session numbers and PDF files', function () {
    Storage::fake('local');

    $this->withSession([
        'auth_user' => [
            'name' => 'Dr. Rina Kartika',
            'role' => 'Dosen',
        ],
        'sia_role' => 'dosen',
    ])
        ->post(route('course-sessions.materials.selected.store'), [
            'material_course_code' => 'IF201',
            'material_session_number' => 17,
            'material_title' => 'Materi sesi di luar rentang',
            'material_file' => UploadedFile::fake()->create('materi.pdf', 10, 'application/pdf'),
        ])
        ->assertSessionHasErrors('material_session_number');

    $this->post(route('course-sessions.materials.selected.store'), [
        'material_course_code' => 'IF201',
        'material_session_number' => 16,
        'material_title' => 'File bukan PDF',
        'material_file' => UploadedFile::fake()->create('materi.txt', 10, 'text/plain'),
    ])->assertSessionHasErrors('material_file');

    $this->put(route('course-sessions.attendance.selected.update'), [
        'attendance_course_code' => 'IF201',
        'attendance_session_number' => 17,
        'attendance_status' => 'Hadir',
    ])->assertSessionHasErrors('attendance_session_number');

    Storage::disk('local')->assertDirectoryEmpty('course-materials');
});

it('escapes session and material titles displayed to students', function () {
    Storage::fake('local');

    $this->withSession([
        'auth_user' => [
            'name' => 'Dr. Rina Kartika',
            'nim' => '312020001',
            'role' => 'Dosen',
        ],
        'sia_role' => 'dosen',
        'sia_roles' => ['dosen', 'mahasiswa'],
    ])
        ->post(route('course-sessions.materials.store', [
            'courseCode' => 'IF201',
            'sessionNumber' => 1,
        ]), [
            'session_name' => 'Pertemuan <script>session()</script>',
            'topic' => 'Topik <script>topic()</script>',
            'title' => 'Materi <script>title()</script>',
            'file' => UploadedFile::fake()->createWithContent(
                'materi.pdf',
                "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF",
            ),
        ])
        ->assertRedirect();

    $this->post(route('role.switch'), ['role' => 'mahasiswa']);

    $this->get(route('course-sessions.index', ['courseCode' => 'IF201']))
        ->assertOk()
        ->assertSee('Pertemuan &lt;script&gt;session()&lt;/script&gt;', false)
        ->assertSee('Topik &lt;script&gt;topic()&lt;/script&gt;', false)
        ->assertSee('Materi &lt;script&gt;title()&lt;/script&gt;', false)
        ->assertDontSee('<script>session()</script>', false)
        ->assertDontSee('<script>topic()</script>', false)
        ->assertDontSee('<script>title()</script>', false);
});

it('forbids students from writing session data and other roles from viewing it', function () {
    Storage::fake('local');

    $this->get(route('course-sessions.index', ['courseCode' => 'IF201']))
        ->assertRedirect(route('login'));

    $studentSession = [
        'auth_user' => [
            'name' => 'Budi Santoso',
            'nim' => '312020001',
            'role' => 'Mahasiswa',
        ],
        'sia_role' => 'mahasiswa',
        'sia_roles' => ['mahasiswa', 'dosen'],
    ];

    $this->withSession($studentSession)
        ->post(route('course-sessions.materials.store', [
            'courseCode' => 'IF201',
            'sessionNumber' => 1,
        ]), [])
        ->assertForbidden();

    $this->withSession($studentSession)
        ->put(route('course-sessions.attendance.update', [
            'courseCode' => 'IF201',
            'sessionNumber' => 1,
        ]), ['attendance_status' => 'Hadir'])
        ->assertForbidden();

    $this->withSession($studentSession)
        ->post(route('course-sessions.materials.selected.store'), [])
        ->assertForbidden();

    $this->withSession($studentSession)
        ->put(route('course-sessions.attendance.selected.update'), [])
        ->assertForbidden();

    $this->withSession([
        'auth_user' => [
            'name' => 'Admin Akademik',
            'role' => 'Admin Akademik',
        ],
        'sia_role' => 'baak',
    ])
        ->get(route('course-sessions.index', ['courseCode' => 'IF201']))
        ->assertForbidden();
});

it('returns not found for unknown courses and sessions', function () {
    $this->withSession([
        'auth_user' => [
            'name' => 'Budi Santoso',
            'role' => 'Mahasiswa',
        ],
        'sia_role' => 'mahasiswa',
    ])
        ->get(route('course-sessions.index', ['courseCode' => 'IF999']))
        ->assertNotFound();

    $this->get(route('course-sessions.index', ['courseCode' => 'IF201']))
        ->assertOk();

    $this->get(route('course-sessions.materials.download', [
        'courseCode' => 'IF201',
        'sessionNumber' => 17,
        'materialId' => 'unknown',
    ]))
        ->assertNotFound();

    $this->get(route('course-sessions.index', [
        'courseCode' => 'IF201',
        'periode' => '20252',
    ]))
        ->assertNotFound();
});
