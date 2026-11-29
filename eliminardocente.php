<?php
require_once "../conexion.php";
if (isset($_GET['id'])) {
    $id = intval($_GET['id']);
    $stmt = $conexion->prepare("DELETE FROM docentes WHERE ID_Docente = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $stmt->close();
}
header("Location: listar.php?msg=deleted");
exit();
?>