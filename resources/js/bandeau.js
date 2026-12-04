import './bootstrap';

// Bandeau « Passage » pour OBS : passage en cours, sinon dernier résultat.
const root = document.getElementById('bandeau-root');

if (root) {
    const $ = (id) => document.getElementById(id);
    const competitionId = root.dataset.competitionId;
    let state = null;
    let lastReps = null;

    const categoryLine = (athlete) => [athlete?.age_category, athlete?.weight_category].filter(Boolean).join(' • ').toUpperCase();

    function chargeText(charge) {
        const n = parseFloat(charge);
        return Number.isNaN(n) ? null : (Number.isInteger(n) ? String(n) : n.toFixed(1));
    }

    function render() {
        const live = Boolean(state?.currentAthlete && state?.currentPassage);
        const athlete = live ? state.currentAthlete : state?.previousAthlete;
        const passage = live ? state.currentPassage : state?.previousPassage;

        $('b-dot').classList.toggle('invisible', !live);
        $('b-kicker').textContent = live ? 'Passage en cours' : (athlete ? 'Dernier passage' : 'En attente du premier passage');
        $('b-firstname').textContent = athlete?.prenom ?? (state?.competition?.nom ?? '—');
        $('b-lastname').textContent = athlete?.nom ?? '';
        $('b-category').textContent = athlete ? categoryLine(athlete) : ' ';

        const charge = chargeText(athlete?.charge);
        $('b-charge').textContent = charge ?? '—';
        if (charge) {
            const unit = document.createElement('span');
            unit.className = 'text-[.4em] ml-[.1em]';
            unit.textContent = 'KG';
            $('b-charge').append(unit);
        }

        const reps = passage ? passage.repetitions : null;
        $('b-reps').textContent = reps ?? '—';
        if (live && lastReps !== null && reps !== lastReps) {
            $('b-reps').classList.remove('rep-pop');
            void $('b-reps').offsetWidth;
            $('b-reps').classList.add('rep-pop');
        }
        lastReps = live ? reps : null;

        const next = state?.nextAthlete;
        $('b-next').textContent = next ? next.nom_complet : '—';
        $('b-next-details').textContent = next ? [categoryLine(next), chargeText(next.charge) ? `${chargeText(next.charge)} KG` : null].filter(Boolean).join(' • ') : '';
    }

    // Un +1 reçu pendant une relecture peut être plus récent que la réponse :
    // dans ce cas on relit encore une fois, jusqu'à être à jour.
    let repetitionEvents = 0;

    async function refresh() {
        const eventsBefore = repetitionEvents;
        try {
            const response = await fetch(root.dataset.liveUrl, { headers: { Accept: 'application/json' } });
            state = await response.json();
            render();
            if (repetitionEvents !== eventsBefore) refresh();
        } catch {
            // Nouvel essai au prochain événement ou dans 30 s.
        }
    }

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
