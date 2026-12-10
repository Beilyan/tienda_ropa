<?php /* Etiqueta del estado de un pedido (tienda). Recibe: $estado. */
$colores = [
    'pendiente' => 'bg-amber-50 text-amber-700 border-amber-200', 'confirmado' => 'bg-blue-50 text-blue-700 border-blue-200',
    'enviado' => 'bg-indigo-50 text-indigo-700 border-indigo-200', 'entregado' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
    'cancelado' => 'bg-slate-100 text-slate-500 border-slate-200',
];
?><span class="border rounded-full px-4 py-1.5 text-sm font-medium <?= $colores[$estado] ?? '' ?>"><?= e(ESTADOS_PEDIDO[$estado] ?? $estado) ?></span>
