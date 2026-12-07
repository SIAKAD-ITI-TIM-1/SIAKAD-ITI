@extends('layouts.app')

@section('title', $dashboard['title'])

@section('content')
@php
    $name = $user['name'] ?? 'Pengguna SIA';
@endphp

<div class="mx-auto max-w-7xl px-4 py-6 text-slate-800 sm:px-6 lg:px-8">
    <nav class="mb-1 text-xs text-slate-500" aria-label="Breadcrumb">
        <span>Beranda</span>
    </nav>

    <header class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">{{ $dashboard['title'] }}</h1>
            <p class="mt-1 text-sm text-slate-600">{{ $name }} · {{ $roleLabel }}</p>
            <p class="mt-1 text-sm text-slate-500">{{ $dashboard['description'] }}</p>
        </div>
        <span class="rounded-full border border-blue-100 bg-blue-50 px-3 py-1.5 text-xs font-semibold text-blue-800">
            {{ $dashboard['period'] }}
        </span>
    </header>

    <nav class="mt-6 flex gap-1 overflow-x-auto border-b border-slate-200" aria-label="Navigasi modul">
        @foreach($modules as $module)
            <a
                href="{{ route($module['route']) }}"
                class="{{ request()->routeIs($module['active']) ? 'border-blue-700 text-blue-700' : 'border-transparent text-slate-500 hover:border-slate-300 hover:text-slate-800' }} -mb-px shrink-0 border-b-2 px-3 py-3 text-sm font-semibold"
                @if(request()->routeIs($module['active'])) aria-current="page" @endif
            >
                {{ $module['label'] }}
            </a>
        @endforeach
    </nav>

    <section class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Ringkasan">
        @foreach($dashboard['metrics'] as $metric)
            <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="text-sm font-medium text-slate-500">{{ $metric['label'] }}</h2>
                <p class="mt-2 text-2xl font-bold text-slate-900">{{ $metric['value'] }}</p>
                <p class="mt-1 text-xs text-slate-500">{{ $metric['detail'] }}</p>
            </article>
        @endforeach
    </section>

    <div class="mt-6 grid grid-cols-1 items-start gap-5 lg:grid-cols-3">
        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm lg:col-span-2" aria-labelledby="recent-activity-heading">
            <div class="border-b border-slate-200 px-5 py-4">
                <h2 id="recent-activity-heading" class="text-base font-bold text-slate-900">{{ $dashboard['activity_heading'] }}</h2>
                <p class="mt-1 text-xs text-slate-500">Pembaruan aktivitas {{ $roleLabel }} pada sistem.</p>
            </div>
            <ul class="divide-y divide-slate-100">
                @foreach($dashboard['activities'] as $activity)
                    <li class="flex flex-wrap items-center justify-between gap-2 px-5 py-4">
                        <span class="text-sm font-medium text-slate-800">{{ $activity['title'] }}</span>
                        <time class="text-xs text-slate-500">{{ $activity['time'] }}</time>
                    </li>
                @endforeach
            </ul>
        </section>

        <aside class="rounded-xl border border-slate-200 bg-white shadow-sm" aria-labelledby="master-data-heading">
            <div class="border-b border-slate-200 px-5 py-4">
                <h2 id="master-data-heading" class="text-base font-bold text-slate-900">{{ $dashboard['shortcuts_heading'] }}</h2>
                <p class="mt-1 text-xs text-slate-500">Pintasan modul untuk {{ $roleLabel }}.</p>
            </div>
            <div class="grid gap-2 p-3">
                @foreach($dashboard['shortcuts'] as $shortcut)
                    <a
                        href="{{ route($shortcut['route']) }}"
                        class="rounded-lg p-3 transition hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-700"
                    >
                        <span class="block text-sm font-semibold text-slate-800">{{ $shortcut['label'] }} <span aria-hidden="true">→</span></span>
                        <span class="mt-1 block text-xs text-slate-500">{{ $shortcut['description'] }}</span>
                    </a>
                @endforeach
            </div>
        </aside>
    </div>

    <footer class="mt-6 flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 py-4 text-xs text-slate-500">
        <span>SIA ITI · Institut Teknologi Indonesia</span>
        <span>Ringkasan {{ $roleLabel }} · Data contoh</span>
    </footer>
</div>
@endsection
