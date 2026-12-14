<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

class PagoHttpException extends RuntimeException
{
    public int $httpStatus;

    public function __construct(string $message, int $httpStatus)
    {
        parent::__construct($message);
        $this->httpStatus = $httpStatus;
    }
}

function responderPago(int $estado, array $respuesta): void
{
    http_response_code($estado);
    echo json_encode($respuesta, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function leerDatosPago(): array
{
    try {
        $datos = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $error) {
        throw new PagoHttpException('El cuerpo de la solicitud no contiene JSON válido.', 400);
    }

    if (!is_array($datos)) {
        throw new PagoHttpException('Los datos del pago no son válidos.', 400);
    }

    return $datos;
}

function fechaValidaPago($valor): string
{
    if (!is_string($valor) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)) {
        throw new PagoHttpException('La fecha del pago no es válida.', 400);
    }
    $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $valor);
    if (!$fecha || $fecha->format('Y-m-d') !== $valor) {
        throw new PagoHttpException('La fecha del pago no es válida.', 400);
    }
    return $valor;
}

function fechaVencimientoCuota(string $fechaPrestamo, int $numeroCuota): string
{
    $fechaBase = new DateTimeImmutable($fechaPrestamo);
    $diaOriginal = (int)$fechaBase->format('d');
    $mesObjetivo = $fechaBase->modify('first day of this month')->modify("+{$numeroCuota} months");
    $diaVencimiento = min($diaOriginal, (int)$mesObjetivo->format('t'));

    return $mesObjetivo->setDate(
        (int)$mesObjetivo->format('Y'),
        (int)$mesObjetivo->format('m'),
        $diaVencimiento
    )->format('Y-m-d');
}

try {
    if (!isset($_SESSION['documento'], $_SESSION['rol'])) {
        responderPago(401, ['success' => false, 'message' => 'Inicia sesión para continuar.']);
    }

    require_once __DIR__ . '/../Config/conexion.php';
    $conexion = (new Conexion())->conectar();
    $rol = $_SESSION['rol'];
    $metodo = $_SERVER['REQUEST_METHOD'];

    if ($metodo === 'GET') {
        $sql = "SELECT pc.idPago, pc.numeroCuota, pc.valorCuota, pc.fechaPago,
                       p.idPrestamo, a.nombres, a.apellidos
                FROM pagos_cuotas pc
                INNER JOIN prestamos p ON pc.idPrestamo = p.idPrestamo
                INNER JOIN asociados a ON p.idAsociado = a.idAsociado";
        $parametros = [];
        if ($rol !== 'admin') {
            $sql .= ' WHERE a.documento = :documento';
            $parametros[':documento'] = (string)$_SESSION['documento'];
        }
        $sql .= ' ORDER BY pc.fechaPago DESC, pc.idPrestamo, pc.numeroCuota';
        $consulta = $conexion->prepare($sql);
        $consulta->execute($parametros);
        responderPago(200, ['success' => true, 'pagos' => $consulta->fetchAll(PDO::FETCH_ASSOC)]);
    }

    if ($metodo !== 'POST') {
        responderPago(405, ['success' => false, 'message' => 'Método HTTP no permitido.']);
    }

    $datos = leerDatosPago();
    $idPrestamo = filter_var($datos['idPrestamo'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $valor = $datos['valorCuota'] ?? null;
    $fechaPago = fechaValidaPago($datos['fechaPago'] ?? null);
    if ($idPrestamo === false) {
        throw new PagoHttpException('El código del préstamo no es válido.', 400);
    }
    if (!is_numeric($valor) || (float)$valor <= 0 || (float)$valor > 9999999999.99) {
        throw new PagoHttpException('El valor pagado debe ser mayor que cero.', 400);
    }
    if ($fechaPago > date('Y-m-d')) {
        throw new PagoHttpException('No se puede registrar un pago con fecha futura.', 400);
    }

    $conexion->beginTransaction();
    $consultaPrestamo = $conexion->prepare(
        "SELECT p.idPrestamo, p.idAsociado, p.estado, p.numeroCuotas, p.fechaPrestamo, a.documento
         FROM prestamos p
         INNER JOIN asociados a ON a.idAsociado = p.idAsociado
         WHERE p.idPrestamo = :id
         FOR UPDATE"
    );
    $consultaPrestamo->execute([':id' => $idPrestamo]);
    $prestamo = $consultaPrestamo->fetch(PDO::FETCH_ASSOC);
    if (!$prestamo) {
        throw new PagoHttpException('No se encontró el préstamo indicado.', 404);
    }
    if ($rol !== 'admin' && (string)$prestamo['documento'] !== (string)$_SESSION['documento']) {
        throw new PagoHttpException('No tienes permiso para registrar pagos de este préstamo.', 403);
    }
    if ($prestamo['estado'] !== 'Aprobado') {
        throw new PagoHttpException('Solo se pueden registrar cuotas de préstamos aprobados.', 409);
    }

    $consultaConteo = $conexion->prepare('SELECT COUNT(*) FROM pagos_cuotas WHERE idPrestamo = :id');
    $consultaConteo->execute([':id' => $idPrestamo]);
    $numeroCuota = (int)$consultaConteo->fetchColumn() + 1;
    if ($numeroCuota > (int)$prestamo['numeroCuotas']) {
        throw new PagoHttpException('Este préstamo ya tiene todas sus cuotas registradas.', 409);
    }

    $fechaVencimiento = fechaVencimientoCuota($prestamo['fechaPrestamo'], $numeroCuota);
    if ($fechaPago < $fechaVencimiento) {
        throw new PagoHttpException(
            "La cuota {$numeroCuota} se puede registrar desde el {$fechaVencimiento}.",
            400
        );
    }

    $insertar = $conexion->prepare(
        'INSERT INTO pagos_cuotas (numeroCuota, valorCuota, fechaPago, idPrestamo)
         VALUES (:numeroCuota, :valor, :fecha, :prestamo)'
    );
    $insertar->execute([
        ':numeroCuota' => $numeroCuota,
        ':valor' => round((float)$valor, 2),
        ':fecha' => $fechaPago,
        ':prestamo' => $idPrestamo,
    ]);
    $conexion->commit();
    responderPago(201, [
        'success' => true,
        'message' => "Cuota {$numeroCuota} registrada correctamente.",
        'numeroCuota' => $numeroCuota,
        'fechaVencimiento' => $fechaVencimiento,
    ]);
} catch (PagoHttpException $error) {
    if (isset($conexion) && $conexion instanceof PDO && $conexion->inTransaction()) {
        $conexion->rollBack();
    }
    responderPago($error->httpStatus, ['success' => false, 'message' => $error->getMessage()]);
} catch (PDOException $error) {
    if (isset($conexion) && $conexion instanceof PDO && $conexion->inTransaction()) {
        $conexion->rollBack();
    }
    error_log('gestionarPagos.php: ' . $error->getMessage());
    responderPago(500, ['success' => false, 'message' => 'No fue posible registrar el pago por un error de base de datos.']);
} catch (Throwable $error) {
    if (isset($conexion) && $conexion instanceof PDO && $conexion->inTransaction()) {
        $conexion->rollBack();
    }
    error_log('gestionarPagos.php: ' . $error->getMessage());
    responderPago(500, ['success' => false, 'message' => 'Ocurrió un error al procesar el pago.']);
}
