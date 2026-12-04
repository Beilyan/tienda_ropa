<?php
declare(strict_types=1);

/** ACTIVIDAD: consulta de la bitácora (inicios de sesión, intentos fallidos, altas, cambios y bajas). */
final class AdminBitacoraController extends AdminController
{
    private const POR_PAGINA = 30;

    public function index(): void
    {
        $f = [
            'desde' => fecha_o_null((string) ($_GET['desde'] ?? '')) ?? '',
            'hasta' => fecha_o_null((string) ($_GET['hasta'] ?? '')) ?? '',
            'accion' => $this->enLista((string) ($_GET['accion'] ?? ''), array_keys(Bitacora::ACCIONES)),
            'modulo' => $this->enLista((string) ($_GET['modulo'] ?? ''), array_keys(Bitacora::MODULOS)),
            'usuario' => mb_substr($this->texto($_GET, 'usuario'), 0, 80),
            'q' => mb_substr($this->texto($_GET, 'q'), 0, 80),
        ];
        $total = Bitacora::contar($f);
        $paginas = max(1, (int) ceil($total / self::POR_PAGINA));
        $pagina = min(max(1, (int) ($_GET['pagina'] ?? 1)), $paginas);
        $registros = Bitacora::listar($f, self::POR_PAGINA, ($pagina - 1) * self::POR_PAGINA);
        $filtrado = implode('', $f) !== '';

        $this->panel('bitacora', compact('f', 'total', 'pagina', 'paginas', 'registros', 'filtrado'),
            'Actividad', 'actividad', number_format($total) . ($total === 1 ? ' registro' : ' registros'));
    }
}
