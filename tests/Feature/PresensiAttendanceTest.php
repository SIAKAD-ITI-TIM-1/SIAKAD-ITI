<?php

use App\Services\AcademicWorkService;

it('lets lecturers record per-student attendance and syncs it to the student views', function () {
    $this->withSession([
        'auth_user' => [
            'name' => 'Dr. Rina Kartika',
            'nim' => '312020001',
            'role' => 'Dosen',
        ],
        'sia_role' => 'dosen',
        'sia_roles' => ['dosen', 'mahasiswa'],
    ])
        ->get(route('presensi.index', ['course_code' => 'IF201', 'session_number' => 13]))
        ->assertOk()
        ->assertSee('Presensi Mahasiswa')
        ->assertSee('Budi Santoso')
        ->assertSee('Andi Pratama')
        ->assertSee('Hadir')
        ->assertSee('Izin')
        ->assertSee('Sakit')
        ->assertSee('Alpa')
        ->assertSee('Tandai semua hadir')
        ->assertSee('Simpan Presensi');

    $this->put(route('presensi.attendance.update'), [
        'course_code' => 'IF201',
        'session_number' => 13,
        'attendance_statuses' => [
            '312020001' => 'Hadir',
            '312020002' => 'Izin',
        ],
    ])
        ->assertRedirect(route('presensi.index', ['course_code' => 'IF201', 'session_number' => 13]))
        ->assertSessionHas('success', 'Presensi mahasiswa berhasil disimpan.');

    $this->post(route('role.switch'), ['role' => 'mahasiswa'])
        ->assertRedirect(route('dashboard'));

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Hadir 13/16');

    $this->get(route('course-sessions.index', ['courseCode' => 'IF201']))
        ->assertOk()
        ->assertSee('Kehadiran: Hadir 13/16 sesi')
        ->assertDontSee('Izin');

    $this->get(route('presensi.index'))
        ->assertOk()
        ->assertSee('13')
        ->assertSee('81,25%');

    $this->get(route('presensi.show', 'IF201'))
        ->assertOk()
        ->assertSee('13 dari 16 pertemuan')
        ->assertSee('16 sesi pada periode ini');

    expect(app(AcademicWorkService::class)->attendanceStatusForStudent('IF201', 13, '312020001'))
        ->toBe('Hadir')
        ->and(app(AcademicWorkService::class)->attendanceStatusForStudent('IF201', 13, '312020002'))
        ->toBe('Izin');
});

it('rejects invalid session numbers, statuses, and incomplete class rosters', function () {
    $this->withSession([
        'auth_user' => [
            'name' => 'Dr. Rina Kartika',
            'nim' => '312020001',
            'role' => 'Dosen',
        ],
        'sia_role' => 'dosen',
    ])
        ->put(route('presensi.attendance.update'), [
            'course_code' => 'IF201',
            'session_number' => 17,
            'attendance_statuses' => [
                '312020001' => 'Hadir',
                '312020002' => 'Hadir',
            ],
        ])
        ->assertSessionHasErrors('session_number');

    $this->put(route('presensi.attendance.update'), [
        'course_code' => 'IF201',
        'session_number' => 13,
        'attendance_statuses' => [
            '312020001' => 'Tidak Hadir',
            '312020002' => 'Hadir',
        ],
    ])->assertSessionHasErrors('attendance_statuses.312020001');

    $this->put(route('presensi.attendance.update'), [
        'course_code' => 'IF201',
        'session_number' => 13,
        'attendance_statuses' => [
            '312020001' => 'Hadir',
        ],
    ])->assertSessionHasErrors('attendance_statuses');

    expect(app(AcademicWorkService::class)->attendanceStatusForStudent('IF201', 13, '312020001'))
        ->toBeNull();
});

it('forbids students from saving lecturer attendance records', function () {
    $this->withSession([
        'auth_user' => [
            'name' => 'Budi Santoso',
            'nim' => '312020001',
            'role' => 'Mahasiswa',
        ],
        'sia_role' => 'mahasiswa',
        'sia_roles' => ['mahasiswa', 'dosen'],
    ])
        ->put(route('presensi.attendance.update'), [
            'course_code' => 'IF201',
            'session_number' => 13,
            'attendance_statuses' => [
                '312020001' => 'Hadir',
                '312020002' => 'Hadir',
            ],
        ])
        ->assertForbidden();
});
