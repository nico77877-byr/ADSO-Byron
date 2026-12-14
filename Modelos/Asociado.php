<?php
require_once __DIR__ . '/../Config/conexion.php';

class Asociado {
    private PDO $conexion;
    private array $datos;
    private ?string $claveHash = null;

    public function __construct(?array $datos = null) {
        $this->conexion = (new Conexion())->conectar();
        $this->datos = $datos ?? [];

        if (isset($this->datos['clave']) && $this->datos['clave'] !== '') {
            $this->claveHash = password_hash($this->datos['clave'], PASSWORD_DEFAULT);
        }
    }

    public function guardar(?array $datos = null): bool {
        $datos = $datos ?? $this->datos;
        $clave = $datos['clave'] ?? null;
        $claveHash = is_string($clave) && $clave !== ''
            ? password_hash($clave, PASSWORD_DEFAULT)
            : $this->claveHash;

        $sql = "INSERT INTO asociados
                    (documento, nombres, apellidos, fechaNacimiento, genero, direccionResidencia, ciudad, telefono, email, clave)
                VALUES
                    (:documento, :nombres, :apellidos, :fechaNacimiento, :genero, :direccionResidencia, :ciudad, :telefono, :email, :clave)";
        $consulta = $this->conexion->prepare($sql);
        return $consulta->execute([
            ':documento' => $datos['documento'],
            ':nombres' => $datos['nombres'],
            ':apellidos' => $datos['apellidos'],
            ':fechaNacimiento' => $datos['fechaNacimiento'] ?? '2000-01-01',
            ':genero' => $datos['genero'] ?? 'Otro',
            ':direccionResidencia' => $datos['direccionResidencia'] ?? 'N/A',
            ':ciudad' => $datos['ciudad'] ?? 'N/A',
            ':telefono' => $datos['telefono'],
            ':email' => $datos['email'],
            ':clave' => $claveHash,
        ]);
    }

    public function obtenerAsociados() {
        $sql = "SELECT idAsociado, documento, nombres, apellidos, telefono, email FROM asociados";
        $consulta = $this->conexion->prepare($sql);
        $consulta->execute();
        return $consulta->fetchAll(PDO::FETCH_ASSOC);
    }

    public function editar($datos) {
        $sql = "UPDATE asociados 
                SET documento = :documento, 
                    nombres = :nombres, 
                    apellidos = :apellidos, 
                    telefono = :telefono, 
                    email = :email 
                WHERE idAsociado = :idAsociado";
        $consulta = $this->conexion->prepare($sql);
        $consulta->execute([
            ':idAsociado' => $datos['idAsociado'],
            ':documento' => $datos['documento'],
            ':nombres' => $datos['nombres'],
            ':apellidos' => $datos['apellidos'],
            ':telefono' => $datos['telefono'],
            ':email' => $datos['email']
        ]);
        return $consulta->rowCount() > 0;
    }

    public function eliminar($idAsociado) {
        $sql = "DELETE FROM asociados WHERE idAsociado = :idAsociado";
        $consulta = $this->conexion->prepare($sql);
        $consulta->execute([':idAsociado' => $idAsociado]);
        return $consulta->rowCount() > 0;
    }
}