@extends('layouts.app')

@section('title', 'Presensi Mahasiswa - SIA ITI')

@section('content')
<div class="mx-auto max-w-7xl px-4 py-6 text-slate-800 sm:px-6 lg:px-8">
    <nav class="mb-1 text-xs text-slate-500" aria-label="Breadcrumb">
        <a href="{{ route('dashboard') }}" class="hover:text-blue-700">Beranda</a>
        <span aria-hidden="true"> / </span>
        <span>Presensi</span>
    </nav>

    <header class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">Presensi Mahasiswa</h1>
            <p class="mt-1 text-sm text-slate-600">Periode 20261 · Pilih mata kuliah dan sesi untuk mencatat kehadiran mahasiswa.</p>
        </div>
        <span class="rounded-full bg-blue-50 px-3 py-1.5 text-xs font-semibold text-blue-800">Sesi 1–16</span>
    </header>

    @if(session('success'))
        <div class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">
            {{ session('success') }}
        </div>
    @endif

    <section class="mb-5 rounded-xl border border-slate-200 bg-white p-5 shadow-sm" aria-labelledby="attendance-filter-heading">
        <h2 id="attendance-filter-heading" class="mb-4 text-base font-bold text-slate-900">Pilih kelas</h2>
        <form method="GET" action="{{ route('presensi.index') }}" class="grid grid-cols-1 gap-4 sm:grid-cols-[minmax(0,1fr)_12rem_auto] sm:items-end">
            <div class="flex flex-col gap-1">
                <label for="attendance-course-code" class="text-xs font-semibold text-slate-700">Mata kuliah</label>
                <select id="attendance-course-code" name="course_code" required class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-100">
                    @foreach($courses as $course)
                        <option value="{{ $course['code'] }}" @selected($courseCode === $course['code'])>{{ $course['code'] }} · {{ $course['name'] }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex flex-col gap-1">
                <label for="attendance-session-number" class="text-xs font-semibold text-slate-700">Sesi</label>
                <select id="attendance-session-number" name="session_number" required class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-100">
                    @foreach($sessionNumbers as $number)
                        <option value="{{ $number }}" @selected($sessionNumber === $number)>Sesi {{ $number }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">
                Tampilkan mahasiswa
            </button>
        </form>
    </section>

    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm" aria-labelledby="attendance-list-heading">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
            <div>
                <h2 id="attendance-list-heading" class="text-base font-bold text-slate-900">{{ $courseCode }} · Sesi {{ $sessionNumber }}</h2>
                <p class="mt-1 text-xs text-slate-500">{{ count($students) }} mahasiswa · Pilih satu status untuk setiap mahasiswa.</p>
            </div>
            @if($students !== [])
                <button type="button" data-mark-all-present class="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs font-semibold text-emerald-800 hover:bg-emerald-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700">
                    Tandai semua hadir
                </button>
            @endif
        </div>

        @if($students === [])
            <p class="px-5 py-8 text-center text-sm text-slate-500">Belum ada mahasiswa terdaftar pada mata kuliah ini.</p>
        @else
            <form id="attendance-register" method="POST" action="{{ route('presensi.attendance.update') }}">
                @csrf
                @method('PUT')
                <input type="hidden" name="course_code" value="{{ $courseCode }}">
                <input type="hidden" name="session_number" value="{{ $sessionNumber }}">

                @if($errors->any())
                    <div class="mx-5 mt-4 rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700" role="alert">
                        @foreach($errors->all() as $error)
                            <p>{{ $error }}</p>
                        @endforeach
                    </div>
                @endif

                <div class="overflow-x-auto">
                    <table class="w-full min-w-[760px] text-left text-sm">
                        <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th scope="col" class="px-5 py-3">NIM</th>
                                <th scope="col" class="px-5 py-3">Nama mahasiswa</th>
                                @foreach($attendanceStatuses as $status)
                                    <th scope="col" class="px-3 py-3 text-center">{{ $status }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($students as $student)
                                <tr>
                                    <td class="whitespace-nowrap px-5 py-3 font-mono text-xs text-slate-600">{{ $student['nim'] }}</td>
                                    <th scope="row" class="px-5 py-3 text-left font-semibold text-slate-900">{{ $student['name'] }}</th>
                                    @foreach($attendanceStatuses as $status)
                                        <td class="px-3 py-3 text-center">
                                            <label class="inline-flex cursor-pointer items-center justify-center rounded-full p-1.5 hover:bg-slate-100">
                                                <input
                                                    type="radio"
                                                    name="attendance_statuses[{{ $student['nim'] }}]"
                                                    value="{{ $status }}"
                                                    data-attendance-choice="{{ $status }}"
                                                    @checked(old("attendance_statuses.{$student['nim']}", $student['attendance_status']) === $status)
                                                    required
                                                    aria-label="{{ $status }} untuk {{ $student['name'] }}"
                                                    class="h-4 w-4 border-slate-300 text-blue-700 focus:ring-blue-600"
                                                >
                                            </label>
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 px-5 py-4">
                    <p class="text-xs text-slate-500">Perubahan akan langsung tersinkron ke Beranda dan detail kelas Mahasiswa.</p>
                    <button type="submit" class="rounded-md bg-blue-700 px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-blue-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-700">
                        Simpan Presensi
                    </button>
                </div>
            </form>
        @endif
    </section>
</div>

<script>
    document.querySelector('[data-mark-all-present]')?.addEventListener('click', () => {
        document.querySelectorAll('#attendance-register input[data-attendance-choice="Hadir"]').forEach((input) => {
            input.checked = true;
        });
    });
</script>
@endsection
