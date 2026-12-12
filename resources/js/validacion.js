import Alpine from 'alpinejs';

/*
 * Guía para completar formularios, pensada para el celular.
 * - Al enviar con datos faltantes no se usa el aviso del navegador (en móvil casi no se ve y,
 *   si el campo está dentro de una sección cerrada, no hace nada): se abre esa sección, se baja
 *   al primer campo, se marca en rojo con el motivo y arriba aparece la lista de lo que falta.
 * - Si el servidor devuelve errores, al cargar la página se hace lo mismo con esos campos.
 * Sin JavaScript todo sigue funcionando con la validación normal del navegador.
 */

const texto = (el) => {
    if (!el) return '';
    const c = el.cloneNode(true);
    c.querySelectorAll('.chip, [x-text]').forEach((n) => n.remove());
    return c.textContent.replace(/\s+/g, ' ').trim();
};

// Bloque visual del campo: el contenedor de partials.campo, o el div más cercano que tenga su etiqueta.
const bloque = (el) => {
    const b = el.closest('[id^="campo-"]')
        || el.closest('[x-data="firma"]')
        || [...ancestros(el)].find((a) => a.matches('div, fieldset') && a.querySelector('.etiqueta, legend, label'))
        || el.parentElement;
    return b && b.tagName !== 'FORM' ? b : null;
};

function* ancestros(el) {
    for (let a = el.parentElement; a && a.tagName !== 'FORM' && a !== document.body; a = a.parentElement) yield a;
}

const nombreCampo = (el, b) => {
    if (el.matches('[data-firma]')) return 'Firma';
    const id = el.id && b.querySelector(`label[for="${CSS.escape(el.id)}"]`);
    let t = texto(id || b.querySelector('.etiqueta, legend') || el.closest('label'));
    if (/__obs\]$/.test(el.name || '')) t = `Novedad: ${t}`;
    return t || el.getAttribute('placeholder') || el.getAttribute('aria-label') || 'Campo';
};

const seccionDe = (el) => texto(el.closest('section')?.querySelector('h2'));

const motivo = (el) => {
    if (el.matches('[data-firma]')) return 'Falta firmar en el recuadro';
    const v = el.validity;
    if (!v || v.valueMissing) {
        if (el.type === 'radio') return 'Falta elegir una respuesta';
        if (el.type === 'checkbox') return 'Falta marcar al menos una opción';
        if (el.type === 'file') return 'Falta adjuntar el archivo';
        if (el.tagName === 'SELECT') return 'Falta elegir una opción';
        if (/__obs\]$/.test(el.name || '')) return 'Describe la novedad encontrada';
        return 'Falta llenar este dato';
    }
    if (v.rangeUnderflow) return `Debe ser mínimo ${Number(el.min).toLocaleString('es-CO')}`;
    if (v.rangeOverflow) return `Debe ser máximo ${Number(el.max).toLocaleString('es-CO')}`;
    if (v.typeMismatch && el.type === 'email') return 'Escribe un correo válido';
    if (v.badInput || v.typeMismatch) return 'El dato no es válido';
    if (v.tooShort) return `Debe tener al menos ${el.minLength} caracteres`;
    return el.validationMessage || 'Revisa este dato';
};

const visible = (el) => !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length);

// Firma con el dedo: obligatoria cuando el recuadro está a la vista (no se eligió la firma registrada).
const firmaFalta = (inp) => !inp.value && !!inp.closest('form') && (() => {
    const canvas = inp.parentElement?.querySelector('canvas');
    return canvas && visible(canvas);
})();

// Abre secciones plegadas, formularios de firma y <details> que contengan el campo.
const mostrar = async (el) => {
    let abrio = false;
    for (const a of ancestros(el)) {
        if (a.tagName === 'DETAILS' && !a.open) { a.open = true; abrio = true; }
        if (a.hasAttribute('x-data') && a._x_dataStack) {
            const d = Alpine.$data(a);
            for (const k of ['ver', 'abierto']) if (k in d && d[k] === false) { d[k] = true; abrio = true; }
        }
    }
    if (abrio) await new Promise((ok) => Alpine.nextTick(() => requestAnimationFrame(ok)));
};

const ir = async (item, enfocar = true) => {
    await mostrar(item.el);
    item.bloque.scrollIntoView({ behavior: 'smooth', block: 'center' });
    item.bloque.classList.remove('falta-pulso');
    void item.bloque.offsetWidth;
    item.bloque.classList.add('falta-pulso');
    // En campos de texto se abre el teclado; en opciones y firmas solo se señala.
    if (enfocar && item.el.matches('input:not([type=radio]):not([type=checkbox]):not([type=hidden]):not([type=file]), textarea, select')) {
        setTimeout(() => item.el.focus({ preventScroll: true }), 350);
    }
};

// ---- Marcas en cada campo ----
const marcar = (item) => {
    item.bloque.classList.add('falta');
    let p = item.bloque.querySelector(':scope > .falta-msg');
    if (!p && !item.servidor) {
        p = document.createElement('p');
        p.className = 'falta-msg';
        p.setAttribute('role', 'alert');
        item.bloque.appendChild(p);
    }
    if (p) p.textContent = item.motivo;
};
const desmarcar = (b) => {
    b.classList.remove('falta', 'falta-pulso');
    b.querySelector(':scope > .falta-msg')?.remove();
};

// ---- Panel con la lista de lo que falta ----
let panel = null;
let lista = [];
let actual = 0;

const pintar = () => {
    if (!panel) {
        panel = document.createElement('div');
        panel.className = 'falta-panel no-print';
        panel.setAttribute('role', 'alertdialog');
        panel.setAttribute('aria-live', 'assertive');
        document.body.appendChild(panel);
        panel.addEventListener('click', (e) => {
            const b = e.target.closest('button');
            if (!b) return;
            if (b.dataset.accion === 'cerrar') return cerrar();
            if (b.dataset.accion === 'lista') return panel.classList.toggle('abierto');
            if (b.dataset.accion === 'siguiente') {
                actual = (actual + 1) % lista.length;
                return ir(lista[actual]);
            }
            const i = Number(b.dataset.i);
            if (lista[i]) { actual = i; panel.classList.remove('abierto'); ir(lista[i]); }
        });
    }
    if (!lista.length) {
        panel.className = 'falta-panel listo no-print';
        panel.innerHTML = '<p class="falta-titulo">✓ Todo completo. Ya puedes enviar.</p>';
        setTimeout(cerrar, 2500);
        return;
    }
    const n = lista.length;
    const abierto = panel.classList.contains('abierto');
    panel.className = `falta-panel no-print${abierto ? ' abierto' : ''}`;
    const esc = (s) => s.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);
    panel.innerHTML = `
        <div class="falta-cabeza">
            <button type="button" data-accion="lista" class="falta-titulo" aria-expanded="${abierto}">
                ⚠ ${n === 1 ? 'Falta 1 dato' : `Faltan ${n} datos`} <span class="falta-ver">${abierto ? 'ocultar' : 'ver cuáles'}</span>
            </button>
            ${n > 1 ? '<button type="button" data-accion="siguiente" class="falta-sig">Siguiente ›</button>' : '<button type="button" data-i="0" class="falta-sig">Ir ›</button>'}
            <button type="button" data-accion="cerrar" class="falta-x" aria-label="Cerrar aviso">×</button>
        </div>
        <ol class="falta-lista">${lista.map((it, i) => `
            <li><button type="button" data-i="${i}">
                <span class="falta-nombre">${esc(it.nombre)}</span>
                <span class="falta-det">${esc([it.seccion, it.motivo].filter(Boolean).join(' · '))}</span>
            </button></li>`).join('')}</ol>`;
};

const cerrar = () => { panel?.remove(); panel = null; };

const mostrarLista = async (items) => {
    // En el orden en que aparecen en pantalla, para que "Siguiente" vaya de arriba hacia abajo.
    lista = items.sort((a, b) => (a.bloque.compareDocumentPosition(b.bloque) & Node.DOCUMENT_POSITION_FOLLOWING ? -1 : 1));
    actual = 0;
    for (const it of lista) await mostrar(it.el);
    lista.forEach(marcar);
    pintar();
    if (lista.length) ir(lista[0]);
};

// ---- Validación al enviar ----
const faltantes = (form) => {
    const vistos = new Set();
    const items = [];
    for (const el of form.elements) {
        const falta = el.matches('[data-firma]') ? firmaFalta(el) : (el.willValidate && !el.checkValidity());
        if (!falta) continue;
        const b = bloque(el) || el;
        if (vistos.has(b)) continue;
        vistos.add(b);
        items.push({ el, bloque: b, nombre: nombreCampo(el, b), seccion: seccionDe(el), motivo: motivo(el) });
    }
    return items;
};

document.addEventListener('submit', (e) => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement) || !form.dataset.guia || e.submitter?.formNoValidate) return;
    const items = faltantes(form);
    if (!items.length) return;
    e.preventDefault();
    e.stopImmediatePropagation();
    form.querySelectorAll('.falta').forEach(desmarcar);
    mostrarLista(items);
}, true);

// Al corregir un campo se quita su marca y se actualiza el contador.
const revisar = (e) => {
    const form = e.target.form || e.target.closest?.('form');
    if (!form || !panel && !form.querySelector('.falta')) return;
    const b = e.target.closest('.falta');
    if (!b) return;
    const sigue = [...b.querySelectorAll('input, select, textarea')].find((el) =>
        el.matches('[data-firma]') ? firmaFalta(el) : (el.willValidate && !el.checkValidity()));
    const it = lista.find((x) => x.bloque === b);
    if (sigue) {
        // Sigue faltando algo en el mismo campo (p. ej. ahora la descripción de la novedad): se actualiza el motivo.
        const el = sigue;
        if (it && !it.servidor) { it.el = el; it.motivo = motivo(el); marcar(it); if (panel) pintar(); }
        return;
    }
    desmarcar(b);
    if (it) {
        lista = lista.filter((x) => x !== it);
        if (panel) pintar();
    }
};
// Se espera a que Alpine aplique los cambios (p. ej. que aparezca la descripción obligatoria de una falla).
const revisarLuego = (e) => setTimeout(() => revisar(e), 30);
document.addEventListener('change', revisarLuego);
document.addEventListener('input', revisarLuego);
// La firma se dibuja en un canvas: se revisa al levantar el dedo.
document.addEventListener('pointerup', (e) => {
    if (e.target.tagName === 'CANVAS') setTimeout(() => revisar({ target: e.target }), 50);
});

// ---- Errores devueltos por el servidor ----
// "r.km.0" → name="r[km]" / "r[km][]" / id="campo-km"; se prueba del más largo al más corto.
const buscarCampo = (clave) => {
    const p = clave.split('.');
    for (let n = p.length; n > 0; n--) {
        const nombre = p[0] + p.slice(1, n).map((x) => `[${x}]`).join('');
        for (const sel of [`[name="${nombre}"]`, `[name="${nombre}[]"]`]) {
            const els = [...document.querySelectorAll(`main form ${sel}`)];
            // Coincidencias ocultas en varios formularios (p. ej. varias firmas pendientes): no se adivina cuál era.
            if (els.length) return els.find(visible) || (new Set(els.map((x) => x.form)).size === 1 ? els[0] : null);
        }
    }
    if (p[0] === 'r' && p[1]) return document.querySelector(`#campo-${CSS.escape(p[1].replace(/__obs$/, ''))} :is(input, select, textarea)`);
    return null;
};

const erroresServidor = () => {
    const caja = document.querySelector('[data-errores]');
    if (!caja) return;
    const vistos = new Set();
    const items = [];
    caja.querySelectorAll('[data-clave]').forEach((li) => {
        const el = buscarCampo(li.dataset.clave);
        if (!el) return;
        const b = bloque(el);
        if (!b) return;
        const item = { el, bloque: b, nombre: nombreCampo(el, b), seccion: seccionDe(el), motivo: li.dataset.msg, servidor: true };
        li.querySelector('button')?.addEventListener('click', () => ir(item));
        li.querySelector('button')?.classList.add('falta-enlace');
        if (vistos.has(b)) return;
        vistos.add(b);
        items.push(item);
    });
    if (items.length) mostrarLista(items);
};

// Todos los formularios usan la guía (salvo los que digan data-guia="no").
const preparar = () => {
    document.querySelectorAll('form').forEach((f) => {
        if (f.dataset.guia === 'no') return;
        f.dataset.guia = '1';
        f.noValidate = true;
    });
};

document.addEventListener('alpine:initialized', () => {
    preparar();
    erroresServidor();
});
