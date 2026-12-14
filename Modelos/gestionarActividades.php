<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

class ActividadHttpException extends RuntimeException
{
    public int $httpStatus;

    public function __construct(string $message, int $httpStatus)
    {
        parent::__construct($message);
        $this->httpStatus = $httpStatus;
    }
}

function responderActividad(int $estado, array $respuesta): void
{
    http_response_code($estado);
    echo json_encode($respuesta, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function leerDatosActividad(): array
{
    try {
        $datos = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $error) {
        throw new ActividadHttpException('El cuerpo de la solicitud no contiene JSON válido.', 400);
    }
    if (!is_array($datos)) {
        throw new ActividadHttpException('Los datos de la actividad no son válidos.', 400);
    }
    return $datos;
}

function validarFechaActividad($valor, string $campo, bool $opcional = false): ?string
{
    if ($opcional && ($valor === null || $valor === '')) {
        return null;
    }
    if (!is_string($valor) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)) {
        throw new ActividadHttpException("La fecha {$campo} no es válida.", 400);
    }
    $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $valor);
    if (!$fecha || $fecha->format('Y-m-d') !== $valor) {
        throw new ActividadHttpException("La fecha {$campo} no es válida.", 400);
    }
    return $valor;
}

function validarDatosActividad(array $datos): array
{
    $nombre = trim((string)($datos['nombreActividad'] ?? ''));
    $municipio = trim((string)($datos['municipio'] ?? ''));
    $total = $datos['totalRecaudado'] ?? 0;
    if ($nombre === '' || strlen($nombre) > 100 || $municipio === '' || strlen($municipio) > 50) {
        throw new ActividadHttpException('El nombre y el municipio son obligatorios y deben tener una longitud válida.', 400);
    }
    if (!is_numeric($total) || (float)$total < 0 || (float)$total > 9999999999.99) {
        throw new ActividadHttpException('El total recaudado debe ser un valor válido no negativo.', 400);
    }
    $fechaLimite = validarFechaActividad($datos['fechaLimite'] ?? null, 'límite de inscripción', true);
    $fechaEvento = validarFechaActividad($datos['fechaEvento'] ?? null, 'del evento');
    if ($fechaLimite !== null && $fechaLimite > $fechaEvento) {
        throw new ActividadHttpException('La fecha límite de inscripción no puede superar la fecha del evento.', 400);
    }

    return [
        'nombreActividad' => $nombre,
        'municipio' => $municipio,
        'fechaEvento' => $fechaEvento,
        'fechaLimite' => $fechaLimite,
        'totalRecaudado' => round((float)$total, 2),
    ];
}

function cerrarActividad(PDO $conexion, int $idActividad): array
{
    $consulta = $conexion->prepare('SELECT * FROM actividades WHERE idActividad = :id FOR UPDATE');
    $consulta->execute([':id' => $idActividad]);
    $actividad = $consulta->fetch(PDO::FETCH_ASSOC);
    if (!$actividad) {
        throw new ActividadHttpException('No se encontró la actividad indicada.', 404);
    }
    if ($actividad['fechaEvento'] > date('Y-m-d')) {
        throw new ActividadHttpException('El recaudo solo se puede distribuir después de la fecha del evento.', 409);
    }

    $consultaCierre = $conexion->prepare('SELECT idCierre FROM cierres_actividades WHERE idActividad = :id');
    $consultaCierre->execute([':id' => $idActividad]);
    if ($consultaCierre->fetchColumn()) {
        throw new ActividadHttpException('Esta actividad ya tiene un reparto registrado.', 409);
    }

    $consultaParticipantes = $conexion->prepare(
        'SELECT idAsociado FROM actividades_asociado WHERE idActividad = :id ORDER BY idAsociado'
    );
    $consultaParticipantes->execute([':id' => $idActividad]);
    $participantes = array_map('intval', $consultaParticipantes->fetchAll(PDO::FETCH_COLUMN));
    $cantidadParticipantes = count($participantes);
    $totalCentavos = (int)round((float)$actividad['totalRecaudado'] * 100);

    if ($cantidadParticipantes === 0) {
        $fondoCentavos = $totalCentavos;
        $asociadosCentavos = 0;
    } else {
        $fondoCentavos = intdiv($totalCentavos, 2);
        $asociadosCentavos = $totalCentavos - $fondoCentavos;
    }

    $insertarCierre = $conexion->prepare(
        'INSERT INTO cierres_actividades
            (idActividad, totalRecaudado, montoFondo, montoAsociados, participantes, fechaCierre)
         VALUES (:actividad, :total, :fondo, :asociados, :participantes, :fecha)'
    );
    $insertarCierre->execute([
        ':actividad' => $idActividad,
        ':total' => number_format($totalCentavos / 100, 2, '.', ''),
        ':fondo' => number_format($fondoCentavos / 100, 2, '.', ''),
        ':asociados' => number_format($asociadosCentavos / 100, 2, '.', ''),
        ':participantes' => $cantidadParticipantes,
        ':fecha' => date('Y-m-d'),
    ]);
    $idCierre = (int)$conexion->lastInsertId();

    if ($cantidadParticipantes > 0) {
        $montoBaseCentavos = intdiv($asociadosCentavos, $cantidadParticipantes);
        $centavosRestantes = $asociadosCentavos % $cantidadParticipantes;
        $insertarDistribucion = $conexion->prepare(
            'INSERT INTO distribuciones_actividades (idCierre, idAsociado, monto)
             VALUES (:cierre, :asociado, :monto)'
        );
        foreach ($participantes as $indice => $idAsociado) {
            $montoCentavos = $montoBaseCentavos + ($indice < $centavosRestantes ? 1 : 0);
            $insertarDistribucion->execute([
                ':cierre' => $idCierre,
                ':asociado' => $idAsociado,
                ':monto' => number_format($montoCentavos / 100, 2, '.', ''),
            ]);
        }
    }

    return [
        'participantes' => $cantidadParticipantes,
        'montoFondo' => number_format($fondoCentavos / 100, 2, '.', ''),
        'montoAsociados' => number_format($asociadosCentavos / 100, 2, '.', ''),
    ];
}

try {
    if (!isset($_SESSION['documento'], $_SESSION['rol'])) {
        responderActividad(401, ['success' => false, 'message' => 'Inicia sesión para continuar.']);
    }
    require_once __DIR__ . '/../Config/conexion.php';
    $conexion = (new Conexion())->conectar();
    $metodo = $_SERVER['REQUEST_METHOD'];
    $rol = $_SESSION['rol'];

    if ($metodo === 'GET') {
        $sql = "SELECT a.idActividad, a.nombreActividad, a.fechaEvento, a.fechaLimite,
                       a.municipio, a.totalRecaudado,
                       COALESCE(c.participantes, p.participantes, 0) AS participantes,
                       CASE
                           WHEN c.idCierre IS NOT NULL THEN c.montoFondo
                           WHEN COALESCE(p.participantes, 0) = 0 THEN a.totalRecaudado
                           ELSE ROUND(a.totalRecaudado / 2, 2)
                       END AS montoFondo,
                       CASE
                           WHEN c.idCierre IS NOT NULL THEN c.montoAsociados
                           WHEN COALESCE(p.participantes, 0) = 0 THEN 0
                           ELSE a.totalRecaudado - ROUND(a.totalRecaudado / 2, 2)
                       END AS montoAsociados,
                       CASE
                           WHEN COALESCE(c.participantes, p.participantes, 0) = 0 THEN 0
                           WHEN c.idCierre IS NOT NULL THEN ROUND(c.montoAsociados / c.participantes, 2)
                           ELSE ROUND((a.totalRecaudado - ROUND(a.totalRecaudado / 2, 2)) / p.participantes, 2)
                       END AS valorPorAsociado,
                       IF(c.idCierre IS NULL, 0, 1) AS repartoRegistrado,
                       c.fechaCierre
                FROM actividades a
                LEFT JOIN (
                    SELECT idActividad, COUNT(*) AS participantes
                    FROM actividades_asociado
                    GROUP BY idActividad
                ) p ON p.idActividad = a.idActividad
                LEFT JOIN cierres_actividades c ON c.idActividad = a.idActividad
                ORDER BY a.fechaEvento ASC, a.idActividad ASC";
        $actividades = $conexion->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        responderActividad(200, ['success' => true, 'rol' => $rol, 'actividades' => $actividades]);
    }

    if (!in_array($metodo, ['POST', 'PUT', 'DELETE'], true)) {
        responderActividad(405, ['success' => false, 'message' => 'Método HTTP no permitido.']);
    }

    $datos = leerDatosActividad();

    if ($metodo === 'POST' && ($datos['accion'] ?? '') === 'inscribir') {
        $idActividad = filter_var($datos['idActividad'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($idActividad === false) {
            throw new ActividadHttpException('El código de actividad no es válido.', 400);
        }

        $conexion->beginTransaction();
        $consultaActividad = $conexion->prepare(
            'SELECT fechaLimite, fechaEvento FROM actividades WHERE idActividad = :id FOR UPDATE'
        );
        $consultaActividad->execute([':id' => $idActividad]);
        $actividad = $consultaActividad->fetch(PDO::FETCH_ASSOC);
        if (!$actividad) {
            throw new ActividadHttpException('No se encontró la actividad indicada.', 404);
        }
        if ($actividad['fechaLimite'] !== null && $actividad['fechaLimite'] < date('Y-m-d')) {
            throw new ActividadHttpException('El plazo de inscripción para esta actividad ya terminó.', 409);
        }
        if ($actividad['fechaEvento'] < date('Y-m-d')) {
            throw new ActividadHttpException('No es posible inscribirse a una actividad ya realizada.', 409);
        }
        $consultaCierre = $conexion->prepare('SELECT idCierre FROM cierres_actividades WHERE idActividad = :id');
        $consultaCierre->execute([':id' => $idActividad]);
        if ($consultaCierre->fetchColumn()) {
            throw new ActividadHttpException('La distribución ya fue registrada y no se permiten nuevas inscripciones.', 409);
        }
        $consultaAsociado = $conexion->prepare('SELECT idAsociado FROM asociados WHERE documento = :documento');
        $consultaAsociado->execute([':documento' => (string)$_SESSION['documento']]);
        $idAsociado = (int)$consultaAsociado->fetchColumn();
        if ($idAsociado < 1) {
            throw new ActividadHttpException('No se encontró el asociado de la sesión.', 404);
        }
        $insertar = $conexion->prepare(
            'INSERT INTO actividades_asociado (idActividad, idAsociado)
             VALUES (:actividad, :asociado)'
        );
        try {
            $insertar->execute([':actividad' => $idActividad, ':asociado' => $idAsociado]);
        } catch (PDOException $error) {
            if ($error->getCode() === '23000') {
                throw new ActividadHttpException('Ya estás inscrito en esta actividad.', 409);
            }
            throw $error;
        }
        $conexion->commit();
        responderActividad(201, ['success' => true, 'message' => 'Participación registrada correctamente.']);
    }

    if ($rol !== 'admin') {
        throw new ActividadHttpException('Solo el administrador puede modificar o cerrar actividades.', 403);
    }

    if ($metodo === 'POST' && ($datos['accion'] ?? '') === 'cerrar') {
        $idActividad = filter_var($datos['idActividad'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($idActividad === false) {
            throw new ActividadHttpException('El código de actividad no es válido.', 400);
        }
        $conexion->beginTransaction();
        $reparto = cerrarActividad($conexion, $idActividad);
        $conexion->commit();
        responderActividad(201, [
            'success' => true,
            'message' => 'Recaudo distribuido y registrado correctamente.',
            'reparto' => $reparto,
        ]);
    }

    if ($metodo === 'POST') {
        $actividad = validarDatosActividad($datos);
        $insertar = $conexion->prepare(
            'INSERT INTO actividades
                (nombreActividad, fechaEvento, fechaLimite, municipio, totalRecaudado)
             VALUES (:nombre, :evento, :limite, :municipio, :total)'
        );
        $insertar->execute([
            ':nombre' => $actividad['nombreActividad'],
            ':evento' => $actividad['fechaEvento'],
            ':limite' => $actividad['fechaLimite'],
            ':municipio' => $actividad['municipio'],
            ':total' => $actividad['totalRecaudado'],
        ]);
        responderActividad(201, ['success' => true, 'message' => 'Actividad registrada correctamente.']);
    }

    $idActividad = filter_var($datos['idActividad'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($idActividad === false) {
        throw new ActividadHttpException('El código de actividad no es válido.', 400);
    }
    $conexion->beginTransaction();
    $bloquearActividad = $conexion->prepare('SELECT idActividad FROM actividades WHERE idActividad = :id FOR UPDATE');
    $bloquearActividad->execute([':id' => $idActividad]);
    if (!$bloquearActividad->fetchColumn()) {
        throw new ActividadHttpException('No se encontró la actividad indicada.', 404);
    }
    $consultaCierre = $conexion->prepare('SELECT idCierre FROM cierres_actividades WHERE idActividad = :id');
    $consultaCierre->execute([':id' => $idActividad]);
    if ($consultaCierre->fetchColumn()) {
        throw new ActividadHttpException('No se puede editar ni eliminar una actividad con reparto registrado.', 409);
    }

    if ($metodo === 'PUT') {
        $actividad = validarDatosActividad($datos);
        $actualizar = $conexion->prepare(
            'UPDATE actividades
             SET nombreActividad = :nombre, fechaEvento = :evento, fechaLimite = :limite,
                 municipio = :municipio, totalRecaudado = :total
             WHERE idActividad = :id'
        );
        $actualizar->execute([
            ':id' => $idActividad,
            ':nombre' => $actividad['nombreActividad'],
            ':evento' => $actividad['fechaEvento'],
            ':limite' => $actividad['fechaLimite'],
            ':municipio' => $actividad['municipio'],
            ':total' => $actividad['totalRecaudado'],
        ]);
        $conexion->commit();
        responderActividad(200, ['success' => true, 'message' => 'Actividad actualizada correctamente.']);
    }

    $consultaRecaudo = $conexion->prepare(
        'SELECT a.totalRecaudado,
                (SELECT COUNT(*) FROM actividades_asociado aa WHERE aa.idActividad = a.idActividad) AS participantes
         FROM actividades a
         WHERE a.idActividad = :id'
    );
    $consultaRecaudo->execute([':id' => $idActividad]);
    $estadoActividad = $consultaRecaudo->fetch(PDO::FETCH_ASSOC);
    if ((float)$estadoActividad['totalRecaudado'] > 0 || (int)$estadoActividad['participantes'] > 0) {
        throw new ActividadHttpException(
            'No se puede eliminar una actividad que tenga recaudo o participantes registrados.',
            409
        );
    }

    $eliminar = $conexion->prepare('DELETE FROM actividades WHERE idActividad = :id');
    $eliminar->execute([':id' => $idActividad]);
    if ($eliminar->rowCount() === 0) {
        throw new ActividadHttpException('No se encontró la actividad indicada.', 404);
    }
    $conexion->commit();
    responderActividad(200, ['success' => true, 'message' => 'Actividad eliminada correctamente.']);
} catch (ActividadHttpException $error) {
    if (isset($conexion) && $conexion instanceof PDO && $conexion->inTransaction()) {
        $conexion->rollBack();
    }
    responderActividad($error->httpStatus, ['success' => false, 'message' => $error->getMessage()]);
} catch (PDOException $error) {
    if (isset($conexion) && $conexion instanceof PDO && $conexion->inTransaction()) {
        $conexion->rollBack();
    }
    error_log('gestionarActividades.php: ' . $error->getMessage());
    responderActividad(500, ['success' => false, 'message' => 'No fue posible procesar la actividad por un error de base de datos.']);
} catch (Throwable $error) {
    if (isset($conexion) && $conexion instanceof PDO && $conexion->inTransaction()) {
        $conexion->rollBack();
    }
    error_log('gestionarActividades.php: ' . $error->getMessage());
    responderActividad(500, ['success' => false, 'message' => 'Ocurrió un error al procesar la actividad.']);
}
