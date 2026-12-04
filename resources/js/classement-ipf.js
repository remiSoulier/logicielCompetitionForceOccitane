import './bootstrap';

// Classement d'une compétition IPF : par catégorie (poids × âge) sur le
// total, et meilleur athlète en points IPF GL (femmes, hommes).
const root = document.getElementById('classement-ipf-root');

if (root) {
    const $ = (id) => document.getElementById(id);
    const LIFTS = { squat: 'Squat', bench: 'Bench', deadlift: 'Terre' };
    let data = null;
    let view = 'categories';
    let sexe = '';

    const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
    const number = (kg) => (kg === null || kg === undefined ? '' : Number(kg).toLocaleString('fr-FR', { maximumFractionDigits: 2 }));
    const rankBadge = (rank, horsMatch = false) => (horsMatch ? '<span class="text-xs font-bold uppercase tracking-[.1em] text-gray-500" title="Hors match">HM</span>'
        : rank === null ? '<span class="text-gray-300 font-bold">—</span>' : `<span class="fo-rank ${rank <= 3 ? 'fo-rank-podium' : ''} text-lg">${rank}</span>`);
    const name = (a) => `<span class="font-semibold">${escapeHtml(a.prenom)}</span> <span class="font-display text-lg fo-skew ${a.rank === null ? '' : 'text-force-red'}">${escapeHtml(a.nom)}</span>
        ${a.club ? `<span class="block text-xs text-gray-500">${escapeHtml(a.club)}</span>` : ''}`;

    // Essai : vert réussi, barré rouge raté, gris annoncé.
    const attempt = (e) => {
        if (!e || e.charge === null) return '<td class="px-1.5 py-2 text-center text-gray-300 hidden md:table-cell">—</td>';
        const style = { valide: 'text-green-700 font-semibold', refuse: 'text-force-red line-through', en_cours: 'font-bold ring-2 ring-force-red', a_venir: 'text-gray-400' }[e.statut] ?? '';
        return `<td class="px-1.5 py-2 text-center tabular-nums hidden md:table-cell"><span class="${style}">${number(e.charge)}</span></td>`;
    };

    const result = (a) => (a.sans_total
        ? `<span class="text-force-red text-xs font-bold uppercase tracking-[.1em]">${a.abandon ? 'Abandon' : 'Sans total'}</span>`
        : `<span class="font-display text-2xl">${number(a.total) || '<span class="text-gray-300">—</span>'}</span>`);

    function categoryTable(group) {
        const lifts = data.mouvements;
        const head = lifts.map((lift) => `<th colspan="3" class="px-1.5 py-2 text-center hidden md:table-cell">${LIFTS[lift]}</th>`).join('');
        const rows = group.athletes.map((a) => `
            <tr class="border-t border-gray-100 ${a.rank === null ? 'text-gray-500' : ''}">
                <td class="pl-4 pr-2 py-2 w-14">${rankBadge(a.rank, a.hors_match)}</td>
                <td class="px-3 py-2">${name(a)}</td>
                <td class="px-2 py-2 text-right tabular-nums text-gray-500 hidden sm:table-cell">${number(a.poids)}</td>
                ${lifts.map((lift) => [0, 1, 2].map((i) => attempt(a.essais[lift]?.[i])).join('')).join('')}
                <td class="px-3 py-2 text-right">${result(a)}</td>
                <td class="pl-2 pr-4 py-2 text-right tabular-nums text-gray-500 hidden sm:table-cell">${number(a.gl)}</td>
            </tr>`).join('');

        return `<article class="bg-white shadow-sm overflow-hidden">
            <div class="bg-force-charcoal text-white px-4 flex items-center justify-between gap-4">
                <h2 class="font-display text-xl py-2.5">${escapeHtml(group.titre)}</h2>
                <span class="text-[11px] font-bold uppercase tracking-[.12em] text-gray-300">${group.athletes.length} athlète${group.athletes.length > 1 ? 's' : ''}</span>
            </div>
            <div class="overflow-x-auto"><table class="w-full text-sm">
                <thead class="text-[11px] font-bold uppercase tracking-[.1em] text-gray-400"><tr>
                    <th class="pl-4 pr-2 py-2 text-left">Rang</th><th class="px-3 py-2 text-left">Athlète</th>
                    <th class="px-2 py-2 text-right hidden sm:table-cell">PDC</th>${head}
                    <th class="px-3 py-2 text-right">${lifts.length > 1 ? 'Total' : 'Meilleur'}</th>
                    <th class="pl-2 pr-4 py-2 text-right hidden sm:table-cell">GL</th>
                </tr></thead>
                <tbody>${rows}</tbody>
            </table></div>
        </article>`;
    }

    function bestTable(title, list) {
        const rows = list.map((a) => `
            <tr class="border-t border-gray-100">
                <td class="pl-4 pr-2 py-2 w-14">${rankBadge(a.rank, a.hors_match)}</td>
                <td class="px-3 py-2">${name(a)}</td>
                <td class="px-3 py-2 text-gray-500 hidden sm:table-cell">${escapeHtml(a.categorie ?? '—')}</td>
                <td class="px-2 py-2 text-right tabular-nums text-gray-500 hidden sm:table-cell">${number(a.poids)}</td>
                <td class="px-3 py-2 text-right tabular-nums">${number(a.total)}</td>
                <td class="pl-2 pr-4 py-2 text-right font-display text-2xl">${number(a.gl)}</td>
            </tr>`).join('') || '<tr><td colspan="6" class="px-4 py-6 text-center text-gray-400">Pas encore de total.</td></tr>';

        return `<article class="bg-white shadow-sm overflow-hidden">
            <div class="bg-force-charcoal text-white px-4"><h2 class="font-display text-xl py-2.5">${title}</h2></div>
            <div class="overflow-x-auto"><table class="w-full text-sm">
                <thead class="text-[11px] font-bold uppercase tracking-[.1em] text-gray-400"><tr>
                    <th class="pl-4 pr-2 py-2 text-left">Rang</th><th class="px-3 py-2 text-left">Athlète</th>
                    <th class="px-3 py-2 text-left hidden sm:table-cell">Catégorie</th><th class="px-2 py-2 text-right hidden sm:table-cell">PDC</th>
                    <th class="px-3 py-2 text-right">${data.mouvements.length > 1 ? 'Total' : 'Bench'}</th><th class="pl-2 pr-4 py-2 text-right">Points GL</th>
                </tr></thead>
                <tbody>${rows}</tbody>
            </table></div>
        </article>`;
    }

    function render() {
        if (!data) return;
        let html = '';
        if (view === 'categories') {
            $('ci-help').textContent = `Classement au ${data.mouvements.length > 1 ? 'total' : 'meilleur essai'} ; à égalité, le plus léger passe devant. Provisoire tant que la compétition se déroule.`;
            html = data.categories.filter((g) => !sexe || g.sexe === sexe).map(categoryTable).join('');
        } else {
            const lists = data.meilleurs_listes ?? ['F', 'M'].map((s) => ({ sexe: s, titre: s === 'F' ? 'Meilleure athlète — Femmes' : 'Meilleur athlète — Hommes', athletes: data.meilleurs_athletes[s] ?? [] }));
            const equipped = lists.some((l) => l.equipe);
            $('ci-help').textContent = `Points IPF GL (${data.mouvements.length > 1 ? 'total' : 'développé couché'} ${equipped ? 'classique ou équipé' : 'classique'}), selon le poids de corps de la pesée.`;
            html = lists.filter((l) => !sexe || l.sexe === sexe)
                .map((l) => bestTable(l.titre, l.athletes))
                .join('');
        }
        $('ci-content').innerHTML = html;
        $('ci-empty').classList.toggle('hidden', html !== '');
    }

    async function refresh() {
        const response = await fetch(root.dataset.rankingUrl, { headers: { Accept: 'application/json' } });
        data = (await response.json()).ipf ?? null;
        render();
    }

    document.querySelectorAll('[data-view]').forEach((button) => button.addEventListener('click', () => {
        view = button.dataset.view;
        document.querySelectorAll('[data-view]').forEach((b) => b.setAttribute('aria-pressed', String(b === button)));
        render();
    }));
    document.querySelectorAll('[data-sexe]').forEach((button) => button.addEventListener('click', () => {
        sexe = button.dataset.sexe;
        document.querySelectorAll('[data-sexe]').forEach((b) => b.setAttribute('aria-pressed', String(b === button)));
        render();
    }));

    const competitionId = root.dataset.competitionId;
    if (window.Echo && competitionId) {
        window.Echo.channel(`competition.${competitionId}`).listen('.competition.updated', () => refresh());
        window.Echo.connector.pusher.connection.bind('connected', () => refresh());
    }
    setInterval(() => refresh().catch(() => {}), 30000);
    refresh();
}
