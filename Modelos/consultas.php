<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

function responderConsulta(int $estado, array $respuesta): void
{
    http_response_code($estado);
    echo json_encode($respuesta, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function validarFechaConsulta($valor, string $campo): string
{
    if (!is_string($valor) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)) {
        responderConsulta(400, ['success' => false, 'message' => "La fecha {$campo} no es válida."]);
    }

    $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $valor);
    if (!$fecha || $fecha->format('Y-m-d') !== $valor) {
        responderConsulta(400, ['success' => false, 'message' => "La fecha {$campo} no es válida."]);
    }

    return $valor;
}

function validarDocumentoConsulta($valor): string
{
    if (!is_string($valor) || !preg_match('/^\d{1,20}$/', $valor)) {
        responderConsulta(400, ['success' => false, 'message' => 'Ingresa un número de documento válido.']);
    }

    return $valor;
}

try {
    if (!isset($_SESSION['documento'], $_SESSION['rol'])) {
        responderConsulta(401, ['success' => false, 'message' => 'Inicia sesión para consultar los reportes.']);
    }
    if ($_SESSION['rol'] !== 'admin') {
        responderConsulta(403, ['success' => false, 'message' => 'Solo el administrador puede consultar esta información.']);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        responderConsulta(405, ['success' => false, 'message' => 'Método HTTP no permitido.']);
    }

    $reporte = $_GET['reporte'] ?? '';
    $parametros = [];

    switch ($reporte) {
        case 'asociados':
            $titulo = 'Todos los asociados';
            $columnas = [
                ['key' => 'documento', 'label' => 'Documento'],
                ['key' => 'nombres', 'label' => 'Nombres'],
                ['key' => 'apellidos', 'label' => 'Apellidos'],
                ['key' => 'fechaNacimiento', 'label' => 'Fecha de nacimiento', 'type' => 'date'],
                ['key' => 'genero', 'label' => 'Género'],
                ['key' => 'direccionResidencia', 'label' => 'Dirección'],
                ['key' => 'ciudad', 'label' => 'Ciudad'],
                ['key' => 'telefono', 'label' => 'Teléfono'],
                ['key' => 'email', 'label' => 'Correo'],
            ];
            $sql = "SELECT documento, nombres, apellidos, fechaNacimiento, genero,
                           direccionResidencia, ciudad, telefono, email
                    FROM asociados
                    ORDER BY apellidos, nombres";
            break;

        case 'mujeres':
            $titulo = 'Asociadas mujeres';
            $columnas = [
                ['key' => 'documento', 'label' => 'Documento'],
                ['key' => 'nombres', 'label' => 'Nombres'],
                ['key' => 'apellidos', 'label' => 'Apellidos'],
                ['key' => 'fechaNacimiento', 'label' => 'Fecha de nacimiento', 'type' => 'date'],
                ['key' => 'genero', 'label' => 'Género'],
                ['key' => 'direccionResidencia', 'label' => 'Dirección'],
                ['key' => 'ciudad', 'label' => 'Ciudad'],
                ['key' => 'telefono', 'label' => 'Teléfono'],
                ['key' => 'email', 'label' => 'Correo'],
            ];
            $sql = "SELECT documento, nombres, apellidos, fechaNacimiento, genero,
                           direccionResidencia, ciudad, telefono, email
                    FROM asociados
                    WHERE LOWER(TRIM(genero)) IN ('femenino', 'mujer', 'f')
                    ORDER BY apellidos, nombres";
            break;

        case 'cantidad_prestamos':
            $titulo = 'Cantidad de préstamos aprobados';
            $columnas = [['key' => 'cantidadPrestamos', 'label' => 'Préstamos aprobados']];
            $sql = "SELECT COUNT(*) AS cantidadPrestamos
                    FROM prestamos
                    WHERE estado = 'Aprobado'";
            break;

        case 'prestamos':
        case 'prestamos_rango':
        case 'prestamos_asociado':
            $titulo = $reporte === 'prestamos_rango'
                ? 'Préstamos aprobados por rango de fechas'
                : ($reporte === 'prestamos_asociado' ? 'Préstamos aprobados por asociado' : 'Préstamos aprobados');
            $columnas = [
                ['key' => 'fechaPrestamo', 'label' => 'Fecha del préstamo', 'type' => 'date'],
                ['key' => 'valorPrestamo', 'label' => 'Valor del préstamo', 'type' => 'money'],
                ['key' => 'nombres', 'label' => 'Nombres'],
                ['key' => 'apellidos', 'label' => 'Apellidos'],
            ];
            $sql = "SELECT p.fechaPrestamo, p.valorPrestamo, a.nombres, a.apellidos
                    FROM prestamos p
                    INNER JOIN asociados a ON a.idAsociado = p.idAsociado
                    WHERE p.estado = 'Aprobado'";

            if ($reporte === 'prestamos_rango') {
                $inicio = validarFechaConsulta($_GET['fechaInicio'] ?? null, 'inicial');
                $fin = validarFechaConsulta($_GET['fechaFin'] ?? null, 'final');
                if ($inicio > $fin) {
                    responderConsulta(400, ['success' => false, 'message' => 'La fecha inicial debe ser anterior o igual a la fecha final.']);
                }
                $sql .= ' AND p.fechaPrestamo BETWEEN :inicio AND :fin';
                $parametros = [':inicio' => $inicio, ':fin' => $fin];
            } elseif ($reporte === 'prestamos_asociado') {
                $parametros[':documento'] = validarDocumentoConsulta($_GET['documento'] ?? null);
                $sql .= ' AND a.documento = :documento';
            }
            $sql .= ' ORDER BY p.fechaPrestamo DESC, p.idPrestamo DESC';
            break;

        case 'sogamoso':
            $titulo = 'Asociados residentes en Sogamoso';
            $columnas = [
                ['key' => 'documento', 'label' => 'Documento'],
                ['key' => 'nombres', 'label' => 'Nombres'],
                ['key' => 'apellidos', 'label' => 'Apellidos'],
                ['key' => 'direccionResidencia', 'label' => 'Dirección'],
                ['key' => 'ciudad', 'label' => 'Ciudad'],
                ['key' => 'telefono', 'label' => 'Teléfono'],
                ['key' => 'email', 'label' => 'Correo'],
            ];
            $sql = "SELECT documento, nombres, apellidos, direccionResidencia, ciudad, telefono, email
                    FROM asociados
                    WHERE LOWER(TRIM(ciudad)) = 'sogamoso'
                    ORDER BY apellidos, nombres";
            break;

        case 'total_pagado':
            $titulo = 'Total pagado por asociado';
            $columnas = [
                ['key' => 'documento', 'label' => 'Documento'],
                ['key' => 'nombres', 'label' => 'Nombres'],
                ['key' => 'apellidos', 'label' => 'Apellidos'],
                ['key' => 'totalPagado', 'label' => 'Total pagado', 'type' => 'money'],
            ];
            $parametros[':documento'] = validarDocumentoConsulta($_GET['documento'] ?? null);
            $sql = "SELECT a.documento, a.nombres, a.apellidos,
                           COALESCE(SUM(pc.valorCuota), 0) AS totalPagado
                    FROM asociados a
                    LEFT JOIN prestamos p ON p.idAsociado = a.idAsociado
                    LEFT JOIN pagos_cuotas pc ON pc.idPrestamo = p.idPrestamo
                    WHERE a.documento = :documento
                    GROUP BY a.idAsociado";
            break;

        case 'actividades_2018':
            $titulo = 'Actividades realizadas en 2018';
            $columnas = [['key' => 'cantidadActividades', 'label' => 'Actividades en 2018']];
            $sql = "SELECT COUNT(*) AS cantidadActividades
                    FROM actividades
                    WHERE fechaEvento >= '2018-01-01' AND fechaEvento < '2019-01-01'";
            break;

        case 'actividades_recaudo':
            $titulo = 'Recaudo y distribución de actividades';
            $columnas = [
                ['key' => 'fechaEvento', 'label' => 'Fecha del evento', 'type' => 'date'],
                ['key' => 'nombreActividad', 'label' => 'Actividad'],
                ['key' => 'totalRecaudado', 'label' => 'Total recaudado', 'type' => 'money'],
                ['key' => 'participantes', 'label' => 'Participantes'],
                ['key' => 'montoFondo', 'label' => 'Fondo del club', 'type' => 'money'],
                ['key' => 'montoAsociados', 'label' => 'Bolsa de asociados', 'type' => 'money'],
                ['key' => 'valorPorAsociado', 'label' => 'Promedio por asociado', 'type' => 'money'],
                ['key' => 'repartoRegistrado', 'label' => 'Reparto registrado'],
            ];
            $sql = "SELECT a.fechaEvento, a.nombreActividad, a.totalRecaudado,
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
                           IF(c.idCierre IS NULL, 'No', 'Sí') AS repartoRegistrado
                    FROM actividades a
                    LEFT JOIN (
                        SELECT idActividad, COUNT(*) AS participantes
                        FROM actividades_asociado
                        GROUP BY idActividad
                    ) p ON p.idActividad = a.idActividad
                    LEFT JOIN cierres_actividades c ON c.idActividad = a.idActividad
                    ORDER BY a.fechaEvento DESC, a.idActividad DESC";
            break;

        case 'actividades_asociado':
            $titulo = 'Actividades en las que participó el asociado';
            $columnas = [
                ['key' => 'documento', 'label' => 'Documento'],
                ['key' => 'nombres', 'label' => 'Nombres'],
                ['key' => 'apellidos', 'label' => 'Apellidos'],
                ['key' => 'cantidadActividades', 'label' => 'Actividades participadas'],
            ];
            $parametros[':documento'] = validarDocumentoConsulta($_GET['documento'] ?? null);
            $sql = "SELECT a.documento, a.nombres, a.apellidos,
                           COUNT(aa.idActividad) AS cantidadActividades
                    FROM asociados a
                    LEFT JOIN actividades_asociado aa ON aa.idAsociado = a.idAsociado
                    WHERE a.documento = :documento
                    GROUP BY a.idAsociado";
            break;

        case 'pagos_prestamo':
            $titulo = 'Cuotas pagadas por préstamo';
            $columnas = [
                ['key' => 'numeroCuota', 'label' => 'Número de cuota'],
                ['key' => 'valorCuota', 'label' => 'Valor pagado', 'type' => 'money'],
                ['key' => 'fechaPago', 'label' => 'Fecha de pago', 'type' => 'date'],
            ];
            $idPrestamo = filter_var($_GET['idPrestamo'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($idPrestamo === false) {
                responderConsulta(400, ['success' => false, 'message' => 'Ingresa un código de préstamo válido.']);
            }
            $parametros[':idPrestamo'] = $idPrestamo;
            $sql = "SELECT pc.numeroCuota, pc.valorCuota, pc.fechaPago
                    FROM pagos_cuotas pc
                    WHERE pc.idPrestamo = :idPrestamo
                    ORDER BY pc.numeroCuota";
            break;

        case 'paipa':
            $titulo = 'Actividades realizadas en Paipa';
            $columnas = [
                ['key' => 'nombreActividad', 'label' => 'Actividad'],
                ['key' => 'fechaEvento', 'label' => 'Fecha del evento', 'type' => 'date'],
                ['key' => 'municipio', 'label' => 'Municipio'],
                ['key' => 'totalRecaudado', 'label' => 'Total recaudado', 'type' => 'money'],
            ];
            $sql = "SELECT nombreActividad, fechaEvento, municipio, totalRecaudado
                    FROM actividades
                    WHERE LOWER(TRIM(municipio)) = 'paipa'
                    ORDER BY fechaEvento DESC";
            break;

        case 'participantes_actividad':
            $titulo = 'Asociados participantes de una actividad';
            $columnas = [
                ['key' => 'documento', 'label' => 'Documento'],
                ['key' => 'nombres', 'label' => 'Nombres'],
                ['key' => 'apellidos', 'label' => 'Apellidos'],
                ['key' => 'fechaNacimiento', 'label' => 'Fecha de nacimiento', 'type' => 'date'],
                ['key' => 'genero', 'label' => 'Género'],
                ['key' => 'direccionResidencia', 'label' => 'Dirección'],
                ['key' => 'ciudad', 'label' => 'Ciudad'],
                ['key' => 'telefono', 'label' => 'Teléfono'],
                ['key' => 'email', 'label' => 'Correo'],
                ['key' => 'montoDistribuido', 'label' => 'Reparto recibido', 'type' => 'money'],
            ];
            $nombre = trim((string)($_GET['nombreActividad'] ?? ''));
            if ($nombre === '' || strlen($nombre) > 100) {
                responderConsulta(400, ['success' => false, 'message' => 'Ingresa el nombre de una actividad (máximo 100 caracteres).']);
            }
            $parametros[':nombreActividad'] = $nombre;
            $sql = "SELECT a.documento, a.nombres, a.apellidos, a.fechaNacimiento, a.genero,
                           a.direccionResidencia, a.ciudad, a.telefono, a.email,
                           COALESCE(d.monto, 0) AS montoDistribuido
                    FROM actividades actividad
                    INNER JOIN actividades_asociado aa ON aa.idActividad = actividad.idActividad
                    INNER JOIN asociados a ON a.idAsociado = aa.idAsociado
                    LEFT JOIN cierres_actividades c ON c.idActividad = actividad.idActividad
                    LEFT JOIN distribuciones_actividades d
                        ON d.idCierre = c.idCierre AND d.idAsociado = a.idAsociado
                    WHERE actividad.nombreActividad = :nombreActividad
                    ORDER BY a.apellidos, a.nombres";
            break;

        default:
            responderConsulta(400, ['success' => false, 'message' => 'Selecciona una consulta válida.']);
    }

    require_once __DIR__ . '/../Config/conexion.php';
    $conexion = (new Conexion())->conectar();
    $consulta = $conexion->prepare($sql);
    $consulta->execute($parametros);

    responderConsulta(200, [
        'success' => true,
        'titulo' => $titulo,
        'columnas' => $columnas,
        'filas' => $consulta->fetchAll(PDO::FETCH_ASSOC),
    ]);
} catch (PDOException $error) {
    error_log('consultas.php: ' . $error->getMessage());
    responderConsulta(500, ['success' => false, 'message' => 'No fue posible consultar la base de datos.']);
} catch (Throwable $error) {
    error_log('consultas.php: ' . $error->getMessage());
    responderConsulta(500, ['success' => false, 'message' => 'Ocurrió un error al generar la consulta.']);
}
