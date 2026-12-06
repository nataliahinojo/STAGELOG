<?php
// Conexión a MySQL con PDO. Todas las consultas con datos externos
// se hacen con consultas preparadas.
declare(strict_types=1);

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = config();
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $c['db_host'],
            $c['db_puerto'],
            $c['db_nombre']
        );
        $pdo = new PDO($dsn, $c['db_usuario'], $c['db_clave'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        // MySQL usa la misma hora que PHP, para que CURRENT_TIMESTAMP cuadre.
        $pdo->exec("SET time_zone = '" . date('P') . "'");
    }
    return $pdo;
}

/** Ejecuta una consulta preparada y devuelve la sentencia. */
function consulta(string $sql, array $parametros = []): PDOStatement
{
    $sentencia = db()->prepare($sql);
    $sentencia->execute($parametros);
    return $sentencia;
}

/** Indica si el error es una clave única repetida (código 1062 de MySQL). */
function es_duplicado(PDOException $e): bool
{
    return ($e->errorInfo[1] ?? 0) === 1062;
}
