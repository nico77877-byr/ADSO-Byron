<?php

session_start();

header("Content-Type: application/json; charset=utf-8");

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        throw new Exception("Método HTTP no permitido.");
    }

    $datos = json_decode(file_get_contents('php://input'), true);

    if (!is_array($datos) || json_last_error() !== JSON_ERROR_NONE) {
        http_response_code(400);
        throw new Exception("Datos inválidos.");
    }

    $email = trim((string)($datos['email'] ?? ''));
    $clave = $datos['clave'] ?? '';
    if ($email === '' || !is_string($clave) || $clave === '') {
        http_response_code(400);
        throw new Exception("Email o contraseña son requeridos.");
    }

    require_once __DIR__ . '/../Config/conexion.php';
    $conexion = (new Conexion())->conectar();

    $consulta = $conexion->prepare("SELECT idAsociado, documento, nombres, apellidos, email, clave, rol FROM asociados WHERE email = :email LIMIT 1");
    $consulta->execute([':email' => $email]);
    $asociado = $consulta->fetch();

    if (!$asociado || empty($asociado['clave']) || !password_verify($clave, $asociado['clave'])) {
        http_response_code(401);
        throw new Exception("Email o contraseña incorrectos.");
    }

    session_regenerate_id(true);
    $_SESSION['rol'] = strtolower($asociado['rol']);
    $_SESSION['documento'] = $asociado['documento'];

    echo json_encode([
        "success" => true,
        "rol" => $_SESSION['rol'],
        "nombre" => trim($asociado['nombres'] . " " . $asociado['apellidos']),
    ]);

} catch (PDOException $e) {
    error_log("iniciarSesion.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "mensaje" => "No fue posible conectar con la base de datos."
    ]);
} catch (Exception $e) {
    echo json_encode([
        "success" => false,
        "mensaje" => $e->getMessage()
    ]);
}