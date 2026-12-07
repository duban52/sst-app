import Alpine from 'alpinejs';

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

window.Alpine = Alpine;
Alpine.start();

if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/sw.js').catch(() => {});
}
