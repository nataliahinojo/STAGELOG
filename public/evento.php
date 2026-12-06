<?php
// US-13 y US-14 · Cronología de un evento con sus datos de auditoría.
require __DIR__ . '/../src/web.php';
exigir_login();

$id = id_valido(campo($_GET, 'id'));
$evento = $id ? consulta('SELECT * FROM eventos WHERE id = ?', [$id])->fetch() : false;
if (!$evento) {
    pagina_error(404, 'Evento no encontrado', 'El evento que buscas no existe.');
}

$incidencias = consulta(
    'SELECT i.*, q.nombre AS equipo, f.nombre AS fallo, u.nombre AS autor
       FROM incidencias i
       LEFT JOIN equipos q ON q.id = i.equipo_id
       JOIN tipos_fallo f ON f.id = i.tipo_fallo_id
       JOIN usuarios u ON u.id = i.usuario_id
      WHERE i.evento_id = ? AND i.anulada = 0
      ORDER BY i.ocurrido_en, i.id',
    [$id]
)->fetchAll();

$origenes = ['manual' => 'Formulario web'];
$metodos = ['sesion_web' => 'Sesión web', 'codigo_enlace' => 'Código de enlace', 'nfc' => 'NFC'];

cabecera($evento['nombre']);
?>
<div class="titulo">
  <h1><?= e($evento['nombre']) ?></h1>
  <?php if (puede('incidencias.crear') && $evento['estado'] !== 'cerrado'): ?>
    <a class="boton" href="incidencia_form.php?evento=<?= $evento['id'] ?>">Registrar incidencia</a>
  <?php endif; ?>
</div>
<p class="datos">
  <?= e($evento['recinto']) ?> · <?= fecha_es($evento['fecha']) ?> ·
  <span class="etiqueta <?= $evento['estado'] ?>"><?= ESTADOS_EVENTO[$evento['estado']] ?></span>
</p>

<h2>Cronología (<?= count($incidencias) ?>)</h2>
<?php if (!$incidencias): ?>
  <p class="vacio">Todavía no hay incidencias en este evento.</p>
<?php else: ?>
<ol class="cronologia">
  <?php foreach ($incidencias as $i): ?>
  <li class="tarjeta gravedad-<?= $i['gravedad'] ?>">
    <p class="linea">
      <time datetime="<?= e($i['ocurrido_en']) ?>"><?= fecha_es($i['ocurrido_en'], true) ?></time>
      <span class="etiqueta <?= $i['gravedad'] ?>"><?= GRAVEDADES[$i['gravedad']] ?></span>
    </p>
    <h3><?= e($i['fallo']) ?> · <?= e($i['equipo'] ?? 'Equipo por aclarar') ?></h3>
    <?php if ($i['descripcion']): ?><p><?= nl2br(e($i['descripcion'])) ?></p><?php endif; ?>
    <p class="auditoria">
      Registrada por <?= e($i['autor']) ?> ·
      <?= e($origenes[$i['origen']] ?? $i['origen']) ?> ·
      <?= e($metodos[$i['metodo_identificacion']]) ?> ·
      recibida <?= fecha_es($i['recibido_en'], true) ?>
    </p>
  </li>
  <?php endforeach; ?>
</ol>
<?php endif; ?>
<p><a href="eventos.php">← Volver a eventos</a></p>
<?php pie(); ?>
