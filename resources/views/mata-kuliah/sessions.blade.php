@extends('layouts.app')

@section('title', $course['name'].' - Sesi Perkuliahan')

@section('content')
<div class="mx-auto max-w-7xl px-4 py-6 text-slate-800 sm:px-6 lg:px-8">
    <nav class="mb-1 text-xs text-slate-500" aria-label="Breadcrumb">
        <a href="{{ route('dashboard', ['periode' => $periodCode]) }}" class="hover:text-blue-700">Beranda</a>
        <span aria-hidden="true"> / </span>
        <span>{{ $course['code'] }}</span>
    </nav>

    <header class="mb-5 flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="font-mono text-xs font-semibold text-blue-700">{{ $course['code'] }} · Periode {{ $periodCode }}</p>
            <h1 class="mt-1 text-2xl font-bold text-slate-900">{{ $course['name'] }}</h1>
            <p class="mt-1 text-sm text-slate-600">Topik, bahan pembelajaran, jadwal, dan rekap kehadiran setiap sesi.</p>
        </div>
        <a href="{{ route('dashboard', ['periode' => $periodCode]) }}" class="text-sm font-semibold text-blue-700 hover:text-blue-900">
            Kembali ke beranda
        </a>
    </header>

    @if(session('success'))
        <div class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">
            {{ session('success') }}
        </div>
    @endif

    <section class="mb-5 rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm" aria-label="Ringkasan kehadiran">
        <p class="text-sm font-semibold text-slate-800">
            Kehadiran: Hadir {{ $attendanceSummary['present'] }}/{{ $attendanceSummary['total'] }} sesi
        </p>
        @if($isLecturer)
            <p class="mt-1 text-xs text-slate-500">Kelola topik, materi PDF, dan absensi pada setiap kartu sesi.</p>
        @endif
    </section>

    <div class="grid grid-cols-1 gap-4 xl:grid-cols-2">
        @foreach($sessions as $session)
            <article class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <header class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 px-4 py-4">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-blue-800">Sesi ke {{ $session['number'] }}</span>
                            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-700">Sesi perkuliahan</span>
                        </div>
                        <h2 class="mt-3 text-base font-bold text-slate-900">{{ filled($session['topic'] ?? null) ? $session['topic'] : '- Tidak ada topik -' }}</h2>
                        @if($session['name'] !== 'Pertemuan '.$session['number'])
                            <p class="mt-1 text-xs text-slate-500">{{ $session['name'] }}</p>
                        @endif
                    </div>
                    <span @class([
                        'rounded-full px-3 py-1 text-xs font-semibold',
                        'bg-emerald-50 text-emerald-800' => $session['attendance_status'] === 'Hadir',
                        'bg-rose-50 text-rose-800' => in_array($session['attendance_status'], ['Alpa', 'Tidak Hadir'], true),
                        'bg-amber-50 text-amber-800' => in_array($session['attendance_status'], ['Izin', 'Sakit'], true),
                        'bg-slate-100 text-slate-600' => $session['attendance_status'] === 'Belum diisi',
                    ])>
                        {{ $session['attendance_status'] }}
                    </span>
                </header>

                <div class="space-y-4 px-4 py-4">
                    <dl class="grid grid-cols-1 gap-3 rounded-lg bg-slate-50 p-3 text-sm sm:grid-cols-2">
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Waktu</dt>
                            <dd class="mt-1 font-medium text-slate-800">{{ $courseSchedule['day_label'] }}, {{ $courseSchedule['time'] }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Ruang</dt>
                            <dd class="mt-1 font-medium text-slate-800">{{ $courseSchedule['room'] }}</dd>
                        </div>
                        <div class="sm:col-span-2">
                            <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Dosen Pengajar</dt>
                            <dd class="mt-1">
                                @forelse($courseSchedule['lecturers'] as $lecturer)
                                    <span class="mr-1 inline-flex rounded-full border border-slate-200 bg-white px-2.5 py-1 text-xs font-medium text-slate-700">{{ $lecturer }}</span>
                                @empty
                                    <span class="text-sm text-slate-500">Dosen belum ditentukan</span>
                                @endforelse
                            </dd>
                        </div>
                    </dl>

                    <section aria-label="Bahan pembelajaran sesi {{ $session['number'] }}">
                        <div class="mb-2 flex items-center justify-between gap-3">
                            <h3 class="text-sm font-semibold text-slate-800">Bahan pembelajaran PDF</h3>
                            <span class="text-xs text-slate-500">{{ count($session['materials']) }} file</span>
                        </div>
                        @forelse($session['materials'] as $material)
                            <a href="{{ route('course-sessions.materials.download', [
                                'courseCode' => $course['code'],
                                'sessionNumber' => $session['number'],
                                'materialId' => $material['id'],
                                'periode' => $periodCode,
                            ]) }}" class="mb-2 flex items-center justify-between gap-3 rounded-lg border border-blue-100 bg-blue-50 px-3 py-2 text-sm hover:border-blue-300" aria-label="Unduh {{ $material['title'] }} (PDF)">
                                <span class="min-w-0">
                                    <span class="block truncate font-semibold text-blue-900">{{ $material['title'] }}</span>
                                    <span class="mt-0.5 block truncate text-xs text-slate-600">{{ $material['original_name'] }} · Diunggah {{ $material['uploaded_at'] }}</span>
                                </span>
                                <span class="shrink-0 text-xs font-semibold text-blue-700">Unduh PDF</span>
                            </a>
                        @empty
                            <p class="rounded-md border border-dashed border-slate-200 px-3 py-2 text-xs text-slate-500">Belum ada bahan pembelajaran dibagikan</p>
                        @endforelse
                    </section>

                    @unless($isLecturer)
                        @php($taskScore = $session['task_grades'][$studentNim] ?? null)
                        <section class="rounded-lg border border-slate-200 px-3 py-3" aria-label="Nilai tugas sesi ke {{ $session['number'] }}">
                            <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Nilai tugas sesi ini</h3>
                            @if($taskScore !== null)
                                <p class="mt-1 text-lg font-bold text-slate-900">{{ number_format($taskScore, 2, ',', '.') }} <span class="text-xs font-medium text-slate-500">/ 100</span></p>
                            @else
                                <p class="mt-1 text-sm text-slate-500">Belum dinilai</p>
                            @endif
                        </section>
                    @endunless

                    @if($isLecturer)
                        <form method="POST" action="{{ route('course-sessions.materials.store', [
                            'courseCode' => $course['code'],
                            'sessionNumber' => $session['number'],
                            'periode' => $periodCode,
                        ]) }}" enctype="multipart/form-data" class="grid grid-cols-1 gap-3 rounded-lg bg-slate-50 p-3 sm:grid-cols-2">
                            @csrf
                            <input type="hidden" name="session_name" value="{{ old('session_name', $session['name']) }}">
                            <div class="flex flex-col gap-1">
                                <label for="session-topic-{{ $session['number'] }}" class="text-xs font-semibold text-slate-700">Topik/judul sesi</label>
                                <input id="session-topic-{{ $session['number'] }}" name="topic" value="{{ old('topic', $session['topic']) }}" maxlength="120" placeholder="- Tidak ada topik -" class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-100">
                                @error('topic')
                                    <span class="text-xs text-red-700">{{ $message }}</span>
                                @enderror
                            </div>
                            <div class="flex flex-col gap-1">
                                <label for="material-title-{{ $session['number'] }}" class="text-xs font-semibold text-slate-700">Judul materi</label>
                                <input id="material-title-{{ $session['number'] }}" name="title" value="{{ old('title') }}" required maxlength="120" class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-100">
                                @error('title')
                                    <span class="text-xs text-red-700">{{ $message }}</span>
                                @enderror
                            </div>
                            <div class="flex flex-col gap-1 sm:col-span-2">
                                <label for="material-file-{{ $session['number'] }}" class="text-xs font-semibold text-slate-700">File PDF (maks. 10 MB)</label>
                                <input id="material-file-{{ $session['number'] }}" name="file" type="file" accept=".pdf,application/pdf" required class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 file:mr-3 file:rounded file:border-0 file:bg-blue-50 file:px-3 file:py-1 file:text-xs file:font-semibold file:text-blue-700">
                                @error('file')
                                    <span class="text-xs text-red-700">{{ $message }}</span>
                                @enderror
                            </div>
                            <div class="sm:col-span-2">
                                <button type="submit" class="rounded-md bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800">
                                    Unggah materi sesi {{ $session['number'] }}
                                </button>
                            </div>
                        </form>

                        <form method="POST" action="{{ route('course-sessions.attendance.update', [
                            'courseCode' => $course['code'],
                            'sessionNumber' => $session['number'],
                            'periode' => $periodCode,
                        ]) }}" class="flex flex-wrap items-end gap-3 border-t border-slate-100 pt-4">
                            @csrf
                            @method('PUT')
                            <div class="flex min-w-48 flex-1 flex-col gap-1">
                                <label for="attendance-{{ $session['number'] }}" class="text-xs font-semibold text-slate-700">Status kehadiran</label>
                                <select id="attendance-{{ $session['number'] }}" name="attendance_status" required class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-100">
                                    @foreach($attendanceStatuses as $status)
                                        <option value="{{ $status }}" @selected(old('attendance_status', $session['attendance_status']) === $status)>{{ $status }}</option>
                                    @endforeach
                                </select>
                                @error('attendance_status')
                                    <span class="text-xs text-red-700">{{ $message }}</span>
                                @enderror
                            </div>
                            <button type="submit" class="rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-100">
                                Simpan absensi
                            </button>
                        </form>
                    @endif
                </div>
            </article>
        @endforeach
    </div>
</div>
@endsection
