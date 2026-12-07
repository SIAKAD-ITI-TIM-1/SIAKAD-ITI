@extends('layouts.app')

@section('title', 'Materi dan Tugas - SIA ITI')

@section('content')
<div class="mx-auto max-w-6xl px-4 py-6 text-slate-800">
    <nav class="mb-1 text-xs text-slate-500" aria-label="Breadcrumb">
        <a href="{{ route('dashboard') }}" class="hover:text-blue-700">Beranda</a>
        <span aria-hidden="true"> / </span>
        <span>Materi dan Tugas</span>
    </nav>

    <header class="mb-5">
        <h1 class="text-2xl font-bold text-slate-900">Materi dan Tugas</h1>
        <p class="mt-1 text-sm text-slate-600">Materi pembelajaran dan tugas mata kuliah periode 20261.</p>
    </header>

    @if(session('success'))
        <div class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">
            {{ session('success') }}
        </div>
    @endif

    <div class="mb-5 rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-900">
        Materi contoh di daftar ini masih statis. Topik sesi, materi PDF, dan absensi yang dikelola Dosen tersimpan pada sesi login saat ini dan tampil di halaman kelas Mahasiswa; tugas yang dibuat tersedia di daftar tugas. Fitur pengumpulan tugas belum tersedia.
    </div>

    @if($isLecturer)
        <section class="mb-6 rounded-xl border border-slate-200 bg-white p-5 shadow-sm" aria-labelledby="create-task-heading">
            <h2 id="create-task-heading" class="text-lg font-bold text-slate-900">Tambah tugas</h2>
            <p class="mt-1 text-sm text-slate-600">Tugas baru langsung tersedia pada halaman Mahasiswa di sesi yang sama.</p>

            <form method="POST" action="{{ route('materi-tugas.store') }}" class="mt-4 grid grid-cols-1 gap-4 md:grid-cols-2">
                @csrf
                <div class="flex flex-col gap-1">
                    <label for="task-course" class="text-xs font-semibold text-slate-700">Mata kuliah</label>
                    <select id="task-course" name="course_code" required class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-100">
                        <option value="">Pilih mata kuliah</option>
                        @foreach($courses as $courseOption)
                            <option value="{{ $courseOption['code'] }}" @selected(old('course_code') === $courseOption['code'])>
                                {{ $courseOption['code'] }} · {{ $courseOption['name'] }}
                            </option>
                        @endforeach
                    </select>
                    @error('course_code')
                        <span class="text-xs text-red-700">{{ $message }}</span>
                    @enderror
                </div>

                <div class="flex flex-col gap-1">
                    <label for="task-title" class="text-xs font-semibold text-slate-700">Judul tugas</label>
                    <input id="task-title" name="title" value="{{ old('title') }}" required maxlength="120" class="rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-100">
                    @error('title')
                        <span class="text-xs text-red-700">{{ $message }}</span>
                    @enderror
                </div>

                <div class="flex flex-col gap-1 md:col-span-2">
                    <label for="task-description" class="text-xs font-semibold text-slate-700">Deskripsi (opsional)</label>
                    <textarea id="task-description" name="description" rows="3" maxlength="1000" class="rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-100">{{ old('description') }}</textarea>
                    @error('description')
                        <span class="text-xs text-red-700">{{ $message }}</span>
                    @enderror
                </div>

                <div class="flex flex-col gap-1">
                    <label for="task-deadline" class="text-xs font-semibold text-slate-700">Tenggat pengumpulan</label>
                    <input id="task-deadline" name="deadline" type="date" value="{{ old('deadline') }}" required class="rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-100">
                    @error('deadline')
                        <span class="text-xs text-red-700">{{ $message }}</span>
                    @enderror
                </div>

                <div class="flex items-end">
                    <button type="submit" class="rounded-md bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800">
                        Tambahkan tugas
                    </button>
                </div>
            </form>
        </section>

        <section class="mb-6 grid grid-cols-1 gap-4 lg:grid-cols-2" aria-label="Pengelolaan materi dan absensi per sesi">
            <form method="POST" action="{{ route('course-sessions.materials.selected.store') }}" enctype="multipart/form-data" class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                @csrf
                <h2 class="text-lg font-bold text-slate-900">Tambah materi PDF per sesi</h2>
                <p class="mt-1 text-sm text-slate-600">Pilih mata kuliah dan sesi 1–16 untuk membagikan materi kepada Mahasiswa.</p>

                <div class="mt-4 grid grid-cols-1 gap-4">
                    <div class="flex flex-col gap-1">
                        <label for="material-course" class="text-xs font-semibold text-slate-700">Mata kuliah</label>
                        <select id="material-course" name="material_course_code" required class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih mata kuliah</option>
                            @foreach($courses as $courseOption)
                                <option value="{{ $courseOption['code'] }}" @selected(old('material_course_code') === $courseOption['code'])>
                                    {{ $courseOption['code'] }} · {{ $courseOption['name'] }}
                                </option>
                            @endforeach
                        </select>
                        @error('material_course_code')
                            <span class="text-xs text-red-700">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="flex flex-col gap-1">
                        <label for="material-session" class="text-xs font-semibold text-slate-700">Sesi</label>
                        <select id="material-session" name="material_session_number" required class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih sesi</option>
                            @foreach($sessionNumbers as $sessionNumber)
                                <option value="{{ $sessionNumber }}" @selected((int) old('material_session_number') === $sessionNumber)>Sesi {{ $sessionNumber }}</option>
                            @endforeach
                        </select>
                        @error('material_session_number')
                            <span class="text-xs text-red-700">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="flex flex-col gap-1">
                        <label for="material-topic" class="text-xs font-semibold text-slate-700">Topik sesi (opsional)</label>
                        <input id="material-topic" name="material_topic" value="{{ old('material_topic') }}" maxlength="120" class="rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-100">
                        @error('material_topic')
                            <span class="text-xs text-red-700">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="flex flex-col gap-1">
                        <label for="material-title" class="text-xs font-semibold text-slate-700">Judul materi</label>
                        <input id="material-title" name="material_title" value="{{ old('material_title') }}" required maxlength="120" class="rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-100">
                        @error('material_title')
                            <span class="text-xs text-red-700">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="flex flex-col gap-1">
                        <label for="material-file" class="text-xs font-semibold text-slate-700">File PDF (maks. 10 MB)</label>
                        <input id="material-file" name="material_file" type="file" accept=".pdf,application/pdf" required class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 file:mr-3 file:rounded file:border-0 file:bg-blue-50 file:px-3 file:py-1 file:text-xs file:font-semibold file:text-blue-700">
                        @error('material_file')
                            <span class="text-xs text-red-700">{{ $message }}</span>
                        @enderror
                    </div>

                    <button type="submit" class="justify-self-start rounded-md bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800">
                        Unggah materi
                    </button>
                </div>
            </form>

            <form method="POST" action="{{ route('course-sessions.attendance.selected.update') }}" class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                @csrf
                @method('PUT')
                <h2 class="text-lg font-bold text-slate-900">Perbarui absensi per sesi</h2>
                <p class="mt-1 text-sm text-slate-600">Pilih sesi 1–16 dan status kehadiran yang akan dibagikan ke halaman kelas Mahasiswa.</p>

                <div class="mt-4 grid grid-cols-1 gap-4">
                    <div class="flex flex-col gap-1">
                        <label for="attendance-course" class="text-xs font-semibold text-slate-700">Mata kuliah</label>
                        <select id="attendance-course" name="attendance_course_code" required class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih mata kuliah</option>
                            @foreach($courses as $courseOption)
                                <option value="{{ $courseOption['code'] }}" @selected(old('attendance_course_code') === $courseOption['code'])>
                                    {{ $courseOption['code'] }} · {{ $courseOption['name'] }}
                                </option>
                            @endforeach
                        </select>
                        @error('attendance_course_code')
                            <span class="text-xs text-red-700">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="flex flex-col gap-1">
                        <label for="attendance-session" class="text-xs font-semibold text-slate-700">Sesi</label>
                        <select id="attendance-session" name="attendance_session_number" required class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih sesi</option>
                            @foreach($sessionNumbers as $sessionNumber)
                                <option value="{{ $sessionNumber }}" @selected((int) old('attendance_session_number') === $sessionNumber)>Sesi {{ $sessionNumber }}</option>
                            @endforeach
                        </select>
                        @error('attendance_session_number')
                            <span class="text-xs text-red-700">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="flex flex-col gap-1">
                        <label for="attendance-status" class="text-xs font-semibold text-slate-700">Status kehadiran</label>
                        <select id="attendance-status" name="attendance_status" required class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih status</option>
                            @foreach($attendanceStatuses as $status)
                                <option value="{{ $status }}" @selected(old('attendance_status') === $status)>{{ $status }}</option>
                            @endforeach
                        </select>
                        @error('attendance_status')
                            <span class="text-xs text-red-700">{{ $message }}</span>
                        @enderror
                    </div>

                    <button type="submit" class="justify-self-start rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-100">
                        Simpan absensi
                    </button>
                </div>
            </form>
        </section>
    @endif

    <div class="mb-5 flex flex-wrap gap-2 border-b border-slate-200" aria-label="Jenis konten">
        @foreach(['semua' => 'Semua', 'materi' => 'Materi', 'tugas' => 'Tugas'] as $tab => $label)
            <a
                href="{{ route('materi-tugas.index', ['jenis' => $tab, 'mata_kuliah' => $course]) }}"
                @class([
                    'border-b-2 px-3 py-2 text-sm font-semibold',
                    'border-blue-700 text-blue-700' => $type === $tab,
                    'border-transparent text-slate-500 hover:text-slate-800' => $type !== $tab,
                ])
                @if($type === $tab) aria-current="page" @endif
            >
                {{ $label }}
            </a>
        @endforeach
    </div>

    <form method="GET" action="{{ route('materi-tugas.index') }}" class="mb-6 flex flex-wrap items-end gap-3">
        <input type="hidden" name="jenis" value="{{ $type }}">
        <div class="flex flex-col gap-1">
            <label for="course-filter" class="text-xs font-semibold text-slate-700">Mata kuliah</label>
            <select
                id="course-filter"
                name="mata_kuliah"
                class="min-w-64 rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-100"
            >
                <option value="semua" @selected($course === 'semua')>Semua mata kuliah</option>
                @foreach($courses as $courseOption)
                    <option value="{{ $courseOption['code'] }}" @selected($course === $courseOption['code'])>
                        {{ $courseOption['code'] }} · {{ $courseOption['name'] }}
                    </option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="rounded-md bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800">
            Terapkan filter
        </button>
    </form>

    @if(in_array($type, ['semua', 'materi'], true))
        <section class="mb-7" aria-labelledby="materials-heading">
            <div class="mb-3 flex items-center justify-between gap-3">
                <h2 id="materials-heading" class="text-lg font-bold text-slate-900">Materi</h2>
                <span class="text-xs text-slate-500">{{ count($materials) }} materi</span>
            </div>

            @forelse($materials as $material)
                <article class="mb-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="text-xs font-semibold text-blue-700">{{ $material['course_code'] }} · {{ $material['course'] }}</p>
                            <h3 class="mt-1 text-base font-semibold text-slate-900">{{ $material['title'] }}</h3>
                            <p class="mt-2 text-sm leading-6 text-slate-600">{{ $material['description'] }}</p>
                        </div>
                        <span class="shrink-0 rounded-full bg-blue-50 px-3 py-1 text-xs font-medium text-blue-800">Materi</span>
                    </div>
                    <div class="mt-3 border-t border-slate-100 pt-3 text-xs text-slate-500">
                        Diunggah {{ $material['published_at'] }} · {{ $material['lecturer'] }}
                    </div>
                </article>
            @empty
                <p class="rounded-lg border border-dashed border-slate-300 bg-white p-5 text-sm text-slate-500">
                    Belum ada materi untuk filter ini.
                </p>
            @endforelse
        </section>
    @endif

    @if(in_array($type, ['semua', 'tugas'], true))
        <section aria-labelledby="tasks-heading">
            <div class="mb-3 flex items-center justify-between gap-3">
                <h2 id="tasks-heading" class="text-lg font-bold text-slate-900">Tugas</h2>
                <span class="text-xs text-slate-500">{{ count($tasks) }} tugas</span>
            </div>

            @forelse($tasks as $task)
                <article class="mb-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="text-xs font-semibold text-blue-700">{{ $task['course_code'] }} · {{ $task['course'] }}</p>
                            <h3 class="mt-1 text-base font-semibold text-slate-900">{{ $task['title'] }}</h3>
                            @if($task['description'] !== '')
                                <p class="mt-2 text-sm leading-6 text-slate-600">{{ $task['description'] }}</p>
                            @endif
                            <p class="mt-2 text-sm text-slate-600">Tenggat {{ $task['deadline'] }}</p>
                        </div>
                        <span class="shrink-0 rounded-full bg-amber-50 px-3 py-1 text-xs font-medium text-amber-800">
                            {{ $task['status'] }}
                        </span>
                    </div>
                </article>
            @empty
                <p class="rounded-lg border border-dashed border-slate-300 bg-white p-5 text-sm text-slate-500">
                    Belum ada tugas untuk filter ini.
                </p>
            @endforelse
        </section>
    @endif
</div>
@endsection
