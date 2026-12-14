<?php

date_default_timezone_set('America/Bogota');

class Conexion
{
    private string $host;
    private string $baseDatos;
    private string $usuario;
    private string $clave;

    private static ?PDO $compartida = null;

    public function __construct()
    {
        $this->host      = self::entorno('MRCLUB_DB_HOST', 'localhost');
        $this->baseDatos = self::entorno('MRCLUB_DB_NAME', 'mr_club');
        $this->usuario   = self::entorno('MRCLUB_DB_USER', 'root');
        $this->clave     = self::entorno('MRCLUB_DB_PASS', '');
    }

    private static function entorno(string $nombre, string $porDefecto): string
    {
        $valor = getenv($nombre);
        return $valor === false ? $porDefecto : $valor;
    }

    /** Abre una conexión nueva (compatible con el código existente). */
    public function conectar(): PDO
    {
        $dsn = "mysql:host={$this->host};dbname={$this->baseDatos};charset=utf8mb4";

        return new PDO($dsn, $this->usuario, $this->clave, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }

    /** Conexión única por petición; la usan los endpoints para compartir transacciones. */
    public static function compartida(): PDO
    {
        if (self::$compartida === null) {
            self::$compartida = (new self())->conectar();
        }
        return self::$compartida;
    }

    public static function revertirTransaccionAbierta(): void
    {
        if (self::$compartida !== null && self::$compartida->inTransaction()) {
            self::$compartida->rollBack();
        }
    }
}
