<section class="mb-6 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm" aria-labelledby="exam-scores-heading">
    <div class="border-b border-slate-200 px-5 py-4">
        <h2 id="exam-scores-heading" class="text-base font-bold text-slate-900">Nilai UTS dan UAS · Periode 20261</h2>
        <p class="mt-1 text-xs text-slate-500">Nilai ditampilkan terpisah dari sesi tugas dan belum dihitung ke IPK sebelum nilai akhir ditetapkan.</p>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full min-w-[520px] text-left text-sm">
            <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500">
                <tr>
                    <th scope="col" class="px-5 py-3">Mata kuliah</th>
                    <th scope="col" class="px-5 py-3">UTS</th>
                    <th scope="col" class="px-5 py-3">UAS</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($examScores as $examScore)
                    <tr>
                        <th scope="row" class="px-5 py-3 font-medium text-slate-900">
                            <span class="block text-xs font-semibold text-blue-700">{{ $examScore['course_code'] }}</span>
                            <span class="mt-0.5 block">{{ $examScore['course_name'] }}</span>
                        </th>
                        <td class="px-5 py-3 text-slate-700">
                            {{ $examScore['uts'] !== null ? number_format($examScore['uts'], 2, ',', '.') : 'Belum diinput' }}
                        </td>
                        <td class="px-5 py-3 text-slate-700">
                            {{ $examScore['uas'] !== null ? number_format($examScore['uas'], 2, ',', '.') : 'Belum diinput' }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="px-5 py-6 text-center text-sm text-slate-500">Belum ada data nilai UTS dan UAS untuk mata kuliah Anda.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
