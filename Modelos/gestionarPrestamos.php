<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

class PrestamoHttpException extends RuntimeException
{
    public int $httpStatus;

    public function __construct(string $message, int $httpStatus)
    {
        parent::__construct($message);
        $this->httpStatus = $httpStatus;
    }
}

function responderPrestamo(int $estado, array $respuesta): void
{
    http_response_code($estado);
    echo json_encode($respuesta, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function leerDatosPrestamo(): array
{
    try {
        $datos = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $error) {
        throw new PrestamoHttpException('El cuerpo de la solicitud no contiene JSON válido.', 400);
    }

    if (!is_array($datos)) {
        throw new PrestamoHttpException('Los datos del préstamo no son válidos.', 400);
    }

    return $datos;
}

function validarIdPrestamo($valor, string $campo): int
{
    $id = filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) {
        throw new PrestamoHttpException("El {$campo} no es válido.", 400);
    }
    return $id;
}

function validarFechaPrestamo($valor): string
{
    if (!is_string($valor) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)) {
        throw new PrestamoHttpException('La fecha del préstamo no es válida.', 400);
    }
    $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $valor);
    if (!$fecha || $fecha->format('Y-m-d') !== $valor) {
        throw new PrestamoHttpException('La fecha del préstamo no es válida.', 400);
    }
    return $valor;
}

function validarDatosPrestamo(array $datos): array
{
    $valor = $datos['valorPrestamo'] ?? null;
    $tasa = $datos['tasaInteres'] ?? null;
    $cuotas = filter_var($datos['numeroCuotas'] ?? null, FILTER_VALIDATE_INT);

    if (!is_numeric($valor) || (float)$valor < 100000 || (float)$valor > 80000000) {
        throw new PrestamoHttpException('El préstamo debe ser de al menos $100.000 y no superar $80.000.000.', 400);
    }
    if (!is_numeric($tasa) || (float)$tasa < 0 || (float)$tasa > 999.99) {
        throw new PrestamoHttpException('Ingresa una tasa de interés válida entre 0 y 999,99%.', 400);
    }
    if ($cuotas === false || $cuotas < 1 || $cuotas > 360) {
        throw new PrestamoHttpException('El número de cuotas debe estar entre 1 y 360.', 400);
    }

    return [
        'valorPrestamo' => round((float)$valor, 2),
        'tasaInteres' => round((float)$tasa, 2),
        'numeroCuotas' => $cuotas,
        'fechaPrestamo' => validarFechaPrestamo($datos['fechaPrestamo'] ?? null),
    ];
}

function bloquearAsociado(PDO $conexion, int $idAsociado): void
{
    $consulta = $conexion->prepare('SELECT idAsociado FROM asociados WHERE idAsociado = :id FOR UPDATE');
    $consulta->execute([':id' => $idAsociado]);
    if (!$consulta->fetchColumn()) {
        throw new PrestamoHttpException('No se encontró el asociado seleccionado.', 404);
    }
}

function validarCupoPrestamo(PDO $conexion, int $idAsociado, float $valorNuevo, ?int $excluirPrestamo = null): void
{
    $sql = "SELECT COUNT(*) AS cantidadActiva, COALESCE(SUM(p.valorPrestamo), 0) AS totalActivo
            FROM prestamos p
            LEFT JOIN (
                SELECT idPrestamo, COUNT(*) AS cuotasPagadas
                FROM pagos_cuotas
                GROUP BY idPrestamo
            ) pagos ON pagos.idPrestamo = p.idPrestamo
            WHERE p.idAsociado = :idAsociado
              AND (p.estado = 'Pendiente'
                   OR (p.estado = 'Aprobado' AND COALESCE(pagos.cuotasPagadas, 0) < p.numeroCuotas))";
    $parametros = [':idAsociado' => $idAsociado];
    if ($excluirPrestamo !== null) {
        $sql .= ' AND p.idPrestamo <> :excluirPrestamo';
        $parametros[':excluirPrestamo'] = $excluirPrestamo;
    }

    $consulta = $conexion->prepare($sql);
    $consulta->execute($parametros);
    $cupo = $consulta->fetch(PDO::FETCH_ASSOC);

    if ((int)$cupo['cantidadActiva'] >= 3) {
        throw new PrestamoHttpException('El asociado ya tiene 3 préstamos pendientes o activos.', 409);
    }
    if ((float)$cupo['totalActivo'] + $valorNuevo > 80000000) {
        $disponible = max(0, 80000000 - (float)$cupo['totalActivo']);
        throw new PrestamoHttpException(
            'El valor excede el cupo acumulado de $80.000.000. Cupo disponible: $' . number_format($disponible, 0, ',', '.'),
            409
        );
    }
}

function bloquearAsociados(PDO $conexion, array $ids): void
{
    $ids = array_values(array_unique(array_map('intval', $ids)));
    sort($ids);
    foreach ($ids as $id) {
        bloquearAsociado($conexion, $id);
    }
}

try {
    if (!isset($_SESSION['documento'], $_SESSION['rol'])) {
        responderPrestamo(401, ['success' => false, 'message' => 'Inicia sesión para continuar.']);
    }

    require_once __DIR__ . '/../Config/conexion.php';
    $conexion = (new Conexion())->conectar();
    $metodo = $_SERVER['REQUEST_METHOD'];
    $rol = $_SESSION['rol'];

    if ($metodo === 'GET') {
        $sql = "SELECT p.idPrestamo, p.valorPrestamo, p.tasaInteres, p.numeroCuotas,
                       p.fechaPrestamo, p.idAsociado, p.estado,
                       CASE WHEN p.estado = 'Aprobado' AND COALESCE(pagos.cuotasPagadas, 0) >= p.numeroCuotas
                            THEN 'Pagado' ELSE p.estado END AS estadoActual,
                       COALESCE(pagos.cuotasPagadas, 0) AS cuotasPagadas,
                       a.nombres, a.apellidos, a.documento
                FROM prestamos p
                INNER JOIN asociados a ON p.idAsociado = a.idAsociado
                LEFT JOIN (
                    SELECT idPrestamo, COUNT(*) AS cuotasPagadas
                    FROM pagos_cuotas
                    GROUP BY idPrestamo
                ) pagos ON pagos.idPrestamo = p.idPrestamo";
        $parametros = [];
        if ($rol !== 'admin') {
            $sql .= ' WHERE a.documento = :documento';
            $parametros[':documento'] = (string)$_SESSION['documento'];
        }
        $sql .= ' ORDER BY p.fechaPrestamo DESC, p.idPrestamo DESC';
        $consulta = $conexion->prepare($sql);
        $consulta->execute($parametros);
        responderPrestamo(200, [
            'success' => true,
            'rol' => $rol,
            'prestamos' => $consulta->fetchAll(PDO::FETCH_ASSOC),
        ]);
    }

    if (!in_array($metodo, ['POST', 'PUT', 'DELETE'], true)) {
        responderPrestamo(405, ['success' => false, 'message' => 'Método HTTP no permitido.']);
    }

    $datos = leerDatosPrestamo();

    if ($metodo === 'POST') {
        if ($rol !== 'admin') {
            $datos['tasaInteres'] = 0;
        }
        $prestamo = validarDatosPrestamo($datos);
        if ($rol === 'admin') {
            $idAsociado = validarIdPrestamo($datos['idAsociado'] ?? null, 'asociado');
        } else {
            $consultaAsociado = $conexion->prepare('SELECT idAsociado FROM asociados WHERE documento = :documento');
            $consultaAsociado->execute([':documento' => (string)$_SESSION['documento']]);
            $idAsociado = (int)$consultaAsociado->fetchColumn();
            if ($idAsociado < 1) {
                throw new PrestamoHttpException('No se encontró el asociado de la sesión.', 404);
            }
        }

        $conexion->beginTransaction();
        bloquearAsociado($conexion, $idAsociado);
        validarCupoPrestamo($conexion, $idAsociado, $prestamo['valorPrestamo']);
        $consulta = $conexion->prepare(
            "INSERT INTO prestamos (valorPrestamo, tasaInteres, numeroCuotas, fechaPrestamo, idAsociado, estado)
             VALUES (:valor, :tasa, :cuotas, :fecha, :asociado, 'Pendiente')"
        );
        $consulta->execute([
            ':valor' => $prestamo['valorPrestamo'],
            ':tasa' => $prestamo['tasaInteres'],
            ':cuotas' => $prestamo['numeroCuotas'],
            ':fecha' => $prestamo['fechaPrestamo'],
            ':asociado' => $idAsociado,
        ]);
        $conexion->commit();
        responderPrestamo(201, ['success' => true, 'message' => 'Solicitud de préstamo registrada y pendiente de aprobación.']);
    }

    if ($rol !== 'admin') {
        throw new PrestamoHttpException('Solo el administrador puede modificar o eliminar préstamos.', 403);
    }

    $idPrestamo = validarIdPrestamo($datos['idPrestamo'] ?? null, 'código de préstamo');
    $conexion->beginTransaction();
    $consulta = $conexion->prepare('SELECT * FROM prestamos WHERE idPrestamo = :id FOR UPDATE');
    $consulta->execute([':id' => $idPrestamo]);
    $prestamoActual = $consulta->fetch(PDO::FETCH_ASSOC);
    if (!$prestamoActual) {
        throw new PrestamoHttpException('No se encontró el préstamo solicitado.', 404);
    }

    if ($metodo === 'PUT' && isset($datos['estado'])) {
        $estadosValidos = ['Pendiente', 'Aprobado', 'Rechazado'];
        if (!in_array($datos['estado'], $estadosValidos, true)) {
            throw new PrestamoHttpException('El estado indicado no es válido.', 400);
        }
        if ($datos['estado'] !== 'Rechazado') {
            bloquearAsociado($conexion, (int)$prestamoActual['idAsociado']);
            validarCupoPrestamo(
                $conexion,
                (int)$prestamoActual['idAsociado'],
                (float)$prestamoActual['valorPrestamo'],
                $idPrestamo
            );
        }
        $actualizar = $conexion->prepare('UPDATE prestamos SET estado = :estado WHERE idPrestamo = :id');
        $actualizar->execute([':estado' => $datos['estado'], ':id' => $idPrestamo]);
        $conexion->commit();
        responderPrestamo(200, ['success' => true, 'message' => 'Estado del préstamo actualizado correctamente.']);
    }

    if ($metodo === 'PUT') {
        $prestamo = validarDatosPrestamo($datos);
        $idAsociado = validarIdPrestamo($datos['idAsociado'] ?? null, 'asociado');
        $consultaPagos = $conexion->prepare('SELECT COUNT(*) FROM pagos_cuotas WHERE idPrestamo = :id');
        $consultaPagos->execute([':id' => $idPrestamo]);
        if ((int)$consultaPagos->fetchColumn() > 0) {
            throw new PrestamoHttpException('No se puede editar un préstamo que ya tiene cuotas pagadas.', 409);
        }

        bloquearAsociados($conexion, [(int)$prestamoActual['idAsociado'], $idAsociado]);
        if ($prestamoActual['estado'] !== 'Rechazado') {
            validarCupoPrestamo($conexion, $idAsociado, $prestamo['valorPrestamo'], $idPrestamo);
        }
        $actualizar = $conexion->prepare(
            'UPDATE prestamos
             SET valorPrestamo = :valor, tasaInteres = :tasa, numeroCuotas = :cuotas,
                 fechaPrestamo = :fecha, idAsociado = :asociado
             WHERE idPrestamo = :id'
        );
        $actualizar->execute([
            ':valor' => $prestamo['valorPrestamo'],
            ':tasa' => $prestamo['tasaInteres'],
            ':cuotas' => $prestamo['numeroCuotas'],
            ':fecha' => $prestamo['fechaPrestamo'],
            ':asociado' => $idAsociado,
            ':id' => $idPrestamo,
        ]);
        $conexion->commit();
        responderPrestamo(200, ['success' => true, 'message' => 'Préstamo actualizado correctamente.']);
    }

    $consultaPagos = $conexion->prepare('SELECT COUNT(*) FROM pagos_cuotas WHERE idPrestamo = :id');
    $consultaPagos->execute([':id' => $idPrestamo]);
    if ((int)$consultaPagos->fetchColumn() > 0) {
        throw new PrestamoHttpException('No se puede eliminar un préstamo que ya tiene pagos registrados.', 409);
    }
    $eliminar = $conexion->prepare('DELETE FROM prestamos WHERE idPrestamo = :id');
    $eliminar->execute([':id' => $idPrestamo]);
    $conexion->commit();
    responderPrestamo(200, ['success' => true, 'message' => 'Préstamo eliminado correctamente.']);
} catch (PrestamoHttpException $error) {
    if (isset($conexion) && $conexion instanceof PDO && $conexion->inTransaction()) {
        $conexion->rollBack();
    }
    responderPrestamo($error->httpStatus, ['success' => false, 'message' => $error->getMessage()]);
} catch (PDOException $error) {
    if (isset($conexion) && $conexion instanceof PDO && $conexion->inTransaction()) {
        $conexion->rollBack();
    }
    error_log('gestionarPrestamos.php: ' . $error->getMessage());
    responderPrestamo(500, ['success' => false, 'message' => 'No fue posible procesar el préstamo por un error de base de datos.']);
} catch (Throwable $error) {
    if (isset($conexion) && $conexion instanceof PDO && $conexion->inTransaction()) {
        $conexion->rollBack();
    }
    error_log('gestionarPrestamos.php: ' . $error->getMessage());
    responderPrestamo(500, ['success' => false, 'message' => 'Ocurrió un error al procesar el préstamo.']);
}
