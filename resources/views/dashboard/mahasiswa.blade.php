@extends('layouts.app')

@section('title', $dashboard['title'])

@section('content')
@php
    $name = $user['name'] ?? 'Pengguna SIA';
    $nim = $user['nim'] ?? '-';
    $program = $user['program'] ?? $user['prodi'] ?? 'Teknik Informatika';
@endphp

<div class="mx-auto max-w-7xl px-4 py-6 text-slate-800 sm:px-6 lg:px-8">
    <nav class="mb-1 text-xs text-slate-500" aria-label="Breadcrumb">
        <span>Beranda</span>
    </nav>

    <header class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">{{ $dashboard['title'] }}</h1>
            <p class="mt-1 text-sm text-slate-600">{{ $name }} · NIM {{ $nim }} · {{ $program }}</p>
            <p class="mt-1 text-sm text-slate-500">{{ $dashboard['description'] }}</p>
        </div>
        <span class="rounded-full border border-blue-100 bg-blue-50 px-3 py-1.5 text-xs font-semibold text-blue-800">
            Periode {{ $periodCode }} · {{ $academicYear }}
        </span>
    </header>

    <div class="mt-6 grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,2fr)_minmax(18rem,1fr)]">
        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm" aria-labelledby="student-classes-heading">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-1.5 py-3">
                <div>
                    <h2 id="student-classes-heading" class="text-xs font-bold text-slate-900">Kelas periode {{ $periodCode }}</h2>
                    <p class="mt-0.5 text-[10px] text-slate-500">{{ count($classes) }} kelas · {{ $semesterCredits }} SKS · {{ count($classes) > 0 ? 'KRS disetujui Dr. Rina Kartika, M.Kom. (Dosen PA)' : 'Data KRS belum tersedia' }}</p>
                </div>
                <a href="{{ route('jadwal.index', ['view' => 'daftar', 'periode' => $periodCode]) }}" class="text-[10px] font-semibold text-blue-700 hover:text-blue-900">
                    Lihat jadwal <span aria-hidden="true">→</span>
                </a>
            </div>

            <div class="grid grid-cols-1 gap-3 p-1.5 sm:grid-cols-2">
                @forelse($classes as $class)
                    <article class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                        <a href="{{ route('course-sessions.index', ['courseCode' => $class['code'], 'periode' => $periodCode]) }}" class="block p-2.5 text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600" style="background-color: {{ $class['color'] }}" aria-label="Lihat sesi {{ $class['name'] }}">
                            <h3 class="text-sm font-bold leading-5 text-white">{{ $class['name'] }}</h3>
                            <p class="mt-0.5 text-[11px] font-medium leading-4">{{ $class['day_label'] }}, {{ $class['time'] }}</p>
                            <p class="text-[10px] leading-4 text-white/90">{{ $class['room'] }}</p>
                        </a>
                        <div class="flex items-center justify-between gap-2 px-2.5 py-2">
                            <div class="flex min-w-0 items-center gap-1.5">
                                <svg class="h-3 w-3 shrink-0 text-slate-500" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true">
                                    <path d="M4 3.5h12v13H4zM7 16.5v-4h6v4M7 7h.01M10 7h.01M13 7h.01" stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                                <p class="truncate text-[10px] leading-4 text-slate-700">{{ $class['lecturer'] }}</p>
                            </div>
                            <span class="shrink-0 text-[10px] leading-4 text-slate-500">
                                Hadir {{ $class['attendance']['present'] }}/{{ $class['attendance']['total'] }}
                            </span>
                        </div>
                        <div class="h-1 bg-slate-200" role="progressbar" aria-label="Kehadiran {{ $class['name'] }}" aria-valuemin="0" aria-valuemax="{{ $class['attendance']['total'] }}" aria-valuenow="{{ $class['attendance']['present'] }}">
                            <div class="h-full bg-emerald-700" style="width: {{ $class['attendance']['present'] / $class['attendance']['total'] * 100 }}%"></div>
                        </div>
                    </article>
                @empty
                    <p class="rounded-lg border border-dashed border-slate-300 p-5 text-sm text-slate-500 sm:col-span-2">
                        Belum ada kelas pada periode ini.
                    </p>
                @endforelse
            </div>
        </section>

        <aside class="grid gap-5">
            <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm" aria-labelledby="weekly-schedule-heading">
                <div class="px-4 pt-4">
                    <div class="flex items-center justify-between gap-3">
                        <h2 id="weekly-schedule-heading" class="text-sm font-bold text-slate-900">Jadwal pekan ini</h2>
                        <p class="text-right text-xs font-medium text-slate-600">{{ $selectedDay['date_label'] }}</p>
                    </div>
                    <div class="mt-4 grid grid-cols-7 gap-1 border-b border-slate-200 pb-3">
                        @foreach($weekDays as $day)
                            <a href="{{ route('dashboard', ['periode' => $periodCode, 'day' => $day['key']]) }}" class="flex flex-col items-center rounded-md px-1 py-1 text-center text-slate-700 hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600" @if($day['is_active']) aria-current="date" @endif aria-label="{{ $day['name'] }} {{ $day['date'] }}{{ $day['has_classes'] ? ', ada jadwal' : ', tidak ada jadwal' }}">
                                <span class="block text-[11px] font-medium {{ $day['is_active'] ? 'text-blue-900' : 'text-slate-500' }}">{{ $day['label'] }}</span>
                                <span class="mt-1 flex h-7 w-7 items-center justify-center rounded-full text-sm font-bold {{ $day['is_active'] ? 'bg-blue-900 text-white' : 'text-slate-800' }}">{{ $day['date'] }}</span>
                                <span class="mt-1 block h-1.5 w-1.5 rounded-full {{ $day['has_classes'] ? 'bg-blue-900' : 'bg-transparent' }}" aria-hidden="true"></span>
                            </a>
                        @endforeach
                    </div>
                </div>
                <ul class="divide-y divide-slate-100 px-4" data-selected-day="{{ $selectedDay['key'] }}">
                    @forelse($selectedDay['classes'] as $class)
                        <li class="flex items-center gap-3 py-3">
                            <a href="{{ route('jadwal.index', ['view' => 'daftar', 'periode' => $periodCode]) }}" class="flex min-w-0 flex-1 items-center gap-3 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600" aria-label="Lihat jadwal {{ $class['name'] }}">
                                <span class="h-10 w-1 shrink-0 rounded-full" style="background-color: {{ $class['color'] }}"></span>
                                <span class="min-w-0">
                                    <span class="block truncate text-sm font-medium text-slate-900">{{ $class['name'] }}</span>
                                    <span class="mt-1 block text-xs font-semibold text-slate-700">{{ $class['time'] }} · {{ $class['room'] }}</span>
                                </span>
                            </a>
                            <a href="{{ route('materi-tugas.index', ['jenis' => 'tugas', 'mata_kuliah' => $class['code'], 'periode' => $periodCode]) }}" class="shrink-0 rounded-md px-2 py-1 text-xs font-semibold text-blue-700 hover:bg-blue-50 hover:text-blue-900">
                                Tugas
                            </a>
                        </li>
                    @empty
                        <li class="py-4 text-sm text-slate-500">Belum ada jadwal</li>
                    @endforelse
                </ul>
            </section>

            <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm" aria-labelledby="student-tasks-heading">
                <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
                    <div>
                        <h2 id="student-tasks-heading" class="text-base font-bold text-slate-900">Perlu dikerjakan</h2>
                        <p class="mt-1 text-xs text-slate-500">Tugas dan tenggat pengumpulan</p>
                    </div>
                    <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-bold text-slate-700">{{ count($tasks) }}</span>
                </div>
                <ul class="divide-y divide-slate-100 px-5">
                    @forelse($tasks as $task)
                        <li class="flex gap-3 py-3">
                            <span class="mt-1 h-8 w-1 shrink-0 rounded-full" style="background-color: {{ $task['color'] }}"></span>
                            <div class="min-w-0">
                                <p class="text-xs font-semibold text-slate-500">{{ $task['course'] }}</p>
                                <a href="{{ route('materi-tugas.index', ['jenis' => 'tugas', 'mata_kuliah' => $task['course_code'], 'periode' => $periodCode]) }}" class="mt-1 block text-sm font-semibold text-slate-900 hover:text-blue-700">{{ $task['title'] }}</a>
                                <p class="mt-1 text-xs text-amber-700">Tenggat {{ $task['deadline'] }}</p>
                            </div>
                        </li>
                    @empty
                        <li class="py-4 text-sm text-slate-500">Tidak ada tugas yang perlu dikerjakan.</li>
                    @endforelse
                </ul>
                <div class="border-t border-slate-100 px-5 py-3">
                    <a href="{{ route('materi-tugas.index', ['jenis' => 'tugas', 'periode' => $periodCode]) }}" class="text-xs font-semibold text-blue-700 hover:text-blue-900">
                        Lihat semua tugas <span aria-hidden="true">→</span>
                    </a>
                </div>
            </section>
        </aside>
    </div>

    <footer class="mt-6 flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 py-4 text-xs text-slate-500">
        <span>SIA ITI · Institut Teknologi Indonesia</span>
        <span>Beranda Mahasiswa · Data contoh</span>
    </footer>
</div>
@endsection
