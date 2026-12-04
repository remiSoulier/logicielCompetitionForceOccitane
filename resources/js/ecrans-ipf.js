import './bootstrap';
import { formatDuration, pauseHeadline, remainingSeconds, syncClock } from './pause-clock';

// Écrans d'une compétition IPF : salle (et scènes OBS « preparation » et
// « pause »), bandeau OBS, chargeurs-pareurs et salle de chauffe. Tous lisent
// le même état (/api/competition/ipf), rechargé à chaque changement.

const LIFT_SHORT = { squat: 'Squat', bench: 'Développé couché', deadlift: 'Soulevé de terre' };
const REVEAL_SECONDS = 10; // lampes affichées après une décision

let clockOffset = 0;
const $ = (id) => document.getElementById(id);
const now = () => Date.now() + clockOffset;
const secondsLeft = (iso) => (iso ? Math.max(0, Math.ceil((new Date(iso).getTime() - now()) / 1000)) : null);
const mmss = (s) => `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
const number = (kg) => Number(kg).toLocaleString('fr-FR', { maximumFractionDigits: 2 });
const kgText = (kg) => (kg === null || kg === undefined ? '—' : `${number(kg)} kg`);

// Chiffre en grand, unité « KG » plus petite (charte).
function setCharge(node, kg) {
    node.textContent = kg === null || kg === undefined ? '—' : number(kg);
    if (kg === null || kg === undefined) return;
    const unit = document.createElement('span');
    unit.className = 'text-[.42em] ml-[.12em]';
    unit.textContent = 'KG';
    node.append(unit);
}

// « Tentative de record de France (non officiel) » avant l'essai,
// « Record de France battu (non officiel) » après un essai valide.
function recordText(attempt) {
    const labels = attempt?.records ?? [];
    if (labels.length === 0) return null;
    return labels.map((label) => {
        const unofficial = label.endsWith(' (non officiel)');
        const base = unofficial ? label.slice(0, -' (non officiel)'.length) : label;
        const text = attempt.records_battus ? `${base} battu` : `Tentative de ${base.charAt(0).toLowerCase()}${base.slice(1)}`;
        return unofficial ? `${text} (non officiel)` : text;
    }).join(' · ');
}

function whereLine(state) {
    if (!state.mouvement) return '';
    return [LIFT_SHORT[state.mouvement], state.vague, state.tour ? `Tour ${state.tour} / 3` : null].filter(Boolean).join(' · ');
}

// Dernière décision, montrée quelques secondes (tant qu'aucun essai n'est lancé).
function recentDecision(state, seconds = REVEAL_SECONDS) {
    const last = state.dernier;
    if (!last || state.en_cours || !last.decide_le) return null;
    return (now() - new Date(last.decide_le).getTime()) / 1000 > seconds ? null : last;
}

function lights(container, decision, size) {
    const list = decision.lumieres ?? [{ poste: 'table', blanche: decision.statut === 'valide', cartons: [] }];
    container.replaceChildren(...list.map((light) => {
        const column = document.createElement('div');
        column.className = 'flex flex-col items-center gap-[1vh]';
        const lamp = document.createElement('div');
        lamp.className = `lampe ${light.blanche === null ? '' : light.blanche ? 'lampe-blanche' : 'lampe-rouge'}`;
        lamp.style.width = size;
        lamp.style.height = size;
        const cards = document.createElement('div');
        cards.className = 'flex gap-[.6vh]';
        (light.cartons ?? []).forEach((card) => {
            const chip = document.createElement('span');
            chip.className = `carton carton-${card}`;
            chip.style.width = `calc(${size} / 4)`;
            chip.style.height = `calc(${size} / 2.6)`;
            chip.title = `Carton ${card}`;
            cards.append(chip);
        });
        column.append(lamp, cards);
        return column;
    }));
}

// Disques par côté, aux couleurs IPF : les cinq gros toujours (lus par position), les petits s'il en faut.
const ALWAYS = [25, 20, 15, 10, 5];
function plates(container, chargement, big) {
    container.replaceChildren();
    if (!chargement) return;
    const list = chargement.disques.filter((p) => (big && ALWAYS.includes(p.kg)) || p.nombre > 0);
    if (list.length === 0) {
        container.innerHTML = '<span class="fo-kicker !text-gray-300">Barre seule</span>';
        return;
    }
    list.forEach((plate) => {
        const column = document.createElement('div');
        column.className = 'flex flex-col items-center';
        const box = document.createElement('div');
        box.className = `disque disque-${plate.couleur} font-display${plate.nombre === 0 ? ' disque-vide' : ''}`;
        box.textContent = plate.nombre;
        Object.assign(box.style, big
            ? { width: plate.kg < 5 ? '9vh' : '14vh', height: '14vh', fontSize: '9vh' }
            : { minWidth: '4.6vh', height: '4.6vh', fontSize: '3.2vh', border: '.25vh solid #9CA3AF' });
        const label = document.createElement('div');
        label.className = big ? 'fo-kicker !text-force-black mt-[1vh]' : 'fo-kicker !text-gray-300 mt-[.5vh]';
        label.style.fontSize = big ? '1.8vh' : '1.3vh';
        label.textContent = `${String(plate.kg).replace('.', ',')} kg`;
        column.append(box, label);
        container.append(column);
    });
}

function plateWarning(chargement) {
    if (!chargement || chargement.possible) return null;
    return chargement.reste < 0
        ? 'Charge plus légère que la barre et les colliers : vérifier la barre.'
        : `Impossible à charger exactement : il manque ${String(chargement.reste).replace('.', ',')} kg par côté.`;
}

/** Lit l'état, puis le relit à chaque changement (temps réel) et toutes les 20 s. */
function follow(root, render, tickMs = 250) {
    let state = null;
    const competitionId = root.dataset.competitionId;

    async function refresh() {
        const response = await fetch(root.dataset.stateUrl, { headers: { Accept: 'application/json' } });
        state = await response.json();
        clockOffset = new Date(state.serveurMaintenant ?? Date.now()).getTime() - Date.now();
        syncClock(state.serveurMaintenant);
        render(state);
    }

    if (window.Echo && competitionId) {
        window.Echo.channel(`competition.${competitionId}`).listen('.competition.updated', () => refresh());
        window.Echo.connector.pusher.connection.bind('connected', () => refresh());
    }
    // Chrono, compte à rebours et fin d'affichage des lampes.
    setInterval(() => { if (state) render(state); }, tickMs);
    setInterval(() => refresh().catch(() => {}), 20000);
    refresh().catch(() => {});
}

function showOnly(ids, visible) {
    ids.forEach((id) => $(id)?.classList.toggle('hidden', id !== visible));
}

// ——— Écran salle (et scènes OBS « preparation » / « pause ») ———
function salle(root) {
    const mode = root.dataset.mode || 'salle';
    const panels = ['s-message', 's-finished', 's-pause', 's-platform'];

    function message(text) {
        showOnly(panels, 's-message');
        $('s-message-text').textContent = text;
        $('s-sheet-block').classList.add('hidden');
    }

    function pause(state) {
        showOnly(panels, 's-pause');
        $('s-sheet-block').classList.add('hidden');
        const p = state.competition.pause;
        const seconds = remainingSeconds(p);
        $('s-pause-headline').textContent = pauseHeadline(p, state.prochainGroupe);
        $('s-pause-countdown').textContent = formatDuration(seconds);
        $('s-pause-countdown').classList.toggle('text-force-red', seconds <= 60);
        $('s-pause-countdown-block').classList.toggle('hidden', seconds === 0);
        $('s-pause-over').classList.toggle('hidden', seconds !== 0);
    }

    function sheet(state, highlight) {
        const rows = state.feuille ?? [];
        $('s-sheet-block').classList.toggle('hidden', rows.length === 0 || mode !== 'salle');
        $('s-total-head').textContent = state.lifts?.length > 1 ? 'Total' : 'Meilleur';
        $('s-sheet').innerHTML = rows.slice(0, 14).map((row) => {
            const cells = [1, 2, 3].map((n) => {
                const a = row.essais.find((e) => e.numero === n);
                if (!a) return '<td></td>';
                const kg = a.statut === 'a_venir' ? a.charge : (a.charge ?? a.charge_effective);
                return `<td class="text-center py-[.3vh]"><span class="essai essai-${kg === null ? 'vide' : a.statut}">${kg === null ? '—' : number(kg)}</span></td>`;
            }).join('');
            const total = row.sans_total ? '<span class="text-force-red">—</span>' : (row.total === null ? '' : number(row.total));
            return `<tr class="${row.id === highlight ? 'bg-force-gray' : ''}">
                <td class="py-[.3vh] tabular-nums text-gray-500">${escapeHtml(row.lot ?? '')}</td>
                <td class="font-semibold truncate">${escapeHtml(row.nom_complet)}</td>${cells}
                <td class="text-right font-display tabular-nums">${total}</td></tr>`;
        }).join('');
    }

    function platform(state, attempt, kind) {
        showOnly(panels, 's-platform');
        $('s-kicker').textContent = { live: 'Sur le plateau', next: 'Prochain essai', decision: 'Décision' }[kind];
        $('s-dot').classList.toggle('hidden', kind !== 'live');
        $('s-firstname').textContent = attempt.prenom;
        $('s-lastname').textContent = attempt.nom;
        $('s-category').textContent = [attempt.categorie, attempt.lot ? `Lot ${attempt.lot}` : null].filter(Boolean).join(' • ').toUpperCase();
        $('s-attempt').textContent = `${LIFT_SHORT[attempt.mouvement]} · essai ${attempt.numero}`;
        setCharge($('s-charge'), attempt.charge_effective ?? attempt.charge);

        const clock = kind === 'live' ? secondsLeft(state.horloge_fin) : null;
        $('s-clock').classList.toggle('hidden', clock === null);
        if (clock !== null) {
            $('s-clock').textContent = mmss(clock);
            $('s-clock').classList.toggle('text-force-red', clock <= 10);
        }
        const records = kind === 'decision' && attempt.statut !== 'valide' ? null : recordText(attempt);
        $('s-records').classList.toggle('hidden', !records);
        $('s-records').className = `${records && attempt.records_battus ? 'fo-band' : 'fo-band-black'} mt-[2.5vh]${records ? '' : ' hidden'}`;
        $('s-records').firstElementChild.textContent = records ?? '';
        $('s-lights-block').classList.toggle('hidden', kind !== 'decision');
        $('s-idle').classList.toggle('hidden', kind !== 'next');
        if (kind === 'decision') {
            lights($('s-lights'), attempt, '14vh');
            $('s-verdict').textContent = attempt.statut === 'valide' ? 'Essai valide' : 'Essai refusé';
            $('s-verdict').className = `font-display mt-[3vh] ${attempt.statut === 'valide' ? '' : 'text-force-red'}`;
        }
        sheet(state, attempt.athlete_id);
    }

    follow(root, (state) => {
        $('s-where').textContent = whereLine(state);
        if (!state.ipf) return message('Compétition IPF non active');
        const pauseActive = state.competition.pause && state.competition.pause.statut !== 'aucune';

        if (mode === 'pause') return pauseActive ? pause(state) : message('Aucune pause en cours');
        if (state.competition.statut === 'terminee' || state.termine) {
            showOnly(panels, 's-finished');
            $('s-sheet-block').classList.add('hidden');
            return undefined;
        }
        if (mode === 'preparation') return state.prochain ? platform(state, state.prochain, 'next') : message('Aucun essai en attente');
        if (state.en_cours) return platform(state, state.en_cours, 'live');
        const decision = recentDecision(state);
        if (decision) return platform(state, decision, 'decision');
        if (pauseActive) return pause(state);
        return state.prochain ? platform(state, state.prochain, 'next') : message('En attente');
    });
}

// ——— Bandeau OBS ———
function bandeau(root) {
    follow(root, (state) => {
        const decision = recentDecision(state, 30);
        const attempt = state.en_cours ?? decision ?? state.prochain;
        $('b-kicker').textContent = state.en_cours ? 'Sur le plateau' : decision ? 'Décision' : 'Prochain essai';
        $('b-dot').classList.toggle('hidden', !state.en_cours);
        $('b-firstname').textContent = attempt?.prenom ?? '—';
        $('b-lastname').textContent = attempt?.nom ?? '';
        $('b-category').textContent = attempt ? (attempt.categorie ?? '').toUpperCase() || ' ' : ' ';
        $('b-attempt').textContent = attempt ? `${LIFT_SHORT[attempt.mouvement]} · essai ${attempt.numero}` : 'Essai';
        setCharge($('b-charge'), attempt ? (attempt.charge_effective ?? attempt.charge) : null);
        const records = attempt && !(decision && attempt.statut !== 'valide') ? recordText(attempt) : null;
        $('b-records').classList.toggle('hidden', !records);
        $('b-records').textContent = records ?? '';

        const clock = state.en_cours ? secondsLeft(state.horloge_fin) : null;
        $('b-clock').classList.toggle('hidden', Boolean(decision) || clock === null);
        $('b-lights').classList.toggle('hidden', !decision);
        if (clock !== null) $('b-clock').textContent = mmss(clock);
        if (decision) lights($('b-lights'), decision, 'min(30vh, 5vw)');

        const next = state.en_cours || decision ? state.prochain : state.suivants?.[0];
        $('b-next').textContent = next?.nom_complet ?? '—';
        $('b-next-details').textContent = next ? `${LIFT_SHORT[next.mouvement]} ${next.numero} • ${kgText(next.charge_effective)}` : '';
    });
}

// ——— Chargeurs-pareurs ———
function chargeurs(root) {
    function state(text, live) {
        $('c-state').className = live ? 'fo-band' : 'fo-band-black';
        $('c-state').firstElementChild.textContent = text;
    }

    follow(root, (s) => {
        $('c-where').textContent = whereLine(s);
        const attempt = s.en_cours ?? s.prochain;
        const following = s.en_cours ? [s.prochain, ...(s.suivants ?? [])].filter(Boolean) : (s.suivants ?? []);

        if (!s.ipf || s.termine || s.competition.statut === 'terminee' || !attempt) {
            state(s.termine ? 'Terminé' : 'En attente', false);
            $('c-message').classList.remove('hidden');
            $('c-attempt').classList.add('hidden');
            $('c-next').classList.add('hidden');
            $('c-message-text').textContent = s.termine ? 'Tous les essais sont passés' : 'Aucun essai en attente';
            return;
        }

        state(s.en_cours ? 'Sur le plateau' : 'À préparer', Boolean(s.en_cours));
        $('c-message').classList.add('hidden');
        $('c-attempt').classList.remove('hidden');
        $('c-name').textContent = attempt.nom_complet;
        $('c-attempt-label').textContent = `${LIFT_SHORT[attempt.mouvement]} · essai ${attempt.numero}`;
        setCharge($('c-charge'), attempt.charge_effective);
        plates($('c-plates'), attempt.chargement, true);
        const warning = plateWarning(attempt.chargement);
        $('c-plates-warning').classList.toggle('hidden', !warning);
        $('c-plates-warning').textContent = warning ?? '';

        $('c-rack-block').classList.toggle('hidden', !attempt.rack);
        if (attempt.rack) {
            $('c-rack-label').textContent = attempt.mouvement === 'squat' ? 'Hauteur rack squat' : 'Hauteur rack bench';
            $('c-rack').textContent = attempt.rack.hauteur ?? '—';
            $('c-securites').textContent = attempt.rack.securites ?? '—';
            // Pas de sécurités au squat.
            $('c-securites-block').classList.toggle('hidden', attempt.mouvement === 'squat');
        }

        $('c-next').classList.toggle('hidden', following.length === 0);
        // L'actuel et juste le prochain.
        $('c-next-list').replaceChildren(...following.slice(0, 1).map((a) => {
            const li = document.createElement('li');
            li.className = 'flex items-center gap-[2vw]';
            li.innerHTML = `<span class="font-display truncate leading-[1.2] pt-[.2em]" style="font-size: 3.6vh"></span>
                <span class="font-display shrink-0" style="font-size: 4.4vh"></span>
                <span class="flex items-start gap-[.5vw] shrink-0"></span>
                <span class="fo-kicker !text-gray-300 ml-auto shrink-0" style="font-size: 1.6vh"></span>`;
            li.children[0].textContent = a.nom_complet;
            li.children[1].textContent = kgText(a.charge_effective);
            plates(li.children[2], a.chargement, false);
            li.children[3].textContent = !a.rack ? '' : a.mouvement === 'squat'
                ? `Rack ${a.rack.hauteur ?? '—'}`
                : `Rack ${a.rack.hauteur ?? '—'} · sécu ${a.rack.securites ?? '—'}`;
            if (a.charge_effective !== attempt.charge_effective) li.children[1].classList.add('text-force-red');
            return li;
        }));
    }, 1000);
}

// ——— Salle de chauffe ———
function chauffe(root) {
    follow(root, (s) => {
        $('w-where').firstElementChild.textContent = whereLine(s) || '—';
        const current = s.en_cours;
        $('w-current').classList.toggle('hidden', !current);
        if (current) {
            $('w-current-name').textContent = `${current.nom_complet} — ${LIFT_SHORT[current.mouvement]} ${current.numero}`;
            $('w-current-charge').textContent = kgText(current.charge_effective);
        }

        // Chrono de l'essai en cours, recalé sur l'horloge du serveur.
        const clock = current ? secondsLeft(s.horloge_fin) : null;
        $('w-clock').classList.toggle('hidden', clock === null);
        if (clock !== null) {
            $('w-clock').textContent = mmss(clock);
            $('w-clock').classList.toggle('text-force-red', clock <= 10);
        }

        // Pause : le temps restant avant la reprise.
        const p = s.competition?.pause;
        const paused = p && p.statut !== 'aucune';
        $('w-pause').classList.toggle('hidden', !paused);
        if (paused) {
            $('w-pause-headline').textContent = pauseHeadline(p, s.prochainGroupe);
            $('w-pause-countdown').textContent = remainingSeconds(p) > 0 ? formatDuration(remainingSeconds(p)) : 'Reprise imminente';
        }

        const waiting = (s.ordre ?? []).filter((a) => a.statut === 'a_venir');
        const empty = !s.ipf || s.termine || waiting.length === 0;
        $('w-message').classList.toggle('hidden', !empty);
        $('w-list').classList.toggle('hidden', empty);
        $('w-note').classList.toggle('hidden', empty);
        $('w-message-text').textContent = s.termine ? 'Tous les essais sont passés' : 'Fin du tour : en attente des annonces';

        $('w-list').innerHTML = waiting.map((a, index) => `
            <li class="flex items-center gap-3 md:gap-[2vw] py-2 md:py-[1vh] border-b border-black/10 ${index < 3 ? 'font-bold' : ''}">
                <span class="w-8 md:w-[4vw] font-display text-force-red text-xl md:text-[3.4vh]">${index + 1}</span>
                <span class="flex-1 min-w-0 truncate leading-[1.2] pt-[.2em] font-display text-xl md:text-[3.6vh]">${escapeHtml(a.nom_complet)}</span>
                <span class="fo-kicker shrink-0 text-[.6rem] md:text-[1.6vh]">Lot ${escapeHtml(a.lot ?? '—')} · essai ${a.numero}</span>
                <span class="font-display shrink-0 w-24 md:w-[12vw] text-right text-xl md:text-[3.6vh] ${a.charge === null ? 'text-gray-400' : ''}">${kgText(a.charge_effective)}</span>
            </li>`).join('');
    }, 1000);
}

const screens = {
    'ipf-salle-root': salle,
    'ipf-bandeau-root': bandeau,
    'ipf-chargeurs-root': chargeurs,
    'ipf-chauffe-root': chauffe,
};
Object.entries(screens).forEach(([id, start]) => { const root = $(id); if (root) start(root); });
