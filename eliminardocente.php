<?php
require_once "conexion.php";

if (!isset($_GET['id'])) {
    header("Location: listardocente.php");
    exit();
}

$id = intval($_GET['id']);

// Si ya confirmó en el mensajito bonito, ejecutamos el DELETE
if (isset($_GET['confirmar']) && $_GET['confirmar'] === '1') {
    $stmt = $conexion->prepare("DELETE FROM docentes WHERE ID_Docente = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $stmt->close();

    // Mostrar mensaje de éxito y volver a listardocente.php
    ?>
    <!DOCTYPE html>
    <html lang="es">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Docente Eliminado - AIP Fátima</title>
        <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
        <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
        <style>body { font-family: 'Poppins', sans-serif; background: #f1f5f9; }</style>
    </head>
    <body>
        <script>
            Swal.fire({
                title: '¡Eliminado!',
                text: 'El docente ha sido eliminado correctamente.',
                icon: 'success',
                timer: 1800,
                showConfirmButton: false
            }).then(() => {
                window.location.href = 'listardocente.php';
            });
        </script>
    </body>
    </html>
    <?php
    exit();
}

// Si aún no confirma, buscamos el nombre del docente para mostrarlo en el mensaje
$stmt_nom = $conexion->prepare("SELECT Nombres_apellidos FROM docentes WHERE ID_Docente = ?");
$stmt_nom->bind_param("i", $id);
$stmt_nom->execute();
$res_nom = $stmt_nom->get_result();
$docente = $res_nom->fetch_assoc();
$stmt_nom->close();

if (!$docente) {
    header("Location: listardocente.php");
    exit();
}

$nombre_docente = htmlspecialchars($docente['Nombres_apellidos'], ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Confirmar Eliminación - AIP Fátima</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>body { font-family: 'Poppins', sans-serif; background: #f1f5f9; }</style>
</head>
<body>
    <script>
        Swal.fire({
            title: '¿Eliminar docente?',
            html: 'Vas a eliminar a:<br><b><?php echo $nombre_docente; ?></b><br><small style="color:#64748b;">Esta acción no se puede deshacer.</small>',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#ef4444',
            cancelButtonColor: '#64748b',
            confirmButtonText: 'Sí, eliminar',
            cancelButtonText: 'Cancelar',
            reverseButtons: true,
            allowOutsideClick: false
        }).then((result) => {
            if (result.isConfirmed) {
                window.location.href = 'eliminardocente.php?id=<?php echo $id; ?>&confirmar=1';
            } else {
                window.location.href = 'listardocente.php';
            }
        });
    </script>
</body>
</html>
