<?php
declare(strict_types=1);

/**
 * BITÁCORA (logs de actividad)
 * Guarda quién hizo qué y cuándo: inicios y cierres de sesión, intentos fallidos, accesos
 * denegados, altas, cambios y bajas. El dueño la consulta en Panel > Actividad.
 * Procedimientos: módulo 2 de database/procedimientos.sql.
 */
final class Bitacora extends Modelo
{
    /** Tipos de acción y cómo se muestran (texto y color de la etiqueta). */
    public const ACCIONES = [
        'inicio_sesion'    => ['Inicio de sesión', 'verde'],
        'cierre_sesion'    => ['Cierre de sesión', 'gris'],
        'acceso_fallido'   => ['Acceso fallido', 'rojo'],
        'acceso_bloqueado' => ['Acceso bloqueado', 'rojo'],
        'acceso_denegado'  => ['Acceso denegado', 'ambar'],
        'seguridad'        => ['Seguridad', 'ambar'],
        'registro'         => ['Registro', 'indigo'],
        'crear'            => ['Alta', 'verde'],
        'modificar'        => ['Modificación', 'azul'],
        'eliminar'         => ['Eliminación', 'rojo'],
        'cancelar'         => ['Cancelación', 'rojo'],
        'recompra'         => ['Volver a comprar', 'indigo'],
    ];

    /** Áreas del sistema. */
    public const MODULOS = [
        'sesion' => 'Sesión', 'cuenta' => 'Cuentas', 'productos' => 'Productos', 'categorias' => 'Categorías',
        'promociones' => 'Promociones', 'cupones' => 'Cupones', 'pedidos' => 'Pedidos', 'ajustes' => 'Ajustes',
    ];

    /**
     * Guarda un registro. Nunca interrumpe la operación: si falla, solo se anota en el log de PHP.
     * @param array|null $usuario quién lo hizo (id, nombre, email). Por omisión, el usuario en sesión.
     * @param string|null $email  correo que se intentó usar (intentos fallidos de visitantes)
     */
    public static function registrar(string $accion, string $modulo, string $descripcion, int|string|null $referencia = null,
                                     ?array $usuario = null, ?string $email = null): void
    {
        try {
            $usuario ??= Auth::usuario();
            self::proc('sp_bitacora_registrar', [
                isset($usuario['id']) ? (int) $usuario['id'] : null,
                isset($usuario['nombre']) ? mb_substr((string) $usuario['nombre'], 0, 120) : null,
                mb_substr((string) ($usuario['email'] ?? $email ?? ''), 0, 160) ?: null,
                $accion,
                $modulo,
                $referencia === null ? null : mb_substr((string) $referencia, 0, 60),
                mb_substr($descripcion, 0, 500),
                substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45) ?: null,
                mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255) ?: null,
            ]);
        } catch (Throwable $ex) {
            error_log('[tienda] Bitácora: ' . $ex->getMessage());
        }
    }

    /**
     * Filtros de la pantalla de actividad → parámetros de los procedimientos (NULL = sin filtro).
     * $f: desde, hasta (Y-m-d), accion, modulo, usuario, q
     */
    private static function parametros(array $f): array
    {
        $like = fn(string $t) => $t === '' ? null : '%' . addcslashes($t, '%_\\') . '%';
        return [
            fecha_o_null((string) ($f['desde'] ?? '')),
            fecha_o_null((string) ($f['hasta'] ?? '')),
            array_key_exists($f['accion'] ?? '', self::ACCIONES) ? $f['accion'] : null,
            array_key_exists($f['modulo'] ?? '', self::MODULOS) ? $f['modulo'] : null,
            $like(trim((string) ($f['usuario'] ?? ''))),
            $like(trim((string) ($f['q'] ?? ''))),
        ];
    }

    /** Historial de un registro (p. ej. todas las acciones sobre un pedido), de la más antigua a la más reciente. */
    public static function deReferencia(string $modulo, string $referencia): array
    {
        return self::procFilas('sp_bitacora_por_referencia', [$modulo, $referencia]);
    }

    public static function contar(array $f): int
    {
        return (int) self::procValor('sp_bitacora_contar', self::parametros($f));
    }

    public static function listar(array $f, int $limite, int $desde): array
    {
        return self::procFilas('sp_bitacora_listar', [...self::parametros($f), max(1, $limite), max(0, $desde)]);
    }
}
