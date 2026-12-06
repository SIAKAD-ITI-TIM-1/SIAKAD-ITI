@extends('layouts.app')

@section('title', 'Beranda Dosen PA - SIA ITI')

@section('content')
<div class="mx-auto max-w-6xl px-4 py-6 text-slate-800">
    <nav class="mb-1 text-xs text-slate-500" aria-label="Breadcrumb">
        <span>Beranda</span>
    </nav>

    <header class="mb-6">
        <h1 class="text-2xl font-bold text-slate-900">Beranda</h1>
        <p class="mt-1 text-sm text-slate-600">Dr. Rina Kartika, M.Kom. · Dosen PA · Periode 20261</p>
    </header>

    <div class="mb-6 rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-900">
        Ringkasan aktivitas perwalian untuk periode akademik 20261.
        <span class="block text-xs text-blue-800">Data pada halaman ini masih berupa contoh.</span>
    </div>

    <section class="mb-7 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3" aria-label="Ringkasan Dosen PA">
        <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-slate-500">KRS menunggu persetujuan</p>
            <p class="mt-2 text-3xl font-bold text-slate-900">{{ count($pendingKrs) }}</p>
            <p class="mt-1 text-xs text-amber-700">Perlu ditinjau</p>
        </article>
        <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-slate-500">Mahasiswa bimbingan</p>
            <p class="mt-2 text-3xl font-bold text-slate-900">24</p>
            <p class="mt-1 text-xs text-slate-500">Pada periode akademik aktif</p>
        </article>
        <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-slate-500">KRS disetujui</p>
            <p class="mt-2 text-3xl font-bold text-slate-900">18</p>
            <p class="mt-1 text-xs text-emerald-700">Periode 20261</p>
        </article>
    </section>

    <div class="grid grid-cols-1 items-start gap-5 xl:grid-cols-3">
        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm xl:col-span-2" aria-labelledby="pending-krs-heading">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-5 py-4">
                <div>
                    <h2 id="pending-krs-heading" class="text-base font-bold text-slate-900">Pengajuan KRS terbaru</h2>
                    <p class="mt-1 text-xs text-slate-500">Pengajuan mahasiswa yang menunggu tinjauan Dosen PA</p>
                </div>
                <span class="rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-800">{{ count($pendingKrs) }} menunggu</span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[620px] text-left text-sm">
                    <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th scope="col" class="px-5 py-3">Mahasiswa</th>
                            <th scope="col" class="px-5 py-3">Beban SKS</th>
                            <th scope="col" class="px-5 py-3">Diajukan</th>
                            <th scope="col" class="px-5 py-3">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($pendingKrs as $submission)
                            <tr>
                                <td class="px-5 py-3">
                                    <span class="block font-semibold text-slate-900">{{ $submission['name'] }}</span>
                                    <span class="text-xs text-slate-500">{{ $submission['nim'] }}</span>
                                </td>
                                <td class="px-5 py-3 text-slate-700">{{ $submission['credits'] }} SKS</td>
                                <td class="px-5 py-3 text-slate-600">{{ $submission['submitted_at'] }}</td>
                                <td class="px-5 py-3">
                                    <span class="rounded-full bg-amber-50 px-2.5 py-1 text-xs font-medium text-amber-800">Menunggu</span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <section class="rounded-xl border border-slate-200 bg-white shadow-sm" aria-labelledby="advisees-heading">
            <div class="border-b border-slate-200 px-5 py-4">
                <h2 id="advisees-heading" class="text-base font-bold text-slate-900">Mahasiswa bimbingan</h2>
                <p class="mt-1 text-xs text-slate-500">Ringkasan mahasiswa perwalian</p>
            </div>
            <ul class="divide-y divide-slate-100">
                @foreach($advisees as $advisee)
                    <li class="px-5 py-3">
                        <span class="block text-sm font-semibold text-slate-900">{{ $advisee['name'] }}</span>
                        <span class="mt-1 block text-xs text-slate-500">
                            {{ $advisee['nim'] }} · Semester {{ $advisee['semester'] }} · IPK {{ $advisee['gpa'] }}
                        </span>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>
</div>
@endsection
