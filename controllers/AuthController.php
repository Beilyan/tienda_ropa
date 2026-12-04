<?php
declare(strict_types=1);

/** ACCESO DE CLIENTES: iniciar sesión, crear cuenta y cerrar sesión. */
final class AuthController extends Controller
{
    public function login(): void
    {
        $volver = Auth::destinoSeguro($_GET['volver'] ?? $_POST['volver'] ?? '');
        if (Auth::usuario()) {
            $this->redirigir($this->destinoTrasEntrar(Auth::usuario(), $volver));
        }

        $error = '';
        $email = '';
        if ($this->esPost()) {
            $email = mb_strtolower($this->texto($_POST, 'email'));
            if (Auth::bloqueado()) {
                $error = 'Demasiados intentos. Espera unos minutos e inténtalo de nuevo.';
                Bitacora::registrar('acceso_bloqueado', 'sesion', 'Inicio de sesión bloqueado temporalmente por demasiados intentos fallidos.', null, null, $email);
            } else {
                $u = Usuario::credenciales($email);
                // password_verify también se ejecuta si el usuario no existe, para no revelar qué correos están registrados
                $hash = $u['password_hash'] ?? password_hash('relleno', PASSWORD_DEFAULT);
                if ($u && password_verify((string) ($_POST['clave'] ?? ''), $hash)) {
                    Auth::iniciar((int) $u['id']);
                    Bitacora::registrar('inicio_sesion', 'sesion', 'Inició sesión con correo y contraseña' . ($u['rol'] === 'admin' ? ' (dueño).' : '.'), $u['id'], $u);
                    $this->redirigir($this->destinoTrasEntrar($u, $volver));
                }
                Bitacora::registrar('acceso_fallido', 'sesion',
                    $u ? 'Contraseña incorrecta al iniciar sesión.' : 'Intento de inicio de sesión con un correo no registrado.',
                    $u['id'] ?? null, $u, $email);
                Auth::intentoFallido();
                $error = 'El correo o la contraseña no coinciden.';
            }
        }

        $this->vista('auth/login', [
            'titulo' => 'Iniciar sesión', 'etiqueta' => 'BIENVENIDO DE NUEVO', 'linea1' => 'Viste como', 'linea2' => 'quieres sentirte.',
            'texto' => 'Guarda tus favoritos y consulta el estado de tus pedidos.',
            'volver' => $volver, 'error' => $error, 'email' => $email, 'mensajes' => Sesion::leerFlashes(), 'google' => GoogleOAuth::configurado(),
        ], 'auth');
    }

    /** Una sola entrada para todos: el dueño llega a su panel, el cliente a la tienda. */
    private function destinoTrasEntrar(array $u, string $volver): string
    {
        if (($u['rol'] ?? '') === 'admin' && !str_starts_with($volver, 'admin/')) {
            return 'admin/index.php';
        }
        return $volver;
    }

    /** Dirección antigua del acceso al panel: ahora se entra por el inicio de sesión de siempre. */
    public function entradaDueno(): void
    {
        $this->redirigir('login.php?volver=admin/index.php');
    }

    /* ---------- Inicio de sesión con Google ---------- */

    /** Paso 1: envía al usuario a Google (google_login.php). */
    public function google(): void
    {
        $volver = Auth::destinoSeguro($_GET['volver'] ?? '');
        if (Auth::usuario()) {
            $this->redirigir($this->destinoTrasEntrar(Auth::usuario(), $volver));
        }
        if (!GoogleOAuth::configurado()) {
            $this->flash('error', 'El inicio de sesión con Google no está disponible por ahora.');
            $this->redirigir('login.php');
        }
        header('Location: ' . GoogleOAuth::urlAutorizacion($volver));
        exit;
    }

    /**
     * Paso 2: Google regresa aquí (google_callback.php). Si la cuenta ya está vinculada entra
     * directo; si existe una cuenta con el mismo correo la vincula (no se duplica); si no, crea un cliente.
     */
    public function googleRetorno(): void
    {
        try {
            $g = GoogleOAuth::completar($_GET);
        } catch (RuntimeException $ex) {
            Bitacora::registrar('acceso_fallido', 'sesion', 'Inicio con Google no completado: ' . $ex->getMessage(), null, null);
            $this->flash('error', $ex->getMessage());
            $this->redirigir('login.php');
        }

        $u = Usuario::porGoogle($g['sub']);
        if (!$u) {
            $existente = Usuario::credenciales($g['email']);
            if ($existente) {
                $vinculado = Usuario::publico((int) $existente['id'])['google_id'] ?? null;
                if ($vinculado !== null && $vinculado !== $g['sub']) {
                    Bitacora::registrar('acceso_fallido', 'sesion', 'Inicio con Google rechazado: la cuenta ya está vinculada a otra cuenta de Google.', $existente['id'], $existente);
                    $this->flash('error', 'Esa cuenta ya está vinculada a otra cuenta de Google. Entra con tu correo y contraseña.');
                    $this->redirigir('login.php');
                }
                Usuario::vincularGoogle((int) $existente['id'], $g['sub']);
                Bitacora::registrar('modificar', 'cuenta', 'Vinculó su cuenta de Google al iniciar sesión.', $existente['id'], $existente);
                $u = $existente;
            } else {
                $id = Usuario::crearConGoogle($g['nombre'], $g['email'], $g['sub']);
                $u = ['id' => $id, 'nombre' => $g['nombre'], 'email' => $g['email'], 'rol' => 'cliente'];
                Bitacora::registrar('registro', 'cuenta', 'Creó su cuenta de cliente con Google.', $id, $u);
                $this->flash('ok', '¡Bienvenido! Creamos tu cuenta con tu correo de Google.');
            }
        }

        Auth::iniciar((int) $u['id']);
        Bitacora::registrar('inicio_sesion', 'sesion', 'Inició sesión con Google' . ($u['rol'] === 'admin' ? ' (dueño).' : '.'), $u['id'], $u);
        $this->redirigir($this->destinoTrasEntrar($u, Auth::destinoSeguro($g['volver'])));
    }

    public function registro(): void
    {
        $volver = Auth::destinoSeguro($_GET['volver'] ?? $_POST['volver'] ?? '');
        if (Auth::usuario()) {
            $this->redirigir($volver);
        }

        $v = ['nombre' => '', 'email' => '', 'telefono' => ''];
        $errores = [];
        if ($this->esPost()) {
            foreach ($v as $k => $_) {
                $v[$k] = $this->texto($_POST, $k);
            }
            $v['email'] = mb_strtolower($v['email']);
            $clave = (string) ($_POST['clave'] ?? '');
            if (mb_strlen($v['nombre']) < 3) $errores['nombre'] = 'Escribe tu nombre.';
            if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $errores['email'] = 'Escribe un correo válido.';
            elseif (Usuario::emailEnUso($v['email'])) $errores['email'] = 'Ya existe una cuenta con ese correo. Inicia sesión.';
            if ($v['telefono'] !== '' && strlen(solo_digitos($v['telefono'])) < 8) $errores['telefono'] = 'Revisa tu teléfono.';
            if (mb_strlen($clave) < 8) $errores['clave'] = 'La contraseña debe tener al menos 8 caracteres.';
            if ($clave !== (string) ($_POST['clave2'] ?? '')) $errores['clave2'] = 'Las contraseñas no coinciden.';

            if (!$errores) {
                $id = Usuario::crear($v['nombre'], $v['email'], $clave, $v['telefono'] !== '' ? $v['telefono'] : null);
                Auth::iniciar($id);
                Bitacora::registrar('registro', 'cuenta', 'Creó su cuenta de cliente con correo y contraseña.', $id, ['id' => $id, 'nombre' => $v['nombre'], 'email' => $v['email']]);
                $this->flash('ok', '¡Cuenta creada! Ya puedes guardar favoritos y comprar más rápido.');
                $this->redirigir($volver);
            }
        }

        $this->vista('auth/registro', [
            'titulo' => 'Crear cuenta', 'etiqueta' => 'ÚNETE', 'linea1' => 'Tu estilo,', 'linea2' => 'tu cuenta.',
            'texto' => 'Guarda tus prendas favoritas, repite compras y sigue tus pedidos.',
            'volver' => $volver, 'v' => $v, 'errores' => $errores, 'google' => GoogleOAuth::configurado(),
        ], 'auth');
    }

    /** Cierra la sesión (solo por POST con token, para que nadie pueda cerrarla desde otro sitio). */
    public function logout(): void
    {
        if ($this->esPost()) {
            if ($u = Auth::usuario()) {
                Bitacora::registrar('cierre_sesion', 'sesion', 'Cerró sesión' . ($u['rol'] === 'admin' ? ' (dueño).' : '.'), $u['id'], $u);
            }
            Auth::cerrar();
            session_start(); // nueva sesión limpia para mostrar el mensaje
            $this->flash('info', 'Cerraste sesión. ¡Hasta pronto!');
        }
        $this->redirigir('principal.php');
    }
}
