<?php
/* Detalle de un pedido del cliente. Recibe: $p, $items, $puedeCancelar, $origen, $wa. */
$cancelado = $p['estado'] === 'cancelado';
$pasoActual = array_search($p['estado'], Pedido::PASOS, true);
$btn = 'inline-flex items-center justify-center gap-2 bg-marca text-white font-semibold px-6 py-3 rounded-full hover:opacity-90 transition';
$btn2 = 'inline-flex items-center justify-center gap-2 border border-slate-300 bg-white font-semibold px-6 py-3 rounded-full hover:border-marca hover:text-marca transition';
?>
<a href="<?= e(url('mis_pedidos.php')) ?>" class="inline-flex items-center gap-2 text-slate-500 hover:text-marca mb-6"><span aria-hidden="true">←</span> Mis pedidos</a>

<div class="flex flex-wrap items-end justify-between gap-4 mb-8">
    <div>
        <p class="text-marca text-xs font-bold tracking-[0.25em] mb-4">DETALLE DEL PEDIDO</p>
        <h1 class="text-3xl md:text-5xl font-semibold tracking-tight"><?= e($p['codigo']) ?></h1>
        <p class="text-slate-500 mt-3">Realizado el <?= e(date('d/m/Y \a \l\a\s H:i', strtotime($p['creado_en']))) ?></p>
    </div>
    <?= parcial('estado_pedido', ['estado' => $p['estado']]) ?>
</div>

<div class="grid lg:grid-cols-[1fr_360px] gap-6 md:gap-8 items-start">
    <div class="space-y-6">
        <section id="seguimiento" class="bg-white border border-slate-200 rounded-[20px] p-6 md:p-8 scroll-mt-28" aria-labelledby="t-seguimiento">
            <h2 id="t-seguimiento" class="text-lg font-semibold mb-6">Estado del pedido</h2>
            <?php if ($cancelado): ?>
                <div class="rounded-2xl border border-rose-200 bg-rose-50 text-rose-800 p-5">
                    <p class="font-semibold">Pedido cancelado</p>
                    <p class="text-sm mt-1"><?= $p['cancelado_en'] ? 'Se canceló el ' . e(date('d/m/Y \a \l\a\s H:i', strtotime($p['cancelado_en']))) . '.' : 'Este pedido fue cancelado.' ?> Las piezas volvieron al inventario.</p>
                </div>
            <?php else: ?>
                <ol class="grid grid-cols-4 gap-2" aria-label="Seguimiento">
                    <?php foreach (Pedido::PASOS as $i => $paso): $hecho = $i <= $pasoActual; ?>
                        <li class="flex flex-col items-center text-center gap-2" <?= $i === $pasoActual ? 'aria-current="step"' : '' ?>>
                            <span class="w-full flex items-center">
                                <span class="h-1 flex-1 rounded-full <?= $i === 0 ? 'opacity-0' : ($hecho ? 'bg-marca' : 'bg-slate-200') ?>"></span>
                                <span class="w-9 h-9 shrink-0 rounded-full flex items-center justify-center text-sm font-bold <?= $hecho ? 'bg-marca text-white' : 'bg-slate-100 text-slate-400' ?>">
                                    <?php if ($i < $pasoActual): ?><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg><?php else: ?><?= $i + 1 ?><?php endif; ?>
                                </span>
                                <span class="h-1 flex-1 rounded-full <?= $i === count(Pedido::PASOS) - 1 ? 'opacity-0' : ($i < $pasoActual ? 'bg-marca' : 'bg-slate-200') ?>"></span>
                            </span>
                            <span class="text-xs sm:text-sm <?= $hecho ? 'font-semibold text-tinta' : 'text-slate-400' ?>"><?= e(ESTADOS_PEDIDO[$paso]) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
            <?php if ($origen): ?>
                <p class="text-sm text-slate-500 mt-5">Este pedido es una nueva compra de tu pedido <a class="text-marca font-semibold hover:underline" href="<?= e(url('pedido_detalle.php?c=' . urlencode($origen['codigo']))) ?>"><?= e($origen['codigo']) ?></a>.</p>
            <?php endif; ?>
        </section>

        <section class="bg-white border border-slate-200 rounded-[20px] p-6 md:p-8" aria-labelledby="t-prendas">
            <h2 id="t-prendas" class="text-lg font-semibold mb-4">Prendas</h2>
            <ul class="divide-y divide-slate-100">
                <?php foreach ($items as $i): ?>
                    <li class="py-4 flex flex-wrap justify-between gap-x-4 gap-y-1">
                        <span>
                            <?php if ($i['producto_id']): ?><a class="font-medium hover:text-marca" href="<?= e(url('producto.php?id=' . (int) $i['producto_id'])) ?>"><?= e($i['nombre']) ?></a><?php else: ?><span class="font-medium"><?= e($i['nombre']) ?></span><?php endif; ?>
                            <span class="block text-sm text-slate-400">Talla <?= e($i['talla']) ?> · <?= (int) $i['cantidad'] ?> × <?= e(dinero($i['precio'])) ?></span>
                        </span>
                        <strong><?= e(dinero((float) $i['precio'] * (int) $i['cantidad'])) ?></strong>
                    </li>
                <?php endforeach; ?>
            </ul>
            <dl class="mt-4 space-y-2 text-slate-600 border-t border-slate-200 pt-4">
                <div class="flex justify-between"><dt>Subtotal</dt><dd><?= e(dinero($p['subtotal'])) ?></dd></div>
                <?php if ((float) $p['descuento'] > 0): ?><div class="flex justify-between"><dt>Descuento<?= $p['cupon_codigo'] ? ' (' . e($p['cupon_codigo']) . ')' : '' ?></dt><dd>−<?= e(dinero($p['descuento'])) ?></dd></div><?php endif; ?>
                <div class="flex justify-between"><dt>Envío</dt><dd><?= (float) $p['envio'] > 0 ? e(dinero($p['envio'])) : 'Gratis' ?></dd></div>
                <div class="flex justify-between text-tinta text-lg font-bold pt-1"><dt>Total</dt><dd><?= e(dinero($p['total'])) ?></dd></div>
            </dl>
            <p class="text-xs text-slate-400 mt-4">Precios del día de la compra.</p>
        </section>
    </div>

    <aside class="space-y-6 lg:sticky lg:top-28">
        <section class="bg-white border border-slate-200 rounded-[20px] p-6 md:p-8" aria-labelledby="t-acciones">
            <h2 id="t-acciones" class="text-lg font-semibold mb-5">Acciones</h2>
            <div class="flex flex-col gap-3">
                <form method="post" action="<?= e(url('volver_a_comprar.php')) ?>">
                    <?= csrf_campo() ?><input type="hidden" name="codigo" value="<?= e($p['codigo']) ?>">
                    <button class="<?= $btn ?> w-full">Volver a comprar</button>
                </form>
                <a href="#seguimiento" class="<?= $btn2 ?> w-full">Consultar el estado</a>
                <?php if ($puedeCancelar): ?>
                    <form method="post" action="<?= e(url('cancelar_pedido.php')) ?>"
                          data-confirmar="¿Estás seguro de que deseas cancelar este pedido?" data-confirmar-titulo="Cancelar pedido <?= e($p['codigo']) ?>"
                          data-confirmar-boton="Confirmar cancelación" data-confirmar-cancelar="Volver" data-confirmar-tono="peligro">
                        <?= csrf_campo() ?><input type="hidden" name="codigo" value="<?= e($p['codigo']) ?>">
                        <button class="w-full inline-flex items-center justify-center gap-2 border border-rose-200 text-rose-600 font-semibold px-6 py-3 rounded-full hover:bg-rose-50 transition">Cancelar pedido</button>
                    </form>
                <?php endif; ?>
            </div>
            <p class="text-sm text-slate-500 mt-5">
                <?php if ($cancelado): ?>
                    Este pedido ya está cancelado. Puedes volver a comprar sus prendas cuando quieras.
                <?php elseif ($puedeCancelar): ?>
                    Puedes cancelar mientras tu pedido no haya sido enviado. «Volver a comprar» agrega las prendas a tu carrito con su precio actual; nada se compra hasta que confirmes.
                <?php else: ?>
                    Tu pedido ya fue <?= e(mb_strtolower(ESTADOS_PEDIDO[$p['estado']])) ?>, por eso ya no se puede cancelar.
                <?php endif; ?>
            </p>
            <?php if ($wa !== ''): ?>
                <a href="https://wa.me/<?= e($wa) ?>?text=<?= e(rawurlencode("Hola, quiero saber el estado de mi pedido {$p['codigo']}.")) ?>" target="_blank" rel="noopener"
                   class="inline-flex mt-4 items-center gap-2 text-sm font-semibold text-emerald-600 hover:underline">Preguntar por WhatsApp</a>
            <?php endif; ?>
        </section>

        <section class="bg-white border border-slate-200 rounded-[20px] p-6 md:p-8" aria-labelledby="t-entrega">
            <h2 id="t-entrega" class="text-lg font-semibold mb-4">Entrega y pago</h2>
            <dl class="space-y-3 text-sm">
                <div><dt class="text-slate-400">Recibe</dt><dd class="font-medium"><?= e($p['nombre']) ?> · <?= e($p['telefono']) ?></dd></div>
                <div><dt class="text-slate-400">Dirección</dt><dd class="font-medium"><?= e($p['direccion']) ?>, <?= e($p['ciudad']) ?>, C.P. <?= e($p['cp']) ?></dd></div>
                <?php if ($p['notas']): ?><div><dt class="text-slate-400">Notas</dt><dd class="font-medium"><?= e($p['notas']) ?></dd></div><?php endif; ?>
                <div><dt class="text-slate-400">Forma de pago</dt><dd class="font-medium"><?= e(METODOS_PAGO[$p['metodo_pago']] ?? $p['metodo_pago']) ?></dd></div>
            </dl>
        </section>
    </aside>
</div>
