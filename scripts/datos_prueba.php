<?php
// Carga datos de prueba INVENTADOS en una base de datos vacía.  Uso:
//   php scripts/datos_prueba.php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit('Solo se puede ejecutar desde la consola.');
}
require __DIR__ . '/../src/bootstrap.php';

if (consulta('SELECT COUNT(*) FROM eventos')->fetchColumn() > 0
    || consulta('SELECT COUNT(*) FROM equipos')->fetchColumn() > 0) {
    fwrite(STDERR, "La base de datos ya tiene eventos o equipos. No se ha cambiado nada.\n");
    exit(1);
}

const CLAVE_DEMO = 'stagelog-demo';
$hash = password_hash(CLAVE_DEMO, PASSWORD_DEFAULT);

db()->beginTransaction();

$usuarios = [];
foreach ([
    ['Ada Admin', 'admin@demo.test', 'administrador'],
    ['Pablo Producción', 'produccion@demo.test', 'produccion'],
    ['Teresa Técnica', 'tecnica@demo.test', 'tecnico'],
] as [$nombre, $email, $rol]) {
    consulta(
        'INSERT INTO usuarios (nombre, email, password_hash, rol) VALUES (?, ?, ?, ?)',
        [$nombre, $email, $hash, $rol]
    );
    $usuarios[$rol] = (int) db()->lastInsertId();
}

$tipo = consulta('SELECT nombre, id FROM tipos_equipo')->fetchAll(PDO::FETCH_KEY_PAIR);
$fallo = consulta('SELECT nombre, id FROM tipos_fallo')->fetchAll(PDO::FETCH_KEY_PAIR);

$equipos = [];
foreach ([
    'mic'  => ['Voz principal 01', 'Micrófono', '04A31B2C9D5E80', 'operativo'],
    'di'   => ['DI bajo', 'Caja de inyección (DI)', '04B7C21A6F4381', 'en_revision'],
    'sb'   => ['Stagebox A', 'Stagebox', '9F3C21D8', 'operativo'],
    'mon'  => ['Cuña batería', 'Monitor de escenario', '04C9D83E2A5B82', 'operativo'],
    'pa'   => ['PA izquierda', 'Altavoz PA', null, 'operativo'],
    'baja' => ['Cable XLR 14', 'Cableado', null, 'baja'],
] as $clave => [$nombre, $tipoNombre, $uid, $estado]) {
    consulta(
        'INSERT INTO equipos (nombre, tipo_equipo_id, nfc_uid, estado) VALUES (?, ?, ?, ?)',
        [$nombre, $tipo[$tipoNombre], $uid, $estado]
    );
    $equipos[$clave] = (int) db()->lastInsertId();
}

$eventos = [];
foreach ([
    'fest'  => ['Festival de ejemplo', 'Recinto ferial (ficticio)', date('Y-m-d', strtotime('-1 day')), 'en_curso'],
    'sala'  => ['Concierto acústico', 'Sala Demo', date('Y-m-d', strtotime('+12 days')), 'planificado'],
    'gala'  => ['Gala de otoño', 'Teatro Inventado', date('Y-m-d', strtotime('-20 days')), 'cerrado'],
] as $clave => [$nombre, $recinto, $fecha, $estado]) {
    consulta(
        'INSERT INTO eventos (nombre, recinto, fecha, estado, email_informe, creado_por, cerrado_en)
         VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$nombre, $recinto, $fecha, $estado, 'informes@demo.test', $usuarios['produccion'],
         $estado === 'cerrado' ? "$fecha 23:50:00" : null]
    );
    $eventos[$clave] = [(int) db()->lastInsertId(), $fecha];
}

foreach ([
    ['fest', 'sb',   'Desconexión',     'alta',    '17:05', 'Se pierde el enlace del stagebox durante la prueba. Se cambia el cable de red.'],
    ['fest', 'di',   'Zumbido',         'media',   '18:20', 'Zumbido al conectar el bajo. Mejora al activar la separación de masa.'],
    ['fest', 'mic',  'Sin señal',       'critica', '21:12', 'El micro de voz deja de sonar en el segundo tema. Se sustituye por el de reserva.'],
    ['fest', null,   'Realimentación',  'baja',    '21:40', 'Acople puntual en el escenario, sin identificar la fuente.'],
    ['gala', 'mon',  'Distorsión',      'media',   '20:30', 'La cuña distorsiona a volumen alto.'],
] as [$ev, $equipo, $tipoFallo, $gravedad, $hora, $texto]) {
    [$eventoId, $fecha] = $eventos[$ev];
    consulta(
        "INSERT INTO incidencias (evento_id, equipo_id, tipo_fallo_id, gravedad, descripcion,
                                  usuario_id, metodo_identificacion, origen, ocurrido_en, recibido_en)
         VALUES (?, ?, ?, ?, ?, ?, 'sesion_web', 'manual', ?, ?)",
        [$eventoId, $equipo ? $equipos[$equipo] : null, $fallo[$tipoFallo], $gravedad, $texto,
         $usuarios['tecnico'], "$fecha $hora:00", "$fecha $hora:40"]
    );
}

db()->commit();

echo "Datos de prueba cargados. Usuarios (contraseña: " . CLAVE_DEMO . "):\n";
echo "  admin@demo.test\n  produccion@demo.test\n  tecnica@demo.test\n";
echo "Son solo para desarrollo en local.\n";
