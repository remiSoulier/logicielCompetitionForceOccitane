import { formatDuration, pauseHeadline, remainingSeconds, syncClock } from './pause-clock';

// Page de gestion de la pause : démarrer, arrêter / reprendre, ajuster, terminer.
const root = document.getElementById('pause-gestion');

if (root) {
    const $ = (id) => document.getElementById(id);
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    let pause = null;
    let nextGroup = null;
    let busy = false;

    const stateLabels = {
        aucune: 'Aucune pause en cours',
        en_cours: 'Pause en cours',
        suspendue: 'Minuteur arrêté',
        depassee: 'Temps écoulé · en attente du passage suivant',
    };

    function render() {
        const statut = pause?.statut ?? 'aucune';
        const active = statut !== 'aucune';
        const seconds = remainingSeconds(pause);

        $('g-state').textContent = stateLabels[statut];
        $('g-headline').textContent = active ? pauseHeadline(pause, nextGroup) : '—';
        $('g-countdown').textContent = active ? formatDuration(seconds) : '00:00';
        $('g-countdown').classList.toggle('text-force-red', active && seconds <= 60);
        $('g-countdown').classList.toggle('opacity-25', !active);
        $('g-hint').textContent = statut === 'depassee' ? 'Les écrans affichent « Reprise imminente »' : ' ';

        $('g-start').classList.toggle('hidden', active);
        $('g-controls').classList.toggle('hidden', !active);
        $('g-toggle').textContent = statut === 'suspendue' ? 'Reprendre le minuteur' : 'Arrêter le minuteur';
    }

    function showError(message) {
        $('g-error').textContent = message ?? '';
        $('g-error').classList.toggle('hidden', !message);
    }

    async function send(body) {
        if (busy) return;
        busy = true;
        showError(null);
        try {
            const response = await fetch(root.dataset.updateUrl, {
                method: 'POST',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify(body),
            });
            const data = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(data.message || 'Action impossible.');
            syncClock(data.serveurMaintenant);
            pause = data.pause;
            render();
        } catch (e) {
            showError(e.message);
        } finally {
            busy = false;
        }
    }

    async function refresh() {
        try {
            const response = await fetch(root.dataset.liveUrl, { headers: { Accept: 'application/json' } });
            const state = await response.json();
            syncClock(state.serveurMaintenant);
            pause = state.competition?.pause ?? null;
            nextGroup = state.prochainGroupe;
            render();
        } catch {
            // Nouvel essai au prochain rafraîchissement.
        }
    }

    // Durées proposées : un clic remplit le champ.
    root.querySelectorAll('[data-minutes]').forEach((button) => {
        button.addEventListener('click', () => {
            root.querySelectorAll('[data-minutes]').forEach((b) => b.setAttribute('aria-pressed', String(b === button)));
            $('g-minutes').value = button.dataset.minutes;
        });
    });
    $('g-minutes').addEventListener('input', () => {
        root.querySelectorAll('[data-minutes]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.minutes === $('g-minutes').value)));
    });

    $('g-start').addEventListener('submit', (e) => {
        e.preventDefault();
        send({ action: 'demarrer', minutes: Number($('g-minutes').value), message: $('g-message').value.trim() || null });
    });
    root.querySelectorAll('[data-adjust]').forEach((button) => {
        button.addEventListener('click', () => send({ action: 'ajuster', secondes: Number(button.dataset.adjust) }));
    });
    $('g-toggle').addEventListener('click', () => send({ action: pause?.statut === 'suspendue' ? 'reprendre' : 'suspendre' }));
    $('g-end').addEventListener('click', () => send({ action: 'terminer' }));

    // Un autre appareil (ou la régie qui démarre un passage) change la pause.
    if (window.Echo) {
        window.Echo.channel(`competition.${root.dataset.competitionId}`)
            .listen('.competition.updated', () => refresh())
            .listen('.passage.started', () => refresh());
    }

    refresh();
    setInterval(render, 250);
    setInterval(refresh, 30000);
}
