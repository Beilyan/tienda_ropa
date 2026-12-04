<?php
declare(strict_types=1);

/**
 * INICIO DE SESIÓN CON GOOGLE (OAuth 2.0 + OpenID Connect, flujo "authorization code").
 * Sin librerías externas: cURL para hablar con Google y OpenSSL para verificar la firma.
 *
 * Seguridad:
 *  · state  — valor aleatorio de un solo uso guardado en la sesión: evita CSRF en el regreso.
 *  · nonce  — se compara con el del id_token: evita reutilizar tokens.
 *  · PKCE   — code_verifier/code_challenge (S256): el código solo sirve para esta sesión.
 *  · id_token verificado: firma RS256 con las llaves públicas de Google, emisor, audiencia
 *    (nuestro client_id), vigencia y correo verificado.
 */
final class GoogleOAuth
{
    private const SESION = '_google_oauth';
    private const VIGENCIA_SOLICITUD = 600;   // 10 minutos para volver de Google
    private const TOLERANCIA_RELOJ = 120;     // segundos de diferencia aceptados

    public static function configurado(): bool
    {
        return Config::get('google.client_id') !== '' && Config::get('google.client_secret') !== '';
    }

    /** Dirección a la que Google regresa (debe estar registrada tal cual en Google Cloud). */
    public static function redirectUri(): string
    {
        $fija = (string) Config::get('google.redirect_uri');
        if ($fija !== '') {
            return $fija;
        }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
        return ($https ? 'https' : 'http') . '://' . $host . url('google_callback.php');
    }

    /** Prepara la solicitud y devuelve la URL de Google a la que se envía al usuario. */
    public static function urlAutorizacion(string $volver): string
    {
        $verificador = self::b64url(random_bytes(32));
        $_SESSION[self::SESION] = [
            'state' => bin2hex(random_bytes(16)),
            'nonce' => bin2hex(random_bytes(16)),
            'verificador' => $verificador,
            'volver' => $volver,
            'creado' => time(),
        ];
        $s = $_SESSION[self::SESION];
        return Config::get('google.endpoints.auth') . '?' . http_build_query([
            'client_id' => Config::get('google.client_id'),
            'redirect_uri' => self::redirectUri(),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $s['state'],
            'nonce' => $s['nonce'],
            'code_challenge' => self::b64url(hash('sha256', $verificador, true)),
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
            'access_type' => 'online',
        ]);
    }

    /**
     * Procesa el regreso de Google y devuelve los datos verificados del usuario:
     * ['sub', 'email', 'nombre', 'volver'].
     * @throws RuntimeException con un mensaje para el usuario (el detalle técnico va al log)
     */
    public static function completar(array $get): array
    {
        $s = $_SESSION[self::SESION] ?? null;
        unset($_SESSION[self::SESION]); // un solo uso

        if (!$s || !is_string($get['state'] ?? null) || !hash_equals($s['state'], $get['state'])) {
            throw new RuntimeException('La solicitud de inicio con Google no es válida o ya se usó. Inténtalo de nuevo.');
        }
        if (time() - (int) $s['creado'] > self::VIGENCIA_SOLICITUD) {
            throw new RuntimeException('Tardaste demasiado en volver de Google. Inténtalo de nuevo.');
        }
        if (isset($get['error'])) {
            throw new RuntimeException($get['error'] === 'access_denied'
                ? 'Cancelaste el inicio de sesión con Google.'
                : 'Google no pudo completar el inicio de sesión. Inténtalo de nuevo.');
        }
        $codigo = (string) ($get['code'] ?? '');
        if ($codigo === '' || strlen($codigo) > 2048) {
            throw new RuntimeException('Google no envió el código de acceso. Inténtalo de nuevo.');
        }

        // Cambia el código por los tokens (servidor a servidor, con el secreto y el verificador PKCE)
        $resp = self::peticion((string) Config::get('google.endpoints.token'), [
            'code' => $codigo,
            'client_id' => Config::get('google.client_id'),
            'client_secret' => Config::get('google.client_secret'),
            'redirect_uri' => self::redirectUri(),
            'grant_type' => 'authorization_code',
            'code_verifier' => $s['verificador'],
        ]);
        if (empty($resp['id_token']) || !is_string($resp['id_token'])) {
            self::falla('Respuesta sin id_token: ' . substr(json_encode($resp), 0, 300));
        }

        $c = self::verificarIdToken($resp['id_token'], $s['nonce']);
        if (($c['email_verified'] ?? false) !== true && ($c['email_verified'] ?? '') !== 'true') {
            throw new RuntimeException('Tu correo de Google no está verificado. Verifícalo en Google o crea tu cuenta con correo y contraseña.');
        }
        $email = mb_strtolower(trim((string) ($c['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            self::falla('id_token sin correo válido');
        }
        $nombre = trim((string) ($c['name'] ?? '')) ?: strstr($email, '@', true);

        return ['sub' => (string) $c['sub'], 'email' => $email, 'nombre' => mb_substr($nombre, 0, 120), 'volver' => (string) $s['volver']];
    }

    /* ---------- Verificación del id_token (JWT firmado RS256) ---------- */

    private static function verificarIdToken(string $jwt, string $nonce): array
    {
        $partes = explode('.', $jwt);
        if (count($partes) !== 3) {
            self::falla('id_token mal formado');
        }
        [$h64, $p64, $f64] = $partes;
        $cabecera = json_decode(self::b64urlDecodificar($h64), true);
        $c = json_decode(self::b64urlDecodificar($p64), true);
        if (!is_array($cabecera) || !is_array($c) || ($cabecera['alg'] ?? '') !== 'RS256' || empty($cabecera['kid'])) {
            self::falla('Cabecera del id_token no válida');
        }

        $llave = self::llavePublica((string) $cabecera['kid']);
        if (openssl_verify($h64 . '.' . $p64, self::b64urlDecodificar($f64), $llave, OPENSSL_ALGO_SHA256) !== 1) {
            self::falla('Firma del id_token no válida');
        }

        $ahora = time();
        $clientId = (string) Config::get('google.client_id');
        $aud = $c['aud'] ?? null;
        $audOk = is_array($aud) ? (in_array($clientId, $aud, true) && ($c['azp'] ?? '') === $clientId) : $aud === $clientId;
        if (!in_array($c['iss'] ?? '', (array) Config::get('google.emisores'), true)) self::falla('Emisor no válido');
        if (!$audOk) self::falla('El id_token es para otra aplicación');
        if ((int) ($c['exp'] ?? 0) < $ahora - self::TOLERANCIA_RELOJ) self::falla('id_token vencido');
        if ((int) ($c['iat'] ?? 0) > $ahora + self::TOLERANCIA_RELOJ) self::falla('id_token emitido en el futuro');
        if (!hash_equals($nonce, (string) ($c['nonce'] ?? ''))) self::falla('nonce no coincide');
        if (!is_string($c['sub'] ?? null) || $c['sub'] === '' || strlen($c['sub']) > 64) self::falla('sub no válido');
        return $c;
    }

    /** Llave pública de Google con ese "kid" (se guardan en caché una hora; si no aparece, se vuelven a pedir). */
    private static function llavePublica(string $kid): string
    {
        $cache = sys_get_temp_dir() . '/tienda_google_certs_' . md5((string) Config::get('google.endpoints.certs')) . '.json';
        for ($intento = 0; $intento < 2; $intento++) {
            $jwks = null;
            if ($intento === 0 && is_file($cache) && filemtime($cache) > time() - 3600) {
                $jwks = json_decode((string) file_get_contents($cache), true);
            }
            if (!is_array($jwks)) {
                $jwks = self::peticion((string) Config::get('google.endpoints.certs'));
                @file_put_contents($cache, json_encode($jwks), LOCK_EX);
            }
            foreach ($jwks['keys'] ?? [] as $k) {
                if (($k['kid'] ?? '') === $kid && ($k['kty'] ?? '') === 'RSA' && isset($k['n'], $k['e'])) {
                    return self::jwkAPem($k['n'], $k['e']);
                }
            }
        }
        self::falla('No se encontró la llave pública ' . $kid);
    }

    /** Convierte una llave RSA en formato JWK (n, e) a PEM para OpenSSL. */
    private static function jwkAPem(string $n, string $e): string
    {
        $entero = function (string $b): string {
            $b = ltrim($b, "\0");
            return self::der(0x02, (ord($b[0] ?? "\0") > 0x7f ? "\0" : '') . $b);
        };
        $rsa = self::der(0x30, $entero(self::b64urlDecodificar($n)) . $entero(self::b64urlDecodificar($e)));
        $algoritmo = hex2bin('300d06092a864886f70d0101010500'); // rsaEncryption
        $spki = self::der(0x30, $algoritmo . self::der(0x03, "\0" . $rsa));
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    private static function der(int $etiqueta, string $valor): string
    {
        $l = strlen($valor);
        $largo = $l < 0x80 ? chr($l) : (function () use ($l): string {
            $b = ltrim(pack('N', $l), "\0");
            return chr(0x80 | strlen($b)) . $b;
        })();
        return chr($etiqueta) . $largo . $valor;
    }

    /* ---------- Utilidades ---------- */

    /** GET (sin $post) o POST de formulario a Google; devuelve el JSON decodificado. */
    private static function peticion(string $url, ?array $post = null): array
    {
        if (!function_exists('curl_init')) {
            self::falla('La extensión cURL de PHP no está activa');
        }
        $ch = curl_init($url);
        $op = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ];
        if ($post !== null) {
            $op[CURLOPT_POST] = true;
            $op[CURLOPT_POSTFIELDS] = http_build_query($post);
        }
        if (Config::get('google.ca_bundle') !== '') {
            $op[CURLOPT_CAINFO] = Config::get('google.ca_bundle');
        }
        curl_setopt_array($ch, $op);
        $cuerpo = curl_exec($ch);
        $codigo = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($cuerpo === false) {
            self::falla('No se pudo conectar con Google: ' . $error);
        }
        $json = json_decode((string) $cuerpo, true);
        if ($codigo !== 200 || !is_array($json)) {
            self::falla("Google respondió $codigo: " . substr((string) $cuerpo, 0, 300));
        }
        return $json;
    }

    /** Anota el detalle técnico en el log de PHP y muestra al usuario un mensaje general. */
    private static function falla(string $detalle): never
    {
        error_log('[tienda] Google OAuth: ' . $detalle);
        throw new RuntimeException('No pudimos verificar tu cuenta de Google. Inténtalo de nuevo o entra con tu correo y contraseña.');
    }

    private static function b64url(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    private static function b64urlDecodificar(string $txt): string
    {
        return (string) base64_decode(strtr($txt, '-_', '+/') . str_repeat('=', (4 - strlen($txt) % 4) % 4), true);
    }
}
