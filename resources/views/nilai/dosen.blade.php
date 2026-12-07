@extends('layouts.app')

@section('title', 'Kelola Nilai - SIA ITI')

@section('content')
<div class="mx-auto max-w-6xl px-4 py-6 text-slate-800">
    <nav class="mb-1 text-xs text-slate-500" aria-label="Breadcrumb">
        <a href="{{ route('dashboard') }}" class="hover:text-blue-700">Beranda</a>
        <span aria-hidden="true"> / </span>
        <span>Nilai</span>
    </nav>

    <header class="mb-5">
        <h1 class="text-2xl font-bold text-slate-900">Kelola Nilai Mahasiswa</h1>
        <p class="mt-1 text-sm text-slate-600">Periode 20261 · Nilai tugas, UTS, UAS, dan nilai akhir tersimpan pada sesi ini.</p>
    </header>

    @if(session('success'))
        <div class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">
            {{ session('success') }}
        </div>
    @endif

    <section class="mb-6 rounded-xl border border-slate-200 bg-white p-5 shadow-sm" aria-labelledby="session-task-grades-heading">
        <div class="mb-4">
            <h2 id="session-task-grades-heading" class="text-lg font-bold text-slate-900">Nilai tugas per sesi</h2>
            <p class="mt-1 text-sm text-slate-600">Masukkan nilai 0–100 untuk sesi 1–16. Nilai tersimpan untuk Mahasiswa dan tampil pada kartu sesi.</p>
        </div>

        <div class="grid grid-cols-1 gap-4 xl:grid-cols-2">
            @foreach($gradebook as $record)
                <article class="rounded-lg border border-slate-200 p-4">
                    <p class="text-sm font-bold text-slate-900">{{ $record['student_name'] }} <span class="font-mono text-xs font-medium text-slate-500">· {{ $record['student_nim'] }}</span></p>
                    <p class="mt-1 text-xs font-semibold text-blue-700">{{ $record['course_code'] }} · {{ $record['course_name'] }}</p>

                    <div class="mt-3 flex flex-wrap gap-2" aria-label="Nilai tugas yang sudah diinput">
                        @forelse($record['scored_sessions'] as $sessionNumber => $score)
                            <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-800">
                                Sesi {{ $sessionNumber }} · {{ number_format($score, 2, ',', '.') }}
                            </span>
                        @empty
                            <span class="text-xs text-slate-500">Belum ada nilai tugas yang diinput.</span>
                        @endforelse
                    </div>

                    <form method="POST" action="{{ route('nilai.session-task.update', [
                        'studentNim' => $record['student_nim'],
                        'courseCode' => $record['course_code'],
                    ]) }}" class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                        @csrf
                        @method('PUT')
                        <div class="flex flex-col gap-1">
                            <label for="task-session-{{ $record['student_nim'] }}-{{ $record['course_code'] }}" class="text-xs font-semibold text-slate-700">Sesi</label>
                            <select id="task-session-{{ $record['student_nim'] }}-{{ $record['course_code'] }}" name="session_number" required class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-100">
                                @foreach($sessionNumbers as $sessionNumber)
                                    <option value="{{ $sessionNumber }}" @selected((int) old('session_number') === $sessionNumber)>Sesi ke {{ $sessionNumber }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="flex flex-col gap-1">
                            <label for="task-score-{{ $record['student_nim'] }}-{{ $record['course_code'] }}" class="text-xs font-semibold text-slate-700">Nilai (0–100)</label>
                            <input id="task-score-{{ $record['student_nim'] }}-{{ $record['course_code'] }}" name="score" type="number" min="0" max="100" step="0.01" value="{{ old('score') }}" required class="rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-100">
                        </div>
                        <button type="submit" class="rounded-md bg-blue-700 px-3 py-2 text-xs font-semibold text-white hover:bg-blue-800">Simpan nilai</button>
                        @error('session_number')
                            <span class="text-xs text-red-700 sm:col-span-3">{{ $message }}</span>
                        @enderror
                        @error('score')
                            <span class="text-xs text-red-700 sm:col-span-3">{{ $message }}</span>
                        @enderror
                    </form>
                </article>
            @endforeach
        </div>
    </section>

    <section class="mb-6 rounded-xl border border-slate-200 bg-white p-5 shadow-sm" aria-labelledby="exam-grades-heading">
        <div class="mb-4">
            <h2 id="exam-grades-heading" class="text-lg font-bold text-slate-900">Nilai UTS dan UAS per mata kuliah</h2>
            <p class="mt-1 text-sm text-slate-600">Masukkan nilai 0–100. Nilai UTS/UAS tampil terpisah di halaman Nilai dan Transkrip Mahasiswa.</p>
        </div>

        <div class="grid grid-cols-1 gap-4 xl:grid-cols-2">
            @foreach($gradebook as $record)
                <article class="rounded-lg border border-slate-200 p-4">
                    <p class="text-sm font-bold text-slate-900">{{ $record['student_name'] }} <span class="font-mono text-xs font-medium text-slate-500">· {{ $record['student_nim'] }}</span></p>
                    <p class="mt-1 text-xs font-semibold text-blue-700">{{ $record['course_code'] }} · {{ $record['course_name'] }}</p>
                    <p class="mt-3 text-xs text-slate-600">
                        Tersimpan:
                        UTS {{ $record['exam_scores']['uts'] !== null ? number_format($record['exam_scores']['uts'], 2, ',', '.') : 'Belum diinput' }}
                        · UAS {{ $record['exam_scores']['uas'] !== null ? number_format($record['exam_scores']['uas'], 2, ',', '.') : 'Belum diinput' }}
                    </p>

                    <form method="POST" action="{{ route('nilai.exams.update', [
                        'studentNim' => $record['student_nim'],
                        'courseCode' => $record['course_code'],
                    ]) }}" class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                        @csrf
                        @method('PUT')
                        <div class="flex flex-col gap-1">
                            <label for="uts-score-{{ $record['student_nim'] }}-{{ $record['course_code'] }}" class="text-xs font-semibold text-slate-700">Nilai UTS (0–100)</label>
                            <input id="uts-score-{{ $record['student_nim'] }}-{{ $record['course_code'] }}" name="uts_score" type="number" min="0" max="100" step="0.01" value="{{ old('uts_score', $record['exam_scores']['uts']) }}" required class="rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-100">
                            @error('uts_score')
                                <span class="text-xs text-red-700">{{ $message }}</span>
                            @enderror
                        </div>
                        <div class="flex flex-col gap-1">
                            <label for="uas-score-{{ $record['student_nim'] }}-{{ $record['course_code'] }}" class="text-xs font-semibold text-slate-700">Nilai UAS (0–100)</label>
                            <input id="uas-score-{{ $record['student_nim'] }}-{{ $record['course_code'] }}" name="uas_score" type="number" min="0" max="100" step="0.01" value="{{ old('uas_score', $record['exam_scores']['uas']) }}" required class="rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-100">
                            @error('uas_score')
                                <span class="text-xs text-red-700">{{ $message }}</span>
                            @enderror
                        </div>
                        <button type="submit" class="justify-self-start rounded-md bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800 sm:col-span-2">Simpan nilai UTS dan UAS</button>
                    </form>
                </article>
            @endforeach
        </div>
    </section>

    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm" aria-labelledby="gradebook-heading">
        <div class="border-b border-slate-200 px-5 py-4">
            <h2 id="gradebook-heading" class="text-base font-bold text-slate-900">Daftar nilai</h2>
            <p class="mt-1 text-xs text-slate-500">Pilih nilai huruf untuk menyimpan atau memperbarui nilai mahasiswa.</p>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[760px] text-left text-sm">
                <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th scope="col" class="px-5 py-3">NIM</th>
                        <th scope="col" class="px-5 py-3">Mahasiswa</th>
                        <th scope="col" class="px-5 py-3">Mata kuliah</th>
                        <th scope="col" class="px-5 py-3">SKS</th>
                        <th scope="col" class="px-5 py-3">Nilai</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($gradebook as $record)
                        <tr>
                            <td class="whitespace-nowrap px-5 py-3 font-mono text-xs text-slate-600">{{ $record['student_nim'] }}</td>
                            <td class="px-5 py-3 font-medium text-slate-900">{{ $record['student_name'] }}</td>
                            <td class="px-5 py-3">
                                <span class="font-semibold text-blue-700">{{ $record['course_code'] }}</span>
                                <span class="block text-xs text-slate-600">{{ $record['course_name'] }}</span>
                            </td>
                            <td class="px-5 py-3 text-slate-700">{{ $record['sks'] }}</td>
                            <td class="px-5 py-3">
                                <form
                                    method="POST"
                                    action="{{ route('nilai.update', ['studentNim' => $record['student_nim'], 'courseCode' => $record['course_code']]) }}"
                                    class="flex items-center gap-2"
                                >
                                    @csrf
                                    @method('PUT')
                                    <label class="sr-only" for="grade-{{ $record['student_nim'] }}-{{ $record['course_code'] }}">
                                        Nilai {{ $record['student_name'] }} untuk {{ $record['course_code'] }}
                                    </label>
                                    <select
                                        id="grade-{{ $record['student_nim'] }}-{{ $record['course_code'] }}"
                                        name="grade"
                                        required
                                        class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                    >
                                        <option value="" disabled @selected($record['grade'] === null)>Pilih nilai</option>
                                        @foreach($gradeOptions as $gradeOption)
                                            <option value="{{ $gradeOption }}" @selected($record['grade'] === $gradeOption)>{{ $gradeOption }}</option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="rounded-md bg-blue-700 px-3 py-2 text-xs font-semibold text-white hover:bg-blue-800">
                                        Simpan
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-5 py-8 text-center text-sm text-slate-500">Belum ada data nilai pada periode ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
