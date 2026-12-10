<?php /* Modal de confirmación reutilizable (tienda y panel). Lo controla assets/confirmar.js con los atributos data-confirmar* de cada formulario. */ ?>
<div id="modalConfirmar" class="fixed inset-0 z-[60] hidden items-end sm:items-center justify-center p-4 sm:p-6" aria-hidden="true">
    <div class="absolute inset-0 bg-[#202c38]/50 backdrop-blur-sm opacity-0 transition-opacity duration-200" data-modal-fondo></div>
    <div role="alertdialog" aria-modal="true" aria-labelledby="modalTitulo" aria-describedby="modalMensaje"
         class="relative w-full max-w-md bg-white rounded-[30px] p-7 md:p-8 shadow-2xl opacity-0 translate-y-4 transition duration-200" data-modal-caja>
        <div class="w-12 h-12 rounded-full flex items-center justify-center mb-5 bg-marca/10 text-marca" data-modal-icono>
            <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/></svg>
        </div>
        <h2 id="modalTitulo" class="text-xl font-semibold mb-2" data-modal-titulo>Confirmar</h2>
        <p id="modalMensaje" class="text-slate-500 mb-8" data-modal-mensaje></p>
        <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-3">
            <button type="button" class="inline-flex items-center justify-center gap-2 border border-slate-300 bg-white font-semibold px-6 py-3 rounded-full hover:border-marca hover:text-marca transition" data-modal-cancelar>Cancelar</button>
            <button type="button" class="inline-flex items-center justify-center gap-2 text-white font-semibold px-6 py-3 rounded-full hover:opacity-90 transition bg-marca" data-modal-aceptar>Confirmar</button>
        </div>
    </div>
</div>
