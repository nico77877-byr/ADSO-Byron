<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/Asociado.php';

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        throw new Exception("Método HTTP no permitido.");
    }

    $json = file_get_contents('php://input');
    if ($json !== '') {
        $datos = json_decode($json, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            http_response_code(400);
            throw new Exception("El cuerpo JSON no es válido.");
        }
    } else {
        $datos = $_POST;
    }
    if (!is_array($datos) || $datos === []) {
        http_response_code(400);
        throw new Exception("Datos inválidos.");
    }

    $campos = ["documento", "nombres", "apellidos", "fechaNacimiento", "genero", "direccionResidencia", "ciudad", "telefono", "email", "clave"];
    foreach ($campos as $campo) {
        if (!isset($datos[$campo]) || trim((string)$datos[$campo]) === '') {
            http_response_code(400);
            throw new Exception("El campo {$campo} es obligatorio.");
        }
    }

    if (!filter_var($datos['email'], FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        throw new Exception("Email inválido.");
    }

    $clave = (string)$datos['clave'];
    if (
        strlen($clave) < 8
        || !preg_match('/[A-Z]/', $clave)
        || !preg_match('/[a-z]/', $clave)
        || !preg_match('/\d/', $clave)
        || !preg_match('/[@$!%*?&_\-#]/', $clave)
    ) {
        http_response_code(400);
        throw new Exception("La contraseña debe tener 8 caracteres e incluir mayúscula, minúscula, número y símbolo.");
    }

    $datos['email'] = trim($datos['email']);
    $datos['documento'] = trim((string)$datos['documento']);
    foreach (['nombres', 'apellidos', 'direccionResidencia', 'ciudad', 'telefono'] as $campo) {
        $datos[$campo] = trim((string)$datos[$campo]);
    }

    $asociado = new Asociado($datos);
    $resultado = $asociado->guardar();

    if ($resultado) {
        http_response_code(201);
        echo json_encode(["success" => true, "mensaje" => "Asociado guardado exitosamente."]);
    } else {
        http_response_code(500);
        echo json_encode(["success" => false, "mensaje" => "Error al guardar el asociado."]);
    }

} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        http_response_code(409);
        echo json_encode(["success" => false, "mensaje" => "El documento o correo ya está registrado."]);
    } else {
        error_log("guardarAsociado.php: " . $e->getMessage());
        http_response_code(500);
        echo json_encode(["success" => false, "mensaje" => "No fue posible guardar el asociado por un error de base de datos."]);
    }
} catch (Exception $e) {
    echo json_encode(["success" => false, "mensaje" => $e->getMessage()]);
}