<?php
require_once __DIR__ . '/../Config/api.php';

ejecutarEndpoint(function () {
    iniciarEndpoint(['POST']);
    destruirSesion();
    responderJson(200, ['success' => true, 'message' => 'Sesión cerrada correctamente.']);
});
