import './bootstrap';

// Page arbitre : choix du poste, lampe blanche ou rouge (avec cartons IPF),
// puis les lampes de tous les arbitres, révélées ensemble.
const root = document.getElementById('arbitre-root');

if (root) {
    const $ = (id) => document.getElementById(id);
    const urls = { state: root.dataset.stateUrl, claim: root.dataset.claimUrl, vote: root.dataset.voteUrl };
    const competitionId = root.dataset.competitionId;
    const RESULT_SECONDS = 12; // lampes affichées après la décision

    const storage = {
        get(key) { try { return localStorage.getItem(key); } catch { return null; } },
        set(key, value) { try { value === null ? localStorage.removeItem(key) : localStorage.setItem(key, value); } catch { /* navigation privée */ } },
    };
    // Identifiant de cet appareil : un poste n'est tenu que par un appareil.
    let device = storage.get('arbitre-appareil');
    if (!device) {
        device = (crypto.randomUUID?.() ?? `${Date.now()}-${Math.random()}`).slice(0, 64);
        storage.set('arbitre-appareil', device);
    }
    // Connecté avec un code d'arbitre : le code fixe le poste.
    const imposed = root.dataset.posteImpose || null;
    let post = imposed ?? storage.get(`arbitre-poste-${competitionId}`);
    let autoClaimed = false;
    let state = null;
    let busy = false;
    let editing = false; // choix des cartons ou modification du vote en cours
    let selectedCards = new Set();
    let clockOffset = 0;

    const kg = (value) => (value === null || value === undefined ? '' : `${Number(value).toLocaleString('fr-FR', { maximumFractionDigits: 2 })} kg`);
    const cardName = { rouge: 'Rouge', bleu: 'Bleu', jaune: 'Jaune' };
    const show = (id, visible) => $(id).classList.toggle('hidden', !visible);

    function showError(message) {
        show('ab-error', Boolean(message));
        $('ab-error').textContent = message ?? '';
    }

    function postLabel(key) {
        return state?.postes.find((p) => p.poste === key)?.libelle ?? '—';
    }

    function renderChoose() {
        $('ab-posts').replaceChildren(...state.postes.map((p) => {
            const wrap = document.createElement('div');
            wrap.className = 'grid gap-1';
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'border-2 border-white py-6 font-display text-3xl disabled:opacity-40 disabled:border-gray-600';
            button.textContent = p.libelle;
            button.disabled = p.pris;
            button.addEventListener('click', () => claim(p.poste, false));
            wrap.append(button);
            if (p.pris) {
                const force = document.createElement('button');
                force.type = 'button';
                force.className = 'text-xs text-gray-400 underline';
                force.textContent = 'Occupé — prendre quand même';
                force.addEventListener('click', () => claim(p.poste, true));
                wrap.append(force);
            }
            return wrap;
        }));
    }

    function chip(card) {
        const span = document.createElement('span');
        span.className = `carton-${card} px-3 py-1 text-xs font-bold uppercase tracking-[.1em]`;
        span.textContent = cardName[card];
        return span;
    }

    function renderCards(lift) {
        const reasons = state.cartons[lift] ?? {};
        $('ab-card-list').replaceChildren(...Object.entries(reasons).map(([card, reason]) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = `carton carton-${card} text-left px-5 py-4`;
            button.setAttribute('aria-pressed', String(selectedCards.has(card)));
            button.innerHTML = '<span class="block font-display text-3xl"></span><span class="block text-sm font-semibold opacity-90"></span>';
            button.children[0].textContent = cardName[card];
            button.children[1].textContent = reason;
            button.addEventListener('click', () => {
                selectedCards.has(card) ? selectedCards.delete(card) : selectedCards.add(card);
                renderCards(lift);
            });
            return button;
        }));
        $('ab-cards-send').disabled = selectedCards.size === 0;
    }

    function renderLights(target, lights) {
        target.replaceChildren(...lights.map((light) => {
            const column = document.createElement('div');
            column.className = 'flex flex-col items-center gap-2';
            const lamp = document.createElement('div');
            lamp.className = `lampe ${light.blanche === null ? 'lampe-vide' : light.blanche ? 'lampe-blanche' : 'lampe-rouge'}`;
            const cards = document.createElement('div');
            cards.className = 'flex flex-col gap-1';
            cards.append(...(light.cartons ?? []).map(chip));
            column.append(lamp, cards);
            return column;
        }));
    }

    function recentResult() {
        const last = state.dernier;
        if (!last?.lumieres || !last.decide_le) return null;
        const age = (Date.now() + clockOffset - new Date(last.decide_le).getTime()) / 1000;
        return age < RESULT_SECONDS ? last : null;
    }

    function render() {
        // Poste imposé par le code et pas encore tenu : on le prend tout seul.
        if (imposed && !state.poste_tenu && !busy && !autoClaimed) {
            autoClaimed = true;
            claim(imposed, true);
            return;
        }

        const choosing = !post || !state.poste_tenu;
        show('ab-choose', choosing);
        show('ab-main', !choosing);
        show('ab-change-post', !choosing && !imposed);
        $('ab-post').textContent = choosing ? state.competition.nom : postLabel(post);

        if (choosing) {
            renderChoose();
            return;
        }

        const attempt = state.essai;
        const result = !attempt ? recentResult() : null;
        const shown = attempt ?? result;

        $('ab-attempt-kicker').textContent = shown ? `${shown.mouvement_libelle} · essai ${shown.numero}` : 'En attente';
        $('ab-athlete').textContent = shown ? shown.nom_complet : '—';
        $('ab-charge').textContent = shown ? kg(shown.charge) : '';

        const cardsOpen = $('ab-cards').dataset.open === '1';
        const voted = attempt && state.mon_vote && !editing;
        show('ab-vote', Boolean(attempt) && !voted && !cardsOpen);
        show('ab-cards', Boolean(attempt) && cardsOpen);
        show('ab-sent', Boolean(voted));
        show('ab-result', !attempt && Boolean(result));
        show('ab-idle', !attempt && !result);

        if (attempt && cardsOpen) renderCards(attempt.mouvement);

        if (voted) {
            const white = state.mon_vote.blanche;
            $('ab-sent-light').className = `lampe ${white ? 'lampe-blanche' : 'lampe-rouge'}`;
            $('ab-sent-text').textContent = white ? 'Blanche envoyée' : 'Rouge envoyée';
            $('ab-sent-cards').replaceChildren(...(state.mon_vote.cartons ?? []).map(chip));
            $('ab-waiting').textContent = `En attente des autres arbitres · ${state.votes_recus} / ${state.votes_attendus}`;
        }

        if (!attempt && result) {
            $('ab-result-title').textContent = 'Décision';
            renderLights($('ab-lights'), result.lumieres);
            $('ab-result-text').textContent = result.statut === 'valide' ? 'Essai valide' : 'Essai refusé';
            $('ab-result-text').className = `font-display text-4xl ${result.statut === 'valide' ? 'text-white' : 'text-force-red'}`;
        }
    }

    function closeCards() {
        $('ab-cards').dataset.open = '0';
        selectedCards = new Set();
    }

    async function refresh() {
        const response = await window.axios.get(urls.state, { params: { poste: post, appareil: device } });
        state = response.data;
        clockOffset = new Date(state.serveurMaintenant).getTime() - Date.now();
        // L'essai a changé (ou est jugé) : on referme une saisie en cours.
        if (!state.essai || (editing && state.essai.id !== editing)) {
            editing = false;
            closeCards();
        }
        render();
    }

    async function send(request) {
        if (busy) return;
        busy = true;
        showError(null);
        try {
            await request();
            await refresh();
        } catch (e) {
            showError(e?.response?.data?.message ?? 'Pas de connexion avec la table : réessayez.');
            if (e?.response?.status === 409) { post = null; storage.set(`arbitre-poste-${competitionId}`, null); }
            await refresh().catch(() => {});
        } finally {
            busy = false;
        }
    }

    function claim(key, force) {
        send(async () => {
            await window.axios.post(urls.claim, { poste: key, appareil: device, forcer: force });
            post = key;
            storage.set(`arbitre-poste-${competitionId}`, key);
        });
    }

    function vote(white, cards = []) {
        send(async () => {
            await window.axios.post(urls.vote, { poste: post, appareil: device, blanche: white, cartons: cards });
            editing = false;
            closeCards();
        });
    }

    $('ab-white').addEventListener('click', () => vote(true));
    $('ab-red').addEventListener('click', () => {
        $('ab-cards').dataset.open = '1';
        editing = state.essai?.id ?? false;
        render();
    });
    $('ab-cards-cancel').addEventListener('click', () => { closeCards(); render(); });
    $('ab-cards-send').addEventListener('click', () => vote(false, [...selectedCards]));
    $('ab-modify').addEventListener('click', () => { editing = state.essai?.id ?? false; render(); });
    $('ab-change-post').addEventListener('click', () => {
        post = null;
        storage.set(`arbitre-poste-${competitionId}`, null);
        refresh();
    });

    if (window.Echo && competitionId) {
        window.Echo.channel(`competition.${competitionId}`).listen('.competition.updated', () => { if (!busy) refresh(); });
        window.Echo.connector.pusher.connection.bind('connected', () => refresh());
    }

    // Garde le poste et rattrape le temps réel s'il décroche ; masque les lampes après quelques secondes.
    setInterval(() => { if (!busy) refresh().catch(() => {}); }, 3000);
    refresh().catch(() => showError('Pas de connexion avec la table.'));
}
