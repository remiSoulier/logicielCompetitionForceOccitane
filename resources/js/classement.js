import './bootstrap';

const root = document.getElementById('classement-root');
const groupsEl = document.getElementById('classement-groups');
const emptyEl = document.getElementById('classement-empty');
const filterWeight = document.getElementById('filter-weight');
const filterAge = document.getElementById('filter-age');
const filterCharge = document.getElementById('filter-charge');

if (root && groupsEl && filterWeight && filterAge && filterCharge) {
    const competitionId = root.dataset.competitionId;
    const rankingUrl = root.dataset.rankingUrl;

    const statutLabels = { a_venir: 'À venir', en_cours: 'En cours', termine: 'Terminé', forfait: 'Forfait' };

    const currentFilters = () => {
        const params = new URLSearchParams();
        if (filterWeight.value) params.set('weight_category_id', filterWeight.value);
        if (filterAge.value) params.set('age_category_id', filterAge.value);
        if (filterCharge.value) params.set('charge', filterCharge.value);
        return params;
    };

    const populateChargeOptions = (groups) => {
        const charges = [...new Set(groups.map((g) => g.competition_category.charge).filter((c) => c !== null))].sort((a, b) => a - b);
        const current = filterCharge.value;
        filterCharge.innerHTML = '<option value="">Toutes</option>' + charges.map((c) => `<option value="${c}">${c} kg</option>`).join('');
        filterCharge.value = current;
    };

    const escapeHtml = (value) => String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');

    // Rang dans un carré : rouge pour le podium, noir ensuite (pas de médailles, cf. charte).
    const rankBadge = (rank) => {
        if (rank === null || rank === undefined) return '<span class="text-gray-300 font-bold">—</span>';
        return `<span class="fo-rank ${rank <= 3 ? 'fo-rank-podium' : ''} text-lg">${rank}</span>`;
    };

    // Prénom puis NOM ; le rouge est réservé aux athlètes classés.
    const athleteName = (entry) => `<span class="font-semibold">${escapeHtml(entry.prenom)}</span>
        <span class="font-display text-lg fo-skew ${entry.rank === null ? '' : 'text-force-red'}">${escapeHtml(entry.nom)}</span>`;

    const renderGroup = (group) => {
        const rows = group.athletes.map((entry) => `
            <tr class="border-t border-gray-100 ${entry.rank === null ? 'text-gray-400' : ''}">
                <td class="pl-4 pr-2 py-2.5 w-16">${rankBadge(entry.rank)}</td>
                <td class="px-3 py-2.5">${athleteName(entry)}</td>
                <td class="px-3 py-2.5 text-gray-500 hidden sm:table-cell">${entry.club ? escapeHtml(entry.club) : '—'}</td>
                <td class="px-3 py-2.5 text-right font-display text-2xl">${entry.statut === 'a_venir' || entry.statut === 'forfait' ? '<span class="text-gray-300">—</span>' : entry.repetitions}</td>
                <td class="pl-3 pr-4 py-2.5 text-right text-[11px] font-bold uppercase tracking-[.12em] ${entry.statut === 'en_cours' ? 'text-force-red' : 'text-gray-400'}">${escapeHtml(statutLabels[entry.statut] ?? entry.statut)}</td>
            </tr>
        `).join('');

        return `
            <section class="bg-white shadow-sm overflow-hidden">
                <div class="bg-force-charcoal text-white pl-4 flex items-stretch justify-between gap-4">
                    <h2 class="font-display text-xl py-3">${escapeHtml(group.competition_category.titre ?? group.competition_category.label)}</h2>
                    ${group.competition_category.charge !== null
                        ? `<div class="fo-band self-center mr-3 text-sm"><span class="font-bold tracking-[.15em]">${group.competition_category.charge} KG</span></div>`
                        : ''}
                </div>
                <table class="w-full text-sm table-fixed">
                    <colgroup>
                        <col class="w-16"><col><col class="w-1/4 hidden sm:table-column"><col class="w-20"><col class="w-28">
                    </colgroup>
                    <thead class="text-left text-[11px] font-bold uppercase tracking-[.15em] text-gray-400">
                        <tr>
                            <th class="pl-4 pr-2 py-2">Rang</th>
                            <th class="px-3 py-2">Athlète</th>
                            <th class="px-3 py-2 hidden sm:table-cell">Club</th>
                            <th class="px-3 py-2 text-right">Reps</th>
                            <th class="pl-3 pr-4 py-2 text-right">Statut</th>
                        </tr>
                    </thead>
                    <tbody>${rows}</tbody>
                </table>
            </section>
        `;
    };

    const refresh = async () => {
        const response = await fetch(`${rankingUrl}?${currentFilters()}`, { headers: { Accept: 'application/json' } });
        const data = await response.json();

        populateChargeOptions(data.groups);

        if (data.groups.length === 0) {
            groupsEl.innerHTML = '';
            emptyEl.classList.remove('hidden');
            return;
        }

        emptyEl.classList.add('hidden');
        groupsEl.innerHTML = data.groups.map(renderGroup).join('');
    };

    [filterWeight, filterAge, filterCharge].forEach((select) => select.addEventListener('change', refresh));

    if (window.Echo && competitionId) {
        window.Echo.channel(`competition.${competitionId}`)
            .listen('.ranking.updated', () => refresh())
            .listen('.repetition.updated', () => refresh())
            .listen('.passage.finished', () => refresh());

        window.Echo.connector.pusher.connection.bind('connected', () => refresh());
    }

    refresh();
}
