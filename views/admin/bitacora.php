<?php /* Actividad (bitácora). Recibe: $f, $total, $pagina, $paginas, $registros, $filtrado. */ ?>
<form method="get" class="<?= CLS_CARD ?> p-4 mb-6 grid gap-3 grid-cols-2 lg:grid-cols-[1fr_1fr_1fr_1fr_auto] items-end" role="search">
    <div class="col-span-2"><label class="<?= CLS_LABEL ?>" for="q">Buscar en la descripción</label><input class="<?= CLS_INPUT ?>" id="q" name="q" value="<?= e($f['q']) ?>" placeholder="Ej. Camisa, P2511, cupón…"></div>
    <div class="col-span-2"><label class="<?= CLS_LABEL ?>" for="usuario">Usuario</label><input class="<?= CLS_INPUT ?>" id="usuario" name="usuario" value="<?= e($f['usuario']) ?>" placeholder="Nombre o correo"></div>
    <div class="hidden lg:block"></div>
    <div><label class="<?= CLS_LABEL ?>" for="accion">Acción</label>
        <select class="<?= CLS_INPUT ?>" id="accion" name="accion">
            <option value="">Todas</option>
            <?php foreach (Bitacora::ACCIONES as $k => [$t]): ?><option value="<?= $k ?>" <?= $f['accion'] === $k ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?>
        </select></div>
    <div><label class="<?= CLS_LABEL ?>" for="modulo">Módulo</label>
        <select class="<?= CLS_INPUT ?>" id="modulo" name="modulo">
            <option value="">Todos</option>
            <?php foreach (Bitacora::MODULOS as $k => $t): ?><option value="<?= $k ?>" <?= $f['modulo'] === $k ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?>
        </select></div>
    <div><label class="<?= CLS_LABEL ?>" for="desde">Desde</label><input class="<?= CLS_INPUT ?>" id="desde" type="date" name="desde" value="<?= e($f['desde']) ?>"></div>
    <div><label class="<?= CLS_LABEL ?>" for="hasta">Hasta</label><input class="<?= CLS_INPUT ?>" id="hasta" type="date" name="hasta" value="<?= e($f['hasta']) ?>"></div>
    <div class="flex gap-3 col-span-2 lg:col-span-1">
        <button class="<?= CLS_BTN ?>">Filtrar</button>
        <?php if ($filtrado): ?><a class="<?= CLS_BTN_2 ?>" href="<?= e(url('admin/bitacora.php')) ?>">Limpiar</a><?php endif; ?>
    </div>
</form>

<?php if ($registros): ?>
<div class="<?= CLS_CARD ?> divide-y divide-slate-100">
    <?php foreach ($registros as $r): [$txt, $tono] = Bitacora::ACCIONES[$r['accion']] ?? [$r['accion'], 'gris']; ?>
        <div class="px-5 py-4 flex flex-wrap items-start gap-x-5 gap-y-2">
            <span class="w-36 shrink-0 text-sm">
                <span class="block font-semibold"><?= e(date('d/m/Y', strtotime($r['creado_en']))) ?></span>
                <span class="block text-slate-500"><?= e(date('H:i:s', strtotime($r['creado_en']))) ?></span>
            </span>
            <span class="flex-1 min-w-60">
                <span class="flex flex-wrap items-center gap-2 mb-1"><?= chip($txt, $tono) ?><span class="text-xs font-semibold tracking-wide uppercase text-slate-400"><?= e(Bitacora::MODULOS[$r['modulo']] ?? $r['modulo']) ?></span></span>
                <span class="block"><?= e($r['descripcion']) ?></span>
            </span>
            <span class="w-full md:w-64 shrink-0 text-sm md:text-right">
                <?php if ($r['usuario_nombre'] || $r['usuario_email']): ?>
                    <span class="block font-medium"><?= e($r['usuario_nombre'] ?: 'Visitante') ?></span>
                    <span class="block text-slate-500 break-all"><?= e((string) $r['usuario_email']) ?></span>
                <?php else: ?>
                    <span class="block text-slate-500">Visitante</span>
                <?php endif; ?>
                <?php if ($r['ip']): ?><span class="block text-xs text-slate-400 mt-0.5" title="<?= e((string) $r['agente']) ?>">IP <?= e($r['ip']) ?></span><?php endif; ?>
            </span>
        </div>
    <?php endforeach; ?>
</div>
<?php if ($paginas > 1): ?>
    <nav class="flex items-center justify-center gap-4 mt-8" aria-label="Paginación">
        <?php if ($pagina > 1): ?><a class="<?= CLS_BTN_2 ?>" href="<?= e(url_con(['pagina' => $pagina - 1])) ?>">← Anterior</a><?php endif; ?>
        <span class="text-sm text-slate-500">Página <?= $pagina ?> de <?= $paginas ?></span>
        <?php if ($pagina < $paginas): ?><a class="<?= CLS_BTN_2 ?>" href="<?= e(url_con(['pagina' => $pagina + 1])) ?>">Siguiente →</a><?php endif; ?>
    </nav>
<?php endif; ?>
<?php else: ?>
    <p class="<?= CLS_CARD ?> p-8 text-center text-slate-500"><?= $filtrado ? 'No hay actividad con ese filtro.' : 'Todavía no hay actividad registrada.' ?></p>
<?php endif; ?>
