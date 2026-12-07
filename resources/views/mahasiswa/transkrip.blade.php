@extends('layouts.app')

@section('title', 'Transkrip Nilai')

@section('content')
@php
    $studentName = $student['name'] ?? 'Mahasiswa';
    $studentNumber = $student['nim'] ?? '-';
    $program = $student['program'] ?? $student['prodi'] ?? 'Teknik Informatika';
@endphp

<div class="mx-auto max-w-6xl px-4 py-6 text-slate-800">
    <nav class="mb-1 text-xs text-slate-500" aria-label="Breadcrumb">
        <a href="{{ route('dashboard') }}" class="hover:text-blue-700">Beranda</a>
        <span aria-hidden="true">/</span>
        <span>Transkrip Nilai</span>
    </nav>

    <header class="mb-6">
        <h1 class="text-2xl font-bold text-slate-900">Transkrip Nilai</h1>
        <p class="mt-1 text-sm text-slate-600">
            {{ $studentName }} · NIM {{ $studentNumber }} · {{ $program }}
        </p>
    </header>

    <section class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3" aria-label="Ringkasan akademik">
        <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="text-sm font-medium text-slate-500">IPK</h2>
            <p class="mt-2 text-3xl font-bold text-slate-900">{{ $ipk }}</p>
            <p class="mt-1 text-xs text-slate-500">Berdasarkan nilai final</p>
        </article>

        <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="text-sm font-medium text-slate-500">Total SKS Lulus</h2>
            <p class="mt-2 text-3xl font-bold text-slate-900">{{ $totalSksLulus }}</p>
            <p class="mt-1 text-xs text-slate-500">SKS dari seluruh mata kuliah lulus</p>
        </article>

        <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="text-sm font-medium text-slate-500">Beban SKS Semester Ini</h2>
            <p class="mt-2 text-3xl font-bold text-slate-900">{{ $bebanSksSemesterIni }}</p>
            <p class="mt-1 text-xs text-slate-500">Semester aktif 20261</p>
        </article>
    </section>

    @include('partials.exam-scores')

    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm" aria-labelledby="transcript-details-heading">
        <div class="border-b border-slate-200 px-5 py-4">
            <h2 id="transcript-details-heading" class="text-base font-bold text-slate-900">Rincian Nilai per Semester</h2>
            <p class="mt-1 text-xs text-slate-500">Nilai final dari semester sebelumnya dan nilai yang diperbarui Dosen pada sesi ini.</p>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[640px] text-left text-sm">
                <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th scope="col" class="px-5 py-3">Kode MK</th>
                        <th scope="col" class="px-5 py-3">Nama MK</th>
                        <th scope="col" class="px-5 py-3">SKS</th>
                        <th scope="col" class="px-5 py-3">Nilai Huruf</th>
                        <th scope="col" class="px-5 py-3">Bobot</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($semesterGroups as $group)
                        <tr class="bg-slate-50">
                            <th scope="rowgroup" colspan="3" class="px-5 py-3 text-left font-semibold text-slate-800">
                                {{ $group['heading'] }}
                            </th>
                            <td colspan="2" class="px-5 py-3 text-right text-xs font-medium text-slate-600">
                                {{ $group['summary'] }}
                            </td>
                        </tr>
                        @foreach($group['rows'] as $course)
                            <tr>
                                <td class="whitespace-nowrap px-5 py-3 font-mono text-xs text-slate-600">{{ $course['code'] }}</td>
                                <td class="px-5 py-3 font-medium text-slate-900">{{ $course['name'] }}</td>
                                <td class="px-5 py-3 text-slate-700">{{ $course['sks'] }}</td>
                                <td class="px-5 py-3 font-semibold text-slate-900">{{ $course['grade'] }}</td>
                                <td class="px-5 py-3 text-slate-700">{{ $course['weight'] }}</td>
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
