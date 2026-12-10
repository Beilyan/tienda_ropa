<?php
declare(strict_types=1);

/**
 * PEDIDOS DEL CLIENTE: finalizar compra, confirmación e historial.
 * Esta tienda NO cobra con tarjeta en línea: el pago se acuerda según el método
 * que el dueño active (contra entrega, transferencia, WhatsApp).
 */
final class PedidoController extends Controller
{
    /** Finalizar pedido: datos de entrega y forma de pago. */
    public function checkout(): void
    {
        $t = Carrito::totales();
        if (!$t['lineas']) {
            $this->flash('info', 'Tu carrito está vacío.');
            $this->redirigir('carrito.php');
        }
        $u = Auth::usuario();
        $metodos = Ajuste::metodosPagoActivos();
        $v = [
            'nombre' => $u['nombre'] ?? '', 'email' => $u['email'] ?? '', 'telefono' => $u['telefono'] ?? '',
            'direccion' => '', 'ciudad' => '', 'cp' => '', 'notas' => '', 'metodo' => array_key_first($metodos),
        ];
        $errores = [];

        if ($this->esPost()) {
            foreach ($v as $k => $_) {
                $v[$k] = trim((string) ($_POST[$k] ?? ''));
            }
            if (mb_strlen($v['nombre']) < 3) $errores['nombre'] = 'Escribe tu nombre completo.';
            if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $errores['email'] = 'Escribe un correo válido.';
            if (strlen(solo_digitos($v['telefono'])) < 8) $errores['telefono'] = 'Escribe un teléfono con al menos 8 dígitos.';
            if (mb_strlen($v['direccion']) < 8) $errores['direccion'] = 'Escribe calle, número y colonia.';
            if (mb_strlen($v['ciudad']) < 2) $errores['ciudad'] = 'Escribe tu ciudad.';
            if (strlen(solo_digitos($v['cp'])) < 4) $errores['cp'] = 'Escribe tu código postal.';
            if (!isset($metodos[$v['metodo']])) $errores['metodo'] = 'Elige cómo quieres pagar.';
            $v['notas'] = mb_substr($v['notas'], 0, 500);

            if (!$errores) {
                try {
                    // Si el carrito salió de "Volver a comprar", el pedido nuevo guarda de cuál pedido vino
                    $origen = ($u && !empty($_SESSION['recompra_de'])) ? Pedido::porId((int) $_SESSION['recompra_de']) : null;
                    if ($origen && (int) $origen['usuario_id'] !== (int) $u['id']) {
                        $origen = null;
                    }
                    $codigo = Pedido::crear($v, $t, $u, $origen ? (int) $origen['id'] : null);
                    Bitacora::registrar('crear', 'pedidos', "Realizó el pedido $codigo por " . dinero(Pedido::porCodigo($codigo)['total'] ?? $t['total']) . ' (' . (METODOS_PAGO[$v['metodo']] ?? $v['metodo']) . ')'
                        . ($origen ? ", volviendo a comprar el pedido {$origen['codigo']}." : '.'),
                        $codigo, $u ?? ['id' => null, 'nombre' => $v['nombre'], 'email' => $v['email']]);
                    Carrito::vaciar();
                    $_SESSION['ultimo_pedido'] = $codigo;
                    $this->redirigir('gracias.php?c=' . urlencode($codigo));
                } catch (RuntimeException $ex) {
                    $this->flash('error', $ex->getMessage());
                    $this->redirigir('carrito.php');
                } catch (Throwable $ex) {
                    error_log('Error al crear pedido: ' . $ex->getMessage());
                    $this->flash('error', 'No pudimos registrar tu pedido. Inténtalo de nuevo en un momento.');
                    $this->redirigir('checkout.php');
                }
            }
        }

        $this->vista('tienda/checkout', [
            'titulo' => 'Finalizar pedido', 't' => $t, 'v' => $v, 'errores' => $errores, 'metodos' => $metodos,
            'descripciones' => [
                'contra_entrega' => 'Pagas en efectivo cuando recibes tu pedido.',
                'transferencia'  => 'Al confirmar verás los datos para hacer tu transferencia.',
                'whatsapp'       => 'Coordinamos el pago y la entrega contigo por WhatsApp.',
            ],
        ]);
    }

    /** Confirmación: solo la persona que hizo el pedido (o el dueño) puede verla. */
    public function gracias(): void
    {
        $pedido = Pedido::porCodigo((string) ($_GET['c'] ?? ''));
        $u = Auth::usuario();
        $permitido = $pedido && (
            ($_SESSION['ultimo_pedido'] ?? '') === $pedido['codigo']
            || ($u && ((int) $pedido['usuario_id'] === (int) $u['id'] || $u['rol'] === 'admin'))
        );
        if (!$permitido) {
            $this->redirigir('principal.php');
        }
        $wa = solo_digitos(aj('whatsapp'));
        $this->vista('tienda/gracias', [
            'titulo'    => 'Pedido recibido',
            'pedido'    => $pedido,
            'items'     => Pedido::items((int) $pedido['id']),
            'u'         => $u,
            'wa'        => $wa,
            'mensajeWa' => "Hola, acabo de hacer el pedido {$pedido['codigo']} por " . dinero($pedido['total']) . ". Mi nombre es {$pedido['nombre']}.",
        ]);
    }

    /** Historial y estado de cada compra del cliente. */
    public function misPedidos(): void
    {
        $u = Auth::usuario();
        $this->vista('tienda/mis_pedidos', ['titulo' => 'Mis pedidos', 'pedidos' => Pedido::delUsuario((int) $u['id'])]);
    }

    /** Detalle de un pedido del cliente (pedido_detalle.php?c=CÓDIGO): solo si es suyo. */
    public function detalle(): void
    {
        $u = Auth::usuario();
        $p = Pedido::delClientePorCodigo((string) ($_GET['c'] ?? ''), (int) $u['id']);
        if (!$p) {
            $this->flash('error', 'No encontramos ese pedido en tu cuenta.');
            $this->redirigir('mis_pedidos.php');
        }
        $origen = $p['recompra_de'] ? Pedido::porId((int) $p['recompra_de']) : null;
        $this->vista('tienda/pedido_detalle', [
            'titulo' => 'Pedido ' . $p['codigo'],
            'p' => $p,
            'items' => Pedido::items((int) $p['id']),
            'puedeCancelar' => Pedido::cancelablePorCliente($p),
            'origen' => ($origen && (int) $origen['usuario_id'] === (int) $u['id']) ? $origen : null,
            'wa' => solo_digitos(aj('whatsapp')),
        ]);
    }

    /** El cliente cancela su pedido (solo por POST). Las reglas se validan en el servidor. */
    public function cancelar(): void
    {
        $u = Auth::usuario();
        $p = $this->esPost() ? Pedido::delClientePorCodigo((string) ($_POST['codigo'] ?? ''), (int) $u['id']) : null;
        if (!$p) {
            $this->flash('error', 'No encontramos ese pedido en tu cuenta.');
            $this->redirigir('mis_pedidos.php');
        }
        try {
            Pedido::cancelarPorCliente((int) $p['id'], (int) $u['id']);
            Bitacora::registrar('cancelar', 'pedidos', "El cliente canceló su pedido {$p['codigo']} (" . ESTADOS_PEDIDO[$p['estado']] . ', ' . dinero($p['total'])
                . '). Las piezas volvieron al inventario.', $p['codigo']);
            $this->flash('ok', "Cancelamos tu pedido {$p['codigo']}.");
        } catch (RuntimeException $ex) {
            $this->flash('error', $ex->getMessage());
        } catch (Throwable $ex) {
            error_log('Cancelar pedido: ' . $ex->getMessage());
            $this->flash('error', 'No pudimos cancelar el pedido. Inténtalo de nuevo en un momento.');
        }
        $this->redirigir('pedido_detalle.php?c=' . urlencode($p['codigo']));
    }

    /**
     * "Volver a comprar" (solo por POST): pone en el carrito las prendas de un pedido anterior con
     * precios y stock actuales. NO crea un pedido: el cliente revisa el carrito y confirma.
     */
    public function volverAComprar(): void
    {
        $u = Auth::usuario();
        $p = $this->esPost() ? Pedido::delClientePorCodigo((string) ($_POST['codigo'] ?? ''), (int) $u['id']) : null;
        if (!$p) {
            $this->flash('error', 'No encontramos ese pedido en tu cuenta.');
            $this->redirigir('mis_pedidos.php');
        }
        $r = Carrito::agregarDePedido(Pedido::items((int) $p['id']));
        foreach ($r['avisos'] as $aviso) {
            $this->flash('info', $aviso);
        }
        if ($r['agregadas'] === 0) {
            $this->flash('error', 'Ninguna prenda de ese pedido está disponible por ahora.');
            $this->redirigir('pedido_detalle.php?c=' . urlencode($p['codigo']));
        }
        $_SESSION['recompra_de'] = (int) $p['id'];
        Bitacora::registrar('recompra', 'pedidos', "Volvió a comprar el pedido {$p['codigo']}: agregó {$r['agregadas']} "
            . ($r['agregadas'] === 1 ? 'prenda' : 'prendas') . ' al carrito' . ($r['avisos'] ? ' (' . count($r['avisos']) . ' con aviso de disponibilidad).' : '.'), $p['codigo']);
        $this->flash('ok', 'Agregamos al carrito las prendas de tu pedido ' . $p['codigo'] . ' con sus precios actuales. Revisa todo antes de confirmar.');
        $this->redirigir('carrito.php');
    }
}
