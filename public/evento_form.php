<?php
// US-05 · Crear y editar eventos.
require __DIR__ . '/../src/web.php';
$usuario = exigir_permiso('eventos.editar');

$id = null;
$datos = ['estado' => 'planificado', 'fecha' => date('Y-m-d')];
$errores = [];

if (isset($_GET['id'])) {
    $id = id_valido(campo($_GET, 'id'));
    $datos = $id ? consulta('SELECT * FROM eventos WHERE id = ?', [$id])->fetch() : false;
    if (!$datos) {
        pagina_error(404, 'Evento no encontrado', 'El evento que buscas no existe.');
    }
}

if (es_post()) {
    comprobar_csrf();
    [$datos, $errores] = validar_evento($_POST);
    if (!$errores) {
        $valores = [
            $datos['nombre'], $datos['recinto'], $datos['fecha'], $datos['estado'],
            $datos['email_informe'] ?: null,
        ];
        // cerrado_en guarda cuándo se cerró; se vacía si el evento se reabre.
        if ($id === null) {
            consulta(
                'INSERT INTO eventos (nombre, recinto, fecha, estado, email_informe, creado_por, cerrado_en)
                 VALUES (?, ?, ?, ?, ?, ?, IF(? = \'cerrado\', NOW(), NULL))',
                [...$valores, $usuario['id'], $datos['estado']]
            );
            aviso('Evento creado.');
        } else {
            consulta(
                'UPDATE eventos SET nombre = ?, recinto = ?, fecha = ?, estado = ?, email_informe = ?,
                        cerrado_en = IF(? = \'cerrado\', COALESCE(cerrado_en, NOW()), NULL)
                  WHERE id = ?',
                [...$valores, $datos['estado'], $id]
            );
            aviso('Cambios guardados.');
        }
        redirigir('eventos.php');
    }
}

$titulo = $id === null ? 'Nuevo evento' : 'Editar evento';
cabecera($titulo);
?>
<section class="tarjeta centrada">
  <h1><?= $titulo ?></h1>
  <form method="post" data-validar>
    <input type="hidden" name="csrf" value="<?= e(token_csrf()) ?>">
    <?php
      entrada('nombre', 'Nombre del evento', $datos, $errores, 'text', 'required maxlength="150"');
      entrada('recinto', 'Recinto', $datos, $errores, 'text', 'required maxlength="150"');
      entrada('fecha', 'Fecha', $datos, $errores, 'date', 'required');
      selector('estado', 'Estado', ESTADOS_EVENTO, $datos, $errores, 'required');
      entrada('email_informe', 'Correo para el informe (opcional)', $datos, $errores, 'email', 'maxlength="150"');
    ?>
    <div class="acciones">
      <button class="boton">Guardar</button>
      <a class="boton secundario" href="eventos.php">Cancelar</a>
    </div>
  </form>
</section>
<?php pie(); ?>
