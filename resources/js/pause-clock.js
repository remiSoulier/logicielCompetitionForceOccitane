// Compte à rebours de la pause, partagé par l'affichage, l'écran TV et la
// page de gestion. Le serveur donne l'heure de fin ; chaque écran compte
// seul, en corrigeant l'écart entre son horloge et celle du Mac.

let offsetMs = 0;

/** À chaque réponse du serveur : écart entre son horloge et la nôtre. */
export function syncClock(serverNowIso) {
    if (serverNowIso) offsetMs = new Date(serverNowIso).getTime() - Date.now();
}

/** Secondes restantes (jamais négatives), ou null sans pause. */
export function remainingSeconds(pause) {
    if (!pause || pause.statut === 'aucune') return null;
    if (pause.statut === 'suspendue') return pause.restant ?? 0;
    if (!pause.fin) return 0;
    return Math.max(0, Math.ceil((new Date(pause.fin).getTime() - (Date.now() + offsetMs)) / 1000));
}

/** 754 → « 12:34 » ; 3725 → « 1:02:05 ». */
export function formatDuration(seconds) {
    const s = Math.max(0, seconds ?? 0);
    const h = Math.floor(s / 3600);
    const m = Math.floor((s % 3600) / 60);
    const sec = String(s % 60).padStart(2, '0');
    return h > 0 ? `${h}:${String(m).padStart(2, '0')}:${sec}` : `${String(m).padStart(2, '0')}:${sec}`;
}

/** Texte sous « Pause » : message choisi, sinon le groupe qui reprend. */
export function pauseHeadline(pause, nextGroup) {
    if (pause?.message) return pause.message;
    return nextGroup ? `Reprise avec ${nextGroup}` : 'Reprise de la compétition';
}
