<?php
// US-09 · Crear y editar equipos con su UID de etiqueta NFC.
require __DIR__ . '/../src/web.php';
exigir_permiso('equipos.editar');

$id = null;
// Se puede llegar desde "Lecturas NFC" con el UID ya rellenado.
$datos = ['estado' => 'operativo', 'nfc_uid' => normalizar_uid(campo($_GET, 'uid'))];
$errores = [];

if (isset($_GET['id'])) {
    $id = id_valido(campo($_GET, 'id'));
    $datos = $id ? consulta('SELECT * FROM equipos WHERE id = ?', [$id])->fetch() : false;
    if (!$datos) {
        pagina_error(404, 'Equipo no encontrado', 'El equipo que buscas no existe.');
    }
}

if (es_post()) {
    comprobar_csrf();
    [$datos, $errores] = validar_equipo($_POST);
    if (!$errores) {
        $valores = [
            $datos['nombre'], $datos['tipo_equipo_id'], $datos['nfc_uid'] ?: null,
            $datos['estado'], $datos['notas'] ?: null,
        ];
        try {
            if ($id === null) {
                consulta(
                    'INSERT INTO equipos (nombre, tipo_equipo_id, nfc_uid, estado, notas) VALUES (?, ?, ?, ?, ?)',
                    $valores
                );
                aviso('Equipo creado.');
            } else {
                consulta(
                    'UPDATE equipos SET nombre = ?, tipo_equipo_id = ?, nfc_uid = ?, estado = ?, notas = ? WHERE id = ?',
                    [...$valores, $id]
                );
                aviso('Cambios guardados.');
            }
            redirigir('equipos.php');
        } catch (PDOException $ex) {
            if (!es_duplicado($ex)) {
                throw $ex;
            }
            $errores['nfc_uid'] = 'Esa etiqueta NFC ya está asignada a otro equipo.';
        }
    }
}

$tipos = consulta('SELECT id, nombre FROM tipos_equipo ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
$titulo = $id === null ? 'Nuevo equipo' : 'Editar equipo';
cabecera($titulo);
?>
<section class="tarjeta centrada">
  <h1><?= $titulo ?></h1>
  <form method="post" data-validar>
    <input type="hidden" name="csrf" value="<?= e(token_csrf()) ?>">
    <?php
      entrada('nombre', 'Nombre', $datos, $errores, 'text', 'required maxlength="100"');
      selector('tipo_equipo_id', 'Tipo', $tipos, $datos, $errores, 'required');
      entrada('nfc_uid', 'UID de la etiqueta NFC (opcional)', $datos, $errores, 'text', 'maxlength="29" data-uid placeholder="04A31B2C9D5E80"');
      selector('estado', 'Estado', ESTADOS_EQUIPO, $datos, $errores, 'required', null);
      area_texto('notas', 'Notas (opcional)', $datos, $errores, 1000);
    ?>
    <div class="acciones">
      <button class="boton">Guardar</button>
      <a class="boton secundario" href="equipos.php">Cancelar</a>
    </div>
  </form>
</section>
<?php pie(); ?>
