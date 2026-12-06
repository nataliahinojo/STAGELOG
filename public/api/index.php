<?php
// US-18 y US-19 · API REST para dispositivos.
//   GET  api/ping       comprueba el token
//   POST api/lecturas   {"uid": "04A31B2C", "leido_en": "2026-12-01T18:30:00+01:00"}
declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';

function responder(int $codigo, array $cuerpo): never
{
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($cuerpo, JSON_UNESCAPED_UNICODE);
    exit;
}

function fallo(int $codigo, string $mensaje): never
{
    responder($codigo, ['ok' => false, 'error' => $mensaje]);
}

set_exception_handler(function (Throwable $e): void {
    error_log((string) $e);
    fallo(500, 'Error interno del servidor.');
});

/** Devuelve el dispositivo dueño del token o corta con un 401. */
function autenticar(): array
{
    $cabecera = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    // Según cómo esté configurado Apache, la cabecera solo aparece aquí.
    if ($cabecera === '' && function_exists('apache_request_headers')) {
        $cabeceras = array_change_key_case(apache_request_headers(), CASE_LOWER);
        $cabecera = $cabeceras['authorization'] ?? '';
    }
    if (!preg_match('/^Bearer\s+([a-f0-9]{64})$/i', trim($cabecera), $partes)) {
        header('WWW-Authenticate: Bearer');
        fallo(401, 'Falta el token o su formato no es válido.');
    }
    // En la base de datos solo está el SHA-256 del token.
    $dispositivo = consulta(
        'SELECT id, nombre FROM dispositivos WHERE token_hash = ? AND activo = 1',
        [hash('sha256', strtolower($partes[1]))]
    )->fetch();
    if (!$dispositivo) {
        header('WWW-Authenticate: Bearer error="invalid_token"');
        fallo(401, 'Token desconocido o revocado.');
    }
    consulta('UPDATE dispositivos SET ultima_conexion = NOW() WHERE id = ?', [$dispositivo['id']]);
    return $dispositivo;
}

/** Convierte una fecha ISO 8601 a la hora local; sin fecha usa la del servidor. */
function hora_lectura(mixed $valor): string
{
    if ($valor === null || $valor === '') {
        return date('Y-m-d H:i:s');
    }
    if (!is_string($valor)
        || !preg_match('/^(\d{4}-\d\d-\d\d)T([01]\d|2[0-3]):[0-5]\d:[0-5]\d(Z|[+\-](0\d|1[0-4]):?[0-5]\d)?$/D', $valor, $p)
        || !fecha_valida($p[1])) {
        fallo(422, 'leido_en debe tener el formato 2026-12-01T18:30:00+01:00.');
    }
    $fecha = new DateTimeImmutable($valor);
    return $fecha->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
}

// Ruta pedida, relativa a la carpeta api/.
$camino = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$base = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
$ruta = trim(substr($camino, strlen($base)), '/');
$ruta = trim((string) preg_replace('#^index\.php#', '', $ruta), '/');
$metodo = $_SERVER['REQUEST_METHOD'];

$rutas = ['ping' => 'GET', 'lecturas' => 'POST'];
if (!isset($rutas[$ruta])) {
    fallo(404, 'Ruta no encontrada.');
}
if ($metodo !== $rutas[$ruta]) {
    header('Allow: ' . $rutas[$ruta]);
    fallo(405, 'Método no permitido.');
}

$dispositivo = autenticar();

if ($ruta === 'ping') {
    responder(200, ['ok' => true, 'dispositivo' => $dispositivo['nombre'], 'hora_servidor' => date('c')]);
}

// POST lecturas
$cuerpo = (string) file_get_contents('php://input', false, null, 0, 4097);
if (strlen($cuerpo) > 4096) {
    fallo(413, 'El cuerpo de la petición es demasiado grande.');
}
$json = json_decode($cuerpo, true);
if (!is_array($json)) {
    fallo(400, 'El cuerpo debe ser un objeto JSON.');
}
$uid = is_string($json['uid'] ?? null) ? normalizar_uid($json['uid']) : '';
if (!uid_valido($uid)) {
    fallo(422, 'uid debe tener 8, 14 o 20 caracteres hexadecimales.');
}
$leido = hora_lectura($json['leido_en'] ?? null);

$equipo = consulta(
    'SELECT q.id, q.nombre, t.nombre AS tipo, q.estado
       FROM equipos q JOIN tipos_equipo t ON t.id = q.tipo_equipo_id
      WHERE q.nfc_uid = ?',
    [$uid]
)->fetch() ?: null;

// Se guarda la lectura aunque el UID no corresponda a ningún equipo.
consulta(
    'INSERT INTO lecturas_nfc (dispositivo_id, uid, equipo_id, leido_en) VALUES (?, ?, ?, ?)',
    [$dispositivo['id'], $uid, $equipo['id'] ?? null, $leido]
);

responder(201, [
    'ok'         => true,
    'lectura_id' => (int) db()->lastInsertId(),
    'uid'        => $uid,
    'equipo'     => $equipo,
]);
