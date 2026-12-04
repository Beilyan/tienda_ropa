<?php
declare(strict_types=1);

/** Cifras y avisos del panel del dueño ("Para revisar hoy"). Procedimientos: módulo 6 de database/procedimientos.sql. */
final class Resumen extends Modelo
{
    private static ?array $cifras = null;

    /** Todas las cifras del panel en una sola llamada (sp_panel_cifras), guardadas durante la petición. */
    private static function cifras(): array
    {
        return self::$cifras ??= (self::procFila('sp_panel_cifras', [date('Y-m-01')]) ?? []);
    }

    public static function ventasDelMes(): array
    {
        return ['ventas' => (float) (self::cifras()['ventas_mes'] ?? 0), 'pedidos' => (int) (self::cifras()['pedidos_mes'] ?? 0)];
    }

    public static function productosActivos(): int
    {
        return (int) (self::cifras()['productos_activos'] ?? 0);
    }

    public static function agotados(int $limite = 20): array
    {
        return self::procFilas('sp_panel_agotados', [$limite]);
    }

    public static function stockBajo(int $limite = 20): array
    {
        return self::procFilas('sp_panel_stock_bajo', [$limite]);
    }

    public static function ofertasPorVencer(): array
    {
        return self::procFilas('sp_panel_ofertas_por_vencer');
    }

    public static function ofertasVencidas(int $limite = 20): array
    {
        return self::procFilas('sp_panel_ofertas_vencidas', [$limite]);
    }

    public static function bannersVigentes(): int
    {
        return (int) (self::cifras()['banners_vigentes'] ?? 0);
    }

    public static function bannersPorVencer(): int
    {
        return (int) (self::cifras()['banners_por_vencer'] ?? 0);
    }

    public static function sinFoto(): int
    {
        return (int) (self::cifras()['sin_foto'] ?? 0);
    }

    public static function ultimosPedidos(int $n = 6): array
    {
        return self::procFilas('sp_panel_ultimos_pedidos', [$n]);
    }
}
