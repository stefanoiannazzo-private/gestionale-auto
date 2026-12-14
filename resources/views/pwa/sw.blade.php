// Service worker del gestionale. Pagine e dati arrivano sempre dalla rete (niente copie vecchie):
// senza connessione si mostra una pagina di avviso. Si conservano solo asset compilati e icone.
const CACHE = 'gestionale-v1';
const OFFLINE = @json($offline);

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((c) => c.add(new Request(OFFLINE, { cache: 'reload' }))).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k))))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const req = event.request;
    if (req.method !== 'GET') return;

    if (req.mode === 'navigate') {
        event.respondWith(fetch(req).catch(() => caches.match(OFFLINE)));
        return;
    }

    const url = new URL(req.url);
    // Asset con nome versionato: non cambiano mai, si possono riusare.
    if (url.origin === self.location.origin && (url.pathname.startsWith('/build/assets/') || url.pathname.startsWith('/pwa/'))) {
        event.respondWith(
            caches.match(req).then((hit) => hit || fetch(req).then((res) => {
                if (res.ok) {
                    const copy = res.clone();
                    caches.open(CACHE).then((c) => c.put(req, copy));
                }
                return res;
            })),
        );
    }
});
