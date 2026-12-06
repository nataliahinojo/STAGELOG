<?php
// US-02 · Inicio de sesión.
require __DIR__ . '/../src/web.php';

if (usuario_actual()) {
    redirigir('eventos.php');
}

$datos = [];
$error = '';

if (es_post()) {
    comprobar_csrf();
    $datos = ['email' => campo($_POST, 'email')];
    $clave = is_string($_POST['clave'] ?? null) ? $_POST['clave'] : '';
    if (entrar($datos['email'], $clave)) {
        redirigir('eventos.php');
    }
    // Mensaje genérico: no revela si el correo está registrado.
    $error = 'Correo o contraseña incorrectos.';
}

cabecera('Iniciar sesión');
?>
<section class="tarjeta estrecha">
  <h1>Iniciar sesión</h1>
  <?php if ($error): ?><p class="aviso peligro" role="alert"><?= e($error) ?></p><?php endif; ?>
  <form method="post" data-validar>
    <input type="hidden" name="csrf" value="<?= e(token_csrf()) ?>">
    <?php
      entrada('email', 'Correo electrónico', $datos, [], 'email', 'required autocomplete="email"');
      entrada('clave', 'Contraseña', $datos, [], 'password', 'required autocomplete="current-password"');
    ?>
    <button class="boton">Entrar</button>
  </form>
  <p>¿No tienes cuenta? <a href="registro.php">Regístrate</a></p>
</section>
<?php pie(); ?>
