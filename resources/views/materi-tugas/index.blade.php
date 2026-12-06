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

    <div class="mb-5 rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-900">
        Ini data contoh untuk tampilan. Lampiran materi dan pengumpulan tugas online belum terhubung.
    </div>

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
