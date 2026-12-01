import './bootstrap';

// Régie d'une compétition IPF : plateau (lancer l'essai, décision de
// secours), ordre du tour, feuille de vague (annonces) et correction jury.
// La table peut se partager sur deux appareils : la feuille de match (annonces
// seulement) et la régie passage (plateau seulement) ; data-mode dit quelles
// parties la page contient.
const root = document.getElementById('ipf-root');

if (root) {
    const competitionId = root.dataset.competitionId;
    const stateUrl = root.dataset.stateUrl;
    const actionUrl = (attempt, action) => `${root.dataset.actionUrl}/${attempt}/${action}`;
    const $ = (id) => document.getElementById(id);
    const hasPlatform = Boolean($('ipf-name'));
    const hasSheet = Boolean($('ipf-sheet'));

    let state = null;
    let busy = false;
    let clockOffset = 0; // horloge du serveur - horloge de la tablette, en ms

    const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
    const kg = (value) => (value === null || value === undefined ? '—' : `${Number(value).toLocaleString('fr-FR', { maximumFractionDigits: 2 })} kg`);
    const now = () => Date.now() + clockOffset;
    const secondsLeft = (iso) => (iso ? Math.ceil((new Date(iso).getTime() - now()) / 1000) : null);
    const mmss = (s) => `${Math.floor(Math.max(s, 0) / 60)}:${String(Math.max(s, 0) % 60).padStart(2, '0')}`;

    function showError(message) {
        $('ipf-error').classList.toggle('hidden', !message);
        $('ipf-error').textContent = message ?? '';
    }

    function plates(chargement) {
        if (!chargement) return '';
        const list = chargement.disques.filter((d) => d.nombre > 0)
            .map((d) => `${d.nombre > 1 ? `${d.nombre} × ` : ''}${String(d.kg).replace('.', ',')}`);
        const text = list.length ? `Disques par côté : ${list.join(' · ')}` : 'Barre seule avec colliers';
        return chargement.possible ? text : `${text} — charge impossible à faire exactement`;
    }

    function rackText(attempt) {
        if (!attempt?.rack || (attempt.rack.hauteur === null && attempt.rack.securites === null)) return null;
        return `${attempt.rack.hauteur ?? '—'} · ${attempt.rack.securites ?? '—'}`;
    }

    function renderPlatform() {
        const attempt = state.en_cours ?? state.prochain;
        const onPlatform = Boolean(state.en_cours);

        $('ipf-name').textContent = attempt ? attempt.nom_complet : '—';
        $('ipf-meta').textContent = attempt
            ? [onPlatform ? 'Sur le plateau' : 'Prochain', attempt.lot ? `Lot ${attempt.lot}` : null, attempt.categorie, attempt.club].filter(Boolean).join(' · ')
            : '—';
        $('ipf-attempt').textContent = attempt ? `${attempt.numero} / 3` : '—';
        $('ipf-charge').textContent = attempt ? kg(attempt.charge_effective) : '—';
        const rack = rackText(attempt);
        $('ipf-rack-box').classList.toggle('hidden', !rack);
        $('ipf-rack').textContent = rack ?? '—';
        $('ipf-plates').textContent = attempt ? plates(attempt.chargement) : '';
        const records = attempt?.records ?? [];
        $('ipf-records').classList.toggle('hidden', records.length === 0);
        $('ipf-records').textContent = records.length ? `Tentative : ${records.join(' · ')}` : '';

        $('ipf-idle').classList.toggle('hidden', onPlatform || !state.prochain);
        $('ipf-start').disabled = !state.prochain || state.prochain.charge_effective === null || state.competition.statut !== 'en_cours';
        $('ipf-decision').classList.toggle('hidden', !onPlatform);
        $('ipf-finished').classList.toggle('hidden', !state.termine);
        $('ipf-clock').classList.toggle('hidden', !state.horloge_fin);

        renderReferees();

        const last = state.dernier;
        $('ipf-last').classList.toggle('hidden', !last);
        if (last) {
            const lift = { squat: 'squat', bench: 'bench', deadlift: 'terre' }[last.mouvement];
            const beaten = last.statut === 'valide' && (last.records ?? []).length ? ` — ${last.records.join(', ')} battu` : '';
            $('ipf-last-text').textContent = `${last.nom_complet} — ${lift} ${last.numero} à ${kg(last.charge)} : ${last.statut === 'valide' ? 'valide' : 'refusé'}${last.corrige ? ' (corrigé)' : ''}${beaten}`;
            $('ipf-last-correct').textContent = last.statut === 'valide' ? 'Corriger en refusé' : 'Corriger en valide';
            const redo = $('ipf-redo');
            if (redo.dataset.attempt !== String(last.id)) {
                redo.dataset.attempt = String(last.id);
                redo.charge.value = last.charge ?? '';
                toggleRedo(false);
            }
            $('ipf-last-lights').innerHTML = (last.lumieres ?? []).map((light) => {
                const color = light.blanche === null ? 'bg-gray-200' : light.blanche ? 'bg-white ring-2 ring-force-black' : 'bg-force-red';
                const cards = (light.cartons ?? []).map((c) => `<span class="inline-block w-2.5 h-3.5 ${CARD_CLASSES[c]}" title="Carton ${c}"></span>`).join('');
                return `<span class="inline-flex items-center gap-0.5" title="${escapeHtml(POSTS[light.poste])}"><span class="inline-block w-4 h-4 rounded-full ${color}"></span>${cards}</span>`;
            }).join('');
        }
    }

    function toggleRedo(open) {
        $('ipf-redo')?.classList.toggle('hidden', !open);
        $('ipf-last-redo')?.setAttribute('aria-expanded', String(open));
    }

    // Repasse à refaire : « fin de tour » ou « tout de suite ».
    const redoTag = (a) => (a.rejoue ? ` <span class="text-[10px] font-bold uppercase tracking-[.1em] text-force-red">à refaire${a.rejoue === 'suite' ? ', tout de suite' : ''}</span>` : '');

    const POSTS = { gauche: 'Arbitre de gauche', centre: 'Arbitre central', droit: 'Arbitre de droite' };
    const CARD_CLASSES = { rouge: 'bg-force-red', bleu: 'bg-blue-700', jaune: 'bg-yellow-400' };

    // Postes : connecté ou non, a voté ou non (la couleur reste cachée jusqu'à la décision).
    function renderReferees() {
        const referees = state.arbitres;
        $('ipf-referees').innerHTML = referees.postes.map((post) => {
            const connected = referees.connectes.includes(post);
            const voted = referees.votes.includes(post);
            const style = voted ? 'bg-force-black text-white' : connected ? 'bg-force-gray text-force-black' : 'bg-white text-gray-400 ring-1 ring-gray-200';
            const status = voted ? 'a voté' : connected ? 'attend' : 'non connecté';
            return `<span class="px-2.5 py-1 ${style}">${escapeHtml(POSTS[post])} · ${status}</span>`;
        }).join('');
    }

    function renderOrder() {
        $('ipf-order').innerHTML = state.ordre.map((a, index) => `
            <li class="py-2 flex items-center gap-3 ${a.statut === 'en_cours' ? 'font-bold text-force-red' : ''}">
                <span class="w-6 tabular-nums text-gray-400">${index + 1}</span>
                <span class="flex-1 min-w-0 truncate">${escapeHtml(a.nom_complet)}${redoTag(a)}</span>
                <span class="text-xs text-gray-400">lot ${escapeHtml(a.lot ?? '—')}</span>
                <span class="w-20 text-right tabular-nums ${a.charge === null ? 'italic text-gray-500' : 'font-semibold'}">${kg(a.charge_effective)}</span>
            </li>`).join('') || '<li class="py-2 text-gray-500">—</li>';
    }

    function cell(attempt, editable) {
        const base = 'px-4 py-2 align-top';
        if (!attempt) return `<td class="${base}">—</td>`;

        if (attempt.statut === 'valide' || attempt.statut === 'refuse') {
            const good = attempt.statut === 'valide';
            return `<td class="${base}"><span class="inline-block min-w-[5.5rem] px-2 py-1 font-semibold tabular-nums ${good ? 'bg-green-100 text-green-800' : 'bg-red-100 text-force-red-dark line-through'}">${kg(attempt.charge)}</span>${attempt.corrige ? ' <span class="text-[10px] uppercase text-gray-400">corrigé</span>' : ''}</td>`;
        }

        if (attempt.statut === 'en_cours') {
            return `<td class="${base}"><span class="inline-block min-w-[5.5rem] px-2 py-1 font-bold tabular-nums ring-2 ring-force-red">${kg(attempt.charge)}</span></td>`;
        }

        const shown = attempt.charge !== null
            ? `<span class="font-semibold tabular-nums">${kg(attempt.charge)}</span>${redoTag(attempt)}`
            : `<span class="italic text-gray-500 tabular-nums">${attempt.charge_effective !== null ? `${kg(attempt.charge_effective)} (défaut)` : 'à annoncer'}</span>`;
        if (!editable) return `<td class="${base}">${shown}</td>`;

        const deadline = attempt.charge === null && attempt.annonce_avant
            ? `<span class="ml-2 text-xs font-bold text-force-red tabular-nums" data-deadline="${escapeHtml(attempt.annonce_avant)}"></span>`
            : '';
        return `<td class="${base}">
            <div>${shown}${deadline}</div>
            <form class="mt-1 flex items-center gap-1" data-declare="${attempt.id}">
                <label class="sr-only" for="declare-${attempt.id}">Charge annoncée</label>
                <input id="declare-${attempt.id}" type="number" step="2.5" min="0" inputmode="decimal" placeholder="kg"
                       class="w-20 border-gray-300 text-sm py-1 tabular-nums">
                <button type="submit" class="bg-force-black text-white text-xs font-bold uppercase tracking-[.1em] px-2.5 py-1.5 hover:bg-force-red">Annoncer</button>
            </form>
        </td>`;
    }

    function renderSheet() {
        // Une mise à jour arrive pendant la saisie d'une annonce : on garde ce
        // qui est tapé et la case active.
        const typed = Object.fromEntries([...$('ipf-sheet').querySelectorAll('input')].filter((i) => i.value !== '').map((i) => [i.id, i.value]));
        const focused = document.activeElement?.closest?.('#ipf-sheet') ? document.activeElement.id : null;

        $('ipf-sheet').innerHTML = state.feuille.map((row) => {
            const next = row.essais.find((a) => a.statut === 'a_venir');
            const cells = [1, 2, 3].map((n) => {
                const attempt = row.essais.find((a) => a.numero === n);
                return cell(attempt, attempt && next && attempt.id === next.id);
            }).join('');
            return `<tr><td class="px-4 py-2 tabular-nums text-gray-500">${escapeHtml(row.lot ?? '—')}</td>
                <td class="px-4 py-2"><span class="font-semibold">${escapeHtml(row.nom_complet)}</span>
                <span class="block text-xs text-gray-500">${escapeHtml(row.categorie ?? '')}</span></td>${cells}</tr>`;
        }).join('') || '<tr><td colspan="5" class="px-4 py-6 text-center text-gray-500">Aucun athlète dans cette vague.</td></tr>';

        Object.entries(typed).forEach(([id, value]) => { const input = document.getElementById(id); if (input) input.value = value; });
        if (focused) document.getElementById(focused)?.focus();
    }

    function render() {
        $('ipf-loading').classList.add('hidden');
        $('ipf-content').classList.remove('hidden');

        $('ipf-lift').textContent = state.mouvement_libelle ?? 'Terminé';
        $('ipf-flight').textContent = state.vague ?? '—';
        $('ipf-round').textContent = state.tour ? `Tour ${state.tour} / 3` : '—';
        $('ipf-status').textContent = state.competition.statut === 'en_cours' ? '' : 'Compétition non démarrée';

        if (hasPlatform) {
            renderPlatform();
            renderOrder();
        }
        if (hasSheet) renderSheet();
        tick();
    }

    // Chrono de l'essai et délais d'annonce, recalés sur l'horloge du serveur.
    function tick() {
        if (!state) return;
        const left = secondsLeft(state.horloge_fin);
        if (left !== null && hasPlatform) {
            $('ipf-clock').textContent = mmss(left);
            $('ipf-clock').classList.toggle('text-force-red', left <= 10);
        }
        document.querySelectorAll('[data-deadline]').forEach((node) => {
            const s = secondsLeft(node.dataset.deadline);
            node.textContent = s > 0 ? mmss(s) : 'délai passé';
        });
    }

    function apply(data) {
        state = data;
        clockOffset = new Date(data.serveurMaintenant).getTime() - Date.now();
        render();
    }

    async function refresh() {
        const response = await window.axios.get(stateUrl);
        apply(response.data);
    }

    async function act(attemptId, action, body = {}, onSuccess = null) {
        if (busy) return;
        busy = true;
        showError(null);
        try {
            const response = await window.axios.post(actionUrl(attemptId, action), body);
            onSuccess?.();
            apply(response.data);
        } catch (e) {
            showError(e?.response?.data?.message ?? 'Une erreur est survenue.');
            await refresh().catch(() => {});
        } finally {
            busy = false;
        }
    }

    $('ipf-start')?.addEventListener('click', () => state?.prochain && act(state.prochain.id, 'lancer'));

    document.querySelectorAll('[data-decision]').forEach((button) => {
        button.addEventListener('click', () => {
            if (state?.en_cours) act(state.en_cours.id, 'decision', { valide: button.dataset.decision === '1' });
        });
    });

    $('ipf-last-correct')?.addEventListener('click', () => {
        const last = state?.dernier;
        if (!last) return;
        const target = last.statut !== 'valide';
        if (!window.confirm(`Correction du jury : ${last.nom_complet}, essai ${last.numero} → ${target ? 'valide' : 'refusé'} ?`)) return;
        act(last.id, 'correction', { valide: target });
    });

    $('ipf-last-redo')?.addEventListener('click', () => toggleRedo($('ipf-redo').classList.contains('hidden')));
    $('ipf-redo-cancel')?.addEventListener('click', () => toggleRedo(false));
    $('ipf-redo')?.addEventListener('submit', (event) => {
        event.preventDefault();
        const last = state?.dernier;
        const form = event.target;
        if (!last) return;
        const body = { motif: form.motif.value, placement: form.placement.value || null };
        const charge = form.charge.value.trim().replace(',', '.');
        if (charge !== '') body.charge = Number(charge);
        if (!window.confirm(`Essai à refaire : ${last.nom_complet}, ${last.mouvement} ${last.numero} ? Le résultat actuel est annulé.`)) return;
        act(last.id, 'refaire', body, () => toggleRedo(false));
    });

    $('ipf-sheet')?.addEventListener('submit', (event) => {
        const form = event.target.closest('form[data-declare]');
        if (!form) return;
        event.preventDefault();
        const input = form.querySelector('input');
        const value = input.value.trim().replace(',', '.');
        if (value === '') return;
        // Annonce enregistrée : la case se vide (sinon le nouvel état la garderait).
        act(form.dataset.declare, 'annonce', { charge: Number(value) }, () => { input.value = ''; });
    });

    if (window.Echo && competitionId) {
        window.Echo.channel(`competition.${competitionId}`)
            .listen('.competition.updated', () => { if (!busy) refresh(); });
        window.Echo.connector.pusher.connection.bind('connected', () => refresh());
    }

    setInterval(tick, 250);
    // Filet de sécurité si le temps réel décroche.
    setInterval(() => { if (!busy) refresh().catch(() => {}); }, 15000);
    refresh();
}
