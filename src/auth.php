<?php
// Sesiones, roles, permisos y protección CSRF.
declare(strict_types=1);

// Qué roles pueden hacer cada cosa. Es el único sitio donde se define.
const PERMISOS = [
    'eventos.editar'    => ['administrador', 'produccion'],
    'equipos.ver'       => ['administrador', 'produccion'],
    'equipos.editar'    => ['administrador'],
    'incidencias.crear' => ['administrador', 'tecnico'],
    'lecturas.ver'      => ['administrador'],
];

function iniciar_sesion(): void
{
    ini_set('session.use_strict_mode', '1');
    session_name('stagelog');
    session_set_cookie_params([
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']),
    ]);
    session_start();
}

/** Usuario conectado, leído de la base de datos en cada petición. */
function usuario_actual(): ?array
{
    static $usuario = false;
    if ($usuario === false) {
        $usuario = null;
        if (isset($_SESSION['usuario_id'])) {
            // Si se da de baja a alguien, pierde el acceso en su siguiente clic.
            $usuario = consulta(
                'SELECT id, nombre, email, rol FROM usuarios WHERE id = ? AND activo = 1',
                [$_SESSION['usuario_id']]
            )->fetch() ?: null;
        }
    }
    return $usuario;
}

function entrar(string $email, string $clave): bool
{
    $fila = consulta(
        'SELECT id, password_hash FROM usuarios WHERE email = ? AND activo = 1',
        [mb_strtolower($email)]
    )->fetch();
    if (!$fila || !password_verify($clave, $fila['password_hash'])) {
        return false;
    }
    session_regenerate_id(true);   // evita la fijación de sesión
    $_SESSION = ['usuario_id' => $fila['id']];
    return true;
}

function salir(): void
{
    $_SESSION = [];
    $p = session_get_cookie_params();
    setcookie(session_name(), '', ['expires' => time() - 3600] + array_diff_key($p, ['lifetime' => 0]));
    session_destroy();
}

function puede(string $permiso): bool
{
    $usuario = usuario_actual();
    return $usuario !== null && in_array($usuario['rol'], PERMISOS[$permiso] ?? [], true);
}

function exigir_login(): array
{
    $usuario = usuario_actual();
    if ($usuario === null) {
        redirigir('login.php');
    }
    return $usuario;
}

function exigir_permiso(string $permiso): array
{
    $usuario = exigir_login();
    if (!puede($permiso)) {
        pagina_error(403, 'No tienes permiso', 'Tu rol no puede acceder a esta pantalla.');
    }
    return $usuario;
}

function token_csrf(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

/** Rechaza cualquier POST que no venga de un formulario de la propia aplicación. */
function comprobar_csrf(): void
{
    $enviado = $_POST['csrf'] ?? '';
    if (!is_string($enviado) || !hash_equals(token_csrf(), $enviado)) {
        pagina_error(403, 'Formulario caducado', 'Vuelve atrás, recarga la página e inténtalo de nuevo.');
    }
}

function es_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function redirigir(string $destino): never
{
    header('Location: ' . $destino, true, 303);
    exit;
}

function aviso(string $mensaje): void
{
    $_SESSION['aviso'] = $mensaje;
}
