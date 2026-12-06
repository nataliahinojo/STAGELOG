<?php
// US-09 · Listado de equipos. No hay borrado: se usa el estado "Baja".
require __DIR__ . '/../src/web.php';
exigir_permiso('equipos.ver');

$equipos = consulta(
    'SELECT q.id, q.nombre, q.nfc_uid, q.estado, t.nombre AS tipo
       FROM equipos q JOIN tipos_equipo t ON t.id = q.tipo_equipo_id
      ORDER BY t.nombre, q.nombre'
)->fetchAll();

cabecera('Equipos');
?>
<div class="titulo">
  <h1>Equipos</h1>
  <?php if (puede('equipos.editar')): ?><a class="boton" href="equipo_form.php">Nuevo equipo</a><?php endif; ?>
</div>
<?php if (!$equipos): ?>
  <p class="vacio">Todavía no hay equipos registrados.</p>
<?php else: ?>
<table>
  <thead><tr><th>Nombre</th><th>Tipo</th><th>UID NFC</th><th>Estado</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($equipos as $q): ?>
    <tr>
      <td data-titulo="Nombre"><?= e($q['nombre']) ?></td>
      <td data-titulo="Tipo"><?= e($q['tipo']) ?></td>
      <td data-titulo="UID NFC"><code><?= e($q['nfc_uid'] ?? '—') ?></code></td>
      <td data-titulo="Estado"><span class="etiqueta <?= $q['estado'] ?>"><?= ESTADOS_EQUIPO[$q['estado']] ?></span></td>
      <td><?php if (puede('equipos.editar')): ?><a href="equipo_form.php?id=<?= $q['id'] ?>">Editar</a><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
<?php pie(); ?>
