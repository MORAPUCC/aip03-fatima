<?php
session_start();
include('conexion.php');
$mensaje = "";
$error = "";
$id_recurso = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($id_recurso === 0) {
    header("Location: listarequipos.php");
    exit();
}
// Cargar lista de docentes
$sql_profesores = "SELECT ID_Docente AS id_docente, Nombres_apellidos AS nombre_completo FROM docentes ORDER BY Nombres_apellidos ASC";
$res_profesores = mysqli_query($conexion, $sql_profesores);
// Procesar edición
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $codigo          = mysqli_real_escape_string($conexion, trim($_POST['codigo']));
    $tipo            = mysqli_real_escape_string($conexion, trim($_POST['tipo']));
    $caracteristicas = mysqli_real_escape_string($conexion, trim($_POST['caracteristicas']));
    $area            = mysqli_real_escape_string($conexion, trim($_POST['area_referencia']));
    $estado          = mysqli_real_escape_string($conexion, trim($_POST['estado']));
    // 1. Actualizar recurso principal
    $sql_update = "UPDATE recurso_tecnologico SET 
                    Codigo = '$codigo',
                    Tipo = '$tipo',
                    Caracteristicas = '$caracteristicas',
                    Area_referencia = '$area',
                    Estado = '$estado'
                   WHERE ID_Recurso = $id_recurso";
    if (mysqli_query($conexion, $sql_update)) {
        // 2. Si es Laptop, actualizar o registrar en laptop_detalle
        if ($tipo === 'Laptop') {
            $es_predeterminado = mysqli_real_escape_string($conexion, $_POST['es_predeterminado'] ?? 'No');
            $profesor          = mysqli_real_escape_string($conexion, trim($_POST['profesor_predeterminado'] ?? ''));
            $accesorios        = mysqli_real_escape_string($conexion, trim($_POST['accesorios'] ?? ''));
            $check = mysqli_query($conexion, "SELECT ID_Laptop FROM laptop_detalle WHERE ID_Recurso = $id_recurso");
            if (mysqli_num_rows($check) > 0) {
                $sql_laptop = "UPDATE laptop_detalle SET 
                                    es_predeterminado = '$es_predeterminado',
                                    profesor_predeterminado = " . ($profesor ? "'$profesor'" : "NULL") . ",
                                    accesorios = " . ($accesorios ? "'$accesorios'" : "NULL") . "
                                WHERE ID_Recurso = $id_recurso";
            } else {
                $sql_laptop = "INSERT INTO laptop_detalle (ID_Recurso, es_predeterminado, profesor_predeterminado, accesorios) 
                               VALUES ($id_recurso, '$es_predeterminado', " . ($profesor ? "'$profesor'" : "NULL") . ", " . ($accesorios ? "'$accesorios'" : "NULL") . ")";
            }
            mysqli_query($conexion, $sql_laptop);
        }

        header("Location: listarequipos.php?msg=editado");
        exit();
    } else {
        $error = "Error al actualizar: " . mysqli_error($conexion);
    }
}

// Consultar datos actuales del recurso y su detalle
$sql_datos = "SELECT r.*, l.es_predeterminado, l.profesor_predeterminado, l.accesorios 
              FROM recurso_tecnologico r 
              LEFT JOIN laptop_detalle l ON r.ID_Recurso = l.ID_Recurso 
              WHERE r.ID_Recurso = $id_recurso";
$res_datos = mysqli_query($conexion, $sql_datos);
$equipo = mysqli_fetch_assoc($res_datos);
if (!$equipo) {
    header("Location: listarequipos.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar Recurso Tecnológico - AIP Fátima</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Poppins', sans-serif; }
        body { background-color: #f1f5f9; color: #334155; min-height: 100vh; padding: 30px 20px; }
        .container { max-width: 700px; margin: 0 auto; background: white; padding: 25px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); }
        .header-actions { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; border-bottom: 2px solid #f1f5f9; padding-bottom: 15px; }
        .header-actions h2 { font-size: 20px; color: #1e293b; display: flex; align-items: center; gap: 10px; }
        .btn-panel { background-color: #64748b; color: white; padding: 8px 14px; border-radius: 6px; text-decoration: none; font-size: 13px; font-weight: 500; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 5px; color: #475569; }
        .form-control { width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 14px; outline: none; }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .box-laptop { background: #f8fafc; border: 1px dashed #6366f1; padding: 15px; border-radius: 8px; margin-top: 15px; display: <?php echo ($equipo['Tipo'] === 'Laptop') ? 'block' : 'none'; ?>; }
        .btn-update { background-color: #f59e0b; color: white; border: none; padding: 12px 20px; border-radius: 6px; font-size: 14px; cursor: pointer; width: 100%; font-weight: 600; margin-top: 15px; }
        .btn-update:hover { background-color: #d97706; }
        .alert { padding: 12px; border-radius: 8px; font-size: 13px; margin-bottom: 18px; background: #fee2e2; color: #991b1b; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header-actions">
            <h2><i class="fa-solid fa-pen-to-square" style="color: #f59e0b;"></i> Editar Recurso</h2> 
            <a href="listarequipos.php" class="btn-panel"><i class="fa-solid fa-arrow-left"></i> Volver</a>
        </div>
        <?php if (!empty($error)): ?>
            <div class="alert"><i class="fa-solid fa-triangle-exclamation"></i> <?php echo $error; ?></div>
        <?php endif; ?>

        <form method="POST" action="">
            <div class="grid-2">
                <div class="form-group">
                    <label>Código del Equipo *</label>
                    <input type="text" name="codigo" class="form-control" value="<?php echo htmlspecialchars($equipo['Codigo'] ?? ''); ?>" required>
                </div>
                <div class="form-group">
                    <label>Tipo de Recurso *</label>
                    <select name="tipo" id="tipo_equipo" class="form-control" required onchange="toggleLaptopFields()">
                        <option value="Laptop" <?php echo ($equipo['Tipo'] === 'Laptop') ? 'selected' : ''; ?>>Laptop</option>
                        <option value="Proyector" <?php echo ($equipo['Tipo'] === 'Proyector') ? 'selected' : ''; ?>>Proyector</option>
                        <option value="Control" <?php echo ($equipo['Tipo'] === 'Control') ? 'selected' : ''; ?>>Control de TV / Proyector</option>
                    </select>
                </div>
            </div>
            <div class="grid-2">
                <div class="form-group">
                    <label>Área de Referencia / Ubicación</label>
                    <input type="text" name="area_referencia" class="form-control" value="<?php echo htmlspecialchars($equipo['Area_referencia'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label>Estado</label>
                    <select name="estado" class="form-control">
                        <option value="Disponible" <?php echo ($equipo['Estado'] === 'Disponible') ? 'selected' : ''; ?>>Disponible</option>
                        <option value="Mantenimiento" <?php echo ($equipo['Estado'] === 'Mantenimiento') ? 'selected' : ''; ?>>Mantenimiento</option>
                        <option value="Prestado" <?php echo ($equipo['Estado'] === 'Prestado') ? 'selected' : ''; ?>>Prestado</option>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label>Características / Descripción</label>
                <input type="text" name="caracteristicas" class="form-control" value="<?php echo htmlspecialchars($equipo['Caracteristicas'] ?? ''); ?>">
            </div>

            <!-- Campos específicos para Laptop -->
            <div id="seccion_laptop" class="box-laptop">
                <h4 style="font-size: 14px; color: #4338ca; margin-bottom: 10px;"><i class="fa-solid fa-laptop"></i> Configuración de Asignación de Laptop</h4>
                <div class="grid-2">
                    <div class="form-group">
                        <label>¿Es asignada a un docente fijo?</label>
                        <select name="es_predeterminado" id="es_predeterminado" class="form-control" onchange="toggleProfesorField()">
                            <option value="No" <?php echo ($equipo['es_predeterminado'] === 'No' || empty($equipo['es_predeterminado'])) ? 'selected' : ''; ?>>No (Uso común / Rotativa)</option>
                            <option value="Si" <?php echo ($equipo['es_predeterminado'] === 'Si') ? 'selected' : ''; ?>>Sí (Asignada a docente)</option>
                        </select>
                    </div>
                    <div class="form-group" id="grupo_profesor" style="display: <?php echo ($equipo['es_predeterminado'] === 'Si') ? 'block' : 'none'; ?>;">
                        <label>Profesor Predeterminado</label>
                        <select name="profesor_predeterminado" class="form-control">
                            <option value="">-- Seleccionar Docente --</option>
                            <?php if ($res_profesores): ?>
                                <?php while ($p = mysqli_fetch_assoc($res_profesores)): ?>
                                    <option value="<?php echo htmlspecialchars($p['nombre_completo']); ?>" <?php echo ($equipo['profesor_predeterminado'] === $p['nombre_completo']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($p['nombre_completo']); ?>
                                    </option>
                                <?php endwhile; ?>
                            <?php endif; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label>Accesorios Asignados (Opcional)</label>
                    <input type="text" name="accesorios" class="form-control" value="<?php echo htmlspecialchars($equipo['accesorios'] ?? ''); ?>">
                </div>
            </div>
            <button type="submit" class="btn-update"><i class="fa-solid fa-floppy-disk"></i> Actualizar Recurso</button>
        </form>
    </div>
    <script>
        function toggleLaptopFields() {
            var tipo = document.getElementById('tipo_equipo').value;
            var box = document.getElementById('seccion_laptop');
            box.style.display = (tipo === 'Laptop') ? 'block' : 'none';
        }
        function toggleProfesorField() {
            var predet = document.getElementById('es_predeterminado').value;
            var profBox = document.getElementById('grupo_profesor');
            profBox.style.display = (predet === 'Si') ? 'block' : 'none';
        }
    </script>
</body>
</html>
