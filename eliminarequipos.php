<?php
session_start();
include('../conexion.php');
if (isset($_GET['id'])) {
    $id = intval($_GET['id']);
    $sql_check = "SELECT Estado FROM recurso_tecnologico WHERE ID_Recurso = $id";
    $res_check = mysqli_query($conexion, $sql_check);
    $data = mysqli_fetch_assoc($res_check);
    if ($data && strtolower($data['Estado']) !== 'prestado') {
        // 1. Borrar dependencias en tablas hijas
        mysqli_query($conexion, "DELETE FROM laptop_detalle WHERE ID_Recurso = $id");
        mysqli_query($conexion, "DELETE FROM detalle_prestamo WHERE ID_Recurso = $id");
        // 2. Borrar el recurso principal
        if (mysqli_query($conexion, "DELETE FROM recurso_tecnologico WHERE ID_Recurso = $id")) {
            header('Location: listarequipos.php?msg=eliminado');
            exit;
        } else {
            die("MySQL bloqueó el borrado por esta razón: " . mysqli_error($conexion));
        }
    }
}
header('Location: listarequipos.php');
exit;
?>