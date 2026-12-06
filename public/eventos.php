<?php
// US-06 · Listado de eventos con filtros por fecha, estado y recinto.
require __DIR__ . '/../src/web.php';
exigir_login();

$filtros = [
    'desde'   => campo($_GET, 'desde'),
    'hasta'   => campo($_GET, 'hasta'),
    'estado'  => campo($_GET, 'estado'),
    'recinto' => campo($_GET, 'recinto'),
];

// Las condiciones son texto fijo; los valores viajan siempre como parámetros.
$condiciones = [];
$parametros = [];
if (fecha_valida($filtros['desde'])) {
    $condiciones[] = 'e.fecha >= ?';
    $parametros[] = $filtros['desde'];
}
if (fecha_valida($filtros['hasta'])) {
    $condiciones[] = 'e.fecha <= ?';
    $parametros[] = $filtros['hasta'];
}
if (isset(ESTADOS_EVENTO[$filtros['estado']])) {
    $condiciones[] = 'e.estado = ?';
    $parametros[] = $filtros['estado'];
}
if ($filtros['recinto'] !== '') {
    $condiciones[] = 'e.recinto LIKE ?';
    $parametros[] = '%' . addcslashes($filtros['recinto'], '%_\\') . '%';
}

$sql = 'SELECT e.id, e.nombre, e.recinto, e.fecha, e.estado, COUNT(i.id) AS incidencias
          FROM eventos e
          LEFT JOIN incidencias i ON i.evento_id = e.id AND i.anulada = 0'
     . ($condiciones ? ' WHERE ' . implode(' AND ', $condiciones) : '')
     . ' GROUP BY e.id, e.nombre, e.recinto, e.fecha, e.estado
         ORDER BY e.fecha DESC, e.id DESC';
$eventos = consulta($sql, $parametros)->fetchAll();

cabecera('Eventos');
?>
<div class="titulo">
  <h1>Eventos</h1>
  <?php if (puede('eventos.editar')): ?><a class="boton" href="evento_form.php">Nuevo evento</a><?php endif; ?>
</div>

<form class="tarjeta filtros" method="get">
  <?php
    entrada('desde', 'Desde', $filtros, [], 'date');
    entrada('hasta', 'Hasta', $filtros, [], 'date');
    selector('estado', 'Estado', ESTADOS_EVENTO, $filtros, [], '', 'Todos');
    entrada('recinto', 'Recinto', $filtros, [], 'text', 'maxlength="150"');
  ?>
  <div class="acciones">
    <button class="boton">Filtrar</button>
    <a class="boton secundario" href="eventos.php">Limpiar</a>
  </div>
</form>

<?php if (!$eventos): ?>
  <p class="vacio">No hay eventos que coincidan.</p>
<?php else: ?>
<table>
  <thead><tr><th>Fecha</th><th>Evento</th><th>Recinto</th><th>Estado</th><th>Incidencias</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($eventos as $ev): ?>
    <tr>
      <td data-titulo="Fecha"><?= fecha_es($ev['fecha']) ?></td>
      <td data-titulo="Evento"><a href="evento.php?id=<?= $ev['id'] ?>"><?= e($ev['nombre']) ?></a></td>
      <td data-titulo="Recinto"><?= e($ev['recinto']) ?></td>
      <td data-titulo="Estado"><span class="etiqueta <?= $ev['estado'] ?>"><?= ESTADOS_EVENTO[$ev['estado']] ?></span></td>
      <td data-titulo="Incidencias"><?= $ev['incidencias'] ?></td>
      <td><?php if (puede('eventos.editar')): ?><a href="evento_form.php?id=<?= $ev['id'] ?>">Editar</a><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
<?php pie(); ?>
