import './bootstrap';

const root = document.getElementById('regie-root');

if (root) {
    const competitionId = root.dataset.competitionId;
    const urls = {
        live: root.dataset.liveUrl,
        start: root.dataset.startUrl,
        finish: root.dataset.finishUrl,
        increment: root.dataset.incrementUrl,
        decrement: root.dataset.decrementUrl,
    };

    const el = {
        loading: document.getElementById('regie-loading'),
        content: document.getElementById('regie-content'),
        idle: document.getElementById('regie-idle'),
        idleName: document.getElementById('regie-idle-name'),
        idleCategory: document.getElementById('regie-idle-category'),
        idleCharge: document.getElementById('regie-idle-charge'),
        idleEmpty: document.getElementById('regie-idle-empty'),
        idleWarning: document.getElementById('regie-idle-warning'),
        startBtn: document.getElementById('regie-start-btn'),
        active: document.getElementById('regie-active'),
        athleteName: document.getElementById('regie-athlete-name'),
        athleteCategory: document.getElementById('regie-athlete-category'),
        charge: document.getElementById('regie-charge'),
        counter: document.getElementById('regie-counter'),
        minusBtn: document.getElementById('regie-minus'),
        plusBtn: document.getElementById('regie-plus'),
        finishBtn: document.getElementById('regie-finish-btn'),
        previous: document.getElementById('regie-previous'),
        next: document.getElementById('regie-next'),
        error: document.getElementById('regie-error'),
    };

    let state = null;
    let busy = false;

    function categoryLine(athlete) {
        if (!athlete) return '—';
        const parts = [athlete.age_category, athlete.weight_category].filter(Boolean);
        return parts.join(' • ');
    }

    function formatCharge(charge) {
        if (charge === null || charge === undefined) return '— kg';
        const n = parseFloat(charge);
        return (Number.isInteger(n) ? n : n.toFixed(1)) + ' kg';
    }

    // Prénom en noir, NOM en rouge incliné (charte), sans innerHTML.
    function setName(node, athlete) {
        node.replaceChildren();
        if (!athlete) {
            node.textContent = '—';
            return;
        }
        const last = document.createElement('span');
        last.className = 'text-force-red fo-skew';
        last.textContent = athlete.nom;
        node.append(`${athlete.prenom} `, last);
    }

    function showError(message) {
        if (!message) {
            el.error.classList.add('hidden');
            return;
        }
        el.error.textContent = message;
        el.error.classList.remove('hidden');
    }

    function render() {
        el.loading.classList.add('hidden');
        el.content.classList.remove('hidden');
        showError(null);

        if (state.currentAthlete && state.currentPassage) {
            el.idle.classList.add('hidden');
            el.active.classList.remove('hidden');

            setName(el.athleteName, state.currentAthlete);
            el.athleteCategory.textContent = categoryLine(state.currentAthlete);
            el.charge.textContent = formatCharge(state.currentAthlete.charge);
            el.counter.textContent = state.currentPassage.repetitions;
        } else {
            el.active.classList.add('hidden');
            el.idle.classList.remove('hidden');

            if (state.nextAthlete) {
                el.idleEmpty.classList.add('hidden');
                el.startBtn.classList.remove('hidden');
                setName(el.idleName, state.nextAthlete);
                el.idleCategory.textContent = categoryLine(state.nextAthlete);
                el.idleCharge.textContent = formatCharge(state.nextAthlete.charge);
                el.idleWarning?.classList.toggle('hidden', !isUnranked(state.nextAthlete));
                el.startBtn.disabled = false;
            } else {
                el.idleEmpty.classList.remove('hidden');
                el.startBtn.classList.add('hidden');
                setName(el.idleName, null);
                el.idleCategory.textContent = '—';
                el.idleCharge.textContent = '— kg';
                el.idleWarning?.classList.add('hidden');
            }
        }

        // Même format pour « Précédent » et « Prochain » : nom — catégorie · barre.
        const summary = (athlete) => `${athlete.nom_complet} — ${categoryLine(athlete)} · ${formatCharge(athlete.charge)}`;
        el.previous.textContent = state.previousAthlete ? summary(state.previousAthlete) : '—';
        el.next.textContent = state.currentAthlete && state.nextAthlete ? summary(state.nextAthlete) : '—';
    }

    async function refresh() {
        const response = await fetch(urls.live, { headers: { Accept: 'application/json' } });
        state = await response.json();
        render();
    }

    async function guarded(action) {
        if (busy) return;
        busy = true;
        try {
            await action();
        } catch (e) {
            const message = e?.response?.data?.message ?? 'Une erreur est survenue.';
            showError(message);
            await refresh();
        } finally {
            busy = false;
        }
    }

    // Sans catégorie de poids ET d'âge, l'athlète ne peut pas être classé.
    function isUnranked(athlete) {
        return !athlete.category_label;
    }

    el.startBtn?.addEventListener('click', () => {
        const athlete = state.nextAthlete;
        if (isUnranked(athlete) && !window.confirm(
            athlete.nom_complet + " n'a pas de catégorie complète : son résultat n'apparaîtra pas au classement.\n\nDémarrer quand même ?"
        )) {
            return;
        }

        guarded(async () => {
            await window.axios.post(urls.start, { athlete_id: athlete.id });
            await refresh();
        });
    });

    el.finishBtn?.addEventListener('click', () => {
        if (!window.confirm('Terminer le passage de ' + state.currentAthlete.nom_complet + ' ?')) {
            return;
        }

        guarded(async () => {
            await window.axios.post(urls.finish, { passage_id: state.currentPassage.id });
            await refresh();
        });
    });

    function bump(direction) {
        guarded(async () => {
            const url = direction === 1 ? urls.increment : urls.decrement;
            const response = await window.axios.post(url, { passage_id: state.currentPassage.id });
            state.currentPassage.repetitions = response.data.repetitions;
            el.counter.textContent = state.currentPassage.repetitions;
            el.counter.classList.remove('rep-pop');
            void el.counter.offsetWidth;
            el.counter.classList.add('rep-pop');
        });
    }

    el.plusBtn?.addEventListener('click', () => bump(1));
    el.minusBtn?.addEventListener('click', () => bump(-1));

    document.addEventListener('keydown', (event) => {
        const target = event.target;
        const isFormField = target instanceof HTMLElement && (
            ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName) || target.isContentEditable
        );
        if (isFormField || !state?.currentPassage) return;

        if (event.code === 'Space' || event.key === '+') {
            event.preventDefault();
            bump(1);
        } else if (event.key === '-') {
            event.preventDefault();
            bump(-1);
        }
    });

    if (window.Echo && competitionId) {
        window.Echo.channel(`competition.${competitionId}`)
            .listen('.repetition.updated', (data) => {
                if (state?.currentPassage && data.passage_id === state.currentPassage.id) {
                    state.currentPassage.repetitions = data.repetitions;
                    el.counter.textContent = data.repetitions;
                }
            })
            .listen('.passage.started', () => refresh())
            .listen('.passage.finished', () => refresh())
            .listen('.competition.updated', () => refresh());

        window.Echo.connector.pusher.connection.bind('connected', () => refresh());
    }

    refresh();
}
