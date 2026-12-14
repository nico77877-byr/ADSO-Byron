<?php
/*
 * Utilidades comunes de todos los endpoints JSON de Modelos/.
 * Uso típico:
 *
 *   require_once __DIR__ . '/../Config/api.php';
 *   ejecutarEndpoint(function () {
 *       $metodo = iniciarEndpoint(['GET', 'POST']);
 *       $sesion = exigirSesion();
 *       ...
 *       responderJson(200, ['success' => true, ...]);
 *   });
 */

require_once __DIR__ . '/conexion.php';

class ErrorHttp extends RuntimeException
{
    public int $estado;

    public function __construct(string $mensaje, int $estado = 400)
    {
        parent::__construct($mensaje);
        $this->estado = $estado;
    }
}

function responderJson(int $estado, array $datos): void
{
    if (!headers_sent()) {
        http_response_code($estado);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function iniciarSesionSegura(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => !empty($_SERVER['HTTPS']),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/** Fija el tipo JSON, abre la sesión y valida el método HTTP. Devuelve el método. */
function iniciarEndpoint(array $metodosPermitidos): string
{
    header('Content-Type: application/json; charset=utf-8');
    iniciarSesionSegura();

    $metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($metodo, $metodosPermitidos, true)) {
        header('Allow: ' . implode(', ', $metodosPermitidos));
        throw new ErrorHttp('Método HTTP no permitido.', 405);
    }
    return $metodo;
}

/** El rol queda siempre como 'admin' o 'asociado' (acepta 'administrador'). */
function normalizarRol($rol): string
{
    $rol = mb_strtolower(trim((string)$rol), 'UTF-8');
    return in_array($rol, ['admin', 'administrador'], true) ? 'admin' : 'asociado';
}

function destruirSesion(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $parametros = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 42000,
            'path'     => $parametros['path'],
            'domain'   => $parametros['domain'],
            'secure'   => $parametros['secure'],
            'httponly' => $parametros['httponly'],
            'samesite' => $parametros['samesite'] ?? 'Lax',
        ]);
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

/**
 * Exige una sesión válida y devuelve ['documento', 'rol', 'nombre', 'idAsociado'].
 * Si el asociado ya no existe en la BD, cierra la sesión y responde 401.
 */
function exigirSesion(): array
{
    if (!isset($_SESSION['documento'], $_SESSION['rol'])) {
        throw new ErrorHttp('Inicia sesión para continuar.', 401);
    }

    if (!isset($_SESSION['idAsociado'])) {
        $consulta = Conexion::compartida()->prepare(
            'SELECT idAsociado, nombres, apellidos FROM asociados WHERE documento = :documento LIMIT 1'
        );
        $consulta->execute([':documento' => (string)$_SESSION['documento']]);
        $asociado = $consulta->fetch();

        if (!$asociado) {
            destruirSesion();
            throw new ErrorHttp('Tu sesión ya no es válida. Inicia sesión nuevamente.', 401);
        }

        $_SESSION['idAsociado'] = (int)$asociado['idAsociado'];
        $_SESSION['nombre'] = $_SESSION['nombre']
            ?? trim($asociado['nombres'] . ' ' . $asociado['apellidos']);
    }

    return [
        'documento'  => (string)$_SESSION['documento'],
        'rol'        => normalizarRol($_SESSION['rol']),
        'nombre'     => (string)($_SESSION['nombre'] ?? ''),
        'idAsociado' => (int)$_SESSION['idAsociado'],
    ];
}

function exigirAdmin(): array
{
    $sesion = exigirSesion();
    if ($sesion['rol'] !== 'admin') {
        throw new ErrorHttp('No tienes permisos para realizar esta acción.', 403);
    }
    return $sesion;
}

/** Lee y decodifica el cuerpo JSON de la petición. */
function leerJson(): array
{
    try {
        $datos = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $error) {
        throw new ErrorHttp('El cuerpo de la solicitud no contiene JSON válido.', 400);
    }

    if (!is_array($datos)) {
        throw new ErrorHttp('Los datos enviados no son válidos.', 400);
    }
    return $datos;
}

/** Valida una fecha Y-m-d real. Con $opcional, vacío devuelve null. */
function validarFecha($valor, string $descripcion, bool $opcional = false): ?string
{
    if ($opcional && ($valor === null || $valor === '')) {
        return null;
    }
    if (!is_string($valor) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)) {
        throw new ErrorHttp("La fecha {$descripcion} no es válida.", 400);
    }

    $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $valor);
    if (!$fecha || $fecha->format('Y-m-d') !== $valor) {
        throw new ErrorHttp("La fecha {$descripcion} no es válida.", 400);
    }
    return $valor;
}

/** Valida un identificador entero positivo. */
function validarId($valor, string $descripcion): int
{
    $id = is_bool($valor)
        ? false
        : filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    if ($id === false) {
        throw new ErrorHttp("El {$descripcion} no es válido.", 400);
    }
    return $id;
}

/** Fecha de hoy (Y-m-d) en la zona horaria del club. */
function hoy(): string
{
    return (new DateTimeImmutable('today', new DateTimeZone('America/Bogota')))->format('Y-m-d');
}

/**
 * Ejecuta la lógica del endpoint y convierte cualquier error en JSON:
 * revierte transacciones abiertas y devuelve el código HTTP adecuado.
 */
function ejecutarEndpoint(callable $accion): void
{
    $origen = basename($_SERVER['SCRIPT_NAME'] ?? 'api');

    try {
        $accion();
    } catch (ErrorHttp $error) {
        Conexion::revertirTransaccionAbierta();
        responderJson($error->estado, ['success' => false, 'message' => $error->getMessage()]);
    } catch (PDOException $error) {
        Conexion::revertirTransaccionAbierta();
        error_log("{$origen}: " . $error->getMessage());

        if ($error->getCode() === '23000') {
            responderJson(409, [
                'success' => false,
                'message' => 'La operación no es posible: el dato ya existe o está relacionado con otros registros.',
            ]);
        }
        responderJson(500, [
            'success' => false,
            'message' => 'No fue posible completar la operación por un error de base de datos.',
        ]);
    } catch (Throwable $error) {
        Conexion::revertirTransaccionAbierta();
        error_log("{$origen}: " . $error->getMessage());
        responderJson(500, ['success' => false, 'message' => 'Ocurrió un error inesperado en el servidor.']);
    }
}
