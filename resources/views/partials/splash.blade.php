{{--
    Pantalla de carga al abrir la app (una vez por apertura: se guarda en sessionStorage,
    que se borra al cerrar la app o la pestaña). CSS y JS en línea para que se vea antes
    de cargar los estilos compilados y sin necesidad de `npm run build`.
    Variables: $splashLogo (URL del logo), $splashNombre, $splashColor (color de fondo).
--}}
@php
    $splashLogo = $splashLogo ?? '/icono.svg';
    $splashNombre = $splashNombre ?? config('app.name');
    $splashColor = $splashColor ?? '#1d4ed8';
@endphp
<script>try { if (sessionStorage.getItem('sst-splash')) document.documentElement.classList.add('sin-splash'); } catch (e) {}</script>
<style>
    #splash { position: fixed; inset: 0; z-index: 9999; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 1.25rem;
        background: {{ $splashColor }}; color: #fff; transition: opacity .35s ease, visibility .35s; padding: env(safe-area-inset-top) 1rem env(safe-area-inset-bottom); }
    #splash.fuera { opacity: 0; visibility: hidden; }
    .sin-splash #splash { display: none; }
    #splash .splash-logo { width: 7.5rem; height: 7.5rem; border-radius: 1.75rem; background: #fff; padding: .9rem; box-shadow: 0 12px 30px rgb(0 0 0 / .25);
        display: flex; align-items: center; justify-content: center; animation: splash-entra .6s cubic-bezier(.2, .8, .2, 1.1) both; }
    #splash .splash-logo img { max-width: 100%; max-height: 100%; object-fit: contain; }
    #splash .splash-nombre { font: 700 1.25rem/1.3 ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; text-align: center; animation: splash-sube .6s .15s ease both; }
    #splash .splash-barra { width: 8rem; height: .25rem; border-radius: 1rem; background: rgb(255 255 255 / .25); overflow: hidden; }
    #splash .splash-barra::after { content: ''; display: block; width: 40%; height: 100%; border-radius: 1rem; background: #fff; animation: splash-carga 1s ease-in-out infinite; }
    @keyframes splash-entra { from { opacity: 0; transform: scale(.7); } to { opacity: 1; transform: none; } }
    @keyframes splash-sube { from { opacity: 0; transform: translateY(.5rem); } to { opacity: 1; transform: none; } }
    @keyframes splash-carga { from { transform: translateX(-100%); } to { transform: translateX(250%); } }
    @media (prefers-reduced-motion: reduce) { #splash *, #splash *::after { animation: none !important; } }
    @media print { #splash { display: none !important; } }
</style>
<div id="splash" aria-hidden="true">
    <div class="splash-logo"><img src="{{ $splashLogo }}" alt="" onerror="this.onerror=null;this.src='/icono.svg'"></div>
    <div class="splash-nombre">{{ $splashNombre }}</div>
    <div class="splash-barra"></div>
</div>
<script>
    (function () {
        var s = document.getElementById('splash');
        if (!s || document.documentElement.classList.contains('sin-splash')) return;
        var inicio = Date.now(), hecho = false;
        function ocultar() {
            if (hecho) return; hecho = true;
            try { sessionStorage.setItem('sst-splash', '1'); } catch (e) {}
            s.classList.add('fuera');
            setTimeout(function () { s.remove(); }, 400);
        }
        // Se ve al menos 1,2 s para que no sea un parpadeo, y nunca más de 4 s aunque la página siga cargando.
        window.addEventListener('load', function () { setTimeout(ocultar, Math.max(0, 1200 - (Date.now() - inicio))); });
        setTimeout(ocultar, 4000);
    })();
</script>
