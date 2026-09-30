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

    const rankBadge = (rank) => {
        if (rank === null || rank === undefined) return '—';
        if (rank === 1) return '🥇 1';
        if (rank === 2) return '🥈 2';
        if (rank === 3) return '🥉 3';
        return String(rank);
    };

    const renderGroup = (group) => {
        const rows = group.athletes.map((entry) => `
            <tr class="border-t border-gray-100">
                <td class="px-3 py-2 font-display font-bold">${rankBadge(entry.rank)}</td>
                <td class="px-3 py-2 font-medium">${escapeHtml(entry.nom_complet)}</td>
                <td class="px-3 py-2 text-gray-600">${entry.club ? escapeHtml(entry.club) : '—'}</td>
                <td class="px-3 py-2">${entry.repetitions}</td>
                <td class="px-3 py-2 text-xs uppercase text-gray-500">${escapeHtml(statutLabels[entry.statut] ?? entry.statut)}</td>
            </tr>
        `).join('');

        return `
            <div class="bg-white rounded-lg shadow overflow-hidden">
                <div class="bg-force-charcoal text-white px-4 py-3 font-display font-bold uppercase tracking-wide text-sm">
                    ${escapeHtml(group.competition_category.label)}
                    ${group.competition_category.charge !== null ? `<span class="text-force-red ml-2">${group.competition_category.charge} kg</span>` : ''}
                </div>
                <table class="w-full text-sm">
                    <thead class="text-left text-xs uppercase text-gray-500">
                        <tr>
                            <th class="px-3 py-2">Rang</th>
                            <th class="px-3 py-2">Athlète</th>
                            <th class="px-3 py-2">Club</th>
                            <th class="px-3 py-2">Reps</th>
                            <th class="px-3 py-2">Statut</th>
                        </tr>
                    </thead>
                    <tbody>${rows}</tbody>
                </table>
            </div>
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
