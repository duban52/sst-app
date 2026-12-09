// Modo sin conexión de SST Gestión.
// - Páginas: red primero; si no hay señal, la última copia guardada en el teléfono.
// - Formatos nuevos (POST /nuevo/...): si no hay señal se guardan en el teléfono (IndexedDB)
//   y la app los envía sola cuando vuelve la conexión (resources/js/app.js).
const ESTATICOS = 'estaticos-v1';
const PAGINAS = 'paginas';

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => {
    e.waitUntil(caches.keys().then((ks) => Promise.all(ks.filter((k) => k.startsWith('estaticos-') && k !== ESTATICOS).map((k) => caches.delete(k))))
        .then(() => self.clients.claim()));
});

const SIN_PAGINA = (titulo, texto) => new Response(
    `<!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>${titulo}</title>
    <body style="font-family:system-ui;padding:2rem;max-width:30rem;margin:auto;color:#111827"><h1 style="font-size:1.3rem">${titulo}</h1><p>${texto}</p>
    <p><a href="/" style="color:#1d4ed8">Ir al inicio</a></p></body></html>`,
    { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } });

self.addEventListener('fetch', (e) => {
    const req = e.request;
    const url = new URL(req.url);
    if (url.origin !== location.origin) return;

    if (req.method === 'POST') {
        if (req.mode !== 'navigate') return;
        const copia = req.clone();
        e.respondWith(fetch(req).catch(async () => {
            if (!url.pathname.startsWith('/nuevo/')) {
                return SIN_PAGINA('Sin conexión', 'Esta acción necesita internet. Inténtala de nuevo cuando tengas señal.');
            }
            // Los archivos (fotos y evidencias) también se guardan: IndexedDB admite File.
            const datos = [...(await copia.formData()).entries()].filter(([, v]) => typeof v === 'string' || v.size > 0);
            await encolar({ url: req.url, datos, fecha: ahoraLocal(), estado: 'pendiente' });
            return Response.redirect('/?guardado=sin-conexion', 303);
        }));
        return;
    }
    if (req.method !== 'GET') return;

    if (url.pathname.startsWith('/build/') || ['/icono.svg', '/manifest.webmanifest'].includes(url.pathname)) {
        e.respondWith(caches.match(req).then((r) => r || fetch(req).then((res) => {
            const c = res.clone();
            caches.open(ESTATICOS).then((cache) => cache.put(req, c));
            return res;
        })));
        return;
    }

    if (req.mode === 'navigate') {
        e.respondWith(fetch(req).then((res) => {
            const privada = ['/ingresar', '/verificar', '/olvide-clave'].some((p) => url.pathname.startsWith(p)) || url.pathname.startsWith('/restablecer');
            if (res.ok && !res.redirected && !privada) {
                const c = res.clone();
                caches.open(PAGINAS).then((cache) => cache.put(req, c));
            }
            return res;
        }).catch(async () => (await caches.match(req)) || (await caches.match(req, { ignoreSearch: true }))
            || SIN_PAGINA('Sin conexión', 'Esta página no está guardada en el teléfono. Los formatos que ya abriste con señal sí se pueden llenar sin conexión.')));
    }
});

// Fecha local "AAAA-MM-DD HH:MM:SS" (hora del teléfono, Colombia), que es como la guarda el servidor.
function ahoraLocal() {
    const d = new Date();
    const p = (n) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())} ${p(d.getHours())}:${p(d.getMinutes())}:${p(d.getSeconds())}`;
}

function encolar(item) {
    return new Promise((ok, mal) => {
        const r = indexedDB.open('sst-offline', 1);
        r.onupgradeneeded = () => r.result.createObjectStore('cola', { keyPath: 'id', autoIncrement: true });
        r.onerror = () => mal(r.error);
        r.onsuccess = () => {
            const tx = r.result.transaction('cola', 'readwrite');
            tx.objectStore('cola').add(item);
            tx.oncomplete = ok;
            tx.onerror = () => mal(tx.error);
        };
    });
}
