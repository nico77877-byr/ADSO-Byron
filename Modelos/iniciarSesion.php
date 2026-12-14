<?php
require_once __DIR__ . '/../Config/api.php';

ejecutarEndpoint(function () {
    iniciarEndpoint(['POST']);

    $datos = leerJson();
    $email = trim((string)($datos['email'] ?? ''));
    $clave = $datos['clave'] ?? '';

    if ($email === '' || !is_string($clave) || $clave === '') {
        throw new ErrorHttp('Email o contraseña son requeridos.', 400);
    }

    $consulta = Conexion::compartida()->prepare(
        'SELECT idAsociado, documento, nombres, apellidos, clave, rol
         FROM asociados
         WHERE email = :email
         LIMIT 1'
    );
    $consulta->execute([':email' => $email]);
    $asociado = $consulta->fetch();

    if (!$asociado || empty($asociado['clave']) || !password_verify($clave, $asociado['clave'])) {
        throw new ErrorHttp('Email o contraseña incorrectos.', 401);
    }

    $rol = normalizarRol($asociado['rol']);
    $nombre = trim($asociado['nombres'] . ' ' . $asociado['apellidos']);

    session_regenerate_id(true);
    $_SESSION = [
        'documento'  => (string)$asociado['documento'],
        'idAsociado' => (int)$asociado['idAsociado'],
        'rol'        => $rol,
        'nombre'     => $nombre,
    ];

    responderJson(200, [
        'success' => true,
        'rol'     => $rol,
        'nombre'  => $nombre,
    ]);
});
