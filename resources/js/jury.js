import './bootstrap';

// Page du jury (IPF) : essais jugés avec lampes et cartons en direct,
// correction d'une décision, essai à refaire, historique du jury.
const root = document.getElementById('jury-root');

if (root) {
    const competitionId = root.dataset.competitionId;
    const stateUrl = root.dataset.stateUrl;
    const actionUrl = (attempt, action) => `${root.dataset.actionUrl}/${attempt}/${action}`;
    const $ = (id) => document.getElementById(id);

    const POSTS = { gauche: 'Arbitre de gauche', centre: 'Arbitre central', droit: 'Arbitre de droite' };
    const LIFTS = { squat: 'Squat', bench: 'Développé couché', deadlift: 'Soulevé de terre' };
    const CARD_CLASSES = { rouge: 'bg-force-red', bleu: 'bg-blue-700', jaune: 'bg-yellow-400' };
    const BY = { arbitres: 'arbitres', table: 'table' };

    let state = null;
    let busy = false;
    let openRedo = null; // essai dont le formulaire « à refaire » est ouvert

    const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
    const kg = (value) => (value === null || value === undefined ? '—' : `${Number(value).toLocaleString('fr-FR', { maximumFractionDigits: 2 })} kg`);
    const time = (iso) => (iso ? new Date(iso).toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' }) : '');

    function showError(message) {
        $('jury-error').classList.toggle('hidden', !message);
        $('jury-error').textContent = message ?? '';
    }

    function lights(list) {
        if (!list) return '<span class="text-gray-400">table</span>';
        return list.map((light) => {
            const color = light.blanche === null ? 'bg-gray-200' : light.blanche ? 'bg-white ring-2 ring-force-black' : 'bg-force-red';
            const cards = (light.cartons ?? []).map((c) => `<span class="inline-block w-2.5 h-3.5 ${CARD_CLASSES[c] ?? ''}" title="Carton ${escapeHtml(c)}"></span>`).join('');
            return `<span class="inline-flex items-center gap-0.5 mr-2" title="${escapeHtml(POSTS[light.poste])}"><span class="inline-block w-4 h-4 rounded-full ${color}"></span>${cards}</span>`;
        }).join('');
    }

    function render() {
        const current = state.en_cours;
        $('jury-current').textContent = current
            ? `${current.nom_complet} — ${LIFTS[current.mouvement]} ${current.numero} · ${kg(current.charge_effective)}`
            : 'Aucun essai en cours';
        $('jury-votes').innerHTML = current ? state.postes.map((post) => {
            const voted = current.votes.includes(post);
            return `<span class="px-2.5 py-1 ${voted ? 'bg-white text-force-black' : 'bg-white/10 text-gray-300'}">${escapeHtml(POSTS[post])} · ${voted ? 'a voté' : 'attend'}</span>`;
        }).join('') : '';

        $('jury-attempts').innerHTML = state.essais.map((a) => {
            const good = a.statut === 'valide';
            return `<tr data-attempt="${a.id}">
                <td class="px-4 py-2 tabular-nums text-gray-500">${time(a.decide_le)}</td>
                <td class="px-4 py-2"><span class="font-semibold">${escapeHtml(a.nom_complet)}</span><span class="block text-xs text-gray-500">${escapeHtml(a.categorie ?? '')}</span></td>
                <td class="px-4 py-2">${escapeHtml(LIFTS[a.mouvement])} ${a.numero}${a.refait ? ' <span class="text-[10px] uppercase text-gray-400">refait</span>' : ''}</td>
                <td class="px-4 py-2 text-right tabular-nums font-semibold">${kg(a.charge)}</td>
                <td class="px-4 py-2"><span class="px-2 py-0.5 text-xs font-bold uppercase ${good ? 'bg-green-100 text-green-800' : 'bg-red-100 text-force-red-dark'}">${good ? 'Valide' : 'Refusé'}</span>${a.corrige ? ' <span class="text-[10px] uppercase text-gray-400">corrigé</span>' : ''}<span class="block text-[10px] text-gray-400">${escapeHtml(BY[a.decide_par] ?? '')}</span></td>
                <td class="px-4 py-2 whitespace-nowrap">${lights(a.lumieres)}</td>
                <td class="px-4 py-2 text-right whitespace-nowrap space-x-3">
                    <button type="button" data-correct="${a.id}" class="text-xs font-bold uppercase tracking-[.1em] underline hover:text-force-red">${good ? 'Corriger en refusé' : 'Corriger en valide'}</button>
                    <button type="button" data-redo="${a.id}" class="text-xs font-bold uppercase tracking-[.1em] underline hover:text-force-red">À refaire…</button>
                </td>
            </tr>`;
        }).join('') || '<tr><td colspan="7" class="px-4 py-6 text-center text-gray-500">Aucun essai jugé.</td></tr>';

        if (openRedo !== null) showRedo(openRedo);

        $('jury-history').innerHTML = state.historique.map((h) => `
            <li class="py-2 flex flex-wrap gap-x-3">
                <span class="tabular-nums text-gray-400">${time(h.quand)}</span>
                <span class="font-semibold">${escapeHtml(h.athlete ?? '')}${h.essai ? ` — ${escapeHtml(LIFTS[h.essai.mouvement])} ${h.essai.numero}` : ''}</span>
                <span>${escapeHtml(h.texte)}</span>
                <span class="text-gray-400">par ${escapeHtml(h.par)}</span>
            </li>`).join('') || '<li class="py-2 text-gray-500">Aucune décision du jury.</li>';
    }

    // Formulaire « essai à refaire » sous la ligne de l'essai.
    function showRedo(attemptId) {
        document.querySelectorAll('[data-redo-row]').forEach((row) => row.remove());
        const row = $('jury-attempts').querySelector(`tr[data-attempt="${attemptId}"]`);
        const attempt = state.essais.find((a) => a.id === attemptId);
        if (!row || !attempt) { openRedo = null; return; }
        openRedo = attemptId;
        const form = $('jury-redo-template').content.firstElementChild.cloneNode(true);
        form.querySelector('[name="charge"]').value = attempt.charge ?? '';
        row.after(form);
    }

    async function refresh() {
        const response = await window.axios.get(stateUrl);
        state = response.data;
        render();
    }

    async function act(attemptId, action, body) {
        if (busy) return;
        busy = true;
        showError(null);
        try {
            const response = await window.axios.post(actionUrl(attemptId, action), body);
            openRedo = null;
            state = response.data;
            render();
        } catch (e) {
            showError(e?.response?.data?.message ?? 'Une erreur est survenue.');
            await refresh().catch(() => {});
        } finally {
            busy = false;
        }
    }

    root.addEventListener('click', (event) => {
        const correct = event.target.closest('[data-correct]');
        if (correct) {
            const attempt = state.essais.find((a) => a.id === Number(correct.dataset.correct));
            const target = attempt.statut !== 'valide';
            if (window.confirm(`Correction du jury : ${attempt.nom_complet}, ${LIFTS[attempt.mouvement]} ${attempt.numero} → ${target ? 'valide' : 'refusé'} ?`)) {
                act(attempt.id, 'correction', { valide: target });
            }
            return;
        }
        const redo = event.target.closest('[data-redo]');
        if (redo) {
            const id = Number(redo.dataset.redo);
            if (openRedo === id) { openRedo = null; document.querySelectorAll('[data-redo-row]').forEach((row) => row.remove()); } else showRedo(id);
            return;
        }
        if (event.target.closest('[data-redo-cancel]')) {
            openRedo = null;
            document.querySelectorAll('[data-redo-row]').forEach((row) => row.remove());
        }
    });

    root.addEventListener('submit', (event) => {
        const form = event.target.closest('[data-redo-row] form');
        if (!form) return;
        event.preventDefault();
        const attempt = state.essais.find((a) => a.id === openRedo);
        if (!attempt) return;
        const body = { motif: form.motif.value, placement: form.placement.value || null };
        const charge = form.charge.value.trim().replace(',', '.');
        if (charge !== '') body.charge = Number(charge);
        if (!window.confirm(`Essai à refaire : ${attempt.nom_complet}, ${LIFTS[attempt.mouvement]} ${attempt.numero} ? Le résultat actuel est annulé.`)) return;
        act(attempt.id, 'refaire', body);
    });

    if (window.Echo && competitionId) {
        window.Echo.channel(`competition.${competitionId}`).listen('.competition.updated', () => { if (!busy) refresh(); });
        window.Echo.connector.pusher.connection.bind('connected', () => refresh());
    }

    // Filet de sécurité si le temps réel décroche.
    setInterval(() => { if (!busy) refresh().catch(() => {}); }, 15000);
    refresh();
}
