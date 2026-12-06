<?php
// US-02 · Cierre de sesión (solo por POST y con token CSRF).
require __DIR__ . '/../src/web.php';

if (es_post()) {
    comprobar_csrf();
    salir();
}
redirigir('login.php');
