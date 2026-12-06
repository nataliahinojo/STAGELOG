<?php
// Arranque común de la web, la API y los scripts de consola.
declare(strict_types=1);

function config(): array
{
    static $config = null;
    if ($config === null) {
        $propia = __DIR__ . '/../config/config.php';
        $config = require (is_file($propia) ? $propia : __DIR__ . '/../config/config.example.php');
    }
    return $config;
}

date_default_timezone_set(config()['zona_horaria']);

require __DIR__ . '/db.php';
require __DIR__ . '/validacion.php';
