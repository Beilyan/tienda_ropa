<?php
/* =====================================================
   INICIO DE SESIÓN CON GOOGLE (OAuth 2.0 / OpenID Connect)
   Las credenciales se crean en Google Cloud Console (ver ESTRUCTURA.md).
   Se leen, en este orden:
     1) Variables de entorno: GOOGLE_CLIENT_ID, GOOGLE_CLIENT_SECRET,
        GOOGLE_REDIRECT_URI (opcional) y GOOGLE_CA_BUNDLE (opcional).
     2) config/local.php (privado, fuera de git), clave 'google':
        'google' => ['client_id' => '…', 'client_secret' => '…'],
   Mientras falten el client_id o el client_secret, el botón de Google no aparece.
   ===================================================== */

$local = is_file(RAIZ . '/config/local.php') ? require RAIZ . '/config/local.php' : [];
$g = is_array($local['google'] ?? null) ? $local['google'] : [];

return [
    'client_id'     => (string) (getenv('GOOGLE_CLIENT_ID') ?: ($g['client_id'] ?? '')),
    'client_secret' => (string) (getenv('GOOGLE_CLIENT_SECRET') ?: ($g['client_secret'] ?? '')),
    // Dirección de regreso registrada en Google. Vacía = se calcula sola: http://localhost/tienda_ropa/google_callback.php
    'redirect_uri'  => (string) (getenv('GOOGLE_REDIRECT_URI') ?: ($g['redirect_uri'] ?? '')),
    // Certificados raíz para HTTPS (solo si PHP no los encuentra; ver ESTRUCTURA.md)
    'ca_bundle'     => (string) (getenv('GOOGLE_CA_BUNDLE') ?: ($g['ca_bundle'] ?? '')),
    // Servicios de Google. Solo se cambian para pruebas automáticas.
    'endpoints' => ($g['endpoints'] ?? []) + [
        'auth'  => 'https://accounts.google.com/o/oauth2/v2/auth',
        'token' => 'https://oauth2.googleapis.com/token',
        'certs' => 'https://www.googleapis.com/oauth2/v3/certs',
    ],
    'emisores' => $g['emisores'] ?? ['https://accounts.google.com', 'accounts.google.com'],
];
