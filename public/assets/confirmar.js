'use strict';

/* =====================================================
   CONFIRMACIONES Y ENVÍO SEGURO DE FORMULARIOS (tienda y panel)

   1) Modal de confirmación propio (sin confirm() del navegador). En el formulario:
        data-confirmar="Mensaje"                   → pide confirmación antes de enviar
        data-confirmar-titulo="Título"              (opcional)
        data-confirmar-boton="Eliminar"             texto del botón que confirma
        data-confirmar-cancelar="Cancelar"          texto del botón que cierra
        data-confirmar-tono="peligro"               botón rojo para acciones que no se deshacen
        data-confirmar-si-campo / -si-valor         confirma solo si ese campo tiene ese valor
   2) Evita envíos duplicados: tras el primer envío el botón queda deshabilitado
      y muestra "Procesando…" hasta que carga la página siguiente.
   El servidor valida todo igualmente; esto solo evita errores y clics accidentales.
   ===================================================== */
(() => {
  const modal = document.getElementById('modalConfirmar');
  const fondo = modal && modal.querySelector('[data-modal-fondo]');
  const caja = modal && modal.querySelector('[data-modal-caja]');
  const aceptar = modal && modal.querySelector('[data-modal-aceptar]');
  const cancelar = modal && modal.querySelector('[data-modal-cancelar]');
  const icono = modal && modal.querySelector('[data-modal-icono]');
  let pendiente = null;   // { form, submitter }
  let ultimoFoco = null;

  function necesitaConfirmar(form) {
    if (!form.dataset.confirmar || form.dataset.confirmado === '1') return false;
    const campo = form.dataset.confirmarSiCampo;
    if (campo) {
      const el = form.elements[campo];
      return !!el && el.value === form.dataset.confirmarSiValor;
    }
    return true;
  }

  function abrir(form, submitter) {
    pendiente = { form, submitter };
    ultimoFoco = document.activeElement;
    const peligro = form.dataset.confirmarTono === 'peligro';
    modal.querySelector('[data-modal-titulo]').textContent = form.dataset.confirmarTitulo || (peligro ? 'Confirma esta acción' : 'Confirmar cambios');
    modal.querySelector('[data-modal-mensaje]').textContent = form.dataset.confirmar;
    aceptar.textContent = form.dataset.confirmarBoton || 'Confirmar';
    cancelar.textContent = form.dataset.confirmarCancelar || 'Cancelar';
    aceptar.classList.toggle('bg-rose-600', peligro);
    aceptar.classList.toggle('bg-marca', !peligro);
    icono.classList.toggle('bg-rose-50', peligro);
    icono.classList.toggle('text-rose-600', peligro);
    icono.classList.toggle('bg-marca/10', !peligro);
    icono.classList.toggle('text-marca', !peligro);

    modal.classList.remove('hidden');
    modal.classList.add('flex');
    modal.setAttribute('aria-hidden', 'false');
    document.body.classList.add('overflow-hidden');
    requestAnimationFrame(() => {
      fondo.classList.remove('opacity-0');
      caja.classList.remove('opacity-0', 'translate-y-4');
    });
    cancelar.focus(); // el foco empieza en la opción segura
  }

  function cerrar() {
    fondo.classList.add('opacity-0');
    caja.classList.add('opacity-0', 'translate-y-4');
    modal.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('overflow-hidden');
    setTimeout(() => { modal.classList.add('hidden'); modal.classList.remove('flex'); }, 180);
    pendiente = null;
    if (ultimoFoco && ultimoFoco.focus) ultimoFoco.focus();
  }

  if (modal) {
    cancelar.addEventListener('click', cerrar);
    fondo.addEventListener('click', cerrar);
    aceptar.addEventListener('click', () => {
      if (!pendiente) return;
      const { form, submitter } = pendiente;
      form.dataset.confirmado = '1';
      cerrar();
      if (submitter && submitter.form === form) form.requestSubmit(submitter);
      else form.requestSubmit();
    });
    document.addEventListener('keydown', (e) => {
      if (modal.classList.contains('hidden')) return;
      if (e.key === 'Escape') { e.preventDefault(); cerrar(); }
      if (e.key === 'Tab') { // el foco no sale del modal
        const foco = [cancelar, aceptar];
        const i = foco.indexOf(document.activeElement);
        e.preventDefault();
        foco[(i + (e.shiftKey ? -1 : 1) + foco.length) % foco.length].focus();
      }
    });
  }

  /* 1) Antes de enviar: ¿pide confirmación? (fase de captura: va antes que los demás scripts) */
  document.addEventListener('submit', (e) => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement)) return;
    if (form.dataset.enviando === '1') { e.preventDefault(); e.stopImmediatePropagation(); return; } // ya se está enviando
    if (modal && necesitaConfirmar(form)) {
      e.preventDefault();
      e.stopImmediatePropagation();
      abrir(form, e.submitter);
    }
  }, true);

  /* 2) Envío real: bloquea duplicados y muestra "Procesando…" */
  document.addEventListener('submit', (e) => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement) || e.defaultPrevented) return; // p. ej. favoritos (se envían sin recargar)
    if (form.dataset.enviando === '1') { e.preventDefault(); return; }
    form.dataset.enviando = '1';
    form.dataset.confirmado = '';
    const boton = (e.submitter && e.submitter.form === form) ? e.submitter : form.querySelector('button[type="submit"], button:not([type])');
    // se deshabilita un instante después, para no quitar el botón de los datos que se envían
    setTimeout(() => {
      document.querySelectorAll('button').forEach((b) => {
        if (b.form === form && !b.disabled) { b.disabled = true; b.dataset.deshabilitadoPorEnvio = '1'; }
      });
      if (boton && !boton.dataset.textoOriginal) {
        boton.dataset.textoOriginal = boton.innerHTML;
        boton.style.minWidth = boton.offsetWidth + 'px';
        boton.setAttribute('aria-busy', 'true');
        boton.innerHTML = '<svg class="w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" opacity=".25"/><path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg> Procesando…';
      }
    }, 0);
  });

  /* Al volver con el botón "Atrás" del navegador, los botones quedan como estaban */
  window.addEventListener('pageshow', (e) => {
    if (!e.persisted) return;
    document.querySelectorAll('form[data-enviando]').forEach((f) => { f.dataset.enviando = ''; f.dataset.confirmado = ''; });
    document.querySelectorAll('button[data-deshabilitado-por-envio]').forEach((b) => { b.disabled = false; delete b.dataset.deshabilitadoPorEnvio; });
    document.querySelectorAll('button[data-texto-original]').forEach((b) => {
      b.innerHTML = b.dataset.textoOriginal; delete b.dataset.textoOriginal; b.style.minWidth = ''; b.removeAttribute('aria-busy');
    });
  });
})();
