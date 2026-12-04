<?php
declare(strict_types=1);

/** Categorías del catálogo. Procedimientos: módulo 5 de database/procedimientos.sql. */
final class Categoria extends Modelo
{
    /** Categorías visibles en la tienda, con su número de prendas activas. */
    public static function activas(): array
    {
        return self::procFilas('sp_categorias_activas');
    }

    /** Todas (también ocultas) con el total de prendas, para el panel. */
    public static function todasConTotal(): array
    {
        return self::procFilas('sp_categorias_con_total');
    }

    /** Lista simple para selects (formulario de prenda). */
    public static function todas(): array
    {
        return self::procFilas('sp_categorias_lista');
    }

    /** Nombre y slug de las visibles (atajos de enlace en banners). */
    public static function atajos(): array
    {
        return self::procFilas('sp_categorias_atajos');
    }

    public static function existe(int $id): bool
    {
        return self::procFila('sp_categoria_por_id', [$id]) !== null;
    }

    public static function nombre(int $id): ?string
    {
        $c = self::procFila('sp_categoria_por_id', [$id]);
        return $c === null ? null : (string) $c['nombre'];
    }

    public static function icono(int $id): ?string
    {
        $c = self::procFila('sp_categoria_por_id', [$id]);
        return $c === null ? null : (string) $c['icono'];
    }

    /** Devuelve el id de la nueva categoría. */
    public static function crear(string $nombre, string $icono, int $orden): int
    {
        return (int) self::procValor('sp_categoria_crear', [$nombre, self::slugUnico('categorias', $nombre), $icono, $orden]);
    }

    public static function actualizar(int $id, string $nombre, string $icono, int $orden, bool $activa): void
    {
        self::proc('sp_categoria_actualizar', [$id, $nombre, $icono, $orden, $activa]);
    }

    /** Sus prendas no se borran: quedan "sin categoría". */
    public static function eliminar(int $id): void
    {
        self::proc('sp_categoria_eliminar', [$id]);
    }
}
