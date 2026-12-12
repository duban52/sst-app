{{--
    Evita el zoom en el teléfono para que se sienta como app:
    - meta viewport con maximum-scale=1 y user-scalable=no (Android y el zoom al enfocar un campo en iPhone);
    - touch-action: manipulation (quita el zoom con doble toque);
    - en iPhone, Safari ignora user-scalable=no, así que se bloquea el gesto de pellizco con JS.
    El panel de firma y los mapas siguen funcionando: solo se bloquean gestos con dos o más dedos.
--}}
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, minimum-scale=1, user-scalable=no, viewport-fit=cover">
<style>
    html { touch-action: manipulation; -webkit-text-size-adjust: 100%; text-size-adjust: 100%; }
    /* Campos de 16 px o más: así el iPhone no hace zoom al tocarlos. */
    @media (max-width: 768px) { input:not([type=checkbox]):not([type=radio]), select, textarea { font-size: max(16px, 1em); } }
</style>
<script>
    (function () {
        var no = function (e) { e.preventDefault(); };
        document.addEventListener('gesturestart', no, { passive: false });
        document.addEventListener('gesturechange', no, { passive: false });
        document.addEventListener('touchmove', function (e) { if (e.touches.length > 1 || (e.scale && e.scale !== 1)) e.preventDefault(); }, { passive: false });
    })();
</script>
