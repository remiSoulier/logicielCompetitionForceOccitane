import './bootstrap';
import { formatDuration, pauseHeadline, remainingSeconds, syncClock } from './pause-clock';

// Écran de la salle de chauffe : l'athlète sur le banc, puis les prochains
// dans l'ordre de passage, avec leur rang (1 = le prochain à passer) et leur barre.
// Un intertitre marque chaque changement de groupe. La liste suit en direct
// les passages, les forfaits et les changements d'ordre.
const root = document.getElementById('chauffe-root');

if (root) {
    const competitionId = root.dataset.competitionId;
    const chauffeUrl = root.dataset.chauffeUrl;
    const $ = (id) => document.getElementById(id);

    // « 100 KG » : la barre de l'athlète ; un tiret si elle n'est pas encore choisie.
    function barLabel(athlete) {
        const n = parseFloat(athlete.charge);
        if (athlete.charge === null || athlete.charge === undefined || Number.isNaN(n)) return '—';
        return `${Number.isInteger(n) ? n : n.toFixed(1).replace('.', ',')} KG`;
    }

    function setState(text, red) {
        const band = $('cf-state');
        band.className = `${red ? 'fo-band' : 'fo-band-black'} shrink-0`;
        band.firstElementChild.textContent = text;
    }

    function showMessage(text) {
        $('cf-message').classList.remove('hidden');
        $('cf-list').classList.add('hidden');
        $('cf-message-text').textContent = text;
    }

    function groupRow(name) {
        const row = document.createElement('li');
        row.className = 'flex items-center gap-2 md:gap-[1.5vw] mt-3 mb-1 md:mt-[.8vh] md:mb-[.4vh] first:mt-0';
        const label = document.createElement('div');
        label.className = 'fo-kicker !text-force-red shrink-0';
        label.style.fontSize = 'var(--cf-group)';
        label.textContent = name ?? 'Sans groupe';
        const rule = document.createElement('div');
        rule.className = 'flex-1 h-px md:h-[.25vh] bg-force-red/40';
        row.append(label, rule);
        return row;
    }

    // Les trois prochains ressortent : ce sont eux qui doivent finir de s'échauffer.
    function athleteRow(athlete) {
        const soon = athlete.rang <= 3;
        const row = document.createElement('li');
        row.className = `flex items-center gap-3 md:gap-[2vw] px-2 md:px-[1.5vw] py-1.5 md:py-[.4vh] border-b border-black/10 ${soon ? 'bg-white shadow-sm' : ''}`;

        const rank = document.createElement('div');
        rank.className = `fo-rank shrink-0 ${athlete.rang === 1 ? 'fo-rank-podium' : ''}`;
        rank.style.fontSize = 'var(--cf-rank)';
        rank.textContent = athlete.rang;

        const name = document.createElement('div');
        name.className = 'font-display truncate leading-[1.2] pt-[.2em] min-w-0';
        name.style.fontSize = soon ? 'var(--cf-name-soon)' : 'var(--cf-name)';
        name.textContent = athlete.nom_complet;

        const bar = document.createElement('div');
        bar.className = `font-display ml-auto shrink-0 text-right ${athlete.rang === 1 ? 'text-force-red' : ''}`;
        bar.style.fontSize = soon ? 'var(--cf-name-soon)' : 'var(--cf-name)';
        bar.textContent = barLabel(athlete);

        row.append(rank, name, bar);
        return row;
    }

    function renderList(waiting) {
        const list = $('cf-list');
        list.replaceChildren();
        // Intertitres seulement s'il y a des groupes : sinon une liste simple.
        const withGroups = waiting.some((athlete) => athlete.groupe);
        let group;
        waiting.forEach((athlete, index) => {
            if (withGroups && (index === 0 || athlete.groupe !== group)) list.append(groupRow(athlete.groupe));
            group = athlete.groupe;
            list.append(athleteRow(athlete));
        });
    }

    function render(state) {
        $('cf-current').classList.add('hidden');

        if (!state.competition) {
            setState('—', false);
            showMessage('Aucune compétition configurée');
            return;
        }

        if (state.competition.statut === 'terminee') {
            setState('Terminé', false);
            showMessage('Compétition terminée');
            return;
        }

        const current = state.currentAthlete;
        if (current) {
            $('cf-current').classList.remove('hidden');
            $('cf-current-name').textContent = current.nom_complet;
            $('cf-current-bar').textContent = barLabel(current);
        }

        const paused = (state.competition.pause?.statut ?? 'aucune') !== 'aucune';
        setState(paused ? 'Pause' : current ? 'En cours' : 'En attente', !paused && Boolean(current));
        renderPause(state);

        if (state.attente.length === 0) {
            showMessage(current ? 'Dernier athlète en place' : 'Aucun athlète en attente');
            return;
        }

        $('cf-message').classList.add('hidden');
        $('cf-list').classList.remove('hidden');
        renderList(state.attente);
    }

    // Pause : le temps restant avant la reprise, compté chaque seconde.
    let lastState = null;
    function renderPause(state) {
        lastState = state;
        const p = state.competition?.pause;
        const paused = p && p.statut !== 'aucune';
        $('cf-pause').classList.toggle('hidden', !paused);
        if (!paused) return;
        const seconds = remainingSeconds(p);
        $('cf-pause-headline').textContent = pauseHeadline(p, state.prochainGroupe);
        $('cf-pause-countdown').textContent = seconds > 0 ? formatDuration(seconds) : 'Reprise imminente';
    }

    async function refresh() {
        const response = await fetch(chauffeUrl, { headers: { Accept: 'application/json' } });
        const state = await response.json();
        syncClock(state.serveurMaintenant);
        render(state);
    }

    setInterval(() => { if (lastState) renderPause(lastState); }, 1000);

    if (window.Echo && competitionId) {
        window.Echo.channel(`competition.${competitionId}`)
            .listen('.passage.started', () => refresh())
            .listen('.passage.finished', () => refresh())
            .listen('.competition.updated', () => refresh());

        window.Echo.connector.pusher.connection.bind('connected', () => refresh());
    }

    refresh();
    setInterval(refresh, 30000);
}
