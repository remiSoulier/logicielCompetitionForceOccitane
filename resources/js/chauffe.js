import './bootstrap';

// Écran de la salle de chauffe : l'athlète sur le banc, puis les prochains
// dans l'ordre de passage, avec leur rang (1 = le prochain à passer).
// Un intertitre marque chaque changement de groupe. La liste suit en direct
// les passages, les forfaits et les changements d'ordre.
const root = document.getElementById('chauffe-root');

if (root) {
    const competitionId = root.dataset.competitionId;
    const chauffeUrl = root.dataset.chauffeUrl;
    const $ = (id) => document.getElementById(id);

    function categoryLine(athlete) {
        return [athlete.age_category, athlete.weight_category].filter(Boolean).join(' • ').toUpperCase();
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
        row.className = 'flex items-center gap-[1.5vw] mt-[.8vh] mb-[.4vh] first:mt-0';
        const label = document.createElement('div');
        label.className = 'fo-kicker !text-force-red shrink-0';
        label.style.fontSize = '1.6vh';
        label.textContent = name ?? 'Sans groupe';
        const rule = document.createElement('div');
        rule.className = 'flex-1 h-[.25vh] bg-force-red/40';
        row.append(label, rule);
        return row;
    }

    // Les trois prochains ressortent : ce sont eux qui doivent finir de s'échauffer.
    function athleteRow(athlete) {
        const soon = athlete.rang <= 3;
        const row = document.createElement('li');
        row.className = `flex items-center gap-[2vw] px-[1.5vw] py-[.4vh] border-b border-black/10 ${soon ? 'bg-white shadow-sm' : ''}`;

        const rank = document.createElement('div');
        rank.className = `fo-rank shrink-0 ${athlete.rang === 1 ? 'fo-rank-podium' : ''}`;
        rank.style.fontSize = '2vh';
        rank.textContent = athlete.rang;

        const name = document.createElement('div');
        name.className = 'font-display truncate min-w-0';
        name.style.fontSize = soon ? '3.8vh' : '3.2vh';
        name.textContent = athlete.nom_complet;

        const club = document.createElement('div');
        club.className = 'text-gray-500 truncate min-w-0';
        club.style.fontSize = '2vh';
        club.textContent = athlete.club ?? '';

        const category = document.createElement('div');
        category.className = 'fo-kicker !text-force-black ml-auto shrink-0 text-right';
        category.style.fontSize = '1.7vh';
        category.textContent = categoryLine(athlete);

        row.append(rank, name, club, category);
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
            $('cf-current-category').textContent = categoryLine(current);
        }

        const paused = (state.competition.pause?.statut ?? 'aucune') !== 'aucune';
        setState(paused ? 'Pause' : current ? 'En cours' : 'En attente', !paused && Boolean(current));

        if (state.attente.length === 0) {
            showMessage(current ? 'Dernier athlète sur le banc' : 'Aucun athlète en attente');
            return;
        }

        $('cf-message').classList.add('hidden');
        $('cf-list').classList.remove('hidden');
        renderList(state.attente);
    }

    async function refresh() {
        const response = await fetch(chauffeUrl, { headers: { Accept: 'application/json' } });
        render(await response.json());
    }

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
