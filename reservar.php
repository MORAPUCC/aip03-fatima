<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
include('conexion.php');
$mensaje = "";
$error = "";
date_default_timezone_set('America/Lima');
$fecha_actual = date('Y-m-d');
$hora_actual  = date('H:i');

// Asegurar automáticamente que Observaciones soporte textos largos (TEXT)
@mysqli_query($conexion, "ALTER TABLE reserva_aula MODIFY Observaciones TEXT NULL");

// 1. Obtener Aulas
$sql_aulas = "SELECT ID_Aula, Numero_aula, Numero_laptops FROM aula ORDER BY Numero_aula ASC";
$res_aulas = mysqli_query($conexion, $sql_aulas);

$aulas_lista = [];
$mapa_num_a_id = [];
if ($res_aulas) {
    while ($au = mysqli_fetch_assoc($res_aulas)) {
        $aulas_lista[] = $au;
        $num_limpio = strtoupper(trim($au['Numero_aula']));
        $mapa_num_a_id[$num_limpio] = intval($au['ID_Aula']);
    }
}

// 2. Obtener Docentes
$sql_docentes = "SELECT ID_Docente, Nombres_apellidos FROM docentes ORDER BY Nombres_apellidos ASC";
$res_docentes = mysqli_query($conexion, $sql_docentes);

// 3. Obtener Accesorios (Proyectores, Controles TV, etc.)
$sql_accesorios = "SELECT ID_Recurso, Codigo, Tipo, Estado FROM recurso_tecnologico WHERE LOWER(TRIM(Tipo)) != 'laptop' ORDER BY Tipo ASC, Codigo ASC";
$res_accesorios = mysqli_query($conexion, $sql_accesorios);

$lista_accesorios = [];
if ($res_accesorios) {
    while ($acc = mysqli_fetch_assoc($res_accesorios)) {
        $lista_accesorios[] = $acc;
    }
}

// 4. Obtener Laptops clasificadas por ID_Aula o Numero_aula
$sql_laptops = "SELECT * FROM recurso_tecnologico WHERE LOWER(TRIM(Tipo)) = 'laptop' ORDER BY CAST(Codigo AS UNSIGNED) ASC, Codigo ASC";
$res_laptops = mysqli_query($conexion, $sql_laptops);

$todas_las_laptops = [];
$laptops_por_aula  = [];

if ($res_laptops) {
    while ($lap = mysqli_fetch_assoc($res_laptops)) {
        $todas_las_laptops[] = $lap;
        
        $id_a = 0;
        foreach (['ID_Aula', 'id_aula', 'ID_aula'] as $key) {
            if (isset($lap[$key]) && !empty($lap[$key])) {
                $id_a = intval($lap[$key]);
                break;
            }
        }

        if ($id_a === 0 && !empty($lap['Numero_aula'])) {
            $n_lap = strtoupper(trim($lap['Numero_aula']));
            if (isset($mapa_num_a_id[$n_lap])) {
                $id_a = $mapa_num_a_id[$n_lap];
            }
        }

        if ($id_a > 0) {
            if (!isset($laptops_por_aula[$id_a])) {
                $laptops_por_aula[$id_a] = [];
            }
            $laptops_por_aula[$id_a][] = $lap;
        }
    }
}

// 5. Obtener Reservas Activas ('Apartada') con los IDs de recursos reservados por fecha/hora
$reservas_activas = [];
$sql_res_act = "SELECT r.ID_Reserva, r.ID_Aula, r.Fecha, r.Hora_inicio, r.Hora_fin, r.Observaciones, d.Nombres_apellidos 
                FROM reserva_aula r 
                LEFT JOIN docentes d ON r.ID_Docente = d.ID_Docente 
                WHERE r.Estado_devolucion = 'Apartada'
                ORDER BY r.Hora_inicio ASC";
$q_res_act = @mysqli_query($conexion, $sql_res_act);
if ($q_res_act) {
    while ($ra = mysqli_fetch_assoc($q_res_act)) {
        $ids_reservados = [];
        if (!empty($ra['Observaciones']) && preg_match('/\[IDS:([0-9,]+)\]/', $ra['Observaciones'], $matches)) {
            $ids_reservados = array_map('intval', explode(',', $matches[1]));
        }
        $ra['ids_recursos'] = $ids_reservados;
        $reservas_activas[] = $ra;
    }
}

// PROCESAR GUARDADO DE RESERVA
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_aula     = intval($_POST['id_aula']);
    $id_docente  = intval($_POST['id_docente']);
    $turno       = mysqli_real_escape_string($conexion, $_POST['turno']);
    $fecha_res   = mysqli_real_escape_string($conexion, $_POST['fecha_reserva']);
    $hora_inicio = mysqli_real_escape_string($conexion, $_POST['hora_inicio']);
    $hora_fin    = mysqli_real_escape_string($conexion, $_POST['hora_fin']);
    $obs         = trim($_POST['observaciones']);
    
    $laptops_seleccionadas     = isset($_POST['laptops']) && is_array($_POST['laptops']) ? $_POST['laptops'] : [];
    $accesorios_fijos          = isset($_POST['accesorios_fijos']) && is_array($_POST['accesorios_fijos']) ? $_POST['accesorios_fijos'] : [];
    $accesorios_recursos_ids   = isset($_POST['accesorios_recursos']) && is_array($_POST['accesorios_recursos']) ? $_POST['accesorios_recursos'] : [];

    // Validación de campos y horarios
    $valido = true;
    if ($id_aula <= 0) {
        $error = "Por favor selecciona un aula válida.";
        $valido = false;
    } elseif ($id_docente <= 0) {
        $error = "Por favor selecciona un docente válido.";
        $valido = false;
    } elseif ($turno === 'Mañana' && ($hora_inicio < '07:00' || $hora_fin > '12:50')) {
        $error = "Horario no permitido. El turno Mañana es de 07:00 AM a 12:50 PM.";
        $valido = false;
    } elseif ($turno === 'Tarde' && ($hora_inicio < '13:00' || $hora_fin > '18:30')) {
        $error = "Horario no permitido. El turno Tarde es de 01:00 PM (13:00) a 06:30 PM (18:30).";
        $valido = false;
    } elseif ($hora_inicio >= $hora_fin) {
        $error = "La hora de inicio no puede ser mayor o igual a la hora de fin.";
        $valido = false;
    }

    // Validación de cruce de aula ocupada en la misma fecha y horario
    if ($valido) {
        $q_cruce = mysqli_query($conexion, "SELECT r.Hora_inicio, r.Hora_fin, d.Nombres_apellidos 
                                             FROM reserva_aula r 
                                             LEFT JOIN docentes d ON r.ID_Docente = d.ID_Docente
                                             WHERE r.ID_Aula = '$id_aula' 
                                             AND r.Fecha = '$fecha_res' 
                                             AND r.Estado_devolucion = 'Apartada'
                                             AND ('$hora_inicio' < r.Hora_fin AND '$hora_fin' > r.Hora_inicio)");
        if ($q_cruce && mysqli_num_rows($q_cruce) > 0) {
            $cruce = mysqli_fetch_assoc($q_cruce);
            $doc_ocup = $cruce['Nombres_apellidos'] ?? 'otro docente';
            $h_ini_c = substr($cruce['Hora_inicio'], 0, 5);
            $h_fin_c = substr($cruce['Hora_fin'], 0, 5);
            $error = "Esta aula ya está apartada por $doc_ocup de $h_ini_c a $h_fin_c. Puedes apartarla después de las $h_fin_c.";
            $valido = false;
        }
    }

    if ($valido) {
        $es_hoy = ($fecha_res === $fecha_actual);

        // 1. Recopilar laptops seleccionadas (solo marcar Prestado físico si la reserva es HOY)
        $ids_laptops_validos = [];
        $codigos_laptops_txt = [];

        foreach ($laptops_seleccionadas as $id_lap) {
            if (strpos($id_lap, 'temp_') === 0) {
                $num_temp = mysqli_real_escape_string($conexion, str_replace('temp_', '', $id_lap));
                $cod_nuevo = "L-" . str_pad($num_temp, 2, "0", STR_PAD_LEFT);
                $estado_nuevo = $es_hoy ? 'Prestado' : 'Disponible';
                mysqli_query($conexion, "INSERT INTO recurso_tecnologico (Codigo, Tipo, Estado, ID_Aula) VALUES ('$cod_nuevo', 'Laptop', '$estado_nuevo', '$id_aula')");
                $nuevo_id = mysqli_insert_id($conexion);
                if ($nuevo_id > 0) {
                    $ids_laptops_validos[] = $nuevo_id;
                }
                $codigos_laptops_txt[] = "N° " . $num_temp;
            } else {
                $id_l = intval($id_lap);
                if ($id_l > 0) {
                    $q_lap = mysqli_query($conexion, "SELECT Codigo, Estado FROM recurso_tecnologico WHERE ID_Recurso = '$id_l'");
                    if ($q_lap && $r_lap = mysqli_fetch_assoc($q_lap)) {
                        // Si es hoy exige que esté Disponible; si es fecha futura basta con que no esté de baja
                        if (!$es_hoy || $r_lap['Estado'] === 'Disponible') {
                            $ids_laptops_validos[] = $id_l;
                            $codigos_laptops_txt[] = "N° " . $r_lap['Codigo'];
                            if ($es_hoy) {
                                mysqli_query($conexion, "UPDATE recurso_tecnologico SET Estado = 'Prestado' WHERE ID_Recurso = '$id_l'");
                            }
                        }
                    }
                }
            }
        }

        // 2. Recursos tecnológicos adicionales (Proyectores, Controles TV)
        $nombres_equipos_extra = [];
        $ids_recursos_extra = [];
        foreach ($accesorios_recursos_ids as $id_acc_rec) {
            $id_ar = intval($id_acc_rec);
            if ($id_ar > 0) {
                $q_ar = mysqli_query($conexion, "SELECT Tipo, Codigo, Estado FROM recurso_tecnologico WHERE ID_Recurso = '$id_ar'");
                if ($q_ar && $r_ar = mysqli_fetch_assoc($q_ar)) {
                    if (!$es_hoy || $r_ar['Estado'] === 'Disponible') {
                        $ids_recursos_extra[] = $id_ar;
                        if ($es_hoy) {
                            mysqli_query($conexion, "UPDATE recurso_tecnologico SET Estado = 'Prestado' WHERE ID_Recurso = '$id_ar'");
                        }
                        $nombres_equipos_extra[] = $r_ar['Tipo'] . " N° " . $r_ar['Codigo'];
                    }
                }
            }
        }

        // 3. Construir texto con la numeración exacta de las laptops
        $cant_laps = count($codigos_laptops_txt);
        $total_laps_aula = isset($laptops_por_aula[$id_aula]) ? count($laptops_por_aula[$id_aula]) : 0;

        if ($cant_laps > 0) {
            if ($total_laps_aula > 0 && $cant_laps === $total_laps_aula) {
                $detalle_laps = "Laptops ($cant_laps - Aula completa): " . implode(", ", $codigos_laptops_txt);
            } else {
                $detalle_laps = "Laptops ($cant_laps): " . implode(", ", $codigos_laptops_txt);
            }
        } else {
            $detalle_laps = "Solo ambiente (0 laptops)";
        }

        $todos_acc_txt = array_merge($accesorios_fijos, $nombres_equipos_extra);

        $partes_obs = [];
        $partes_obs[] = "Turno: $turno";
        $partes_obs[] = $detalle_laps;
        if (!empty($todos_acc_txt)) {
            $partes_obs[] = "Equipos/Acc: " . implode(", ", $todos_acc_txt);
        }
        if (!empty($obs)) {
            $partes_obs[] = "Nota: " . $obs;
        }
        
        // Guardar IDs ocultos al final para liberar todo con 1 clic al devolver el aula
        $todos_ids_liberables = array_merge($ids_laptops_validos, $ids_recursos_extra);
        if (!empty($todos_ids_liberables)) {
            $partes_obs[] = "[IDS:" . implode(",", $todos_ids_liberables) . "]";
        }

        $obs_final = mysqli_real_escape_string($conexion, implode(" | ", $partes_obs));

        // 4. Insertar en reserva_aula
        $sql_res_aula = "INSERT INTO reserva_aula (ID_Aula, ID_Docente, Fecha, Hora_inicio, Hora_fin, Observaciones, Estado_devolucion) 
                         VALUES ('$id_aula', '$id_docente', '$fecha_res', '$hora_inicio', '$hora_fin', '$obs_final', 'Apartada')";

        if (mysqli_query($conexion, $sql_res_aula)) {
            header("Location: panel.php?reserva_exito=1");
            exit();
        } else {
            $error = "Error SQL al registrar la reserva: " . mysqli_error($conexion);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Apartar / Reservar Aula - AIP Fátima</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Poppins', sans-serif; }
        body { background-color: #f1f5f9; color: #334155; min-height: 100vh; padding: 25px 20px; }
        .container { max-width: 1100px; margin: 0 auto; background: white; padding: 30px; border-radius: 14px; box-shadow: 0 4px 20px rgba(0,0,0,0.05); }
        .form-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 25px; border-bottom: 2px solid #f1f5f9; padding-bottom: 15px; flex-wrap: wrap; gap: 10px; }
        .form-header h2 { font-size: 20px; color: #1e293b; display: flex; align-items: center; gap: 10px; }
        .btn-panel { background-color: #6366f1; color: white; padding: 8px 14px; border-radius: 6px; text-decoration: none; font-size: 13px; font-weight: 500; display: inline-flex; align-items: center; gap: 6px; }
        .alert-box { background: #fee2e2; border: 1px solid #fca5a5; color: #991b1b; padding: 14px 18px; border-radius: 10px; font-size: 13px; font-weight: 500; margin-bottom: 20px; display: none; align-items: center; gap: 10px; }
        .alert-box.visible { display: flex; }
        .info-horarios-box { background: #fffbeb; border: 1px solid #fde68a; color: #92400e; padding: 12px 16px; border-radius: 10px; font-size: 13px; margin-bottom: 18px; display: none; }
        .info-horarios-box.visible { display: block; }
        .grid-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 15px; }
        .form-group { margin-bottom: 18px; }
        .form-group label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 6px; color: #475569; }
        .form-control { width: 100%; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 14px; outline: none; }
        
        .aula-mapa-box { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 20px; margin-bottom: 20px; }
        .mapa-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; flex-wrap: wrap; gap: 10px; }
        .btn-select-all { background: #3b82f6; color: white; border: none; padding: 7px 14px; border-radius: 6px; font-size: 12px; font-weight: 600; cursor: pointer; }
        .btn-deselect-all { background: #ef4444; color: white; border: none; padding: 7px 14px; border-radius: 6px; font-size: 12px; font-weight: 600; cursor: pointer; margin-left: 6px; }
        .pizarra-top { background: #0f172a; color: white; text-align: center; padding: 8px; border-radius: 6px; font-size: 12px; font-weight: 700; margin-bottom: 20px; letter-spacing: 1px; }

        .columnas-container { display: flex; gap: 15px; justify-content: center; overflow-x: auto; padding-bottom: 15px; }
        .columna-vert { display: flex; flex-direction: column; gap: 10px; align-items: center; background: white; padding: 12px; border-radius: 10px; border: 1px solid #cbd5e1; min-width: 130px; }
        .columna-vert h4 { font-size: 11px; font-weight: 700; color: #64748b; margin-bottom: 5px; text-transform: uppercase; }

        .carpeta-card { background: white; border: 2px solid #cbd5e1; border-radius: 8px; width: 110px; padding: 10px 8px; display: flex; flex-direction: column; align-items: center; gap: 4px; transition: 0.2s; cursor: pointer; user-select: none; }
        .carpeta-card:hover { border-color: #3b82f6; transform: translateY(-2px); }
        .carpeta-card.seleccionada { border-color: #2563eb; background: #eff6ff; }
        .carpeta-card.ocupada { border-color: #fca5a5; background: #fef2f2; opacity: 0.75; cursor: not-allowed; }
        .carpeta-card i { font-size: 16px; color: #64748b; }
        .carpeta-card.seleccionada i { color: #2563eb; }
        .carpeta-card.ocupada i { color: #ef4444; }
        .carpeta-card .lbl-num { font-size: 10px; color: #64748b; font-weight: 600; }
        .carpeta-card .lbl-codigo { font-size: 12px; font-weight: 700; color: #1e293b; }
        .carpeta-card .lbl-estado-ocup { font-size: 9px; font-weight: 700; color: #dc2626; text-transform: uppercase; }
        .chk-hidden { display: none; }
        .badge-count { background: #e0e7ff; color: #3730a3; padding: 4px 12px; border-radius: 12px; font-size: 12px; font-weight: 700; }

        .accesorios-box { background: #fffbeb; border: 1px solid #fef08a; border-radius: 12px; padding: 18px; margin-bottom: 20px; }
        .accesorios-title { font-size: 14px; font-weight: 700; color: #92400e; margin-bottom: 12px; display: flex; align-items: center; gap: 8px; }
        .accesorios-grid { display: flex; flex-wrap: wrap; gap: 10px; }
        .chip-accesorios { display: inline-flex; align-items: center; gap: 8px; background: white; border: 1px solid #fcd34d; padding: 8px 14px; border-radius: 8px; font-size: 13px; font-weight: 600; color: #78350f; cursor: pointer; }
        .chip-recurso-db { border-color: #60a5fa; background: #eff6ff; color: #1e40af; }

        .btn-submit { width: 100%; background-color: #f59e0b; color: white; border: none; padding: 14px; border-radius: 8px; font-size: 15px; font-weight: 600; cursor: pointer; margin-top: 10px; }
        .btn-submit:disabled { background-color: #94a3b8; cursor: not-allowed; }
    </style>
</head>
<body>
    <div class="container">
        <div class="form-header">
            <h2><i class="fa-solid fa-calendar-check" style="color: #f59e0b;"></i> Apartar / Reservar Aula</h2>
            <div style="display:flex; gap:10px;">
                <a href="indexaula.php" class="btn-panel"><i class="fa-solid fa-arrow-left"></i> Volver a Aulas</a>
                <a href="panel.php" class="btn-panel" style="background:#3b82f6;"><i class="fa-solid fa-house"></i> Panel Principal</a>
            </div>
        </div>

        <div id="ui_alert_box" class="alert-box <?php echo !empty($error) ? 'visible' : ''; ?>">
            <i class="fa-solid fa-triangle-exclamation" style="font-size:18px;"></i>
            <span id="ui_alert_text"><?php echo $error; ?></span>
        </div>

        <!-- AVISO EN VIVO DE HORARIOS YA APARTADOS EN ESA FECHA -->
        <div id="info_horarios_dia" class="info-horarios-box"></div>

        <form method="POST" action="" onsubmit="return validarFormularioCompleto(event)">
            <div class="grid-3">
                <div class="form-group">
                    <label><i class="fa-regular fa-calendar"></i> Fecha de Reserva</label>
                    <input type="date" name="fecha_reserva" id="fecha_reserva" class="form-control" value="<?php echo $fecha_actual; ?>" onchange="alCambiarFechaOHorario()" required>
                </div>
                <div class="form-group">
                    <label><i class="fa-solid fa-door-open" style="color:#6366f1;"></i> Seleccionar Aula</label>
                    <select name="id_aula" id="select_aula" class="form-control" onchange="alCambiarAula()" required>
                        <option value="">-- Seleccione el Aula --</option>
                        <?php foreach($aulas_lista as $a): ?>
                            <option value="<?php echo $a['ID_Aula']; ?>" 
                                    data-nombre="Aula <?php echo htmlspecialchars($a['Numero_aula']); ?>"
                                    data-capacidad="<?php echo $a['Numero_laptops']; ?>">
                                Aula <?php echo htmlspecialchars($a['Numero_aula']); ?> (Capacidad: <?php echo $a['Numero_laptops']; ?>)
                            </option>
                        <?php endforeach; ?>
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
                    <select name="turno" id="select_turno" class="form-control" onchange="ajustarTurnoHoras()">
                        <option value="Mañana" selected>Mañana (07:00 AM - 12:50 PM)</option>
                        <option value="Tarde">Tarde (01:00 PM - 06:30 PM)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Hora Inicio</label>
                    <input type="time" name="hora_inicio" id="hora_inicio" class="form-control" value="07:00" onchange="alCambiarFechaOHorario()" required>
                </div>
                <div class="form-group">
                    <label>Hora Fin</label>
                    <input type="time" name="hora_fin" id="hora_fin" class="form-control" value="12:50" onchange="alCambiarFechaOHorario()" required>
                </div>
            </div>

            <!-- MAPA VISUAL DE CARPETAS -->
            <div class="aula-mapa-box">
                <div class="mapa-header">
                    <div>
                        <strong style="font-size:14px;"><i class="fa-solid fa-laptop" style="color:#3b82f6;"></i> Seleccionar Laptops a Prestar</strong>
                        <span class="badge-count" id="lbl_contador">0 seleccionadas</span>
                    </div>
                    <div>
                        <button type="button" class="btn-select-all" onclick="marcarTodasLaptops(true)">Prestar Todas</button>
                        <button type="button" class="btn-deselect-all" onclick="marcarTodasLaptops(false)">Desmarcar</button>
                    </div>
                </div>

                <div class="pizarra-top"><i class="fa-solid fa-chalkboard"></i> PIZARRA / FRENTE DEL AULA</div>
                <div id="contenedor_columnas" class="columnas-container"></div>
            </div>

            <!-- ACCESORIOS Y EQUIPOS ADICIONALES -->
            <div class="accesorios-box">
                <div class="accesorios-title"><i class="fa-solid fa-plug" style="color:#d97706;"></i> Equipos (Proyectores / Controles TV) y Accesorios Adicionales</div>
                <div class="accesorios-grid">
                    <?php if (!empty($lista_accesorios)): ?>
                        <?php foreach($lista_accesorios as $acc_db): ?>
                            <label class="chip-accesorios chip-recurso-db">
                                <input type="checkbox" name="accesorios_recursos[]" value="<?php echo intval($acc_db['ID_Recurso']); ?>">
                                <?php echo htmlspecialchars($acc_db['Tipo'] . ' N° ' . $acc_db['Codigo']); ?>
                            </label>
                        <?php endforeach; ?>
                    <?php endif; ?>

                    <label class="chip-accesorios"><input type="checkbox" name="accesorios_fijos[]" value="Cable HDMI"> Cable HDMI</label>
                    <label class="chip-accesorios"><input type="checkbox" name="accesorios_fijos[]" value="Adaptador / Conector"> Adaptador / Conector</label>
                    <label class="chip-accesorios"><input type="checkbox" name="accesorios_fijos[]" value="Extensión / Multitoma"> Extensión / Multitoma</label>
                    <label class="chip-accesorios"><input type="checkbox" name="accesorios_fijos[]" value="Puntero Láser"> Puntero Láser</label>
                    <label class="chip-accesorios"><input type="checkbox" name="accesorios_fijos[]" value="Guía / Registro de Aula"> Guía / Registro de Aula</label>
                </div>
            </div>

            <div class="form-group">
                <label>Observaciones Adicionales</label>
                <textarea name="observaciones" class="form-control" rows="2" placeholder="Detalles o notas sobre la reserva..."></textarea>
            </div>

            <button type="submit" id="btn_guardar_reserva" class="btn-submit"><i class="fa-solid fa-bookmark"></i> Confirmar y Guardar Reserva</button>
        </form>
    </div>

    <script>
        const fechaHoyServidor = "<?php echo $fecha_actual; ?>";
        const laptopsPorAulaData = <?php echo json_encode($laptops_por_aula); ?>;
        const reservasActivasData = <?php echo json_encode($reservas_activas); ?>;

        function obtenerReservasDeAulaEnFecha(idAula, fecha) {
            return reservasActivasData.filter(r => String(r.ID_Aula) === String(idAula) && r.Fecha === fecha);
        }

        function obtenerCruceAula(idAula, fecha, horaIni, horaFin) {
            let lista = obtenerReservasDeAulaEnFecha(idAula, fecha);
            for (let r of lista) {
                let rIni = r.Hora_inicio.substring(0, 5);
                let rFin = r.Hora_fin.substring(0, 5);
                if (horaIni < rFin && horaFin > rIni) {
                    return r;
                }
            }
            return null;
        }

        // Obtener IDs de laptops reservadas específicamente en la fecha y horario elegidos
        function obtenerIdsOcupadosEnHorario(idAula, fecha, horaIni, horaFin) {
            let ocupados = new Set();
            let lista = obtenerReservasDeAulaEnFecha(idAula, fecha);
            for (let r of lista) {
                let rIni = r.Hora_inicio.substring(0, 5);
                let rFin = r.Hora_fin.substring(0, 5);
                if (horaIni < rFin && horaFin > rIni && Array.isArray(r.ids_recursos)) {
                    r.ids_recursos.forEach(id => ocupados.add(Number(id)));
                }
            }
            return ocupados;
        }

        function actualizarDisponibilidadAulas() {
            let selectAula = document.getElementById('select_aula');
            let fecha = document.getElementById('fecha_reserva').value;
            let inicio = document.getElementById('hora_inicio').value;
            let fin = document.getElementById('hora_fin').value;

            let resumenDia = [];

            for (let opt of selectAula.options) {
                if (!opt.value) continue;
                let nombreBase = opt.getAttribute('data-nombre');
                let cap = opt.getAttribute('data-capacidad');
                let reservasDia = obtenerReservasDeAulaEnFecha(opt.value, fecha);
                let cruce = obtenerCruceAula(opt.value, fecha, inicio, fin);

                if (reservasDia.length > 0) {
                    let tramos = reservasDia.map(r => `${r.Hora_inicio.substring(0,5)}-${r.Hora_fin.substring(0,5)}`).join(', ');
                    let ultimaFin = reservasDia[reservasDia.length - 1].Hora_fin.substring(0, 5);
                    resumenDia.push(`<strong>${nombreBase}:</strong> apartada de ${tramos} (libre desde ${ultimaFin})`);

                    if (cruce) {
                        opt.disabled = true;
                        opt.text = `${nombreBase} — OCUPADA (${tramos}) | Libre desde ${ultimaFin}`;
                    } else {
                        opt.disabled = false;
                        opt.text = `${nombreBase} — Apartada ${tramos} (Disponible en tu horario)`;
                    }
                } else {
                    opt.disabled = false;
                    opt.text = `${nombreBase} (Capacidad: ${cap})`;
                }
            }

            let boxInfo = document.getElementById('info_horarios_dia');
            if (resumenDia.length > 0) {
                boxInfo.innerHTML = `<i class="fa-solid fa-clock"></i> <strong>Horarios apartados el ${fecha}:</strong> ` + resumenDia.join(' &nbsp;|&nbsp; ');
                boxInfo.classList.add('visible');
            } else {
                boxInfo.classList.remove('visible');
            }
        }

        function alCambiarFechaOHorario() {
            renderizarLaptopsEnPantalla();
            verificarTodoEnVivo();
        }

        function alCambiarAula() {
            renderizarLaptopsEnPantalla();
            verificarTodoEnVivo();
        }

        function renderizarLaptopsEnPantalla() {
            let selectAula = document.getElementById('select_aula');
            let idAula = selectAula.value;
            let fecha = document.getElementById('fecha_reserva').value;
            let inicio = document.getElementById('hora_inicio').value;
            let fin = document.getElementById('hora_fin').value;
            let contenedor = document.getElementById('contenedor_columnas');
            contenedor.innerHTML = "";

            let laptopsAMostrar = [];

            if (idAula && laptopsPorAulaData[idAula] && laptopsPorAulaData[idAula].length > 0) {
                laptopsAMostrar = laptopsPorAulaData[idAula];
            } else if (idAula) {
                let optSeleccionada = selectAula.options[selectAula.selectedIndex];
                let capacidadAula = parseInt(optSeleccionada.getAttribute('data-capacidad')) || 10;
                for (let i = 1; i <= capacidadAula; i++) {
                    laptopsAMostrar.push({ ID_Recurso: 'temp_' + i, Codigo: i, Estado: 'Disponible' });
                }
            } else {
                contenedor.innerHTML = '<div style="color:#94a3b8; font-size:13px; padding:20px;">Por favor selecciona un aula para cargar sus carpetas.</div>';
                actualizarContador();
                return;
            }

            let esHoy = (fecha === fechaHoyServidor);
            let idsOcupadosEnEseTurno = obtenerIdsOcupadosEnHorario(idAula, fecha, inicio, fin);

            let carpetasPorFila = 7;
            let totalFilas = Math.ceil(laptopsAMostrar.length / carpetasPorFila);
            let idx = 0;

            for (let f = 1; f <= totalFilas; f++) {
                let divCol = document.createElement('div');
                divCol.className = 'columna-vert';
                let h4 = document.createElement('h4');
                h4.innerText = f + "° Fila";
                divCol.appendChild(h4);

                for (let c = 1; c <= carpetasPorFila; c++) {
                    if (idx >= laptopsAMostrar.length) break;

                    let lap = laptopsAMostrar[idx];
                    let idNum = Number(lap.ID_Recurso);

                    // Disponible si NO está reservada en esa fecha/horario, y (si es hoy) no está Prestada físicamente
                    let ocupadaPorReserva = idsOcupadosEnEseTurno.has(idNum);
                    let ocupadaFisicaHoy = (esHoy && lap.Estado !== 'Disponible');
                    let isDisponible = (!ocupadaPorReserva && !ocupadaFisicaHoy);
                    
                    let card = document.createElement('div');
                    card.className = `carpeta-card ${isDisponible ? '' : 'ocupada'}`;
                    card.id = `card_lap_${lap.ID_Recurso}`;
                    
                    card.innerHTML = `
                        <input type="checkbox" name="laptops[]" value="${lap.ID_Recurso}" class="chk-laptop chk-hidden" ${isDisponible ? '' : 'disabled'}>
                        <i class="fa-solid fa-laptop"></i>
                        <span class="lbl-num">Carpeta ${idx + 1}</span>
                        <span class="lbl-codigo">N° ${lap.Codigo}</span>
                        ${!isDisponible ? '<span class="lbl-estado-ocup">Ocupada</span>' : ''}
                    `;

                    if (isDisponible) {
                        card.onclick = function() {
                            let chk = card.querySelector('.chk-laptop');
                            chk.checked = !chk.checked;
                            actualizarEstadoCard(chk, lap.ID_Recurso);
                        };
                    }

                    divCol.appendChild(card);
                    idx++;
                }
                contenedor.appendChild(divCol);
            }
            actualizarContador();
        }

        function actualizarEstadoCard(chk, idRec) {
            let card = document.getElementById(`card_lap_${idRec}`);
            if (card) {
                if (chk.checked) card.classList.add('seleccionada');
                else card.classList.remove('seleccionada');
            }
            actualizarContador();
        }

        function ajustarTurnoHoras() {
            let turno = document.getElementById('select_turno').value;
            let inicio = document.getElementById('hora_inicio');
            let fin = document.getElementById('hora_fin');
            if (turno === 'Mañana') { inicio.value = "07:00"; fin.value = "12:50"; }
            else { inicio.value = "13:00"; fin.value = "18:30"; }
            alCambiarFechaOHorario();
        }

        function mostrarError(mensaje) {
            let box = document.getElementById('ui_alert_box');
            document.getElementById('ui_alert_text').innerText = mensaje;
            box.classList.add('visible');
            document.getElementById('btn_guardar_reserva').disabled = true;
        }

        function ocultarError() {
            document.getElementById('ui_alert_box').classList.remove('visible');
            document.getElementById('btn_guardar_reserva').disabled = false;
        }

        function verificarTodoEnVivo() {
            actualizarDisponibilidadAulas();

            let selectAula = document.getElementById('select_aula');
            let idAula = selectAula.value;
            let fecha = document.getElementById('fecha_reserva').value;
            let turno = document.getElementById('select_turno').value;
            let inicio = document.getElementById('hora_inicio').value;
            let fin = document.getElementById('hora_fin').value;

            if (turno === 'Mañana' && (inicio < "07:00" || fin > "12:50")) {
                mostrarError("En la Mañana el horario permitido es entre 07:00 AM y 12:50 PM."); return false;
            } else if (turno === 'Tarde' && (inicio < "13:00" || fin > "18:30")) {
                mostrarError("En la Tarde el horario permitido es entre 01:00 PM (13:00) y 06:30 PM (18:30)."); return false;
            }
            if (inicio >= fin) {
                mostrarError("La hora de inicio debe ser menor que la hora de fin."); return false;
            }

            if (idAula) {
                let cruce = obtenerCruceAula(idAula, fecha, inicio, fin);
                if (cruce) {
                    let hIni = cruce.Hora_inicio.substring(0, 5);
                    let hFin = cruce.Hora_fin.substring(0, 5);
                    let doc = cruce.Nombres_apellidos || 'otro docente';
                    mostrarError(`Aula apartada de ${hIni} a ${hFin} por ${doc}. Cambia la hora de inicio a ${hFin} o después para poder apartarla.`);
                    return false;
                }
            }

            ocultarError();
            return true;
        }

        function validarFormularioCompleto(e) {
            if (!verificarTodoEnVivo()) {
                e.preventDefault();
                return false;
            }
            return true;
        }

        function marcarTodasLaptops(estado) {
            let checkboxes = document.querySelectorAll('.chk-laptop:not([disabled])');
            checkboxes.forEach(chk => {
                chk.checked = estado;
                actualizarEstadoCard(chk, chk.value);
            });
            actualizarContador();
        }

        function actualizarContador() {
            let marcadas = document.querySelectorAll('.chk-laptop:checked').length;
            document.getElementById('lbl_contador').innerText = marcadas + " seleccionadas";
        }

        window.onload = function() {
            actualizarDisponibilidadAulas();
            renderizarLaptopsEnPantalla();
        };
    </script>
</body>
</html>
