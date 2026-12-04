<?php
declare(strict_types=1);

/** Conexión única a MySQL (PDO con consultas preparadas). */
final class Database
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }
        $c = Config::cargar('database');
        if (!$c) {
            pagina_error('La tienda aún no está instalada.');
        }
        try {
            self::$pdo = new PDO(
                "mysql:host={$c['host']};port={$c['puerto']};dbname={$c['nombre']};charset=utf8mb4",
                $c['usuario'],
                $c['clave'],
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );
        } catch (PDOException $ex) {
            error_log('Conexión a la base de datos: ' . $ex->getMessage());
            pagina_error('No se pudo conectar a la base de datos. Revisa que MySQL esté encendido en AMPPS.');
        }
        return self::$pdo;
    }

    public static function consulta(string $sql, array $params = []): PDOStatement
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        return $st;
    }

    public static function fila(string $sql, array $params = []): ?array
    {
        $r = self::consulta($sql, $params)->fetch();
        return $r === false ? null : $r;
    }

    public static function filas(string $sql, array $params = []): array
    {
        return self::consulta($sql, $params)->fetchAll();
    }

    public static function valor(string $sql, array $params = []): mixed
    {
        $r = self::consulta($sql, $params)->fetchColumn();
        return $r === false ? null : $r;
    }

    /* ---------- Procedimientos almacenados (database/procedimientos.sql) ---------- */

    /**
     * Ejecuta CALL nombre(?, ?, …) con parámetros preparados y devuelve TODAS las filas del
     * primer resultado. Después libera los resultados extra que MySQL envía tras un CALL,
     * para que la siguiente consulta no falle.
     */
    public static function procFilas(string $nombre, array $params = []): array
    {
        $st = self::llamar($nombre, $params);
        $filas = $st->columnCount() > 0 ? $st->fetchAll() : [];
        self::liberar($st);
        return $filas;
    }

    public static function procFila(string $nombre, array $params = []): ?array
    {
        return self::procFilas($nombre, $params)[0] ?? null;
    }

    public static function procValor(string $nombre, array $params = []): mixed
    {
        $f = self::procFila($nombre, $params);
        return $f === null ? null : reset($f);
    }

    /** Para procedimientos que no devuelven filas (altas, cambios, bajas). */
    public static function proc(string $nombre, array $params = []): void
    {
        self::liberar(self::llamar($nombre, $params));
    }

    private static function llamar(string $nombre, array $params): PDOStatement
    {
        if (!preg_match('/^sp_[a-z0-9_]+$/', $nombre)) {
            throw new InvalidArgumentException('Nombre de procedimiento no válido');
        }
        $marcas = implode(', ', array_fill(0, count($params), '?'));
        $st = self::pdo()->prepare("CALL $nombre($marcas)");
        $i = 1;
        foreach (array_values($params) as $valor) {
            $tipo = match (true) {
                $valor === null => PDO::PARAM_NULL,
                is_int($valor)  => PDO::PARAM_INT,
                is_bool($valor) => PDO::PARAM_INT,
                default         => PDO::PARAM_STR,
            };
            $st->bindValue($i++, is_bool($valor) ? (int) $valor : $valor, $tipo);
        }
        $st->execute();
        return $st;
    }

    private static function liberar(PDOStatement $st): void
    {
        try {
            while ($st->nextRowset()) {
                // descarta resultados adicionales del CALL
            }
        } catch (PDOException) {
        }
        $st->closeCursor();
    }

    public static function ultimoId(): int
    {
        return (int) self::pdo()->lastInsertId();
    }

    /** Ejecuta $accion dentro de una transacción; si lanza una excepción, deshace todo. */
    public static function transaccion(callable $accion): mixed
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $r = $accion();
            $pdo->commit();
            return $r;
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $ex;
        }
    }
}
