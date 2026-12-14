<?php
require_once __DIR__ . '/../Config/api.php';

ejecutarEndpoint(function () {
    iniciarEndpoint(['GET']);
    $sesion = exigirSesion();

    responderJson(200, [
        'success'   => true,
        'rol'       => $sesion['rol'],
        'nombre'    => $sesion['nombre'],
        'documento' => $sesion['documento'],
    ]);
});
