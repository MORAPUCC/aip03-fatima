<?php
$host = getenv('DB_HOST') ?: 'aipfatima-ucvvirtual-3217.e.aivencloud.com';
$port = getenv('DB_PORT') ?: 26748;
$user = getenv('DB_USER') ?: 'avnadmin';
$pass = getenv('DB_PASS') ?: 'AVNS_jQBnywuPVfkACCsUUeO';
$db   = getenv('DB_NAME') ?: 'defaultdb';

$conexion = mysqli_init();
$conexion->ssl_set(NULL, NULL, __DIR__ . '/ca.pem', NULL, NULL);

if (!$conexion->real_connect($host, $user, $pass, $db, (int)$port, NULL, MYSQLI_CLIENT_SSL)) {
    die("Error de conexión: " . mysqli_connect_error());
}

$conexion->set_charset("utf8mb4");
date_default_timezone_set('America/Lima');
$conexion->query("SET time_zone = '-05:00'");
?>
