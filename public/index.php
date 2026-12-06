<?php
require __DIR__ . '/../src/web.php';
redirigir(usuario_actual() ? 'eventos.php' : 'login.php');
