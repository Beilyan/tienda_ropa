<?php
declare(strict_types=1);

/** Banners del inicio (con fechas de inicio y fin opcionales). Procedimientos: módulo 5 de database/procedimientos.sql. */
final class Banner extends Modelo
{
    /** Los que se ven hoy: activos y dentro de sus fechas. */
    public static function vigentes(): array
    {
        return self::procFilas('sp_banner_vigentes');
    }

    public static function todos(): array
    {
        return self::procFilas('sp_banner_todos');
    }

    public static function porId(int $id): ?array
    {
        return self::procFila('sp_banner_por_id', [$id]);
    }

    /** $d: etiqueta, titulo, titulo_cursiva, texto, boton_texto, boton_enlace, color_fondo, imagen, activo, orden, inicio, fin. Devuelve el id. */
    public static function crear(array $d): int
    {
        return (int) self::procValor('sp_banner_guardar', [0, ...self::valores($d)]);
    }

    public static function actualizar(int $id, array $d): void
    {
        self::procValor('sp_banner_guardar', [$id, ...self::valores($d)]);
    }

    public static function eliminar(int $id): void
    {
        self::proc('sp_banner_eliminar', [$id]);
    }

    public static function alternar(int $id): void
    {
        self::proc('sp_banner_alternar', [$id]);
    }

    private static function valores(array $d): array
    {
        return [$d['etiqueta'], $d['titulo'], $d['titulo_cursiva'], $d['texto'], $d['boton_texto'], $d['boton_enlace'],
                $d['color_fondo'], $d['imagen'], (int) $d['activo'], (int) $d['orden'], $d['inicio'], $d['fin']];
    }
}
