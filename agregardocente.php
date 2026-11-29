<?php
session_start();
include('../conexion.php');
$mensaje = "";
$error = "";
if ($_SERVER['REQUEST_METHOD'] === 'POST') {$id_docente = mysqli_real_escape_string($conexion, trim($_POST['id_docente']));
    $nombres    = mysqli_real_escape_string($conexion, trim($_POST['nombres']));$sexo       = mysqli_real_escape_string($conexion, trim($_POST['sexo']));
    $celular    = mysqli_real_escape_string($conexion, trim($_POST['celular']));$area       = mysqli_real_escape_string($conexion, trim($_POST['area']));
    $tipo_select = trim($_POST['tipo']);
    if ($tipo_select === 'OTRO') {$tipo = mysqli_real_escape_string($conexion, trim($_POST['tipo_otro']));
    } else {
        $tipo = mysqli_real_escape_string($conexion,$tipo_select);
    }
    if (!empty($id_docente) && !empty($nombres)) {
        $check = mysqli_query($conexion, "SELECT ID_Docente FROM docentes WHERE ID_Docente = '$id_docente'");
        if (mysqli_num_rows($check) > 0) {$error = "El DNI o ID ingresado ya se encuentra registrado.";
        } else {
            $sql_insert = "INSERT INTO docentes (ID_Docente, Nombres_apellidos, Sexo, Celular, `Area/curso`, Tipo) 
                           VALUES ('$id_docente', '$nombres', '$sexo', '$celular', '$area', '$tipo')";
            if (mysqli_query($conexion,$sql_insert)) {
                header("Location: listardocente.php?exito=1");
                exit();
            } else {
                $error = "Error al registrar docente: " . mysqli_error($conexion);
            }
        }
    } else {
        $error = "El DNI/ID y los Nombres son obligatorios.";
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrar Docente - AIP Fátima</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">  
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Poppins', sans-serif; }
        body { background-color: #f1f5f9; color: #334155; min-height: 100vh; display: flex; justify-content: center; align-items: center; padding: 20px; }
        .form-container { background: white; padding: 30px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); width: 100%; max-width: 580px; }
        .form-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 20px; border-bottom: 2px solid #f1f5f9; padding-bottom: 12px; flex-wrap: wrap; gap: 10px; }
        .form-header h2 { font-size: 18px; color: #1e293b; display: flex; align-items: center; gap: 10px; }
        .header-acciones { display: flex; gap: 8px; align-items: center; }
        .btn-accion { background-color: #3b82f6; color: white; padding: 7px 12px; border-radius: 6px; text-decoration: none; font-size: 12px; font-weight: 500; display: inline-flex; align-items: center; gap: 6px; transition: 0.2s; }
        .btn-accion:hover { background-color: #2563eb; }
        .btn-secondary { background-color: #6366f1; }
        .btn-secondary:hover { background-color: #4f46e5; }
        .alert { padding: 12px; border-radius: 8px; font-size: 13px; margin-bottom: 18px; }
        .alert-danger { background: #fee2e2; color: #991b1b; }
        .form-group { margin-bottom: 16px; }
        .form-group label { display: block; font-size: 13px; font-weight: 500; margin-bottom: 6px; color: #475569; }
        .form-control { width: 100%; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 14px; outline: none; }
        .form-control:focus { border-color: #4f46e5; }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .btn-group { display: flex; gap: 12px; margin-top: 25px; }
        .btn-submit { flex: 1; background-color: #10b981; color: white; border: none; padding: 12px; border-radius: 8px; font-size: 14px; font-weight: 600; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px; transition: 0.2s; }
        .btn-submit:hover { background-color: #059669; }
    </style>
</head>
<body>
    <div class="form-container">
        <div class="form-header">
            <h2><i class="fa-solid fa-user-plus" style="color: #10b981;"></i> Registrar Nuevo Docente</h2>
            <div class="header-acciones">
                <a href="listardocente.php" class="btn-accion"><i class="fa-solid fa-list"></i> Ver Listado</a>
                <a href="../reportes/panel.php" class="btn-accion btn-secondary"><i class="fa-solid fa-house"></i> Panel Principal</a>
            </div>
        </div>
        <?php if (!empty($error)): ?>
            <div class="alert alert-danger"><i class="fa-solid fa-triangle-exclamation"></i> <?php echo $error; ?></div>
        <?php endif; ?>
        <form method="POST" action="">
            <div class="grid-2">
                <div class="form-group">
                    <label>DNI / ID del Docente *</label>
                    <input type="text" name="id_docente" class="form-control" placeholder="Ej: 45612378" required>
                </div>
                <div class="form-group">
                    <label>Nombres y Apellidos *</label>
                    <input type="text" name="nombres" class="form-control" placeholder="Apellidos, Nombres" required>
                </div>
            </div>
            <div class="grid-2">
                <div class="form-group">
                    <label>Sexo</label>
                    <select name="sexo" class="form-control">
                        <option value="Masculino">Masculino</option>
                        <option value="Femenino">Femenino</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Celular</label>
                    <input type="text" name="celular" class="form-control" placeholder="Opcional">
                </div>
            </div>
            <div class="form-group">
                <label>Área / Curso Principal</label>
                <input type="text" name="area" class="form-control" placeholder="Ej: EPT, Matemática, Comunicación...">
            </div>
            <div class="form-group">
                <label>Tipo / Cargo</label>
                <select name="tipo" id="select_tipo" class="form-control" onchange="evaluarCargo(this.value)">
                    <option value="DOCENTE POR HORAS">DOCENTE POR HORAS</option>
                    <option value="AUXILIAR DE LABORATORIO">AUXILIAR DE LABORATORIO</option>
                    <option value="AUXILIAR DE EDUCACIÓN">AUXILIAR DE EDUCACIÓN</option>
                    <option value="SECRETARIA">SECRETARIA</option>
                    <option value="PSICOLOGIA">BIBLIOTECA</option>
                    <option value="JEFE DE LABORATORIO">JEFE DE LABORATORIO</option>
                    <option value="SUBDIRECTORA">SUBDIRECTORA</option>
                    <option value="DIRECTOR">DIRECTOR</option>
                    <option value="PSICOLOGIA">SUBDIRECCION</option>
                    <option value="PSICOLOGIA">ARCHIVO Y CERTIFICACION</option>
                    <option value="COORDINADORA TOE">COORDINADORA TOE</option>
                    <option value="PSICOLOGIA">PSICOLOGIA</option>
                    <option value="OTRO">-- OTRO (Especificar) --</option>
                </select>
            </div>
            <div class="form-group" id="grupo_tipo_otro" style="display: none;">
                <label>Escriba el nuevo Cargo / Función *</label>
                <input type="text" name="tipo_otro" id="input_tipo_otro" class="form-control" placeholder="Escriba el cargo correspondiente...">
            </div>
            <div class="btn-group">
                <button type="submit" class="btn-submit">
                    <i class="fa-solid fa-floppy-disk"></i> Registrar Docente
                </button>
            </div>
        </form>
    </div>
    <script>
        function evaluarCargo(valor) {
            let divOtro = document.getElementById('grupo_tipo_otro');
            let inputOtro = document.getElementById('input_tipo_otro');
            if (valor === 'OTRO') {
                divOtro.style.display = 'block';
                inputOtro.required = true;
                inputOtro.focus();
            } else {
                divOtro.style.display = 'none';
                inputOtro.required = false;
                inputOtro.value = '';
            }
        }
    </script>
</body>
</html>