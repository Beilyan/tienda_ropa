<?php
declare(strict_types=1);

/** Prendas favoritas de cada cliente. Procedimientos: módulo 5 de database/procedimientos.sql. */
final class Favorito extends Modelo
{
    private static ?array $ids = null;

    /** IDs de las prendas favoritas del usuario en sesión. */
    public static function idsDelUsuario(): array
    {
        if (self::$ids === null) {
            $u = Auth::usuario();
            self::$ids = $u ? array_map('intval', array_column(
                self::procFilas('sp_favorito_ids', [(int) $u['id']]), 'producto_id')) : [];
        }
        return self::$ids;
    }

    public static function contar(int $usuarioId): int
    {
        return count(self::idsDelUsuario());
    }

    /** Guarda o quita. Devuelve [existeLaPrenda, quedóComoFavorita]. */
    public static function alternar(int $usuarioId, int $productoId): array
    {
        $r = self::procFila('sp_favorito_alternar', [$usuarioId, $productoId]);
        self::$ids = null;
        return [(bool) ($r['existe'] ?? false), (bool) ($r['favorito'] ?? false)];
    }
}
