<?php
// Arranque de las páginas web: sesión, cabeceras de seguridad y utilidades.
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/vista.php';

// Si algo falla, el detalle va al registro de errores y no se muestra al usuario.
set_exception_handler(function (Throwable $e): void {
    error_log((string) $e);
    http_response_code(500);
    echo '<!doctype html><meta charset="utf-8"><title>Error</title>'
        . '<h1>Ha ocurrido un error</h1><p>Comprueba que MySQL está arrancado y vuelve a intentarlo.</p>';
});

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'");

iniciar_sesion();
