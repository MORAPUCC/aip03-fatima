<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
include('../conexion.php');

$mensaje = "";
$error = "";
date_default_timezone_set('America/Lima');
$fecha_actual = date('Y-m-d');
$hora_actual  = date('H:i');

// 1. Obtener lista de Aulas
$sql_aulas = "SELECT * FROM aula ORDER BY Nombre ASC";
$res_aulas = mysqli_query($conexion, $sql_aulas);

// 2. Obtener lista de Docentes
$sql_docentes = "SELECT ID_Docente, Nombres_apellidos FROM docentes ORDER BY Nombres_apellidos ASC";
$res_docentes = mysqli_query($conexion, $sql_docentes);

// 3. Obtener Laptops Disponibles
$sql_laptops = "SELECT ID_Recurso, Codigo FROM recurso_tecnologico WHERE Tipo = 'Laptop' AND Estado = 'Disponible' ORDER BY CAST(Codigo AS UNSIGNED) ASC, Codigo ASC";
$res_laptops = mysqli_query($conexion, $sql_laptops);

// ==========================================
// PROCESAR GUARDADO DE RESERVA (POST)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_aula    = intval($_POST['id_aula']);
    $id_docente = intval($_POST['id_docente']);
    $turno      = mysqli_real_escape_string($conexion, $_POST['turno']);
    $fecha_res  = mysqli_real_escape_string($conexion, $_POST['fecha_reserva']);
    $hora_inicio= mysqli_real_escape_string($conexion, $_POST['hora_inicio']);
    $hora_fin   = mysqli_real_escape_string($conexion, $_POST['hora_fin']);
    $obs        = mysqli_real_escape_string($conexion, trim($_POST['observaciones']));
    
    $laptops_seleccionadas = isset($_POST['laptops']) ? $_POST['laptops'] : [];

    // VALIDACIÓN DE HORARIOS EN PHP (BACKEND)
    $valido = true;
    if ($turno === 'Mañana') {
        if ($hora_inicio < '07:00' || $hora_fin > '12:50') {
            $error = "Error: En el Turno Mañana el horario permitido es estrictamente entre 07:00 AM y 12:50 PM.";
            $valido = false;
        }
    } elseif ($turno === 'Tarde') {
        if ($hora_inicio < '13:00' || $hora_fin > '18:30') {
            $error = "Error: En el Turno Tarde el horario permitido es estrictamente entre 01:00 PM y 06:30 PM.";
            $valido = false;
        }
    }

    if ($valido && $id_aula > 0 && $id_docente > 0) {
        $cant_laps = count($laptops_seleccionadas);
        $nota_reserva = "Apartado por Docente ID #$id_docente | Horario: $hora_inicio a $hora_fin | Laptops prestadas: $cant_laps";
        if (!empty($obs)) {
            $nota_reserva .= " | Nota: " . $obs;
        }

        // Insertar préstamo/reserva
        $sql_reserva = "INSERT INTO prestamo (ID_Docente, ID_Aula, Fecha, Hora, Turno, Observaciones, Estado) 
                        VALUES ('$id_docente', '$id_aula', '$fecha_res', '$hora_inicio', '$turno', '$nota_reserva', 'Apartado')";

        if (mysqli_query($conexion, $sql_reserva)) {
            $id_nuevo_prestamo = mysqli_insert_id($conexion);

            if (!empty($laptops_seleccionadas)) {
                foreach ($laptops_seleccionadas as $id_recurso) {
                    $id_rec = intval($id_recurso);
                    if ($id_rec > 0) {
                        mysqli_query($conexion, "INSERT INTO detalle_prestamo (ID_Prestamo, ID_Recurso, Estado_devuelto) VALUES ('$id_nuevo_prestamo', '$id_rec', 0)");
                        mysqli_query($conexion, "UPDATE recurso_tecnologico SET Estado = 'Prestado' WHERE ID_Recurso = '$id_rec'");
                    }
                }
            }

            header("Location: ../reportes/panel.php?exito_reserva=1");
            exit();
        } else {
            $error = "Error al guardar la reserva: " . mysqli_error($conexion);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Apartado de Aula - AIP Fátima</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Poppins', sans-serif; }
        body { background-color: #f1f5f9; color: #334155; min-height: 100vh; padding: 25px 20px; }
        .container { max-width: 900px; margin: 0 auto; background: white; padding: 30px; border-radius: 14px; box-shadow: 0 4px 20px rgba(0,0,0,0.05); }
        .form-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 25px; border-bottom: 2px solid #f1f5f9; padding-bottom: 15px; }
        .form-header h2 { font-size: 20px; color: #1e293b; display: flex; align-items: center; gap: 10px; }
        .btn-panel { background-color: #6366f1; color: white; padding: 8px 14px; border-radius: 6px; text-decoration: none; font-size: 13px; font-weight: 500; display: inline-flex; align-items: center; gap: 6px; }
        .alert { padding: 12px; border-radius: 8px; font-size: 13px; margin-bottom: 18px; }
        .alert-danger { background: #fee2e2; color: #991b1b; }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .grid-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 15px; }
        .form-group { margin-bottom: 18px; }
        .form-group label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 6px; color: #475569; }
        .form-control { width: 100%; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 14px; outline: none; }
        .form-control:focus { border-color: #6366f1; }
        .horario-info { font-size: 11px; color: #64748b; font-weight: 500; margin-top: 4px; display: block; }

        .laptops-section { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 18px; margin-bottom: 20px; }
        .laptops-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; flex-wrap: wrap; gap: 10px; }
        .btn-select-all { background: #3b82f6; color: white; border: none; padding: 6px 12px; border-radius: 6px; font-size: 12px; font-weight: 600; cursor: pointer; }
        .btn-deselect-all { background: #ef4444; color: white; border: none; padding: 6px 12px; border-radius: 6px; font-size: 12px; font-weight: 600; cursor: pointer; margin-left: 6px; }
        
        .chips-grid { display: flex; flex-wrap: wrap; gap: 8px; max-height: 250px; overflow-y: auto; padding: 4px; }
        .chip-box { display: inline-flex; align-items: center; gap: 6px; background: white; border: 1px solid #cbd5e1; padding: 7px 12px; border-radius: 6px; font-size: 13px; font-weight: 600; color: #334155; cursor: pointer; }
        .counter-badge { background: #e0e7ff; color: #3730a3; padding: 2px 8px; border-radius: 12px; font-size: 12px; font-weight: 700; }

        .btn-submit { width: 100%; background-color: #f59e0b; color: white; border: none; padding: 14px; border-radius: 8px; font-size: 15px; font-weight: 600; cursor: pointer; margin-top: 10px; }
        .btn-submit:hover { background-color: #d97706; }
    </style>
</head>
<body>
    <div class="container">
        <div class="form-header">
            <h2><i class="fa-solid fa-calendar-check" style="color: #f59e0b;"></i> Apartar / Reservar Aula</h2>
            <a href="../reportes/panel.php" class="btn-panel"><i class="fa-solid fa-house"></i> Volver al Panel</a>
        </div>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger"><i class="fa-solid fa-triangle-exclamation"></i> <?php echo $error; ?></div>
        <?php endif; ?>

        <form method="POST" action="" onsubmit="return validarHorario()">
            <div class="grid-2">
                <div class="form-group">
                    <label><i class="fa-solid fa-door-open" style="color:#6366f1;"></i> Seleccionar Aula</label>
                    <select name="id_aula" class="form-control" required>
                        <option value="">-- Seleccione el Aula --</option>
                        <?php if ($res_aulas): ?>
                            <?php while($a = mysqli_fetch_assoc($res_aulas)): ?>
                                <option value="<?php echo $a['ID_Aula']; ?>"><?php echo htmlspecialchars($a['Nombre']); ?></option>
                            <?php endwhile; ?>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label><i class="fa-solid fa-user-tie" style="color:#6366f1;"></i> Profesor / Docente</label>
                    <select name="id_docente" class="form-control" required>
                        <option value="">-- Seleccione el Profesor --</option>
                        <?php if ($res_docentes): ?>
                            <?php while($d = mysqli_fetch_assoc($res_docentes)): ?>
                                <option value="<?php echo $d['ID_Docente']; ?>"><?php echo htmlspecialchars($d['Nombres_apellidos']); ?></option>
                            <?php endwhile; ?>
                        <?php endif; ?>
                    </select>
                </div>
            </div>

            <div class="grid-3">
                <div class="form-group">
                    <label>Turno</label>
                    <select name="turno" id="select_turno" class="form-control" onchange="ajustarLimitesTurno()">
                        <option value="Mañana">Mañana (7:00 AM - 12:50 PM)</option>
                        <option value="Tarde">Tarde (1:00 PM - 6:30 PM)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Hora Inicio</label>
                    <input type="time" name="hora_inicio" id="hora_inicio" class="form-control" value="07:00" required>
                </div>
                <div class="form-group">
                    <label>Hora Fin (Límite Turno)</label>
                    <input type="time" name="hora_fin" id="hora_fin" class="form-control" value="12:50" required>
                    <span class="horario-info" id="txt_limite">Máximo hasta 12:50 PM</span>
                </div>
            </div>

            <div class="form-group">
                <label><i class="fa-regular fa-calendar"></i> Fecha de Reserva</label>
                <input type="date" name="fecha_reserva" class="form-control" value="<?php echo $fecha_actual; ?>" required>
            </div>

            <!-- SECCIÓN DE SELECCIÓN DE LAPTOPS -->
            <div class="laptops-section">
                <div class="laptops-header">
                    <div>
                        <strong style="font-size:14px;"><i class="fa-solid fa-laptop" style="color:#3b82f6;"></i> Laptops Prestadas para el Turno Completo</strong>
                        <span class="counter-badge" id="lbl_contador">0 seleccionadas</span>
                    </div>
                    <div>
                        <button type="button" class="btn-select-all" onclick="marcarTodas(true)">Seleccionar Todas</button>
                        <button type="button" class="btn-deselect-all" onclick="marcarTodas(false)">Desmarcar</button>
                    </div>
                </div>

                <div class="chips-grid">
                    <?php 
                    if ($res_laptops && mysqli_num_rows($res_laptops) > 0) {
                        while ($l = mysqli_fetch_assoc($res_laptops)) {
                            echo '<label class="chip-box">';
                            echo '<input type="checkbox" name="laptops[]" value="'.$l['ID_Recurso'].'" class="chk-laptop" onchange="actualizarContador()">';
                            echo '<i class="fa-solid fa-laptop" style="color:#3b82f6;"></i> Laptop N° '.$l['Codigo'];
                            echo '</label>';
                        }
                    } else {
                        echo '<small style="color:#94a3b8;">No hay laptops disponibles</small>';
                    }
                    ?>
                </div>
            </div>

            <div class="form-group">
                <label>Observaciones / Nota adicional</label>
                <textarea name="observaciones" class="form-control" rows="2" placeholder="Ej: Se llevan las laptops para todo el turno de la mañana..."></textarea>
            </div>

            <button type="submit" class="btn-submit">
                <i class="fa-solid fa-bookmark"></i> Guardar Apartado por Turno
            </button>
        </form>
    </div>

    <script>
        function ajustarLimitesTurno() {
            let turno = document.getElementById('select_turno').value;
            let horaInicio = document.getElementById('hora_inicio');
            let horaFin = document.getElementById('hora_fin');
            let txtLimite = document.getElementById('txt_limite');

            if (turno === 'Mañana') {
                horaInicio.value = "07:00";
                horaFin.value = "12:50";
                txtLimite.innerText = "Máximo hasta 12:50 PM";
            } else {
                horaInicio.value = "13:00";
                horaFin.value = "18:30";
                txtLimite.innerText = "Máximo hasta 06:30 PM";
            }
        }

        function validarHorario() {
            let turno = document.getElementById('select_turno').value;
            let inicio = document.getElementById('hora_inicio').value;
            let fin = document.getElementById('hora_fin').value;

            if (turno === 'Mañana') {
                if (inicio < "07:00" || fin > "12:50") {
                    alert("¡Atención! En la mañana el horario debe estar entre 07:00 AM y 12:50 PM.");
                    return false;
                }
            } else if (turno === 'Tarde') {
                if (inicio < "13:00" || fin > "18:30") {
                    alert("¡Atención! En la tarde el horario debe estar entre 01:00 PM y 06:30 PM.");
                    return false;
                }
            }

            if (inicio >= fin) {
                alert("La hora de inicio no puede ser mayor o igual a la hora de fin.");
                return false;
            }
            return true;
        }

        function marcarTodas(estado) {
            let checkboxes = document.querySelectorAll('.chk-laptop');
            checkboxes.forEach(chk => chk.checked = estado);
            actualizarContador();
        }

        function actualizarContador() {
            let marcadas = document.querySelectorAll('.chk-laptop:checked').length;
            document.getElementById('lbl_contador').innerText = marcadas + " seleccionadas";
        }
    </script>
</body>
</html>