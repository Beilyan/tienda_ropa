<?php
declare(strict_types=1);

/** Cupones de descuento. Procedimientos: módulo 4 de database/procedimientos.sql. */
final class Cupon extends Modelo
{
    public static function todos(): array
    {
        return self::procFilas('sp_cupon_todos');
    }

    public static function porId(int $id): ?array
    {
        return self::procFila('sp_cupon_por_id', [$id]);
    }

    public static function existeCodigo(string $codigo, int $ignorarId = 0): bool
    {
        return (int) self::procValor('sp_cupon_codigo_existe', [$codigo, $ignorarId]) > 0;
    }

    /** $d: codigo, tipo, valor, minimo_compra, usos_max, inicio, fin, activo. Devuelve el id. */
    public static function crear(array $d): int
    {
        return (int) self::procValor('sp_cupon_guardar', [0, ...self::valores($d)]);
    }

    public static function actualizar(int $id, array $d): void
    {
        self::procValor('sp_cupon_guardar', [$id, ...self::valores($d)]);
    }

    public static function eliminar(int $id): void
    {
        self::proc('sp_cupon_eliminar', [$id]);
    }

    public static function alternar(int $id): void
    {
        self::proc('sp_cupon_alternar', [$id]);
    }

    /** Devuelve ['ok'=>bool, 'mensaje'=>string, 'cupon'=>?array, 'descuento'=>float] */
    public static function validar(string $codigo, float $subtotal): array
    {
        $codigo = strtoupper(trim($codigo));
        $c = $codigo === '' ? null : self::procFila('sp_cupon_por_codigo', [$codigo]);
        $fallo = fn(string $m) => ['ok' => false, 'mensaje' => $m, 'cupon' => null, 'descuento' => 0.0];
        if (!$c || !(int) $c['activo']) {
            return $fallo('Ese cupón no existe o ya no está activo.');
        }
        if ($c['inicio'] && $c['inicio'] > hoy()) {
            return $fallo('Ese cupón todavía no está vigente.');
        }
        if ($c['fin'] && $c['fin'] < hoy()) {
            return $fallo('Ese cupón ya venció.');
        }
        if ($c['usos_max'] !== null && (int) $c['usos'] >= (int) $c['usos_max']) {
            return $fallo('Ese cupón ya alcanzó su límite de usos.');
        }
        if ($subtotal < (float) $c['minimo_compra']) {
            return $fallo('Este cupón aplica en compras desde ' . dinero($c['minimo_compra']) . '.');
        }
        $desc = $c['tipo'] === 'porcentaje'
            ? $subtotal * min(100.0, (float) $c['valor']) / 100
            : min((float) $c['valor'], $subtotal);
        return ['ok' => true, 'mensaje' => 'Cupón aplicado.', 'cupon' => $c, 'descuento' => round($desc, 2)];
    }

    /** Bloquea la fila del cupón dentro de una transacción. */
    public static function bloquear(string $codigo): void
    {
        self::procFilas('sp_cupon_bloquear', [$codigo]);
    }

    public static function sumarUso(string $codigo): void
    {
        self::proc('sp_cupon_sumar_uso', [$codigo]);
    }

    private static function valores(array $d): array
    {
        return [$d['codigo'], $d['tipo'], (string) $d['valor'], (string) $d['minimo_compra'],
                $d['usos_max'] === null ? null : (int) $d['usos_max'], $d['inicio'], $d['fin'], (int) $d['activo']];
    }
}
