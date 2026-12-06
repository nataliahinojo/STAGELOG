<?php
// Prueba automática del flujo completo contra la aplicación en marcha.
// Necesita una base de datos RECIÉN CREADA con los datos de prueba, porque añade registros.
//   php tests/prueba_flujo.php http://localhost/stagelog/public
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit('Solo se puede ejecutar desde la consola.');
}
require __DIR__ . '/../src/bootstrap.php';

$base = rtrim($argv[1] ?? 'http://localhost/stagelog/public', '/');
$total = 0;
$fallos = 0;

function comprobar(string $nombre, bool $correcto): void
{
    global $total, $fallos;
    $total++;
    $fallos += $correcto ? 0 : 1;
    echo ($correcto ? '  OK    ' : '  FALLA ') . $nombre . "\n";
}

/** Navegador mínimo con su propio almacén de cookies. */
final class Cliente
{
    private CurlHandle $curl;

    public function __construct(private string $base)
    {
        $this->curl = curl_init();
        curl_setopt_array($this->curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => '']);
    }

    /** @return array{0:int,1:string} código HTTP y cuerpo */
    public function pedir(string $ruta, array|string|null $envio = null, array $cabeceras = []): array
    {
        curl_setopt($this->curl, CURLOPT_URL, "{$this->base}/$ruta");
        curl_setopt($this->curl, CURLOPT_HTTPHEADER, $cabeceras);
        if ($envio === null) {
            curl_setopt($this->curl, CURLOPT_HTTPGET, true);
        } else {
            curl_setopt($this->curl, CURLOPT_POST, true);
            curl_setopt($this->curl, CURLOPT_POSTFIELDS, is_array($envio) ? http_build_query($envio) : $envio);
        }
        $cuerpo = (string) curl_exec($this->curl);
        return [(int) curl_getinfo($this->curl, CURLINFO_RESPONSE_CODE), $cuerpo];
    }

    /** Pide un formulario, copia su token CSRF y lo envía. */
    public function enviar(string $ruta, array $datos, string $formulario = ''): array
    {
        [, $html] = $this->pedir($formulario ?: $ruta);
        preg_match('/name="csrf" value="([a-f0-9]+)"/', $html, $m);
        return $this->pedir($ruta, ['csrf' => $m[1] ?? ''] + $datos);
    }

    public function entrar(string $email, string $clave = 'stagelog-demo'): int
    {
        return $this->enviar('login.php', ['email' => $email, 'clave' => $clave])[0];
    }
}

$anonimo = new Cliente($base);
$sufijo = bin2hex(random_bytes(3));

echo "Registro y sesión (US-01, US-02)\n";
comprobar('Sin sesión, eventos redirige al login', $anonimo->pedir('eventos.php')[0] === 303);
$nuevo = ['nombre' => 'Persona de Prueba', 'email' => "nueva-$sufijo@demo.test",
          'clave' => 'clave-segura-1', 'clave2' => 'clave-segura-1', 'rol' => 'administrador'];
comprobar('Registro correcto', $anonimo->enviar('registro.php', $nuevo)[0] === 303);
$fila = consulta('SELECT rol, password_hash FROM usuarios WHERE email = ?', [$nuevo['email']])->fetch();
comprobar('La cuenta nueva es técnico aunque se envíe otro rol', $fila['rol'] === 'tecnico');
comprobar('La contraseña se guarda como hash', password_verify('clave-segura-1', $fila['password_hash']));
comprobar('Correo repetido rechazado', str_contains($anonimo->enviar('registro.php', $nuevo)[1], 'Ya existe una cuenta'));
comprobar('Contraseña corta rechazada', str_contains(
    $anonimo->enviar('registro.php', ['clave' => 'corta', 'clave2' => 'corta'] + $nuevo)[1], 'entre 8 y 72'));
comprobar('Contraseña errónea no entra', str_contains(
    $anonimo->enviar('login.php', ['email' => $nuevo['email'], 'clave' => 'mala'])[1], 'incorrectos'));
comprobar('POST sin token CSRF rechazado', $anonimo->pedir('login.php', ['email' => 'a@b.es', 'clave' => 'x'])[0] === 403);

$admin = new Cliente($base);
$produccion = new Cliente($base);
$tecnico = new Cliente($base);
comprobar('Entran los tres roles', $admin->entrar('admin@demo.test') === 303
    && $produccion->entrar('produccion@demo.test') === 303 && $tecnico->entrar('tecnica@demo.test') === 303);

echo "Roles (US-03)\n";
comprobar('Técnico no puede crear eventos', $tecnico->pedir('evento_form.php')[0] === 403);
comprobar('Técnico no puede ver equipos', $tecnico->pedir('equipos.php')[0] === 403);
comprobar('Producción ve equipos pero no los crea', $produccion->pedir('equipos.php')[0] === 200
    && $produccion->pedir('equipo_form.php')[0] === 403);
comprobar('Producción no registra incidencias', $produccion->pedir('incidencia_form.php')[0] === 403);
comprobar('Solo el administrador ve las lecturas', $admin->pedir('lecturas.php')[0] === 200
    && $produccion->pedir('lecturas.php')[0] === 403);

echo "Eventos (US-05, US-06)\n";
$evento = ['nombre' => "Evento $sufijo", 'recinto' => 'Sala <b>Prueba</b>', 'fecha' => date('Y-m-d'),
           'estado' => 'en_curso', 'email_informe' => ''];
comprobar('Crear evento', $produccion->enviar('evento_form.php', $evento)[0] === 303);
$eventoId = (int) consulta('SELECT id FROM eventos WHERE nombre = ?', [$evento['nombre']])->fetchColumn();
comprobar('Fecha imposible rechazada', str_contains(
    $produccion->enviar('evento_form.php', ['fecha' => '2026-02-30'] + $evento)[1], 'fecha válida'));
comprobar('Editar evento', $produccion->enviar("evento_form.php?id=$eventoId",
    ['nombre' => "Evento $sufijo editado"] + $evento)[0] === 303);
$html = $produccion->pedir('eventos.php?recinto=Prueba')[1];
comprobar('Filtro por recinto', str_contains($html, "$sufijo editado") && !str_contains($html, 'Festival de ejemplo'));
comprobar('El HTML escrito por un usuario se muestra como texto', str_contains($html, '&lt;b&gt;Prueba'));
comprobar('Filtro por estado', !str_contains($produccion->pedir('eventos.php?estado=cerrado')[1], $sufijo));
[$codigo, $html] = $produccion->pedir('eventos.php?recinto=' . urlencode("' OR '1'='1"));
comprobar('Intento de inyección SQL sin efecto', $codigo === 200 && str_contains($html, 'No hay eventos'));
comprobar('Evento inexistente devuelve 404', $produccion->pedir('evento.php?id=999999')[0] === 404);

echo "Equipos (US-09)\n";
$uid = strtoupper(bin2hex(random_bytes(7)));
$equipo = ['nombre' => "Micro $sufijo", 'tipo_equipo_id' => '1', 'nfc_uid' => implode(':', str_split($uid, 2)),
           'estado' => 'operativo', 'notas' => ''];
comprobar('Crear equipo', $admin->enviar('equipo_form.php', $equipo)[0] === 303);
$filaEquipo = consulta('SELECT id, nfc_uid FROM equipos WHERE nombre = ?', [$equipo['nombre']])->fetch();
comprobar('El UID se guarda normalizado', $filaEquipo['nfc_uid'] === $uid);
comprobar('UID repetido rechazado', str_contains(
    $admin->enviar('equipo_form.php', ['nombre' => 'Otro'] + $equipo)[1], 'ya está asignada'));
comprobar('UID no hexadecimal rechazado', str_contains(
    $admin->enviar('equipo_form.php', ['nfc_uid' => 'ZZZZZZZZ'] + $equipo)[1], 'hexadecimales'));
comprobar('Dos equipos sin etiqueta permitidos',
    $admin->enviar('equipo_form.php', ['nombre' => "A $sufijo", 'nfc_uid' => ''] + $equipo)[0] === 303
    && $admin->enviar('equipo_form.php', ['nombre' => "B $sufijo", 'nfc_uid' => ''] + $equipo)[0] === 303);

echo "Incidencias (US-12, US-13, US-14)\n";
$incidencia = ['evento_id' => (string) $eventoId, 'equipo_id' => (string) $filaEquipo['id'], 'tipo_fallo_id' => '1',
               'gravedad' => 'alta', 'descripcion' => "<script>alert(1)</script> $sufijo",
               'ocurrido_en' => date('Y-m-d\TH:i', time() - 600), 'usuario_id' => '1', 'origen' => 'esp32'];
comprobar('Registrar incidencia', $tecnico->enviar('incidencia_form.php', $incidencia)[0] === 303);
$guardada = consulta(
    'SELECT i.*, u.email FROM incidencias i JOIN usuarios u ON u.id = i.usuario_id WHERE evento_id = ?', [$eventoId])->fetch();
comprobar('Autor y origen los fija el servidor', $guardada['email'] === 'tecnica@demo.test'
    && $guardada['origen'] === 'manual' && $guardada['metodo_identificacion'] === 'sesion_web');
comprobar('Guarda hora del suceso y de recepción', $guardada['recibido_en'] > $guardada['ocurrido_en']);
comprobar('Equipo "por aclarar" permitido',
    $tecnico->enviar('incidencia_form.php', ['equipo_id' => '', 'descripcion' => '',
        'ocurrido_en' => date('Y-m-d\TH:i', time() - 1200)] + $incidencia)[0] === 303);
$html = $tecnico->pedir("evento.php?id=$eventoId")[1];
$primera = strpos($html, 'Equipo por aclarar');   // ocurrió antes
$segunda = strpos($html, "Micro $sufijo");
comprobar('Cronología ordenada por hora del suceso',
    $primera !== false && $segunda !== false && $primera < $segunda);
comprobar('Un script en la descripción no se ejecuta',
    str_contains($html, '&lt;script&gt;') && !str_contains($html, '<script>alert'));
comprobar('Hora futura rechazada', str_contains($tecnico->enviar('incidencia_form.php',
    ['ocurrido_en' => date('Y-m-d\TH:i', time() + 7200)] + $incidencia)[1], 'en el futuro'));
$cerrado = (string) consulta("SELECT id FROM eventos WHERE estado = 'cerrado' LIMIT 1")->fetchColumn();
comprobar('Evento cerrado no admite incidencias', str_contains(
    $tecnico->enviar('incidencia_form.php', ['evento_id' => $cerrado] + $incidencia)[1], 'está cerrado'));
$deBaja = (string) consulta("SELECT id FROM equipos WHERE estado = 'baja' LIMIT 1")->fetchColumn();
comprobar('Equipo de baja no se puede elegir', str_contains(
    $tecnico->enviar('incidencia_form.php', ['equipo_id' => $deBaja] + $incidencia)[1], 'no está disponible'));

echo "API (US-18, US-19)\n";
$token = bin2hex(random_bytes(32));
consulta('INSERT INTO dispositivos (nombre, token_hash) VALUES (?, ?)', ["Prueba $sufijo", hash('sha256', $token)]);
$auth = ["Authorization: Bearer $token", 'Content-Type: application/json'];
$api = new Cliente($base);
comprobar('Sin token: 401', $api->pedir('api/ping')[0] === 401);
comprobar('Token falso: 401', $api->pedir('api/ping', null, ['Authorization: Bearer ' . str_repeat('0', 64)])[0] === 401);
comprobar('Token válido: 200', $api->pedir('api/ping', null, $auth)[0] === 200);
[$codigo, $json] = $api->pedir('api/lecturas',
    json_encode(['uid' => $uid, 'leido_en' => '2026-12-01T18:30:00+0000']), $auth);
comprobar('Lectura conocida: 201 con el equipo', $codigo === 201
    && (json_decode($json, true)['equipo']['nombre'] ?? '') === "Micro $sufijo");
comprobar('La hora se convierte a la zona local',
    consulta('SELECT leido_en FROM lecturas_nfc ORDER BY id DESC LIMIT 1')->fetchColumn() === '2026-12-01 19:30:00');
[$codigo, $json] = $api->pedir('api/lecturas', json_encode(['uid' => 'DEADBEEF']), $auth);
comprobar('UID desconocido: 201 con equipo null', $codigo === 201 && json_decode($json, true)['equipo'] === null);
comprobar('UID no válido: 422', $api->pedir('api/lecturas', '{"uid":"hola"}', $auth)[0] === 422);
comprobar('Fecha imposible: 422', $api->pedir('api/lecturas',
    '{"uid":"DEADBEEF","leido_en":"2026-02-30T10:00:00Z"}', $auth)[0] === 422);
comprobar('JSON roto: 400', $api->pedir('api/lecturas', '{uid', $auth)[0] === 400);
comprobar('Método incorrecto: 405', $api->pedir('api/lecturas', null, $auth)[0] === 405);
comprobar('Ruta inexistente: 404', $api->pedir('api/otra', null, $auth)[0] === 404);
consulta('UPDATE dispositivos SET activo = 0 WHERE token_hash = ?', [hash('sha256', $token)]);
comprobar('Token revocado: 401', $api->pedir('api/ping', null, $auth)[0] === 401);

echo "Cierre de sesión y baja\n";
consulta('UPDATE usuarios SET activo = 0 WHERE email = ?', [$nuevo['email']]);
comprobar('Un usuario de baja no puede entrar', str_contains($anonimo->enviar('login.php',
    ['email' => $nuevo['email'], 'clave' => 'clave-segura-1'])[1], 'incorrectos'));
$tecnico->enviar('logout.php', [], 'eventos.php');
comprobar('Tras salir ya no hay acceso', $tecnico->pedir('eventos.php')[0] === 303);

echo "\n$total comprobaciones, $fallos fallos.\n";
exit($fallos ? 1 : 0);
