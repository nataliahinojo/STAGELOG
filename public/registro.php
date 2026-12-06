<?php
// US-01 · Registro. Las cuentas nuevas entran siempre como técnico.
require __DIR__ . '/../src/web.php';

if (usuario_actual()) {
    redirigir('eventos.php');
}

$datos = [];
$errores = [];

if (es_post()) {
    comprobar_csrf();
    [$datos, $errores] = validar_registro($_POST);
    if (!$errores) {
        try {
            // El rol no se lee del formulario: lo pone el valor por defecto de la tabla.
            consulta(
                'INSERT INTO usuarios (nombre, email, password_hash) VALUES (?, ?, ?)',
                [$datos['nombre'], $datos['email'], password_hash($datos['clave'], PASSWORD_DEFAULT)]
            );
            aviso('Cuenta creada. Ya puedes iniciar sesión.');
            redirigir('login.php');
        } catch (PDOException $ex) {
            if (!es_duplicado($ex)) {
                throw $ex;
            }
            $errores['email'] = 'Ya existe una cuenta con ese correo.';
        }
    }
}

cabecera('Crear cuenta');
?>
<section class="tarjeta estrecha">
  <h1>Crear cuenta</h1>
  <form method="post" data-validar>
    <input type="hidden" name="csrf" value="<?= e(token_csrf()) ?>">
    <?php
      entrada('nombre', 'Nombre y apellidos', $datos, $errores, 'text', 'required maxlength="100" autocomplete="name"');
      entrada('email', 'Correo electrónico', $datos, $errores, 'email', 'required maxlength="150" autocomplete="email"');
      entrada('clave', 'Contraseña (mínimo 8 caracteres)', $datos, $errores, 'password', 'required minlength="8" maxlength="72" autocomplete="new-password"');
      entrada('clave2', 'Repite la contraseña', $datos, $errores, 'password', 'required data-igual-que="clave" autocomplete="new-password"');
    ?>
    <button class="boton">Crear cuenta</button>
  </form>
  <p>¿Ya tienes cuenta? <a href="login.php">Inicia sesión</a></p>
</section>
<?php pie(); ?>
