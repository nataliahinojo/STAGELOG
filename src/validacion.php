<?php
// Validación en servidor. Cada función devuelve [datos_limpios, errores].
declare(strict_types=1);

const ROLES = [
    'administrador' => 'Administrador',
    'produccion'    => 'Producción',
    'tecnico'       => 'Técnico',
];
const ESTADOS_EVENTO = [
    'planificado' => 'Planificado',
    'en_curso'    => 'En curso',
    'cerrado'     => 'Cerrado',
];
const ESTADOS_EQUIPO = [
    'operativo'   => 'Operativo',
    'en_revision' => 'En revisión',
    'baja'        => 'Baja',
];
const GRAVEDADES = [
    'baja'    => 'Baja',
    'media'   => 'Media',
    'alta'    => 'Alta',
    'critica' => 'Crítica',
];

/** Lee un campo como texto. Si llega un array (petición manipulada) devuelve ''. */
function campo(array $origen, string $nombre): string
{
    $valor = $origen[$nombre] ?? '';
    return is_string($valor) ? trim($valor) : '';
}

function id_valido(string $valor): ?int
{
    $id = filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $id === false ? null : $id;
}

function fecha_valida(string $valor): bool
{
    $f = DateTimeImmutable::createFromFormat('!Y-m-d', $valor);
    return $f !== false && $f->format('Y-m-d') === $valor;
}

function exigir_texto(array &$errores, string $clave, string $valor, string $etiqueta, int $maximo): void
{
    if ($valor === '') {
        $errores[$clave] = "$etiqueta es obligatorio.";
    } elseif (mb_strlen($valor) > $maximo) {
        $errores[$clave] = "$etiqueta no puede superar $maximo caracteres.";
    }
}

/** Quita separadores y pasa a mayúsculas: "04:a3:1b:2c" -> "04A31B2C". */
function normalizar_uid(string $uid): string
{
    return strtoupper((string) preg_replace('/[\s:\-]/', '', $uid));
}

/** Los UID de las etiquetas NFC tienen 4, 7 o 10 bytes (8, 14 o 20 cifras hexadecimales). */
function uid_valido(string $uid): bool
{
    return preg_match('/^(?:[0-9A-F]{8}|[0-9A-F]{14}|[0-9A-F]{20})$/D', $uid) === 1;
}

function validar_registro(array $entrada): array
{
    $datos = [
        'nombre' => campo($entrada, 'nombre'),
        'email'  => mb_strtolower(campo($entrada, 'email')),
    ];
    // La contraseña no se recorta: los espacios forman parte de ella.
    $clave  = is_string($entrada['clave'] ?? null) ? $entrada['clave'] : '';
    $clave2 = is_string($entrada['clave2'] ?? null) ? $entrada['clave2'] : '';
    $errores = [];

    exigir_texto($errores, 'nombre', $datos['nombre'], 'El nombre', 100);
    if (!filter_var($datos['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($datos['email']) > 150) {
        $errores['email'] = 'Escribe un correo válido.';
    }
    // bcrypt solo tiene en cuenta los primeros 72 bytes.
    if (mb_strlen($clave) < 8 || strlen($clave) > 72) {
        $errores['clave'] = 'La contraseña debe tener entre 8 y 72 caracteres.';
    }
    if ($clave !== $clave2) {
        $errores['clave2'] = 'Las contraseñas no coinciden.';
    }
    $datos['clave'] = $clave;
    return [$datos, $errores];
}

function validar_evento(array $entrada): array
{
    $datos = [
        'nombre'        => campo($entrada, 'nombre'),
        'recinto'       => campo($entrada, 'recinto'),
        'fecha'         => campo($entrada, 'fecha'),
        'estado'        => campo($entrada, 'estado'),
        'email_informe' => campo($entrada, 'email_informe'),
    ];
    $errores = [];

    exigir_texto($errores, 'nombre', $datos['nombre'], 'El nombre', 150);
    exigir_texto($errores, 'recinto', $datos['recinto'], 'El recinto', 150);
    if (!fecha_valida($datos['fecha'])) {
        $errores['fecha'] = 'Indica una fecha válida.';
    }
    if (!isset(ESTADOS_EVENTO[$datos['estado']])) {
        $errores['estado'] = 'Elige un estado.';
    }
    if ($datos['email_informe'] !== ''
        && (!filter_var($datos['email_informe'], FILTER_VALIDATE_EMAIL) || mb_strlen($datos['email_informe']) > 150)) {
        $errores['email_informe'] = 'Escribe un correo válido o deja el campo vacío.';
    }
    return [$datos, $errores];
}

function validar_equipo(array $entrada): array
{
    $datos = [
        'nombre'         => campo($entrada, 'nombre'),
        'tipo_equipo_id' => id_valido(campo($entrada, 'tipo_equipo_id')),
        'nfc_uid'        => normalizar_uid(campo($entrada, 'nfc_uid')),
        'estado'         => campo($entrada, 'estado'),
        'notas'          => campo($entrada, 'notas'),
    ];
    $errores = [];

    exigir_texto($errores, 'nombre', $datos['nombre'], 'El nombre', 100);
    if ($datos['tipo_equipo_id'] === null
        || !consulta('SELECT 1 FROM tipos_equipo WHERE id = ?', [$datos['tipo_equipo_id']])->fetchColumn()) {
        $errores['tipo_equipo_id'] = 'Elige un tipo de equipo.';
    }
    if ($datos['nfc_uid'] !== '' && !uid_valido($datos['nfc_uid'])) {
        $errores['nfc_uid'] = 'El UID debe tener 8, 14 o 20 caracteres hexadecimales (0-9, A-F).';
    }
    if (!isset(ESTADOS_EQUIPO[$datos['estado']])) {
        $errores['estado'] = 'Elige un estado.';
    }
    if (mb_strlen($datos['notas']) > 1000) {
        $errores['notas'] = 'Las notas no pueden superar 1000 caracteres.';
    }
    return [$datos, $errores];
}

function validar_incidencia(array $entrada): array
{
    $equipo = campo($entrada, 'equipo_id');
    $datos = [
        'evento_id'     => id_valido(campo($entrada, 'evento_id')),
        'equipo_id'     => $equipo === '' ? null : id_valido($equipo),
        'tipo_fallo_id' => id_valido(campo($entrada, 'tipo_fallo_id')),
        'gravedad'      => campo($entrada, 'gravedad'),
        'descripcion'   => campo($entrada, 'descripcion'),
        'ocurrido_en'   => campo($entrada, 'ocurrido_en'),
    ];
    $errores = [];

    $estado = $datos['evento_id'] === null ? false
        : consulta('SELECT estado FROM eventos WHERE id = ?', [$datos['evento_id']])->fetchColumn();
    if ($estado === false) {
        $errores['evento_id'] = 'Elige un evento.';
    } elseif ($estado === 'cerrado') {
        $errores['evento_id'] = 'El evento está cerrado y no admite incidencias.';
    }
    // Equipo vacío = "por aclarar". Si viene informado, debe existir y no estar de baja.
    if ($equipo !== '' && ($datos['equipo_id'] === null || !consulta(
        "SELECT 1 FROM equipos WHERE id = ? AND estado <> 'baja'",
        [$datos['equipo_id']]
    )->fetchColumn())) {
        $errores['equipo_id'] = 'El equipo elegido no está disponible.';
    }
    if ($datos['tipo_fallo_id'] === null
        || !consulta('SELECT 1 FROM tipos_fallo WHERE id = ?', [$datos['tipo_fallo_id']])->fetchColumn()) {
        $errores['tipo_fallo_id'] = 'Elige un tipo de fallo.';
    }
    if (!isset(GRAVEDADES[$datos['gravedad']])) {
        $errores['gravedad'] = 'Elige la gravedad.';
    }
    if (mb_strlen($datos['descripcion']) > 1000) {
        $errores['descripcion'] = 'La descripción no puede superar 1000 caracteres.';
    }

    $hora = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $datos['ocurrido_en']);
    if ($hora === false || $hora->format('Y-m-d\TH:i') !== $datos['ocurrido_en']) {
        $errores['ocurrido_en'] = 'Indica la fecha y hora del suceso.';
    } elseif ($hora > new DateTimeImmutable('+5 minutes')) {
        $errores['ocurrido_en'] = 'La hora del suceso no puede estar en el futuro.';
    }
    return [$datos, $errores];
}
