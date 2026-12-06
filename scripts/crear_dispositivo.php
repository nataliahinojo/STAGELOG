<?php
// Da de alta un dispositivo y muestra su token UNA sola vez.  Uso:
//   php scripts/crear_dispositivo.php "Terminal 1"
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit('Solo se puede ejecutar desde la consola.');
}
require __DIR__ . '/../src/bootstrap.php';

$nombre = trim($argv[1] ?? '');
if ($nombre === '' || mb_strlen($nombre) > 80) {
    fwrite(STDERR, "Uso: php scripts/crear_dispositivo.php \"Nombre (máx. 80 caracteres)\"\n");
    exit(1);
}
$token = bin2hex(random_bytes(32));
consulta(
    'INSERT INTO dispositivos (nombre, token_hash) VALUES (?, ?)',
    [$nombre, hash('sha256', $token)]
);
echo "Dispositivo \"$nombre\" creado.\n";
echo "Token (cópialo ahora, no se puede recuperar):\n$token\n";
