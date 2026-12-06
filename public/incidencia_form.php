<?php
// US-12 y US-14 · Registro manual de una incidencia.
require __DIR__ . '/../src/web.php';
$usuario = exigir_permiso('incidencias.crear');

$datos = [
    'evento_id'   => campo($_GET, 'evento'),
    'gravedad'    => 'media',
    'ocurrido_en' => date('Y-m-d\TH:i'),
];
$errores = [];

if (es_post()) {
    comprobar_csrf();
    [$datos, $errores] = validar_incidencia($_POST);
    if (!$errores) {
        // Autor, origen, método y hora de recepción los decide el servidor.
        consulta(
            "INSERT INTO incidencias
                (evento_id, equipo_id, tipo_fallo_id, gravedad, descripcion,
                 usuario_id, metodo_identificacion, origen, ocurrido_en)
             VALUES (?, ?, ?, ?, ?, ?, 'sesion_web', 'manual', ?)",
            [
                $datos['evento_id'], $datos['equipo_id'], $datos['tipo_fallo_id'],
                $datos['gravedad'], $datos['descripcion'] ?: null,
                $usuario['id'], str_replace('T', ' ', $datos['ocurrido_en']) . ':00',
            ]
        );
        aviso('Incidencia registrada.');
        redirigir('evento.php?id=' . $datos['evento_id']);
    }
}

$eventos = [];
foreach (consulta("SELECT id, nombre, fecha FROM eventos WHERE estado <> 'cerrado' ORDER BY fecha DESC") as $f) {
    $eventos[$f['id']] = $f['nombre'] . ' (' . fecha_es($f['fecha']) . ')';
}
$equipos = [];
foreach (consulta(
    "SELECT q.id, q.nombre, t.nombre AS tipo FROM equipos q
       JOIN tipos_equipo t ON t.id = q.tipo_equipo_id
      WHERE q.estado <> 'baja' ORDER BY t.nombre, q.nombre"
) as $f) {
    $equipos[$f['id']] = $f['tipo'] . ' · ' . $f['nombre'];
}
$fallos = consulta('SELECT id, nombre FROM tipos_fallo ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);

cabecera('Nueva incidencia');
?>
<section class="tarjeta centrada">
  <h1>Nueva incidencia</h1>
  <?php if (!$eventos): ?>
    <p class="vacio">No hay ningún evento abierto. Producción debe crear uno primero.</p>
  <?php else: ?>
  <form method="post" action="incidencia_form.php" data-validar>
    <input type="hidden" name="csrf" value="<?= e(token_csrf()) ?>">
    <?php
      selector('evento_id', 'Evento', $eventos, $datos, $errores, 'required');
      selector('equipo_id', 'Equipo', $equipos, $datos, $errores, '', 'Por aclarar (no sé cuál es)');
      selector('tipo_fallo_id', 'Tipo de fallo', $fallos, $datos, $errores, 'required');
      selector('gravedad', 'Gravedad', GRAVEDADES, $datos, $errores, 'required', null);
      entrada('ocurrido_en', 'Fecha y hora del suceso', $datos, $errores, 'datetime-local', 'required data-no-futuro');
      area_texto('descripcion', 'Descripción (opcional)', $datos, $errores, 1000);
    ?>
    <div class="acciones">
      <button class="boton">Guardar incidencia</button>
      <a class="boton secundario" href="eventos.php">Cancelar</a>
    </div>
  </form>
  <?php endif; ?>
</section>
<?php pie(); ?>
