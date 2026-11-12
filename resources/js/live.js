import './bootstrap';

const root = document.getElementById('live-root');

if (root) {
    const competitionId = root.dataset.competitionId;
    const liveUrl = root.dataset.liveUrl;

    const panels = {
        none: document.getElementById('live-none'),
        finished: document.getElementById('live-finished'),
        waiting: document.getElementById('live-waiting'),
        active: document.getElementById('live-active'),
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

    function render() {
        if (!state.competition) {
            showPanel('none');
            return;
        }

        if (state.competition.statut === 'terminee') {
            showPanel('finished');
            return;
        }

        if (state.currentAthlete && state.currentPassage) {
            showPanel('active');
            el.category.textContent = categoryLine(state.currentAthlete);
            setName(el.firstname, el.lastname, state.currentAthlete);
            setCharge(el.charge, state.currentAthlete.charge);

            const reps = state.currentPassage.repetitions;
            el.counter.textContent = reps;
            if (lastRepetitions !== null && reps !== lastRepetitions) {
                el.counter.classList.remove('rep-pop');
                void el.counter.offsetWidth;
                el.counter.classList.add('rep-pop');
            }
            lastRepetitions = reps;

            if (state.nextAthlete) {
                el.nextName.textContent = state.nextAthlete.nom_complet;
                el.nextCategory.textContent = `${categoryLine(state.nextAthlete)} • ${formatCharge(state.nextAthlete.charge)}`;
            } else {
                el.nextName.textContent = '—';
                el.nextCategory.textContent = '';
            }

            return;
        }

        lastRepetitions = null;

        if (state.nextAthlete) {
            showPanel('waiting');
            setName(el.waitingFirstname, el.waitingLastname, state.nextAthlete);
            el.waitingCategory.textContent = categoryLine(state.nextAthlete);
            setCharge(el.waitingCharge, state.nextAthlete.charge);
        } else {
            showPanel('waiting');
            setName(el.waitingFirstname, el.waitingLastname, null);
            el.waitingCategory.textContent = 'Aucun athlète en attente';
            setCharge(el.waitingCharge, null);
        }
    }

    async function refresh() {
        const response = await fetch(liveUrl, { headers: { Accept: 'application/json' } });
        state = await response.json();
        render();
    }

    if (window.Echo && competitionId) {
        window.Echo.channel(`competition.${competitionId}`)
            .listen('.repetition.updated', (data) => {
                if (state?.currentPassage && data.passage_id === state.currentPassage.id) {
                    state.currentPassage.repetitions = data.repetitions;
                    render();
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
