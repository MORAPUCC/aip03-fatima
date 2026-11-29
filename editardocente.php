<?php
session_start();
include('../conexion.php');
$mensaje = "";
$error = "";
// Obtener el ID del docente desde la URL
$id = isset($_GET['id']) ? mysqli_real_escape_string($conexion,$_GET['id']) : '';
if (empty($id)) {
    header("Location: listar.php");
    exit();
}
// Procesar el formulario cuando se presiona "Guardar Cambios"
if ($_SERVER['REQUEST_METHOD'] === 'POST') {$nombres = mysqli_real_escape_string($conexion, trim($_POST['nombres']));
    $sexo    = mysqli_real_escape_string($conexion, trim($_POST['sexo']));$celular = mysqli_real_escape_string($conexion, trim($_POST['celular']));
    $area    = mysqli_real_escape_string($conexion, trim($_POST['area']));$tipo    = mysqli_real_escape_string($conexion, trim($_POST['tipo']));
    if (!empty($nombres)) {$sql_update = "UPDATE docentes SET 
                        Nombres_apellidos = '$nombres', 
                        Sexo = '$sexo', 
                        Celular = '$celular', 
                        `Area/curso` = '$area', 
                        Tipo = '$tipo' 
                       WHERE ID_Docente = '$id'";

        if (mysqli_query($conexion,$sql_update)) {
            header("Location: listardocente.php?actualizado=ok");
            exit();
        } else {
            $error = "Error al actualizar los datos: " . mysqli_error($conexion);
        }
    } else {
        $error = "El campo de Nombres y Apellidos no puede estar vacío.";
    }
}
// Consultar los datos actuales del docente
$sql_docente = "SELECT * FROM docentes WHERE ID_Docente = '$id'";
$resultado = mysqli_query($conexion,$sql_docente);
if (!$resultado || mysqli_num_rows($resultado) == 0) {    header("Location: listar.php");
    exit();
}
$d = mysqli_fetch_assoc($resultado);
// Obtener cursos para el datalist
$sql_cursos = "SELECT DISTINCT `Area/curso` FROM docentes WHERE `Area/curso` != '' AND `Area/curso` IS NOT NULL ORDER BY `Area/curso` ASC";
$res_cursos = mysqli_query($conexion,$sql_cursos);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar Docente - AIP Fátima</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">  
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Poppins', sans-serif; }
        body { background-color: #f1f5f9; color: #334155; min-height: 100vh; display: flex; justify-content: center; align-items: center; padding: 20px; }
        
        .form-container { background: white; padding: 30px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); width: 100%; max-width: 550px; }
        
        .form-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 20px; border-bottom: 2px solid #f1f5f9; padding-bottom: 12px; }
        .form-header h2 { font-size: 18px; color: #1e293b; display: flex; align-items: center; gap: 10px; }
        
        .btn-cancel { background-color: #64748b; color: white; padding: 7px 12px; border-radius: 6px; text-decoration: none; font-size: 12px; font-weight: 500; display: flex; align-items: center; gap: 6px; }
        .btn-cancel:hover { background-color: #475569; }
        
        .alert { padding: 12px; border-radius: 8px; font-size: 13px; margin-bottom: 18px; }
        .alert-danger { background: #fee2e2; color: #991b1b; }
        
        .form-group { margin-bottom: 16px; }
        .form-group label { display: block; font-size: 13px; font-weight: 500; margin-bottom: 6px; color: #475569; }
        .form-control { width: 100%; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 14px; outline: none; }
        .form-control:focus { border-color: #4f46e5; }
        .form-control:disabled { background: #f8fafc; color: #94a3b8; }
        
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        
        .btn-group { display: flex; gap: 12px; margin-top: 25px; }
        .btn-submit { flex: 1; background-color: #2563eb; color: white; border: none; padding: 12px; border-radius: 8px; font-size: 14px; font-weight: 600; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px; }
        .btn-submit:hover { background-color: #1d4ed8; }
    </style>
</head>
<body>

    <div class="form-container">
        <div class="form-header">
            <h2><i class="fa-solid fa-user-pen" style="color: #2563eb;"></i> Editar: #<?php echo htmlspecialchars($d['ID_Docente']); ?></h2>
            <a href="listardocente.php" class="btn-cancel">
                <i class="fa-solid fa-arrow-left"></i> Cancelar
            </a>
        </div>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger">
                <i class="fa-solid fa-triangle-exclamation"></i> <?php echo $error; ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="">
            <div class="grid-2">
                <div class="form-group">
                    <label>ID / DNI</label>
                    <input type="text" class="form-control" value="<?php echo htmlspecialchars($d['ID_Docente']); ?>" disabled>
                </div>
                <div class="form-group">
                    <label>Nombres y Apellidos *</label>
                    <input type="text" name="nombres" class="form-control" value="<?php echo htmlspecialchars($d['Nombres_apellidos']); ?>" required>
                </div>
            </div>

            <div class="grid-2">
                <div class="form-group">
                    <label>Sexo</label>
                    <select name="sexo" class="form-control">
                        <option value="Masculino" <?php echo ($d['Sexo'] == 'Masculino') ? 'selected' : ''; ?>>Masculino</option>
                        <option value="Femenino" <?php echo ($d['Sexo'] == 'Femenino') ? 'selected' : ''; ?>>Femenino</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Celular</label>
                    <input type="text" name="celular" class="form-control" value="<?php echo htmlspecialchars($d['Celular']); ?>">
                </div>
            </div>

            <div class="form-group">
                <label>Área / Curso</label>
                <input type="text" name="area" list="lista-cursos" class="form-control" value="<?php echo htmlspecialchars($d['Area/curso']); ?>">
                <datalist id="lista-cursos">
                    <?php while ($c = mysqli_fetch_assoc($res_cursos)): ?>
                        <?php if (!empty(trim($c['Area/curso']))): ?>
                            <option value="<?php echo htmlspecialchars($c['Area/curso']); ?>">
                        <?php endif; ?>
                    <?php endwhile; ?>
                </datalist>
            </div>

            <div class="form-group">
                <label>Tipo / Cargo</label>
                <select name="tipo" class="form-control">
                    <?php 
                        $tipos_array = [
                            "DOCENTE POR HORAS", "AUXILIAR DE LABORATORIO", "AUXILIAR DE EDUCACIÓN", 
                            "SECRETARIA", "JEFE DE LABORATORIO", "SUBDIRECTORA", 
                            "SUBDIRECTORA ADMINISTRATIVA", "DIRECTOR", "CERTIFICACIÓN", 
                            "CONTADURIA", "BIBLIOTECA", "COORDINADORA TOE", "PSICOLOGIA"
                        ];
                        foreach ($tipos_array as $t) {$selected = ($d['Tipo'] ==$t) ? 'selected' : '';
                            echo "<option value=\"$t\" $selected>$t</option>";
                        }
                    ?>
                </select>
            </div>
            <div class="btn-group">
                <button type="submit" class="btn-submit">
                    <i class="fa-solid fa-floppy-disk"></i> Guardar Cambios
                </button>
            </div>
        </form>
    </div>
</body>
</html>