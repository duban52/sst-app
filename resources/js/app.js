import Alpine from 'alpinejs';
import './validacion';

// Panel de firma: dibujo con dedo o mouse en un canvas, se envía como PNG en un input oculto.
Alpine.data('firma', (nombre = 'firma') => ({
    vacia: true,
    ctx: null,
    dibujando: false,
    init() {
        const c = this.$refs.canvas;
        const ajustar = () => {
            const r = window.devicePixelRatio || 1;
            c.width = c.offsetWidth * r;
            c.height = c.offsetHeight * r;
            this.ctx = c.getContext('2d');
            this.ctx.scale(r, r);
            this.ctx.lineWidth = 2.2;
            this.ctx.lineCap = 'round';
            this.ctx.lineJoin = 'round';
            this.ctx.strokeStyle = '#111827';
            this.vacia = true;
        };
        ajustar();
        const pos = (e) => {
            const b = c.getBoundingClientRect();
            return [e.clientX - b.left, e.clientY - b.top];
        };
        c.addEventListener('pointerdown', (e) => {
            // El panel pudo estar oculto al cargar: se ajusta al tamaño real en el primer trazo.
            if (c.width !== Math.round(c.offsetWidth * (window.devicePixelRatio || 1))) ajustar();
            c.setPointerCapture(e.pointerId);
            this.dibujando = true;
            this.ctx.beginPath();
            this.ctx.moveTo(...pos(e));
        });
        c.addEventListener('pointermove', (e) => {
            if (!this.dibujando) return;
            this.ctx.lineTo(...pos(e));
            this.ctx.stroke();
            this.vacia = false;
        });
        const fin = () => {
            if (!this.dibujando) return;
            this.dibujando = false;
            this.$refs.dato.value = this.vacia ? '' : c.toDataURL('image/png');
        };
        c.addEventListener('pointerup', fin);
        c.addEventListener('pointercancel', fin);
    },
    limpiar() {
        const c = this.$refs.canvas;
        this.ctx.clearRect(0, 0, c.width, c.height);
        this.vacia = true;
        this.$refs.dato.value = '';
    },
}));

// Ubicación GPS opcional para registros y firmas (no bloquea si el usuario la niega).
Alpine.data('gps', () => ({
    init() {
        if (!navigator.geolocation) return;
        navigator.geolocation.getCurrentPosition(
            (p) => {
                this.$el.querySelectorAll('[data-lat]').forEach((i) => (i.value = p.coords.latitude.toFixed(7)));
                this.$el.querySelectorAll('[data-lng]').forEach((i) => (i.value = p.coords.longitude.toFixed(7)));
            },
            () => {},
            { enableHighAccuracy: true, timeout: 8000, maximumAge: 300000 },
        );
    },
}));

// ---- Modo sin conexión: cola de formatos guardados en el teléfono (la llena public/sw.js) ----
const abrirCola = () => new Promise((ok, mal) => {
    const r = indexedDB.open('sst-offline', 1);
    r.onupgradeneeded = () => r.result.createObjectStore('cola', { keyPath: 'id', autoIncrement: true });
    r.onsuccess = () => ok(r.result);
    r.onerror = () => mal(r.error);
});
const enCola = async (modo, fn) => {
    const db = await abrirCola();
    return new Promise((ok, mal) => {
        const tx = db.transaction('cola', modo);
        const req = fn(tx.objectStore('cola'));
        tx.oncomplete = () => ok(req?.result);
        tx.onerror = () => mal(tx.error);
    });
};
const cola = {
    todos: () => enCola('readonly', (st) => st.getAll()),
    guardar: (item) => enCola('readwrite', (st) => st.put(item)),
    borrar: (id) => enCola('readwrite', (st) => st.delete(id)),
};

Alpine.data('sinConexion', () => ({
    items: [],
    enviando: false,
    online: navigator.onLine,
    async init() {
        if (!('indexedDB' in window)) return;
        addEventListener('online', () => { this.online = true; this.enviar(); });
        addEventListener('offline', () => { this.online = false; });
        await this.cargar();
        if (this.online) this.enviar();
    },
    async cargar() {
        // Cada formato queda a nombre de quien lo llenó: en un teléfono compartido no se envía con la sesión de otro.
        const yo = document.querySelector('meta[name="sst-usuario"]')?.content;
        for (const item of (await cola.todos()) || []) {
            if (!item.usuario && yo) await cola.guardar({ ...item, usuario: yo });
        }
        this.items = ((await cola.todos()) || []).filter((i) => i.usuario === yo);
    },
    nombre(item) {
        const clave = decodeURIComponent(new URL(item.url).pathname.split('/').pop());
        return ({ ats: 'ATS', alturas: 'Permiso de alturas', permiso: 'Solicitud de permiso', epp: 'Entrega de EPP' })[clave]
            || (clave.startsWith('preop_') ? 'Preoperacional' : 'Inspección');
    },
    // Reenvía cada formato con el token de la sesión actual; el servidor valida igual que si se enviara en línea.
    async enviar() {
        const token = document.querySelector('meta[name="csrf-token"]')?.content;
        if (this.enviando || !token) return;
        this.enviando = true;
        await this.cargar();
        for (const item of this.items) {
            if (item.estado === 'error') continue;
            const fd = new FormData();
            item.datos.forEach(([k, v]) => fd.append(k, k === '_token' ? token : v));
            if (!item.datos.some(([k]) => k === '_token')) fd.append('_token', token);
            fd.set('diligenciado_at', item.fecha);
            try {
                const res = await fetch(item.url, { method: 'POST', body: fd, credentials: 'same-origin' });
                const destino = new URL(res.url).pathname;
                if (res.ok && destino.startsWith('/registro/')) {
                    await cola.borrar(item.id);
                } else if (destino.startsWith('/ingresar')) {
                    break; // sesión vencida: se reintenta al ingresar de nuevo
                } else {
                    const html = new DOMParser().parseFromString(await res.text(), 'text/html');
                    item.estado = 'error';
                    item.error = html.querySelector('[role=alert]')?.innerText.replace('Revisa los datos marcados:', '').trim() || `Error ${res.status}`;
                    await cola.guardar(item);
                }
            } catch {
                break; // sin señal todavía
            }
        }
        this.enviando = false;
        await this.cargar();
    },
    async descartar(item) {
        if (confirm('¿Descartar este formato guardado? No se podrá recuperar.')) {
            await cola.borrar(item.id);
            await this.cargar();
        }
    },
}));

// Al cerrar sesión se borran del teléfono las páginas guardadas (pueden tener datos personales).
document.addEventListener('submit', async (e) => {
    if (!e.target.matches('[data-salir]')) return;
    const pendientes = ('indexedDB' in window) ? ((await cola.todos()) || []).length : 0;
    if (pendientes && !confirm(`Tienes ${pendientes} formato(s) sin enviar. Si cierras sesión no se enviarán hasta que vuelvas a ingresar en este teléfono. ¿Cerrar sesión?`)) {
        e.preventDefault();
        return;
    }
    if ('caches' in window) caches.delete('paginas');
});
if (document.querySelector('[data-invitado]') && 'caches' in window) caches.delete('paginas');

// Guarda en el teléfono los formatos que el usuario usa, para poder llenarlos sin señal. Una vez por sesión.
const precarga = document.querySelector('meta[name="sst-precarga"]');
if (precarga && navigator.onLine && 'caches' in window && !sessionStorage.getItem('sst-precarga')) {
    sessionStorage.setItem('sst-precarga', '1');
    caches.open('paginas').then((c) => JSON.parse(precarga.content).forEach((u) => c.add(u).catch(() => {})));
}

window.Alpine = Alpine;
Alpine.start();

if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/sw.js').catch(() => {});
}
