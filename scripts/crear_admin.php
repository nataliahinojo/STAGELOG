<?php
// Crea el primer administrador.  Uso:
//   php scripts/crear_admin.php "Nombre Apellidos" correo@ejemplo.com
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit('Solo se puede ejecutar desde la consola.');
}
require __DIR__ . '/../src/bootstrap.php';

if ($argc !== 3) {
    fwrite(STDERR, "Uso: php scripts/crear_admin.php \"Nombre\" correo@ejemplo.com\n");
    exit(1);
}
fwrite(STDOUT, 'Contraseña (mínimo 8 caracteres, se verá al escribirla): ');
$clave = rtrim((string) fgets(STDIN), "\r\n");

[$datos, $errores] = validar_registro([
    'nombre' => $argv[1], 'email' => $argv[2], 'clave' => $clave, 'clave2' => $clave,
]);
if ($errores) {
    fwrite(STDERR, implode("\n", $errores) . "\n");
    exit(1);
}
try {
    consulta(
        "INSERT INTO usuarios (nombre, email, password_hash, rol) VALUES (?, ?, ?, 'administrador')",
        [$datos['nombre'], $datos['email'], password_hash($datos['clave'], PASSWORD_DEFAULT)]
    );
} catch (PDOException $e) {
    if (!es_duplicado($e)) {
        throw $e;
    }
    fwrite(STDERR, "Ya existe un usuario con ese correo.\n");
    exit(1);
}
echo "Administrador creado.\n";
