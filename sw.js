/**
 * Service Worker – macht die Seite auf dem Handy installierbar.
 *
 * BEWUSST minimal: gecacht werden ausschliesslich statische Dateien unter
 * /assets/ (CSS, JS, Icons, Schriften). Alle PHP-Seiten gehen IMMER ans Netz.
 * Damit kann keine veraltete Tabelle, kein alter Termin und keine alte News
 * ausgeliefert werden – der klassische Stolperstein bei Service Workern.
 */

const CACHE = 'skv9-assets-v2';

self.addEventListener('install', (event) => {
    // Neue Version sofort übernehmen, nicht auf das Schliessen aller Tabs warten
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((namen) => Promise.all(
                namen.filter((n) => n !== CACHE).map((n) => caches.delete(n))
            ))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    const req = event.request;

    if (req.method !== 'GET') {
        return;
    }

    const url = new URL(req.url);

    // Nur eigene statische Assets – alles andere (PHP-Seiten, Uploads) nicht anfassen
    if (url.origin !== self.location.origin || !url.pathname.startsWith('/assets/')) {
        return;
    }

    const istCodeDatei = /\.(css|js)$/i.test(url.pathname);

    if (istCodeDatei) {
        // Netz zuerst: sonst blieben CSS/JS nach einem Deployment dauerhaft auf dem alten
        // Stand haengen. Der Cache dient nur als Rueckfall, wenn das Netz fehlt.
        event.respondWith(
            fetch(req).then((antwort) => {
                if (antwort && antwort.status === 200 && antwort.type === 'basic') {
                    const kopie = antwort.clone();
                    caches.open(CACHE).then((c) => c.put(req, kopie));
                }
                return antwort;
            }).catch(() => caches.match(req))
        );
        return;
    }

    // Bilder, Schriften, Icons: aendern sich selten -> Cache zuerst
    event.respondWith(
        caches.match(req).then((treffer) => {
            if (treffer) {
                return treffer;
            }
            return fetch(req).then((antwort) => {
                // Nur erfolgreiche, vollstaendige Antworten ablegen
                if (antwort && antwort.status === 200 && antwort.type === 'basic') {
                    const kopie = antwort.clone();
                    caches.open(CACHE).then((c) => c.put(req, kopie));
                }
                return antwort;
            });
        })
    );
});
