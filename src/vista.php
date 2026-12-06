<?php
// Funciones para pintar HTML. Todo texto que venga de fuera pasa por e().
declare(strict_types=1);

function e(?string $texto): string
{
    return htmlspecialchars((string) $texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function fecha_es(string $fecha, bool $conHora = false): string
{
    return (new DateTimeImmutable($fecha))->format($conHora ? 'd/m/Y H:i' : 'd/m/Y');
}

function cabecera(string $titulo): void
{
    $u = usuario_actual();
    $actual = basename($_SERVER['SCRIPT_NAME']);
    $enlace = function (string $href, string $texto) use ($actual): void {
        $activo = $href === $actual ? ' aria-current="page"' : '';
        echo "<a href=\"$href\"$activo>$texto</a>";
    };
    ?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($titulo) ?> · StageLog</title>
  <link rel="stylesheet" href="assets/css/estilos.css">
  <script src="assets/js/validacion.js" defer></script>
</head>
<body>
<header class="barra">
  <a class="marca" href="index.php">Stage<span>Log</span></a>
  <?php if ($u): ?>
  <nav aria-label="Principal">
    <?php
      $enlace('eventos.php', 'Eventos');
      if (puede('incidencias.crear')) { $enlace('incidencia_form.php', 'Nueva incidencia'); }
      if (puede('equipos.ver')) { $enlace('equipos.php', 'Equipos'); }
      if (puede('lecturas.ver')) { $enlace('lecturas.php', 'Lecturas NFC'); }
    ?>
  </nav>
  <form class="sesion" method="post" action="logout.php">
    <input type="hidden" name="csrf" value="<?= e(token_csrf()) ?>">
    <span><?= e($u['nombre']) ?> · <?= e(ROLES[$u['rol']]) ?></span>
    <button class="boton secundario">Salir</button>
  </form>
  <?php endif; ?>
</header>
<main>
<?php
    if (isset($_SESSION['aviso'])) {
        echo '<p class="aviso" role="status">' . e($_SESSION['aviso']) . '</p>';
        unset($_SESSION['aviso']);
    }
}

function pie(): void
{
    echo "</main>\n</body>\n</html>\n";
}

function pagina_error(int $codigo, string $titulo, string $texto): never
{
    http_response_code($codigo);
    cabecera($titulo);
    echo '<h1>' . e($titulo) . '</h1><p>' . e($texto) . '</p><p><a href="index.php">Volver al inicio</a></p>';
    pie();
    exit;
}

/** Campo <input> con su etiqueta y su mensaje de error. */
function entrada(string $nombre, string $etiqueta, array $datos, array $errores, string $tipo = 'text', string $atributos = ''): void
{
    $valor = $tipo === 'password' ? '' : (string) ($datos[$nombre] ?? '');
    $error = $errores[$nombre] ?? '';
    ?>
  <div class="campo">
    <label for="<?= $nombre ?>"><?= e($etiqueta) ?></label>
    <input id="<?= $nombre ?>" name="<?= $nombre ?>" type="<?= $tipo ?>" value="<?= e($valor) ?>" <?= $atributos ?><?= $error ? ' aria-invalid="true"' : '' ?>>
    <p class="error" id="error-<?= $nombre ?>"><?= e($error) ?></p>
  </div>
<?php
}

/** Campo <select>. $opciones es un array valor => texto. */
function selector(string $nombre, string $etiqueta, array $opciones, array $datos, array $errores, string $atributos = '', ?string $vacio = 'Elige una opción'): void
{
    $valor = (string) ($datos[$nombre] ?? '');
    $error = $errores[$nombre] ?? '';
    ?>
  <div class="campo">
    <label for="<?= $nombre ?>"><?= e($etiqueta) ?></label>
    <select id="<?= $nombre ?>" name="<?= $nombre ?>" <?= $atributos ?><?= $error ? ' aria-invalid="true"' : '' ?>>
      <?php if ($vacio !== null): ?><option value=""><?= e($vacio) ?></option><?php endif; ?>
      <?php foreach ($opciones as $clave => $texto): ?>
      <option value="<?= e((string) $clave) ?>"<?= (string) $clave === $valor ? ' selected' : '' ?>><?= e($texto) ?></option>
      <?php endforeach; ?>
    </select>
    <p class="error" id="error-<?= $nombre ?>"><?= e($error) ?></p>
  </div>
<?php
}

function area_texto(string $nombre, string $etiqueta, array $datos, array $errores, int $maximo): void
{
    $error = $errores[$nombre] ?? '';
    ?>
  <div class="campo">
    <label for="<?= $nombre ?>"><?= e($etiqueta) ?></label>
    <textarea id="<?= $nombre ?>" name="<?= $nombre ?>" rows="4" maxlength="<?= $maximo ?>"<?= $error ? ' aria-invalid="true"' : '' ?>><?= e((string) ($datos[$nombre] ?? '')) ?></textarea>
    <p class="error" id="error-<?= $nombre ?>"><?= e($error) ?></p>
  </div>
<?php
}
