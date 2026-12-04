import './bootstrap';

const root = document.getElementById('classement-root');
const groupsEl = document.getElementById('classement-groups');
const emptyEl = document.getElementById('classement-empty');
const filterWeight = document.getElementById('filter-weight');
const filterAge = document.getElementById('filter-age');
const filterBar = document.getElementById('filter-bar');
const filterSexe = document.getElementById('filter-sexe');

if (root && groupsEl && filterWeight && filterAge && filterBar && filterSexe) {
    const competitionId = root.dataset.competitionId;
    const rankingUrl = root.dataset.rankingUrl;

    const statutLabels = { a_venir: 'À venir', en_cours: 'En cours', termine: 'Terminé', forfait: 'Forfait' };

    const currentFilters = () => {
        const params = new URLSearchParams();
        if (filterWeight.value) params.set('weight_category_id', filterWeight.value);
        if (filterAge.value) params.set('age_category_id', filterAge.value);
        if (filterBar.value) params.set('bar_id', filterBar.value);
        if (filterSexe.value) params.set('sexe', filterSexe.value);
        return params;
    };

    const escapeHtml = (value) => String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');

    // Rang dans un carré : rouge pour le podium, noir ensuite (pas de médailles, cf. charte).
    const rankBadge = (rank, horsMatch = false) => {
        if (horsMatch) return '<span class="text-xs font-bold uppercase tracking-[.1em] text-gray-500" title="Hors match">HM</span>';
        if (rank === null || rank === undefined) return '<span class="text-gray-300 font-bold">—</span>';
        return `<span class="fo-rank ${rank <= 3 ? 'fo-rank-podium' : ''} text-lg">${rank}</span>`;
    };

    // Prénom puis NOM ; le rouge est réservé aux athlètes classés.
    const athleteName = (entry) => `<span class="font-semibold">${escapeHtml(entry.prenom)}</span>
        <span class="font-display text-lg fo-skew ${entry.rank === null ? '' : 'text-force-red'}">${escapeHtml(entry.nom)}</span>`;

    const renderGroup = (group) => {
        const rows = group.athletes.map((entry) => `
            <tr class="border-t border-gray-100 ${entry.rank === null ? 'text-gray-400' : ''}">
                <td class="pl-4 pr-2 py-2.5 w-16">${rankBadge(entry.rank, entry.hors_match)}</td>
                <td class="px-3 py-2.5">${athleteName(entry)}</td>
                <td class="px-3 py-2.5 text-gray-500 hidden sm:table-cell">${entry.club ? escapeHtml(entry.club) : '—'}</td>
                <td class="px-3 py-2.5 text-right font-display text-2xl">${entry.statut === 'a_venir' || entry.statut === 'forfait' ? '<span class="text-gray-300">—</span>' : entry.repetitions}</td>
                <td class="pl-3 pr-4 py-2.5 text-right text-[11px] font-bold uppercase tracking-[.12em] ${entry.statut === 'en_cours' ? 'text-force-red' : 'text-gray-400'}">${escapeHtml(statutLabels[entry.statut] ?? entry.statut)}</td>
            </tr>
        `).join('');

        return `
            <article class="bg-white shadow-sm overflow-hidden">
                <div class="bg-force-charcoal text-white px-4 flex items-center justify-between gap-4">
                    <h4 class="font-display text-xl py-2.5">${escapeHtml(group.groupe.categorie)}</h4>
                    <span class="text-[11px] font-bold uppercase tracking-[.12em] text-gray-300">${group.athletes.length} athlète${group.athletes.length > 1 ? 's' : ''}</span>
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
            </article>
        `;
    };

    // Femmes puis Hommes (déjà triés par l'API), puis une sous-partie par barre.
    const renderBySexeAndBar = (groups) => {
        const sexes = { F: 'Femmes', M: 'Hommes' };

        return Object.entries(sexes).map(([sexe, label]) => {
            const ofSexe = groups.filter((group) => group.groupe.sexe === sexe);
            if (ofSexe.length === 0) return '';

            const charges = [...new Set(ofSexe.map((group) => group.groupe.charge))];
            const bars = charges.map((charge) => {
                const ofBar = ofSexe.filter((group) => group.groupe.charge === charge);
                return `
                    <div class="space-y-4">
                        <h3 class="flex items-center gap-3">
                            <span class="fo-band text-sm"><span class="font-bold uppercase tracking-[.15em]">Barre ${charge} kg</span></span>
                            <span class="h-px flex-1 bg-gray-300"></span>
                        </h3>
                        ${ofBar.map(renderGroup).join('')}
                    </div>`;
            }).join('');

            return `
                <section aria-label="${label}" class="space-y-6">
                    <h2 class="font-display text-5xl ${sexe === 'F' ? '' : 'pt-6'}">${label}</h2>
                    ${bars}
                </section>`;
        }).join('');
    };

    // Classement général, par sections : chaque groupe « classement à part »
    // (Prime Time, toutes catégories confondues), puis Femmes et Hommes des
    // autres groupes. Le filtre de sexe garde les athlètes de ce sexe.
    const generalEl = document.getElementById('classement-general');
    let view = 'categories';

    const formatNumber = (value, decimals) => Number(value).toLocaleString('fr-FR', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });

    const renderSection = (title, entries) => {
        const rows = entries.map((entry) => `
                <tr class="border-t border-gray-100 ${entry.rank === null ? 'text-gray-400' : ''}">
                    <td class="pl-4 pr-2 py-2.5 w-16">${rankBadge(entry.rank, entry.hors_match)}</td>
                    <td class="px-3 py-2.5">
                        <span class="inline-flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full shrink-0 ${entry.sexe === 'F' ? 'bg-pink-500' : 'bg-blue-600'}"></span>
                            <span>${athleteName(entry)}</span>
                        </span>
                        <span class="block text-xs text-gray-500 ml-[18px]">${escapeHtml([entry.categorie, entry.club].filter(Boolean).join(' · '))}</span>
                    </td>
                    <td class="px-3 py-2.5 text-right whitespace-nowrap hidden sm:table-cell"><span class="font-display text-xl">${entry.repetitions}</span> <span class="text-gray-500 text-xs">× ${formatNumber(entry.charge, 0)} kg</span></td>
                    <td class="px-3 py-2.5 text-right whitespace-nowrap text-gray-600 hidden sm:table-cell">${formatNumber(entry.e1rm, 1)} kg</td>
                    <td class="pl-3 pr-4 py-2.5 text-right whitespace-nowrap">${entry.indice === null
                        ? '<span class="text-[11px] font-bold uppercase tracking-[.12em]">Non pesé</span>'
                        : `<span class="font-display text-2xl ${entry.rank !== null && entry.rank <= 3 ? 'text-force-red' : ''}">${formatNumber(entry.indice, 2)}</span>`}</td>
                </tr>`).join('');

        return `
            <article class="bg-white shadow-sm overflow-hidden">
                <div class="bg-force-charcoal text-white px-4 flex items-center justify-between gap-4">
                    <h3 class="font-display text-xl py-2.5">${escapeHtml(title)}</h3>
                    <span class="text-[11px] font-bold uppercase tracking-[.12em] text-gray-300">${entries.length} athlète${entries.length > 1 ? 's' : ''} · indice e1RM × GL</span>
                </div>
                <table class="w-full text-sm">
                    <thead class="text-left text-[11px] font-bold uppercase tracking-[.15em] text-gray-400">
                        <tr>
                            <th class="pl-4 pr-2 py-2">Rang</th>
                            <th class="px-3 py-2">Athlète</th>
                            <th class="px-3 py-2 text-right hidden sm:table-cell">Reps × barre</th>
                            <th class="px-3 py-2 text-right hidden sm:table-cell">1RM estimé</th>
                            <th class="pl-3 pr-4 py-2 text-right">Indice</th>
                        </tr>
                    </thead>
                    <tbody>${rows}</tbody>
                </table>
            </article>`;
    };

    const renderGeneral = (entries) => {
        const sexe = filterSexe.value;
        const sections = [];
        entries.filter((entry) => !sexe || entry.sexe === sexe).forEach((entry) => {
            let section = sections.find((s) => s.key === entry.section);
            if (!section) sections.push(section = { key: entry.section, title: entry.section_titre, entries: [] });
            section.entries.push(entry);
        });

        return sections.map((section) => renderSection(section.key.startsWith('groupe-') ? section.title : `Classement général — ${section.title}`, section.entries)).join('');
    };

    const refresh = async () => {
        const response = await fetch(`${rankingUrl}?${currentFilters()}`, { headers: { Accept: 'application/json' } });
        const data = await response.json();

        const general = view === 'general' ? renderGeneral(data.general ?? []) : '';
        const empty = view === 'general' ? general === '' : data.groups.length === 0;

        emptyEl.classList.toggle('hidden', !empty);
        groupsEl.innerHTML = view === 'categories' && !empty ? renderBySexeAndBar(data.groups) : '';
        generalEl.innerHTML = general;
        generalEl.classList.add('space-y-6');
    };

    document.querySelectorAll('[data-view]').forEach((button) => {
        button.addEventListener('click', () => {
            view = button.dataset.view;
            document.querySelectorAll('[data-view]').forEach((b) => b.setAttribute('aria-pressed', String(b === button)));
            document.querySelectorAll('[data-category-filter]').forEach((el) => el.classList.toggle('hidden', view === 'general'));
            document.getElementById('general-help').classList.toggle('hidden', view !== 'general');
            groupsEl.classList.toggle('hidden', view !== 'categories');
            generalEl.classList.toggle('hidden', view !== 'general');
            refresh();
        });
    });

    [filterWeight, filterAge, filterBar, filterSexe].forEach((select) => select.addEventListener('change', refresh));

    if (window.Echo && competitionId) {
        window.Echo.channel(`competition.${competitionId}`)
            .listen('.ranking.updated', () => refresh())
            .listen('.repetition.updated', () => refresh())
            .listen('.passage.finished', () => refresh());

        window.Echo.connector.pusher.connection.bind('connected', () => refresh());
    }

    refresh();
}
