import axios from 'axios';
window.axios = axios;

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

// Plateau de la page (régie, jury, arbitre) : chaque requête le précise.
const plateau = document.querySelector('meta[name="plateau"]')?.content;
if (plateau) {
    window.axios.defaults.params = { plateau };
}

import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

window.Pusher = Pusher;

// Le jour J, tablettes et TV ouvrent le site par l'IP du Mac (ex. 192.168.1.32) :
// pour elles, « localhost » désignerait leur propre appareil. Quand l'hôte
// configuré est local, on se connecte donc au serveur qui a servi la page.
const configuredHost = import.meta.env.VITE_REVERB_HOST;
const wsHost = !configuredHost || ['localhost', '127.0.0.1'].includes(configuredHost)
    ? window.location.hostname
    : configuredHost;

window.Echo = new Echo({
    broadcaster: 'reverb',
    key: import.meta.env.VITE_REVERB_APP_KEY,
    wsHost,
    wsPort: import.meta.env.VITE_REVERB_PORT ?? 80,
    wssPort: import.meta.env.VITE_REVERB_PORT ?? 443,
    forceTLS: (import.meta.env.VITE_REVERB_SCHEME ?? 'https') === 'https',
    enabledTransports: ['ws', 'wss'],
});
