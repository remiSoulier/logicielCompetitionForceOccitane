import './bootstrap';
import { formatDuration, pauseHeadline, remainingSeconds, syncClock } from './pause-clock';

const root = document.getElementById('live-root');

if (root) {
    const competitionId = root.dataset.competitionId;
    const liveUrl = root.dataset.liveUrl;

    const panels = {
        none: document.getElementById('live-none'),
        finished: document.getElementById('live-finished'),
        waiting: document.getElementById('live-waiting'),
        active: document.getElementById('live-active'),
        pause: document.getElementById('live-pause'),
        message: document.getElementById('live-message'),
    };

    const el = {
        waitingFirstname: document.getElementById('live-waiting-firstname'),
        waitingLastname: document.getElementById('live-waiting-lastname'),
        waitingCategory: document.getElementById('live-waiting-category'),
        waitingCharge: document.getElementById('live-waiting-charge'),
        category: document.getElementById('live-category'),
        firstname: document.getElementById('live-firstname'),
        lastname: document.getElementById('live-lastname'),
        nextBar: document.getElementById('live-next-bar'),
        charge: document.getElementById('live-charge'),
        counter: document.getElementById('live-counter'),
        nextName: document.getElementById('live-next-name'),
        nextCategory: document.getElementById('live-next-category'),
    };

    let state = null;
    let lastRepetitions = null;

    function categoryLine(athlete) {
        if (!athlete) return '—';
        return [athlete.age_category, athlete.weight_category].filter(Boolean).join(' • ').toUpperCase();
    }

    function formatCharge(charge) {
        if (charge === null || charge === undefined) return '— KG';
        const n = parseFloat(charge);
        return (Number.isInteger(n) ? n : n.toFixed(1)) + ' KG';
    }

    // Chiffre en grand, unité « KG » plus petite (charte).
    function setCharge(node, charge) {
        const n = parseFloat(charge);
        if (charge === null || charge === undefined || Number.isNaN(n)) {
            node.textContent = '—';
            return;
        }
        node.textContent = Number.isInteger(n) ? n : n.toFixed(1);
        const unit = document.createElement('span');
        unit.className = 'text-[.45em] ml-[.15em]';
        unit.textContent = 'KG';
        node.append(unit);
    }

    function showPanel(name) {
        Object.entries(panels).forEach(([key, node]) => node?.classList.toggle('hidden', key !== name));
        el.nextBar?.classList.toggle('hidden', name !== 'active');
    }

    // Charte : prénom en noir, NOM en rouge plus grand.
    function setName(firstnameEl, lastnameEl, athlete) {
        firstnameEl.textContent = athlete?.prenom ?? '—';
        lastnameEl.textContent = athlete?.nom ?? '';
    }

    // Écran de la salle (« salle ») : passe seul de la préparation au
    // passage et à la pause. Pages fixes pour OBS (une par scène) :
    // « preparation », « passage », « pause ».
    const mode = root.dataset.mode || 'salle';

    function showMessage(text) {
        showPanel('message');
        document.getElementById('live-message-text').textContent = text;
    }

    // Passage en cours, ou (écran « passage ») le dernier résultat.
    function renderPassage(athlete, passage, live) {
        showPanel('active');
        document.getElementById('live-active-kicker').textContent = live ? 'Passage en cours' : 'Dernier passage';
        document.getElementById('live-active-dot').classList.toggle('hidden', !live);
        el.category.textContent = categoryLine(athlete);
        setName(el.firstname, el.lastname, athlete);
        setCharge(el.charge, athlete.charge);

        const reps = passage.repetitions;
        el.counter.textContent = reps;
        if (live && lastRepetitions !== null && reps !== lastRepetitions) {
            el.counter.classList.remove('rep-pop');
            void el.counter.offsetWidth;
            el.counter.classList.add('rep-pop');
        }
        lastRepetitions = live ? reps : null;

        if (state.nextAthlete) {
            el.nextName.textContent = state.nextAthlete.nom_complet;
            el.nextCategory.textContent = `${categoryLine(state.nextAthlete)} • ${formatCharge(state.nextAthlete.charge)}`;
        } else {
            el.nextName.textContent = '—';
            el.nextCategory.textContent = '';
        }
    }

    function renderWaiting() {
        showPanel('waiting');
        setName(el.waitingFirstname, el.waitingLastname, state.nextAthlete);
        el.waitingCategory.textContent = state.nextAthlete ? categoryLine(state.nextAthlete) : 'Aucun athlète en attente';
        setCharge(el.waitingCharge, state.nextAthlete?.charge ?? null);
    }

    function render() {
        if (!state.competition) {
            showPanel('none');
            return;
        }

        const pauseActive = state.competition.pause && state.competition.pause.statut !== 'aucune';
        const onBench = Boolean(state.currentAthlete && state.currentPassage);

        if (mode === 'pause') {
            if (pauseActive) {
                showPanel('pause');
                renderPause();
            } else {
                showMessage('Aucune pause en cours');
            }
            return;
        }

        if (state.competition.statut === 'terminee') {
            showPanel('finished');
            return;
        }

        if (mode === 'preparation') {
            if (state.nextAthlete) renderWaiting();
            else showMessage('Aucun athlète en attente');
            return;
        }

        if (onBench) {
            renderPassage(state.currentAthlete, state.currentPassage, true);
            return;
        }

        if (mode === 'passage') {
            if (state.previousAthlete && state.previousPassage) renderPassage(state.previousAthlete, state.previousPassage, false);
            else showMessage('En attente du premier passage');
            return;
        }

        // Écran de la salle, entre deux passages : la pause, sinon la préparation.
        lastRepetitions = null;
        if (pauseActive) {
            showPanel('pause');
            renderPause();
            return;
        }
        renderWaiting();
    }

    function renderPause() {
        const pause = state.competition.pause;
        const seconds = remainingSeconds(pause);
        document.getElementById('live-pause-headline').textContent = pauseHeadline(pause, state.prochainGroupe);
        document.getElementById('live-pause-countdown').textContent = formatDuration(seconds);
        document.getElementById('live-pause-countdown').classList.toggle('text-force-red', seconds <= 60);
        document.getElementById('live-pause-countdown-block').classList.toggle('hidden', seconds === 0);
        document.getElementById('live-pause-over').classList.toggle('hidden', seconds !== 0);
    }

    // Un +1 reçu pendant une relecture peut être plus récent que la réponse :
    // dans ce cas on relit encore une fois, jusqu'à être à jour.
    let repetitionEvents = 0;

    async function refresh() {
        const eventsBefore = repetitionEvents;
        const response = await fetch(liveUrl, { headers: { Accept: 'application/json' } });
        state = await response.json();
        syncClock(state.serveurMaintenant);
        render();
        if (repetitionEvents !== eventsBefore) refresh();
    }

    setInterval(() => {
        if (state && panels.pause && !panels.pause.classList.contains('hidden')) renderPause();
    }, 250);

    if (window.Echo && competitionId) {
        window.Echo.channel(`competition.${competitionId}`)
            .listen('.repetition.updated', (data) => {
                // Répétition d'un autre plateau : rien à faire ici.
                if (data.plateau_id && root.dataset.plateauId && String(data.plateau_id) !== root.dataset.plateauId) return;
                repetitionEvents++;
                if (state?.currentPassage && data.passage_id === state.currentPassage.id) {
                    state.currentPassage.repetitions = data.repetitions;
                    render();
                } else {
                    // Passage pas encore chargé (+1 juste après « Démarrer ») : on relit.
                    refresh();
                }
            })
            .listen('.passage.started', () => refresh())
            .listen('.passage.finished', () => refresh())
            .listen('.competition.updated', () => refresh());

        window.Echo.connector.pusher.connection.bind('connected', () => refresh());
    }

    refresh();
    setInterval(refresh, 30000);
}
