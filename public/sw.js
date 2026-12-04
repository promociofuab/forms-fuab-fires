/*
 * Funcionament sense connexió dels formularis públics (fires).
 *
 * - Desa les pàgines de la fira, dels formularis i de «gràcies» (les demana form.js) i el CSS/JS. Si no hi ha xarxa,
 *   les serveix des d'aquí.
 * - Si un enviament no arriba al servidor, el desa en una cua (IndexedDB) i respon amb la pàgina de «gràcies».
 * - Buida la cua quan torna la connexió: sincronització en segon pla (Chrome/Edge) o quan ho demana la pàgina.
 *   Cada element es reenvia a la mateixa adreça amb la capçalera X-Offline-Sync; el servidor respon en JSON i
 *   ignora els que ja té (camp _uid).
 *
 * Només actua a /f/…, /fira/… i /assets/…; la resta (el panell) va directament a la xarxa.
 */
'use strict';

const CACHE = 'fuab-fires-v1';
const DB_NAME = 'fuab-fires';
const STORE = 'queue';
const SYNC_TAG = 'fuab-fires-sync';
const NETWORK_TIMEOUT = 5000; // ms: amb una wifi de fira lenta, millor la còpia desada

const BASE = new URL(self.registration.scope).pathname; // p. ex. "/"
const ASSETS = ['assets/form.css', 'assets/form.js'].map((p) => BASE + p);

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((c) => c.addAll(ASSETS)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        for (const name of await caches.keys()) {
            if (name.startsWith('fuab-fires-') && name !== CACHE) {
                await caches.delete(name);
            }
        }
        await self.clients.claim();
    })());
});

// ---- Peticions ---------------------------------------------------------------------------------------------------

function isPage(url) {
    return url.origin === self.location.origin && /^(f|fira)\/[a-z0-9-]+$/.test(url.pathname.slice(BASE.length));
}

function isAsset(url) {
    return url.origin === self.location.origin && ASSETS.includes(url.pathname);
}

/** Clau de la còpia desada: la ruta, sense paràmetres (utm…), excepte la pàgina de «gràcies». */
function cacheKey(url) {
    const u = new URL(url, self.location.origin);
    return u.origin + u.pathname + (u.searchParams.has('enviat') ? '?enviat=1' : '');
}

self.addEventListener('fetch', (event) => {
    const req = event.request;
    const url = new URL(req.url);
    if (req.method === 'POST' && req.mode === 'navigate' && isPage(url)) {
        event.respondWith(submit(req, url));
    } else if (req.method === 'GET' && (isPage(url) || isAsset(url))) {
        event.respondWith(networkFirst(req));
    }
});

/** Xarxa primer (i actualitza la còpia); si falla o triga massa, la còpia desada. */
async function networkFirst(req) {
    const key = cacheKey(req.url);
    const network = fetch(req).then(async (res) => {
        if (res.ok && res.type === 'basic' && !res.redirected) {
            const cache = await caches.open(CACHE);
            await cache.put(key, res.clone());
        }
        return res;
    });
    network.catch(() => {}); // si guanya el temps d'espera, l'error de xarxa ja no interessa
    const timeout = new Promise((resolve) => setTimeout(resolve, NETWORK_TIMEOUT, null));
    try {
        const res = await Promise.race([network, timeout]);
        if (res) {
            return res;
        }
    } catch (e) {
        // sense xarxa: es mira la còpia
    }
    const cached = await caches.match(key);
    if (cached) {
        return cached;
    }
    try {
        return await network; // no n'hi ha còpia: s'espera la xarxa
    } catch (e) {
        return offlinePage();
    }
}

function offlinePage() {
    return htmlResponse('<h1>Sense connexió</h1><p>Aquesta pàgina no està desada en aquest dispositiu. '
        + 'Obre la pàgina de la fira amb connexió abans de fer-la servir sense xarxa.</p>', 503);
}

function htmlResponse(body, status = 200) {
    return new Response('<!DOCTYPE html><html lang="ca"><head><meta charset="utf-8">'
        + '<meta name="viewport" content="width=device-width, initial-scale=1"><title>Formulari</title>'
        + '<link rel="stylesheet" href="' + BASE + 'assets/form.css"></head><body><main class="form-wrap">'
        + body + '</main><script src="' + BASE + 'assets/form.js" data-sw="' + BASE + 'sw.js" defer></script></body></html>',
    { status, headers: { 'Content-Type': 'text/html; charset=utf-8' } });
}

/** Enviament d'un formulari: si no arriba al servidor, es desa a la cua i es mostra la pàgina de «gràcies». */
async function submit(req, url) {
    const body = await req.clone().text();
    try {
        return await fetch(req);
    } catch (e) {
        await enqueue(url, body);
        const thanks = await caches.match(cacheKey(url.pathname + '?enviat=1'));
        return thanks || htmlResponse('<div class="thanks" role="status"><div class="thanks-icon" aria-hidden="true">✓</div>'
            + '<p>Gràcies! Hem desat les teves dades.</p></div>');
    }
}

// ---- Cua (IndexedDB) ---------------------------------------------------------------------------------------------

function db() {
    return new Promise((resolve, reject) => {
        const open = indexedDB.open(DB_NAME, 1);
        open.onupgradeneeded = () => open.result.createObjectStore(STORE, { keyPath: 'id' });
        open.onsuccess = () => resolve(open.result);
        open.onerror = () => reject(open.error);
    });
}

async function tx(mode, fn) {
    const conn = await db();
    return new Promise((resolve, reject) => {
        const t = conn.transaction(STORE, mode);
        const result = fn(t.objectStore(STORE));
        t.oncomplete = () => { conn.close(); resolve(result && 'result' in result ? result.result : undefined); };
        t.onerror = () => { conn.close(); reject(t.error); };
    });
}

function uid() {
    return self.crypto.randomUUID ? self.crypto.randomUUID()
        : Array.from(self.crypto.getRandomValues(new Uint8Array(16)), (b) => b.toString(16).padStart(2, '0')).join('');
}

async function enqueue(url, body) {
    const params = new URLSearchParams(body);
    if (!/^[A-Za-z0-9-]{16,64}$/.test(params.get('_uid') || '')) {
        params.set('_uid', uid()); // la pàgina no l'ha omplert (p. ex. form.js encara no s'havia carregat)
    }
    if (!params.get('_at')) {
        params.set('_at', new Date().toISOString());
    }
    await tx('readwrite', (s) => s.put({
        id: params.get('_uid'),
        url: url.pathname,
        body: params.toString(),
        queuedAt: Date.now(),
        error: null,
    }));
    if (self.registration.sync) {
        try {
            await self.registration.sync.register(SYNC_TAG);
        } catch (e) {
            // sense permís de sincronització: ho farà la pàgina
        }
    }
    broadcast();
}

// ---- Sincronització ----------------------------------------------------------------------------------------------

let flushing = null;

/** Envia la cua al servidor. Llança un error si no hi ha connexió, perquè el navegador ho torni a provar. */
function flush() {
    flushing = flushing || (async () => {
        let offline = false;
        try {
            const items = await tx('readonly', (s) => s.getAll());
            for (const item of items) {
                let res;
                try {
                    res = await fetch(item.url, {
                        method: 'POST',
                        body: item.body,
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Offline-Sync': '1' },
                        credentials: 'omit',
                        redirect: 'manual',
                    });
                } catch (e) {
                    offline = true;
                    break;
                }
                const json = (res.headers.get('Content-Type') || '').includes('application/json')
                    ? await res.json().catch(() => null) : null;
                if (res.ok && json && json.ok) {
                    await tx('readwrite', (s) => s.delete(item.id));
                } else {
                    // Es conserva a la cua; 429 i errors del servidor són temporals
                    item.error = (json && json.error) || ('Error del servidor (' + res.status + ')');
                    await tx('readwrite', (s) => s.put(item));
                    if (res.status === 429 || res.status >= 500 || res.type === 'opaqueredirect') {
                        offline = true;
                        break;
                    }
                }
            }
        } finally {
            flushing = null;
            await broadcast();
        }
        if (offline) {
            throw new Error('Sense connexió amb el servidor');
        }
    })();
    return flushing;
}

self.addEventListener('sync', (event) => {
    if (event.tag === SYNC_TAG) {
        event.waitUntil(flush());
    }
});

/** Estat de la cua per a les pàgines obertes: quants n'hi ha i quants han estat rebutjats pel servidor. */
async function status() {
    const items = await tx('readonly', (s) => s.getAll());
    return { type: 'queue', count: items.length, rejected: items.filter((i) => i.error).length, syncing: !!flushing };
}

async function broadcast() {
    const msg = await status();
    for (const client of await self.clients.matchAll({ includeUncontrolled: true })) {
        client.postMessage(msg);
    }
}

/** Desa les pàgines indicades. Les redireccions (fira amb un sol formulari) es desen amb el contingut final. */
async function precache(urls) {
    const cache = await caches.open(CACHE);
    let ok = true;
    for (const u of urls) {
        const url = new URL(u, self.location.origin);
        if (!isPage(url) && !isAsset(url)) {
            continue;
        }
        try {
            const res = await fetch(url, { credentials: 'same-origin' });
            if (!res.ok) {
                ok = false;
                continue;
            }
            const copy = res.redirected
                ? new Response(await res.blob(), { status: res.status, statusText: res.statusText, headers: res.headers })
                : res;
            await cache.put(cacheKey(url), copy);
        } catch (e) {
            ok = false;
        }
    }
    return ok;
}

self.addEventListener('message', (event) => {
    const data = event.data || {};
    const reply = (msg) => event.source && event.source.postMessage(msg);
    if (data.type === 'flush') {
        event.waitUntil(flush().catch(() => broadcast()));
    } else if (data.type === 'status') {
        event.waitUntil(status().then(reply));
    } else if (data.type === 'precache' && Array.isArray(data.urls)) {
        event.waitUntil(precache(data.urls).then((ok) => reply({ type: 'precached', ok })));
    }
});
