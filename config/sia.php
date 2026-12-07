<?php

return [
    'roles' => [
        'mahasiswa' => [
            'label' => 'Mahasiswa',
            'auth_role' => 'Mahasiswa',
            'heading' => 'Modul Mahasiswa',
            'modules' => [
                ['key' => 'home', 'label' => 'Beranda', 'route' => 'dashboard', 'active' => 'dashboard'],
                ['key' => 'krs', 'label' => 'KRS', 'route' => 'krs.index', 'active' => 'krs.*'],
                ['key' => 'schedule', 'label' => 'Jadwal', 'route' => 'jadwal.index', 'active' => 'jadwal.*'],
                ['key' => 'attendance', 'label' => 'Presensi', 'route' => 'presensi.index', 'active' => 'presensi.*'],
                ['key' => 'grades', 'label' => 'Nilai', 'route' => 'nilai.index', 'active' => 'nilai.*'],
                ['key' => 'materials', 'label' => 'Materi dan Tugas', 'route' => 'materi-tugas.index', 'active' => 'materi-tugas.*'],
                ['key' => 'profile', 'label' => 'Profil', 'route' => 'profile.show', 'active' => 'profile.*'],
            ],
        ],
        'dosen' => [
            'label' => 'Dosen',
            'auth_role' => 'Dosen',
            'heading' => 'Modul Dosen',
            'modules' => [
                ['key' => 'home', 'label' => 'Beranda', 'route' => 'dashboard', 'active' => 'dashboard'],
                ['key' => 'schedule', 'label' => 'Jadwal Mengajar', 'route' => 'jadwal.index', 'active' => 'jadwal.*'],
                ['key' => 'attendance', 'label' => 'Presensi', 'route' => 'presensi.index', 'active' => 'presensi.*'],
                ['key' => 'grades', 'label' => 'Nilai', 'route' => 'nilai.index', 'active' => 'nilai.*'],
                ['key' => 'materials', 'label' => 'Materi dan Tugas', 'route' => 'materi-tugas.index', 'active' => 'materi-tugas.*'],
                ['key' => 'profile', 'label' => 'Profil', 'route' => 'profile.show', 'active' => 'profile.*'],
            ],
        ],
        'dosen_pa' => [
            'label' => 'Dosen PA',
            'auth_role' => 'Dosen PA',
            'heading' => 'Modul Dosen PA',
            'modules' => [
                ['key' => 'home', 'label' => 'Beranda', 'route' => 'dashboard', 'active' => 'dashboard'],
                ['key' => 'schedule', 'label' => 'Jadwal Mengajar', 'route' => 'jadwal.index', 'active' => 'jadwal.*'],
                ['key' => 'attendance', 'label' => 'Presensi', 'route' => 'presensi.index', 'active' => 'presensi.*'],
                ['key' => 'grades', 'label' => 'Nilai', 'route' => 'nilai.index', 'active' => 'nilai.*'],
                ['key' => 'profile', 'label' => 'Profil', 'route' => 'profile.show', 'active' => 'profile.*'],
            ],
        ],
        'kaprodi' => [
            'label' => 'Kaprodi',
            'auth_role' => 'Kaprodi',
            'heading' => 'Modul Kaprodi',
            'modules' => [
                ['key' => 'home', 'label' => 'Beranda', 'route' => 'dashboard', 'active' => 'dashboard'],
                ['key' => 'curriculum', 'label' => 'Kurikulum', 'route' => 'kurikulum.index', 'active' => 'kurikulum.*'],
                ['key' => 'courses', 'label' => 'Mata Kuliah', 'route' => 'mata-kuliah.index', 'active' => 'mata-kuliah.*'],
                ['key' => 'schedule', 'label' => 'Jadwal', 'route' => 'jadwal.index', 'active' => 'jadwal.*'],
                ['key' => 'profile', 'label' => 'Profil', 'route' => 'profile.show', 'active' => 'profile.*'],
            ],
        ],
        'baak' => [
            'label' => 'BAAK / Admin akademik',
            'auth_role' => 'Admin Akademik',
            'heading' => 'Modul BAAK / Admin akademik',
            'modules' => [
                ['key' => 'home', 'label' => 'Dashboard', 'route' => 'dashboard', 'active' => 'dashboard'],
                ['key' => 'students', 'label' => 'Mahasiswa', 'route' => 'mahasiswa.index', 'active' => 'mahasiswa.*'],
                ['key' => 'curriculum', 'label' => 'Kurikulum', 'route' => 'kurikulum.index', 'active' => 'kurikulum.*'],
                ['key' => 'courses', 'label' => 'Mata Kuliah', 'route' => 'mata-kuliah.index', 'active' => 'mata-kuliah.*'],
                ['key' => 'schedule', 'label' => 'Jadwal', 'route' => 'jadwal.index', 'active' => 'jadwal.*'],
                ['key' => 'attendance', 'label' => 'Laporan Kehadiran', 'route' => 'presensi.index', 'active' => 'presensi.*'],
            ],
        ],
        'admin_sistem' => [
            'label' => 'Admin Sistem',
            'auth_role' => 'Admin Sistem',
            'heading' => 'Modul Admin Sistem',
            'modules' => [
                ['key' => 'home', 'label' => 'Dashboard', 'route' => 'dashboard', 'active' => 'dashboard'],
                ['key' => 'users', 'label' => 'Pengguna', 'route' => 'users.index', 'active' => 'users.*'],
                ['key' => 'roles', 'label' => 'Role dan Hak Akses', 'route' => 'roles.index', 'active' => 'roles.*'],
                ['key' => 'profile', 'label' => 'Profil', 'route' => 'profile.show', 'active' => 'profile.*'],
            ],
        ],
    ],
    'role_aliases' => [
        'mahasiswa' => 'mahasiswa',
        'dosen' => 'dosen',
        'administrator' => 'admin_sistem',
        'admin' => 'admin_sistem',
        'admin sistem' => 'admin_sistem',
        'admin akademik' => 'baak',
        'baak' => 'baak',
        'baak / admin akademik' => 'baak',
        'dosen pa' => 'dosen_pa',
        'kaprodi' => 'kaprodi',
    ],
];
