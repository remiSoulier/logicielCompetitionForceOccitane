import './bootstrap';

// Écran des chargeurs-pareurs. Sur le banc : l'athlète en cours de passage ;
// entre deux passages : le prochain, dont on prépare la barre. En bas,
// l'athlète d'après, pour anticiper le changement de charge et de réglages.
// Les disques sont ceux à mettre de CHAQUE côté, aux couleurs IPF.
const root = document.getElementById('chargeurs-root');

if (root) {
    const competitionId = root.dataset.competitionId;
    const liveUrl = root.dataset.liveUrl;
    const $ = (id) => document.getElementById(id);

    function formatCharge(charge) {
        const n = parseFloat(charge);
        if (charge === null || charge === undefined || Number.isNaN(n)) return null;
        return Number.isInteger(n) ? String(n) : n.toFixed(1);
    }

    // Chiffre en grand, unité « KG » plus petite (charte).
    function setCharge(node, charge) {
        const value = formatCharge(charge);
        node.textContent = value ?? '—';
        if (value === null) return;
        const unit = document.createElement('span');
        unit.className = 'text-[.4em] ml-[.1em]';
        unit.textContent = 'KG';
        node.append(unit);
    }

    // Réglage non donné à la pesée : un tiret et une mention, jamais une case vide.
    function setSetting(node, hint, value) {
        // Pas de case « Sécurités » au squat.
        if (!node) return;
        node.textContent = value ?? '—';
        node.classList.toggle('text-gray-300', value === null || value === undefined);
        if (hint) hint.textContent = value === null || value === undefined ? 'Non renseigné' : '';
    }

    // Toujours les cinq gros disques, dans le même ordre (les chargeurs lisent
    // par position) ; les petits seulement s'il en faut.
    const ALWAYS = [25, 20, 15, 10, 5];
    const kgLabel = (kg) => String(kg).replace('.', ',');

    function plateBox(plate, big) {
        const box = document.createElement('div');
        box.className = `disque disque-${plate.couleur} font-display${plate.nombre === 0 ? ' disque-vide' : ''}`;
        box.title = `${kgLabel(plate.kg)} kg`;
        box.textContent = plate.nombre;
        if (big) {
            const small = plate.kg < 5;
            box.style.width = small ? '9vh' : '14vh';
            box.style.height = '14vh';
            box.style.fontSize = '9vh';
        } else {
            // Bordure claire : les disques noirs restent visibles sur le bandeau sombre.
            box.style.minWidth = '4.6vh';
            box.style.height = '4.6vh';
            box.style.fontSize = '3.2vh';
            box.style.border = '.25vh solid #9CA3AF';
        }
        return box;
    }

    function renderPlates(container, chargement, big) {
        container.replaceChildren();
        if (!chargement) return;

        const plates = chargement.disques.filter((plate) => (big && ALWAYS.includes(plate.kg)) || plate.nombre > 0);
        if (plates.length === 0) {
            const empty = document.createElement('span');
            empty.className = 'fo-kicker !text-gray-300';
            empty.textContent = 'Barre seule';
            container.append(empty);
            return;
        }

        plates.forEach((plate) => {
            const column = document.createElement('div');
            column.className = 'flex flex-col items-center';
            const label = document.createElement('div');
            label.className = big ? 'fo-kicker !text-force-black mt-[1vh]' : 'fo-kicker !text-gray-300 mt-[.5vh]';
            label.style.fontSize = big ? '1.8vh' : '1.3vh';
            label.textContent = `${kgLabel(plate.kg)} kg`;
            column.append(plateBox(plate, big), label);
            container.append(column);
        });
    }

    function plateWarning(chargement) {
        if (!chargement || chargement.possible) return null;
        return chargement.reste < 0
            ? 'Charge plus légère que la barre et les colliers : vérifier la barre.'
            : `Impossible à charger exactement : il manque ${kgLabel(chargement.reste)} kg par côté.`;
    }

    function categoryLine(athlete) {
        return [athlete.age_category, athlete.weight_category].filter(Boolean).join(' • ').toUpperCase();
    }

    function setState(text, onBench) {
        const band = $('ch-state');
        band.className = onBench ? 'fo-band' : 'fo-band-black';
        band.firstElementChild.textContent = text;
    }

    function showMessage(text) {
        $('ch-message').classList.remove('hidden');
        $('ch-athlete').classList.add('hidden');
        $('ch-next').classList.add('hidden');
        $('ch-message-text').textContent = text;
    }

    function render(state) {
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

        const onBench = Boolean(state.currentAthlete && state.currentPassage);
        const athlete = onBench ? state.currentAthlete : state.nextAthlete;
        const next = onBench ? state.nextAthlete : state.followingAthlete;

        if (!athlete) {
            setState('En attente', false);
            showMessage('Aucun athlète en attente');
            return;
        }

        setState(onBench ? (state.competition.en_place ?? 'Sur le banc') : 'À préparer', onBench);
        // Rack et sécurités : squat et développé couché seulement.
        const rack = state.competition.rack !== false;
        document.querySelectorAll('[data-rack-setting]').forEach((el) => el.classList.toggle('hidden', !rack));
        $('ch-message').classList.add('hidden');
        $('ch-athlete').classList.remove('hidden');
        $('ch-name').textContent = athlete.nom_complet;
        $('ch-category').textContent = categoryLine(athlete);
        setCharge($('ch-charge'), athlete.charge);
        renderPlates($('ch-plates'), athlete.chargement, true);
        const warning = plateWarning(athlete.chargement);
        $('ch-plates-warning').classList.toggle('hidden', !warning);
        $('ch-plates-warning').textContent = warning ?? '';
        setSetting($('ch-rack'), $('ch-rack-hint'), athlete.hauteur_rack);
        setSetting($('ch-securites'), $('ch-securites-hint'), athlete.hauteur_securites);

        $('ch-next').classList.toggle('hidden', !next);
        if (next) {
            $('ch-next-name').textContent = next.nom_complet;
            setCharge($('ch-next-charge'), next.charge);
            renderPlates($('ch-next-plates'), next.chargement, false);
            setSetting($('ch-next-rack'), null, next.hauteur_rack);
            setSetting($('ch-next-securites'), null, next.hauteur_securites);
            $('ch-next-change').classList.toggle('hidden', formatCharge(next.charge) === formatCharge(athlete.charge));
        }
    }

    async function refresh() {
        const response = await fetch(liveUrl, { headers: { Accept: 'application/json' } });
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
