<?php
declare(strict_types=1);

/** Pedidos de clientes y su seguimiento. Procedimientos: módulo 3 de database/procedimientos.sql. */
final class Pedido extends Modelo
{
    /**
     * Crea el pedido, descuenta el stock y usa el cupón dentro de una transacción:
     * si algo falla no se guarda nada a medias. Devuelve el código del pedido.
     * @throws RuntimeException con un mensaje para el cliente (stock o cupón)
     */
    public static function crear(array $d, array $t, ?array $usuario): string
    {
        return (string) Database::transaccion(function () use ($d, $t, $usuario): string {
            // 1) Bloquea y verifica el stock de cada prenda
            foreach ($t['lineas'] as $l) {
                $stock = self::procValor('sp_stock_bloquear', [(int) $l['id'], (string) $l['talla']]);
                if ($stock === null || (int) $stock < (int) $l['cantidad']) {
                    throw new RuntimeException('«' . $l['nombre'] . '» (talla ' . $l['talla'] . ') ya no tiene suficientes piezas. Revisa tu carrito.');
                }
            }

            // 2) Revalida y consume el cupón
            $descuento = 0.0;
            $cuponCodigo = null;
            if (!empty($t['cupon'])) {
                Cupon::bloquear($t['cupon']['codigo']);
                $v = Cupon::validar($t['cupon']['codigo'], $t['subtotal']);
                if (!$v['ok']) {
                    throw new RuntimeException($v['mensaje']);
                }
                $descuento = $v['descuento'];
                $cuponCodigo = $v['cupon']['codigo'];
                Cupon::sumarUso($cuponCodigo);
            }
            $total = round($t['subtotal'] - $descuento + $t['envio'], 2);

            // 3) Crea el pedido con un código legible y único
            do {
                $codigo = 'P' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
            } while ((int) self::procValor('sp_pedido_codigo_existe', [$codigo]) > 0);

            $idPedido = (int) self::procValor('sp_pedido_insertar', [
                $codigo, isset($usuario['id']) ? (int) $usuario['id'] : null, $d['nombre'], $d['email'], $d['telefono'], $d['direccion'],
                $d['ciudad'], $d['cp'], $d['notas'] !== '' ? $d['notas'] : null, $d['metodo'],
                (string) $t['subtotal'], (string) $descuento, (string) $t['envio'], (string) $total, $cuponCodigo,
            ]);

            // 4) Guarda cada prenda y descuenta su stock
            foreach ($t['lineas'] as $l) {
                self::proc('sp_pedido_agregar_item', [$idPedido, (int) $l['id'], $l['nombre'], (string) $l['talla'], (string) $l['precio_final'], (int) $l['cantidad']]);
            }
            return $codigo;
        });
    }

    public static function porCodigo(string $codigo): ?array
    {
        return $codigo === '' ? null : self::procFila('sp_pedido_por_codigo', [$codigo]);
    }

    public static function porId(int $id): ?array
    {
        return self::procFila('sp_pedido_por_id', [$id]);
    }

    public static function items(int $idPedido): array
    {
        return self::procFilas('sp_pedido_items', [$idPedido]);
    }

    /** Historial de un cliente, cada pedido con sus prendas en la clave "items". */
    public static function delUsuario(int $usuarioId): array
    {
        $pedidos = self::procFilas('sp_pedidos_del_usuario', [$usuarioId]);
        foreach ($pedidos as &$p) {
            $p['items'] = self::items((int) $p['id']);
        }
        return $pedidos;
    }

    public static function contarDelUsuario(int $usuarioId): int
    {
        return (int) self::procValor('sp_pedido_contar_del_usuario', [$usuarioId]);
    }

    /* ---------- Panel del dueño ---------- */

    public static function contarPendientes(): int
    {
        return (int) self::procValor('sp_pedido_contar_pendientes');
    }

    /** Filtros para los procedimientos: estado (NULL = todos) y patrón LIKE escapado (NULL = sin búsqueda). */
    private static function filtros(string $estado, string $q): array
    {
        return [$estado !== '' ? $estado : null, $q !== '' ? '%' . addcslashes($q, '%_\\') . '%' : null];
    }

    public static function contar(string $estado = '', string $q = ''): int
    {
        return (int) self::procValor('sp_pedido_contar', self::filtros($estado, $q));
    }

    public static function listar(string $estado, string $q, int $limite, int $desde): array
    {
        return self::procFilas('sp_pedido_listar', [...self::filtros($estado, $q), max(1, $limite), max(0, $desde)]);
    }

    public static function conteosPorEstado(): array
    {
        return array_column(self::procFilas('sp_pedido_conteos_por_estado'), 'n', 'estado');
    }

    /**
     * Cambia el estado. Al cancelar devuelve las piezas al inventario y libera el uso del
     * cupón; un pedido cancelado es definitivo. Todo ocurre en una transacción dentro de
     * sp_pedido_cambiar_estado; lanza PDOException si el pedido ya estaba cancelado.
     */
    public static function cambiarEstado(array $pedido, string $nuevo): void
    {
        self::proc('sp_pedido_cambiar_estado', [(int) $pedido['id'], $nuevo]);
    }
}
