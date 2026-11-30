<?php
$host       = getenv('DB_HOST') ?: "localhost";
$puerto     = getenv('DB_PORT') ?: "3306";
$usuario    = getenv('DB_USER') ?: "root";
$contrasena = getenv('DB_PASS') !== false ? getenv('DB_PASS') : "";
$base_datos = getenv('DB_NAME') ?: "aip03_fatima";

$conexion = new mysqli("p:" . $host, $usuario, $contrasena, $base_datos, (int)$puerto);

// Verificación de la conexión del proyecto
if ($conexion->connect_error) {
    die("Error de conexión: " . $conexion->connect_error);
}

// Establecer conjunto de caracteres UTF-8 para tildes y caracteres especiales
$conexion->set_charset("utf8mb4");
?>
