<?php
declare(strict_types=1);

/** Clientes y dueño (tabla "usuarios"). Consultas en procedimientos almacenados: módulo 1 de database/procedimientos.sql. */
final class Usuario extends Modelo
{
    /** Datos que se pueden mostrar (sin contraseña). Incluye google_id y tiene_clave (0 = cuenta creada con Google). */
    public static function publico(int $id): ?array
    {
        return self::procFila('sp_usuario_publico', [$id]);
    }

    /** Para iniciar sesión: id, nombre, email, hash y rol. */
    public static function credenciales(string $email): ?array
    {
        return self::procFila('sp_usuario_credenciales', [$email]);
    }

    public static function hashClave(int $id): string
    {
        return (string) self::procValor('sp_usuario_hash', [$id]);
    }

    public static function emailEnUso(string $email, int $ignorarId = 0): bool
    {
        return (int) self::procValor('sp_usuario_email_en_uso', [$email, $ignorarId]) > 0;
    }

    public static function crear(string $nombre, string $email, string $clave, ?string $telefono, string $rol = 'cliente'): int
    {
        return (int) self::procValor('sp_usuario_crear', [$nombre, $email, password_hash($clave, PASSWORD_DEFAULT), $telefono, $rol]);
    }

    public static function actualizarDatos(int $id, string $nombre, string $email, ?string $telefono): void
    {
        self::proc('sp_usuario_actualizar_datos', [$id, $nombre, $email, $telefono]);
    }

    public static function cambiarClave(int $id, string $clave): void
    {
        self::proc('sp_usuario_cambiar_clave', [$id, password_hash($clave, PASSWORD_DEFAULT)]);
    }

    /** Cuenta del dueño (panel > Ajustes): nombre, correo y, si se indica, contraseña nueva. */
    public static function actualizarCuenta(int $id, string $nombre, string $email, ?string $claveNueva): void
    {
        $hash = ($claveNueva !== null && $claveNueva !== '') ? password_hash($claveNueva, PASSWORD_DEFAULT) : null;
        self::proc('sp_usuario_actualizar_cuenta', [$id, $nombre, $email, $hash]);
    }

    /* ---------- Inicio de sesión con Google ---------- */

    public static function porGoogle(string $googleId): ?array
    {
        return self::procFila('sp_usuario_por_google', [$googleId]);
    }

    /** Vincula Google a la cuenta que ya existía con ese correo (no crea otra). */
    public static function vincularGoogle(int $id, string $googleId): void
    {
        self::proc('sp_usuario_vincular_google', [$id, $googleId]);
    }

    /** Cliente nuevo que entra por primera vez con Google (sin contraseña propia). */
    public static function crearConGoogle(string $nombre, string $email, string $googleId): int
    {
        return (int) self::procValor('sp_usuario_crear_google', [$nombre, $email, $googleId]);
    }
}
