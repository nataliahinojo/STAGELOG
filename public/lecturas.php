<?php
// US-19 · Últimas lecturas recibidas de los dispositivos (para comprobar la prueba).
require __DIR__ . '/../src/web.php';
exigir_permiso('lecturas.ver');

$lecturas = consulta(
    'SELECT l.uid, l.leido_en, l.recibido_en, d.nombre AS dispositivo, q.nombre AS equipo
       FROM lecturas_nfc l
       JOIN dispositivos d ON d.id = l.dispositivo_id
       LEFT JOIN equipos q ON q.id = l.equipo_id
      ORDER BY l.id DESC LIMIT 50'
)->fetchAll();

cabecera('Lecturas NFC');
?>
<div class="titulo">
  <h1>Lecturas NFC</h1>
  <a class="boton secundario" href="lecturas.php">Actualizar</a>
</div>
<p class="datos">Últimas 50 lecturas enviadas a la API.</p>
<?php if (!$lecturas): ?>
  <p class="vacio">Todavía no se ha recibido ninguna lectura.</p>
<?php else: ?>
<table>
  <thead><tr><th>Leída</th><th>Recibida</th><th>Dispositivo</th><th>UID</th><th>Equipo</th></tr></thead>
  <tbody>
  <?php foreach ($lecturas as $l): ?>
    <tr>
      <td data-titulo="Leída"><?= fecha_es($l['leido_en'], true) ?></td>
      <td data-titulo="Recibida"><?= fecha_es($l['recibido_en'], true) ?></td>
      <td data-titulo="Dispositivo"><?= e($l['dispositivo']) ?></td>
      <td data-titulo="UID"><code><?= e($l['uid']) ?></code></td>
      <td data-titulo="Equipo">
        <?php if ($l['equipo']): ?><?= e($l['equipo']) ?>
        <?php else: ?>Desconocido · <a href="equipo_form.php?uid=<?= e($l['uid']) ?>">Dar de alta</a>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
<?php pie(); ?>
