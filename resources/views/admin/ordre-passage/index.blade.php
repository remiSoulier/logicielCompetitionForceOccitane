<x-admin-layout>
    <x-slot name="title">Ordre de passage</x-slot>

    <h1 class="font-display text-2xl font-bold mb-2">Ordre de passage — {{ $competition->nom }}</h1>
    <p class="text-sm text-gray-500 mb-6">Glissez-déposez pour réordonner, ou utilisez les flèches. Les forfaits sont exclus.</p>

    <div class="bg-white rounded-lg shadow overflow-hidden">
        <table class="w-full text-sm">
            <thead class="bg-force-charcoal text-white font-display uppercase text-xs">
                <tr>
                    <th class="px-3 py-3 text-left w-12">#</th>
                    <th class="px-3 py-3 text-left">Athlète</th>
                    <th class="px-3 py-3 text-left">Poids</th>
                    <th class="px-3 py-3 text-left">Catégorie</th>
                    <th class="px-3 py-3 text-left">Âge</th>
                    <th class="px-3 py-3 text-left">Charge</th>
                    <th class="px-3 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody id="ordre-passage-body" class="divide-y divide-gray-100">
                @foreach ($athletes as $index => $athlete)
                    <tr draggable="true" data-id="{{ $athlete->id }}" class="cursor-move bg-white">
                        <td class="px-3 py-3 font-display font-bold">{{ $index + 1 }}</td>
                        <td class="px-3 py-3 font-medium">{{ $athlete->nomComplet() }}</td>
                        <td class="px-3 py-3">{{ $athlete->poids }} kg</td>
                        <td class="px-3 py-3">{{ $athlete->competitionCategory?->weightCategory?->displayName() ?? '—' }}</td>
                        <td class="px-3 py-3">{{ $athlete->competitionCategory?->ageCategory?->nom ?? '—' }}</td>
                        <td class="px-3 py-3">{{ $athlete->competitionCategory ? $athlete->competitionCategory->chargeFormatted().' kg' : '—' }}</td>
                        <td class="px-3 py-3 text-right space-x-2">
                            <form action="{{ route('admin.ordre-passage.up', $athlete) }}" method="POST" class="inline">
                                @csrf
                                <button class="px-2 py-1 rounded bg-gray-100 hover:bg-gray-200">↑</button>
                            </form>
                            <form action="{{ route('admin.ordre-passage.down', $athlete) }}" method="POST" class="inline">
                                @csrf
                                <button class="px-2 py-1 rounded bg-gray-100 hover:bg-gray-200">↓</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <script>
        (function () {
            const body = document.getElementById('ordre-passage-body');
            let dragged = null;

            body.addEventListener('dragstart', (e) => {
                dragged = e.target.closest('tr');
                e.dataTransfer.effectAllowed = 'move';
            });

            body.addEventListener('dragover', (e) => {
                e.preventDefault();
                const target = e.target.closest('tr');
                if (!target || target === dragged) return;
                const rect = target.getBoundingClientRect();
                const before = (e.clientY - rect.top) / rect.height < 0.5;
                body.insertBefore(dragged, before ? target : target.nextSibling);
            });

            body.addEventListener('drop', (e) => {
                e.preventDefault();
                persist();
            });

            function persist() {
                const ids = Array.from(body.querySelectorAll('tr')).map((tr) => tr.dataset.id);

                fetch('{{ route('admin.ordre-passage.reorder') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({athlete_ids: ids}),
                }).then(() => window.location.reload());
            }
        })();
    </script>
</x-admin-layout>
