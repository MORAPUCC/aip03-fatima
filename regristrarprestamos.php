<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
include('../conexion.php');
$mensaje = "";
$error = "";
date_default_timezone_set('America/Lima');
$hora_actual  = date('H:i');
$fecha_actual = date('Y-m-d');
$turno_actual = (intval(date('H')) >= 13) ? 'Tarde' : 'Mañana';

// 1. Obtener lista de docentes con su Area/curso por defecto
$sql_docentes = "SELECT ID_Docente, Nombres_apellidos, `Area/curso` FROM docentes ORDER BY Nombres_apellidos ASC";
$res_docentes = mysqli_query($conexion, $sql_docentes);

// 1.1 Detectar docentes que ya tienen un préstamo activo (Pendiente o Apartado)
$prestamos_activos_docentes = [];
$q_act_doc = mysqli_query($conexion, "SELECT p.ID_Prestamo, p.ID_Docente, p.Estado, p.Observaciones 
                                       FROM prestamo p 
                                       WHERE p.ID_Docente IS NOT NULL 
                                       AND p.Estado IN ('Pendiente', 'Apartado')
                                       AND (p.ID_Aula IS NULL OR p.ID_Aula = 0)
                                       AND p.Observaciones NOT LIKE 'Apartado por Docente%'
                                       AND p.Observaciones NOT LIKE 'RESERVA_AULA%'
                                       ORDER BY p.ID_Prestamo DESC");
if ($q_act_doc) {
    while ($rad = mysqli_fetch_assoc($q_act_doc)) {
        $id_d_act = intval($rad['ID_Docente']);
        if (!isset($prestamos_activos_docentes[$id_d_act])) {
            $prestamos_activos_docentes[$id_d_act] = [
                'id_prestamo' => intval($rad['ID_Prestamo']),
                'estado'      => $rad['Estado'],
                'obs'         => $rad['Observaciones']
            ];
        }
    }
}

// 2. Obtener todos los horarios registrados de docentes
$horarios_docentes = [];
$q_horarios = mysqli_query($conexion, "SELECT ID_Docente, Turno, Dia_Semana, Numero_Hora, Seccion FROM horario_docente");
if ($q_horarios) {
    while ($h = mysqli_fetch_assoc($q_horarios)) {
        $id_d = intval($h['ID_Docente']);
        $turno_norm = ucfirst(strtolower(trim($h['Turno'])));
        $dia_norm = str_replace(['é', 'É'], 'e', ucfirst(strtolower(trim($h['Dia_Semana']))));
        $num_h = intval($h['Numero_Hora']);
        $clave = $turno_norm . '_' . $dia_norm . '_' . $num_h;
        $horarios_docentes[$id_d][$clave] = trim($h['Seccion']);
    }
}

// 3. Obtener Laptops de Prestación disponibles
$sql_laptops = "SELECT * FROM recurso_tecnologico WHERE Tipo = 'Laptop' AND Estado = 'Disponible' AND (ID_Aula IS NULL OR ID_Aula = 0) ORDER BY CAST(Codigo AS UNSIGNED) ASC, Codigo ASC";
$res_laptops = mysqli_query($conexion, $sql_laptops);
$cant_laptops_prestacion = ($res_laptops) ? mysqli_num_rows($res_laptops) : 0;
$pocas_laptops = ($cant_laptops_prestacion <= 5);

// 4. Obtener Aulas y sus Laptops disponibles (para apoyo cuando quedan pocas)
$aulas_lista = [];
$laptops_por_aula = [];
$q_aulas = mysqli_query($conexion, "SELECT ID_Aula, Numero_aula FROM aula ORDER BY Numero_aula ASC");
if ($q_aulas) {
    while ($au = mysqli_fetch_assoc($q_aulas)) {
        $id_a = intval($au['ID_Aula']);
        $q_la = mysqli_query($conexion, "SELECT ID_Recurso, Codigo FROM recurso_tecnologico WHERE Tipo = 'Laptop' AND Estado = 'Disponible' AND ID_Aula = '$id_a' ORDER BY CAST(Codigo AS UNSIGNED) ASC, Codigo ASC");
        $items_la = [];
        if ($q_la) {
            while ($rla = mysqli_fetch_assoc($q_la)) {
                $items_la[] = [
                    'id' => intval($rla['ID_Recurso']),
                    'codigo' => $rla['Codigo']
                ];
            }
        }
        if (!empty($items_la)) {
            $aulas_lista[] = [
                'id' => $id_a,
                'nombre' => $au['Numero_aula'],
                'disponibles' => count($items_la)
            ];
            $laptops_por_aula[$id_a] = [
                'nombre' => $au['Numero_aula'],
                'laptops' => $items_la
            ];
        }
    }
}

// 5. Obtener Proyectores disponibles
$proyectores_disponibles = [];
$sql_proyectores = "SELECT * FROM recurso_tecnologico WHERE Tipo = 'Proyector' AND Estado = 'Disponible' ORDER BY CAST(Codigo AS UNSIGNED) ASC, Codigo ASC";
$res_proyectores = mysqli_query($conexion, $sql_proyectores);
if ($res_proyectores) {
    while ($pr = mysqli_fetch_assoc($res_proyectores)) {
        $texto_extra = implode(' ', array_filter($pr, function($v, $k) {
            return !in_array($k, ['ID_Recurso', 'Tipo', 'Estado']) && is_string($v);
        }, ARRAY_FILTER_USE_BOTH));

        $proyectores_disponibles[] = [
            'id' => intval($pr['ID_Recurso']),
            'codigo' => trim($pr['Codigo']),
            'detalle' => trim($texto_extra)
        ];
    }
}
$sql_controles = "SELECT * FROM recurso_tecnologico WHERE Tipo = 'Control' AND Estado = 'Disponible' ORDER BY CAST(Codigo AS UNSIGNED) ASC, Codigo ASC";
$res_controles = mysqli_query($conexion, $sql_controles);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_docente_raw   = trim($_POST['id_docente']);
    $es_tercero       = ($id_docente_raw === 'otro');
    $id_docente       = $es_tercero ? 0 : intval($id_docente_raw);
    $nombre_tercero   = trim($_POST['nombre_tercero'] ?? '');

    $curso_empresa    = trim($_POST['curso']);
    $aula_seccion     = trim($_POST['aula']);
    $hora             = mysqli_real_escape_string($conexion, trim($_POST['hora']));
    $turno            = mysqli_real_escape_string($conexion, $_POST['turno']);
    $implementos      = isset($_POST['implementos']) ? implode(", ", $_POST['implementos']) : 'Ninguno';
    $obs_usuario      = trim($_POST['observacion']);

    $todos_recursos = array_merge(
        isset($_POST['laptop_codigos']) && is_array($_POST['laptop_codigos']) ? $_POST['laptop_codigos'] : [],
        isset($_POST['laptop_aula_codigos']) && is_array($_POST['laptop_aula_codigos']) ? $_POST['laptop_aula_codigos'] : [],
        isset($_POST['proyector_codigos']) && is_array($_POST['proyector_codigos']) ? $_POST['proyector_codigos'] : [],
        isset($_POST['control_codigos']) && is_array($_POST['control_codigos']) ? $_POST['control_codigos'] : []
    );

    $ids_validos = [];
    $lista_nombres_equipos = [];
    foreach ($todos_recursos as $id_recurso) {
        $id_rec = intval($id_recurso);
        if ($id_rec > 0) {
            $ids_validos[] = $id_rec;
            $q_info = mysqli_query($conexion, "SELECT r.Tipo, r.Codigo, a.Numero_aula 
                                                FROM recurso_tecnologico r 
                                                LEFT JOIN aula a ON r.ID_Aula = a.ID_Aula 
                                                WHERE r.ID_Recurso = '$id_rec'");
            if ($q_info && $r_info = mysqli_fetch_assoc($q_info)) {
                $etiqueta = $r_info['Tipo'] . " N° " . $r_info['Codigo'];
                if (!empty($r_info['Numero_aula'])) {
                    $etiqueta .= " (" . $r_info['Numero_aula'] . ")";
                }
                $lista_nombres_equipos[] = $etiqueta;
            }
        }
    }

    $partes_obs = [];
    if ($es_tercero) {
        $partes_obs[] = "Tercero/Visitante: " . ($nombre_tercero !== '' ? $nombre_tercero : 'Externo');
        $partes_obs[] = "Empresa/Procedencia: " . ($curso_empresa !== '' ? $curso_empresa : 'No especificada');
    } else {
        $partes_obs[] = "Curso/Área: " . ($curso_empresa !== '' ? $curso_empresa : 'No especificado');
    }
    $partes_obs[] = "Aula/Sección: " . ($aula_seccion !== '' ? $aula_seccion : 'No especificada');

    if (!empty($lista_nombres_equipos)) {
        $partes_obs[] = "Equipos: " . implode(", ", $lista_nombres_equipos);
    }

    $observacion_final = implode(" • ", $partes_obs);
    if (!empty($obs_usuario)) {
        $observacion_final .= " - Nota: " . $obs_usuario;
    }
    $observacion_segura = mysqli_real_escape_string($conexion, $observacion_final);

    if ($es_tercero && $nombre_tercero === '') {
        $error = "Por favor, escribe el nombre completo de la persona externa / tercero.";
    } elseif (!$es_tercero && $id_docente > 0 && isset($prestamos_activos_docentes[$id_docente])) {
        $id_p_existente = $prestamos_activos_docentes[$id_docente]['id_prestamo'];
        $error = "Este docente ya tiene un préstamo activo (#$id_p_existente). No se puede crear otro; debes <a href='editar.php?id=$id_p_existente' style='color:#991b1b; font-weight:700; text-decoration:underline;'>editar su préstamo actual aquí</a> para agregarle equipos.";
    } elseif ($es_tercero || $id_docente > 0) {
        $valor_id_docente = $es_tercero ? "NULL" : "'$id_docente'";

        $sql_prestamo = "INSERT INTO prestamo (ID_Docente, ID_Curso, ID_Aula, Fecha, Hora, Turno, Implementos, Observaciones, Estado) 
                         VALUES ($valor_id_docente, NULL, NULL, '$fecha_actual', '$hora', '$turno', '$implementos', '$observacion_segura', 'Pendiente')";
        
        if (mysqli_query($conexion, $sql_prestamo)) {
            $id_nuevo_prestamo = mysqli_insert_id($conexion);

            foreach ($ids_validos as $id_rec) {
                @mysqli_query($conexion, "INSERT INTO detalle_prestamo (ID_Prestamo, ID_Recurso) VALUES ('$id_nuevo_prestamo', '$id_rec')");
                mysqli_query($conexion, "UPDATE recurso_tecnologico SET Estado = 'Prestado' WHERE ID_Recurso = '$id_rec'");
            }

            header("Location: ../reportes/panel.php?exito=1");
            exit();
        } else {
            $error = "Error al registrar el préstamo: " . mysqli_error($conexion);
        }
    } else {
        $error = "Por favor, selecciona un docente o la opción 'OTRO / TERCERO / VISITANTE' de la lista.";
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrar Préstamo - AIP Fátima</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Poppins', sans-serif; }
        body { background-color: #f1f5f9; color: #334155; min-height: 100vh; padding: 25px 20px; font-size: 15px; }
        .container { max-width: 880px; margin: 0 auto; background: white; padding: 30px; border-radius: 14px; box-shadow: 0 4px 20px rgba(0,0,0,0.05); }
        .form-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 25px; border-bottom: 2px solid #f1f5f9; padding-bottom: 15px; flex-wrap: wrap; gap: 10px; }
        .form-header h2 { font-size: 21px; color: #1e293b; display: flex; align-items: center; gap: 10px; }
        .header-acciones { display: flex; gap: 10px; align-items: center; }
        .btn-panel { background-color: #3b82f6; color: white; padding: 9px 15px; border-radius: 6px; text-decoration: none; font-size: 13.5px; font-weight: 500; display: inline-flex; align-items: center; gap: 6px; transition: 0.2s; }
        .btn-panel:hover { background-color: #2563eb; }
        .btn-principal-custom { background-color: #6366f1; }
        .btn-principal-custom:hover { background-color: #4f46e5; }
        .alert { padding: 13px; border-radius: 8px; font-size: 14px; margin-bottom: 18px; }
        .alert-danger { background: #fee2e2; color: #991b1b; }
        .form-group { margin-bottom: 18px; position: relative; }
        .form-group label { display: block; font-size: 13.5px; font-weight: 600; margin-bottom: 6px; color: #475569; }
        .form-control { width: 100%; padding: 11px 13px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 14.5px; outline: none; background: white; transition: 0.2s; }
        .form-control:focus { border-color: #4f46e5; }
        .form-control.horario-detectado { background-color: #f0fdf4; border-color: #10b981; color: #065f46; font-weight: 600; }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .search-results { position: absolute; top: 100%; left: 0; right: 0; background: white; border: 1px solid #cbd5e1; border-radius: 0 0 8px 8px; max-height: 220px; overflow-y: auto; z-index: 100; display: none; box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
        .search-item { padding: 10px 13px; cursor: pointer; font-size: 14px; border-bottom: 1px solid #f1f5f9; }
        .search-item:hover { background-color: #e0e7ff; color: #4338ca; }
        .search-item.opcion-otro { background-color: #eef2ff; color: #4f46e5; font-weight: 700; border-bottom: 2px solid #c7d2fe; }
        .search-item.opcion-otro:hover { background-color: #4f46e5; color: white; }

        .caja-tercero { display: none; background: #eef2ff; border: 1px dashed #6366f1; padding: 14px; border-radius: 10px; margin-bottom: 18px; }
        .badge-horario-info { display: none; font-size: 12px; color: #059669; font-weight: 600; margin-top: 4px; }

        .recurso-card { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 14px 18px; margin-bottom: 10px; display: flex; justify-content: space-between; align-items: center; }
        .recurso-info { font-weight: 600; font-size: 14.5px; color: #1e293b; display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
        .badge-stock { font-size: 11.5px; padding: 2px 8px; border-radius: 10px; font-weight: 700; }
        .badge-stock-ok { background: #e0e7ff; color: #3730a3; }
        .badge-stock-bajo { background: #fef3c7; color: #b45309; }

        .switch-group { display: flex; gap: 4px; background: #e2e8f0; padding: 3px; border-radius: 8px; }
        .btn-radio { padding: 6px 17px; border-radius: 6px; font-size: 12.5px; font-weight: 700; cursor: pointer; border: none; background: transparent; color: #64748b; transition: 0.2s; }
        .btn-radio.active-si { background: #10b981; color: white; }
        .btn-radio.active-no { background: #ef4444; color: white; }
        .recurso-detalle { display: none; margin-bottom: 15px; padding: 14px; background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 10px; }   
        
        .apoyo-aula-box { margin-top: 14px; padding: 13px; background: #f0fdf4; border: 1px solid #86efac; border-radius: 9px; }
        .apoyo-aula-header { display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 8px; }
        .apoyo-aula-title { font-size: 13px; font-weight: 700; color: #166534; display: flex; align-items: center; gap: 6px; }
        .btn-toggle-apoyo { background: #f0fdf4; color: #15803d; border: 1px dashed #16a34a; padding: 5px 10px; border-radius: 6px; font-size: 12px; font-weight: 600; cursor: pointer; margin-top: 10px; display: inline-flex; align-items: center; gap: 5px; }
        .btn-toggle-apoyo:hover { background: #dcfce7; }

        .chips-grid { display: flex; flex-wrap: wrap; gap: 8px; width: 100%; }
        .chip-box { display: inline-flex; align-items: center; gap: 6px; background: white; border: 1px solid #cbd5e1; padding: 7px 12px; border-radius: 6px; font-size: 13.5px; font-weight: 600; color: #334155; cursor: pointer; }
        .chip-box input[type="checkbox"] { width: 16px; height: 16px; cursor: pointer; }
        .chip-box-aula { border-color: #86efac; background: #ffffff; color: #166534; }
        .chip-box-aula:has(input:checked) { background: #dcfce7; border-color: #16a34a; }

        .implementos-box { display: flex; gap: 15px; flex-wrap: wrap; background: #f8fafc; padding: 14px; border-radius: 8px; border: 1px solid #e2e8f0; }
        .implementos-box label { font-weight: 400; display: flex; align-items: center; gap: 6px; cursor: pointer; font-size: 13.5px; color: #334155; }
        .btn-submit { width: 100%; background-color: #4f46e5; color: white; border: none; padding: 14px; border-radius: 8px; font-size: 15.5px; font-weight: 600; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px; margin-top: 25px; transition: 0.2s; }
        .btn-submit:hover { background-color: #4338ca; }
    </style>
</head>
<body>
    <div class="container">
        <div class="form-header">
            <h2><i class="fa-solid fa-handshake-angle" style="color: #4f46e5;"></i> Registrar Nuevo Préstamo</h2>
            <div class="header-acciones">
                <a href="../prestamos/panelprestamos.php" class="btn-panel"><i class="fa-solid fa-list"></i> Listado de Préstamos</a>
                <a href="../reportes/panel.php" class="btn-panel btn-principal-custom"><i class="fa-solid fa-house"></i> Panel Principal</a>
            </div>
        </div>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger"><i class="fa-solid fa-triangle-exclamation"></i> <?php echo $error; ?></div>
        <?php endif; ?>

        <form method="POST" action="">
            <div class="grid-2">
                <div class="form-group">
                    <label>Buscar Docente (o elegir Otro / Tercero)</label>
                    <input type="text" id="input_buscar_docente" class="form-control" placeholder="Escriba apellido, nombre o 'Otro'..." autocomplete="off" onfocus="mostrarListaDocentes()" oninput="filtrarDocentes()">
                    <input type="hidden" name="id_docente" id="id_docente_hidden" required>
                    <div id="lista_docentes" class="search-results">
                        <div class="search-item opcion-otro" data-fijo="1" onclick="seleccionarOtro()">
                            <i class="fa-solid fa-user-plus"></i> OTRO / TERCERO / VISITANTE
                        </div>
                        <?php if ($res_docentes): ?>
                            <?php while ($doc = mysqli_fetch_assoc($res_docentes)): ?>
                                <div class="search-item" onclick="seleccionarDocente('<?php echo $doc['ID_Docente']; ?>', '<?php echo addslashes(htmlspecialchars($doc['Nombres_apellidos'])); ?>', '<?php echo addslashes(htmlspecialchars($doc['Area/curso'] ?? '')); ?>')">
                                    <?php echo htmlspecialchars($doc['Nombres_apellidos']); ?>
                                </div>
                            <?php endwhile; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="form-group">
                    <label id="lbl_curso_empresa">Curso / Área (Automático)</label>
                    <input type="text" name="curso" id="input_curso_auto" class="form-control" placeholder="Se autocompleta con el docente..." oninput="actualizarProyectoresPorCurso(this.value)">
                </div>
            </div>

            <!-- ALERTA SI EL DOCENTE YA TIENE UN PRÉSTAMO ACTIVO -->
            <div id="alerta_prestamo_activo" style="display:none; background:#fef3c7; border:1px solid #f59e0b; color:#92400e; padding:15px 18px; border-radius:10px; margin-bottom:18px;">
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
                    <div style="flex:1; min-width:240px;">
                        <strong style="font-size:14.5px; display:block; margin-bottom:4px;">
                            <i class="fa-solid fa-circle-exclamation"></i> Este docente ya tiene un préstamo activo (<span id="lbl_estado_activo"></span>)
                        </strong>
                        <span id="lbl_detalle_activo" style="font-size:12.5px; color:#78350f;"></span>
                    </div>
                    <a id="btn_ir_editar_activo" href="#" style="background:#3b82f6; color:white; padding:9px 15px; border-radius:8px; text-decoration:none; font-size:13px; font-weight:600; display:inline-flex; align-items:center; gap:6px;">
                        <i class="fa-solid fa-pen-to-square"></i> Ir a Editar / Agregar Equipos
                    </a>
                </div>
            </div>

            <div id="caja_tercero" class="caja-tercero">
                <label style="display:block; font-size:13.5px; font-weight:700; color:#3730a3; margin-bottom:6px;">
                    <i class="fa-solid fa-id-card"></i> Nombre de la persona externa / visitante:
                </label>
                <input type="text" name="nombre_tercero" id="input_nombre_tercero" class="form-control" placeholder="Ej: Carlos Pérez (Técnico / Invitado / Administrativo)...">
            </div>

            <div class="grid-2">
                <div class="form-group">
                    <label>Aula o Espacio (Opcional / Horario)</label>
                    <input type="text" name="aula" id="input_aula_horario" class="form-control" placeholder="Ej: Aula 302, Laboratorio...">
                    <span id="badge_horario_estado" class="badge-horario-info"></span>
                </div>

                <div class="grid-2">
                    <div class="form-group">
                        <label>Hora</label>
                        <input type="text" name="hora" id="input_hora" class="form-control" value="<?php echo $hora_actual; ?>" oninput="actualizarHorarioDocente()" required>
                    </div>
                    <div class="form-group">
                        <label>Fecha</label>
                        <input type="text" class="form-control" value="<?php echo $fecha_actual; ?>" disabled readonly>
                    </div>
                </div>
            </div>

            <div class="form-group">
                <label>Turno</label>
                <select name="turno" id="select_turno" class="form-control" onchange="actualizarHorarioDocente()">
                    <option value="Mañana" <?php echo ($turno_actual === 'Mañana') ? 'selected' : ''; ?>>Mañana</option>
                    <option value="Tarde" <?php echo ($turno_actual === 'Tarde') ? 'selected' : ''; ?>>Tarde</option>
                </select>
            </div>

            <hr style="border: 0; border-top: 1px solid #e2e8f0; margin: 20px 0;">
            <label style="font-size: 15.5px; font-weight: 700; color: #1e293b; margin-bottom: 12px; display: block;">
                <i class="fa-solid fa-laptop" style="color: #4f46e5;"></i> Datos de Recursos Tecnológicos
            </label>

            <!-- 1. LAPTOPS (PRESTACIÓN + APOYO DE AULA SI QUEDAN POCAS) -->
            <div class="recurso-card">
                <div class="recurso-info">
                    <i class="fa-solid fa-laptop" style="color: #3b82f6;"></i> Laptops de Prestación
                    <span class="badge-stock <?php echo $pocas_laptops ? 'badge-stock-bajo' : 'badge-stock-ok'; ?>">
                        <?php echo $cant_laptops_prestacion; ?> disponibles
                    </span>
                </div>
                <div class="switch-group">
                    <input type="hidden" name="laptop_estado" id="input_laptop_estado" value="NO">
                    <button type="button" id="btn_laptop_si" class="btn-radio" onclick="setRecurso('laptop', 'SI')">SÍ</button>
                    <button type="button" id="btn_laptop_no" class="btn-radio active-no" onclick="setRecurso('laptop', 'NO')">NO</button>
                </div>
            </div>
            <div id="detalle_laptop" class="recurso-detalle">
                <div class="chips-grid">
                    <?php 
                    if ($res_laptops && mysqli_num_rows($res_laptops) > 0) {
                        while ($l = mysqli_fetch_assoc($res_laptops)) {
                            echo '<label class="chip-box">';
                            echo '<input type="checkbox" name="laptop_codigos[]" value="' . $l['ID_Recurso'] . '">';
                            echo '<i class="fa-solid fa-laptop" style="color:#3b82f6;"></i> Laptop N° ' . htmlspecialchars($l['Codigo']);
                            echo '</label>';
                        }
                    } else { 
                        echo '<small style="color:#b45309; font-weight:600;"><i class="fa-solid fa-circle-info"></i> Se agotaron las laptops de prestación. Puedes tomar laptops de apoyo de un aula abajo:</small>'; 
                    }
                    ?>
                </div>

                <?php if (!empty($aulas_lista)): ?>
                    <?php if (!$pocas_laptops): ?>
                        <div>
                            <button type="button" id="btn_mostrar_apoyo_aula" class="btn-toggle-apoyo" onclick="activarApoyoAula()">
                                <i class="fa-solid fa-school"></i> ¿Necesitas apoyo con laptops de un aula?
                            </button>
                        </div>
                    <?php endif; ?>

                    <div id="bloque_apoyo_aula" class="apoyo-aula-box" style="display: <?php echo $pocas_laptops ? 'block' : 'none'; ?>;">
                        <div class="apoyo-aula-header">
                            <span class="apoyo-aula-title">
                                <i class="fa-solid fa-school"></i>
                                <?php echo $pocas_laptops ? 'Stock bajo: Seleccionar laptops de apoyo desde un Aula' : 'Apoyo desde Aula (Se descontará del aula elegida)'; ?>
                            </span>
                            <span id="contador_apoyo_aula" style="font-size:12px; font-weight:700; color:#15803d;">0 seleccionadas de aula</span>
                        </div>

                        <select id="select_aula_apoyo" class="form-control" style="margin-bottom: 10px; font-size: 13.5px;" onchange="cargarLaptopsDeAulaApoyo()">
                            <option value="">-- Elegir Aula para ver sus laptops libres --</option>
                            <?php foreach ($aulas_lista as $au_item): ?>
                                <option value="<?php echo $au_item['id']; ?>">
                                    <?php echo htmlspecialchars($au_item['nombre']); ?> (<?php echo $au_item['disponibles']; ?> disponibles)
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <div id="chips_aula_seleccionadas" class="chips-grid" style="margin-bottom: 6px;"></div>
                        <div id="chips_aula_disponibles" class="chips-grid"></div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- 2. PROYECTORES (CON DETECCIÓN POR CURSO/ÁREA + OPCIÓN DE ELEGIR OTRO) -->
            <div class="recurso-card">
                <div class="recurso-info"><i class="fa-solid fa-video" style="color: #f59e0b;"></i> Proyector Multimedia (Disponible general)</div>
                <div class="switch-group">
                    <input type="hidden" name="proyector_estado" id="input_proyector_estado" value="NO">
                    <button type="button" id="btn_proyector_si" class="btn-radio" onclick="setRecurso('proyector', 'SI')">SÍ</button>
                    <button type="button" id="btn_proyector_no" class="btn-radio active-no" onclick="setRecurso('proyector', 'NO')">NO</button>
                </div>
            </div>
            <div id="detalle_proyector" class="recurso-detalle">
                <?php if (!empty($proyectores_disponibles)): ?>
                    <div id="bloque_proy_sugeridos" style="display:none; margin-bottom:12px; padding:10px; background:#fffbeb; border:1px solid #fcd34d; border-radius:8px;">
                        <div style="font-size:12.5px; font-weight:700; color:#92400e; margin-bottom:7px;">
                            <i class="fa-solid fa-star" style="color:#f59e0b;"></i> Proyector asignado a este curso / área:
                        </div>
                        <div id="chips_proy_sugeridos" class="chips-grid"></div>
                    </div>

                    <div id="lbl_otros_proyectores" style="display:none; font-size:12px; font-weight:600; color:#64748b; margin-bottom:6px;">
                        Otros proyectores disponibles (opcional):
                    </div>
                    <div id="chips_proy_generales" class="chips-grid">
                        <?php foreach ($proyectores_disponibles as $pr): ?>
                            <label class="chip-box" data-proy-id="<?php echo $pr['id']; ?>">
                                <input type="checkbox" name="proyector_codigos[]" value="<?php echo $pr['id']; ?>">
                                <i class="fa-solid fa-video" style="color:#f59e0b;"></i> Proyector N° <?php echo htmlspecialchars($pr['codigo']); ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <small style="color:#94a3b8;">No hay proyectores disponibles actualmente</small>
                <?php endif; ?>
            </div>

            <!-- 3. CONTROLES TV -->
            <div class="recurso-card">
                <div class="recurso-info"><i class="fa-solid fa-gamepad" style="color: #06b6d4;"></i> Control Remoto TV</div>
                <div class="switch-group">
                    <input type="hidden" name="control_estado" id="input_control_estado" value="NO">
                    <button type="button" id="btn_control_si" class="btn-radio" onclick="setRecurso('control', 'SI')">SÍ</button>
                    <button type="button" id="btn_control_no" class="btn-radio active-no" onclick="setRecurso('control', 'NO')">NO</button>
                </div>
            </div>
            <div id="detalle_control" class="recurso-detalle">
                <div class="chips-grid">
                    <?php 
                    if ($res_controles && mysqli_num_rows($res_controles) > 0) {
                        while ($cnt = mysqli_fetch_assoc($res_controles)) {
                            echo '<label class="chip-box">';
                            echo '<input type="checkbox" name="control_codigos[]" value="' . $cnt['ID_Recurso'] . '">';
                            echo '<i class="fa-solid fa-gamepad" style="color:#06b6d4;"></i> Control N° ' . htmlspecialchars($cnt['Codigo']);
                            echo '</label>';
                        }
                    } else { echo '<small style="color:#94a3b8;">No hay controles disponibles actualmente</small>'; }
                    ?>
                </div>
            </div>

            <hr style="border: 0; border-top: 1px solid #e2e8f0; margin: 20px 0;">

            <div class="form-group">
                <label><i class="fa-solid fa-plug" style="color: #8b5cf6;"></i> Implementos y Cables Adicionales (Opcional)</label>
                <div class="implementos-box">
                    <label><input type="checkbox" name="implementos[]" value="Extensión mediana"> Extensión mediana</label>
                    <label><input type="checkbox" name="implementos[]" value="Extensión larga"> Extensión larga</label>
                    <label><input type="checkbox" name="implementos[]" value="Cable HDMI"> Cable HDMI</label>
                    <label><input type="checkbox" name="implementos[]" value="Cable VGA"> Parlante Amarillo</label>
                    <label><input type="checkbox" name="implementos[]" value="Adaptador Mac/HDMI"> Adaptador</label>
                    <label><input type="checkbox" name="implementos[]" value="Adaptador Mac/HDMI"> Cargador de maquina</label>

                </div>
            </div>

            <div class="form-group">
                <label>Observaciones Adicionales</label>
                <textarea name="observacion" class="form-control" rows="2" placeholder="Notas sobre el préstamo, estado especial, etc..."></textarea>
            </div>

            <button type="submit" class="btn-submit">
                <i class="fa-solid fa-floppy-disk"></i> Guardar Préstamo
            </button>
        </form>
    </div>

    <script>
        const horariosDocentes = <?php echo json_encode($horarios_docentes); ?>;
        const laptopsPorAula = <?php echo json_encode($laptops_por_aula); ?>;
        const proyectoresDisponibles = <?php echo json_encode($proyectores_disponibles); ?>;
        const prestamosActivosDocentes = <?php echo json_encode($prestamos_activos_docentes); ?>;
        const seleccionadasDeAula = new Map();

        function verificarPrestamoActivoDocente(idDocente) {
            const alertaBox = document.getElementById('alerta_prestamo_activo');
            const btnSubmit = document.querySelector('.btn-submit');
            const idNum = parseInt(idDocente, 10);

            if (idNum > 0 && prestamosActivosDocentes[idNum]) {
                const info = prestamosActivosDocentes[idNum];
                document.getElementById('lbl_estado_activo').innerText = info.estado.toUpperCase();
                document.getElementById('lbl_detalle_activo').innerText = info.obs;
                document.getElementById('btn_ir_editar_activo').href = 'editar.php?id=' + info.id_prestamo;
                alertaBox.style.display = 'block';

                if (btnSubmit) {
                    btnSubmit.disabled = true;
                    btnSubmit.style.opacity = '0.5';
                    btnSubmit.style.cursor = 'not-allowed';
                    btnSubmit.innerHTML = '<i class="fa-solid fa-lock"></i> Docente con Préstamo Activo (Use Editar)';
                }
            } else {
                alertaBox.style.display = 'none';
                if (btnSubmit) {
                    btnSubmit.disabled = false;
                    btnSubmit.style.opacity = '1';
                    btnSubmit.style.cursor = 'pointer';
                    btnSubmit.innerHTML = '<i class="fa-solid fa-floppy-disk"></i> Guardar Préstamo';
                }
            }
        }

        function normalizarTextoCurso(txt) {
            return (txt || '')
                .toLowerCase()
                .normalize("NFD")
                .replace(/[\u0300-\u036f]/g, "")
                .replace(/\s+/g, '')
                .trim();
        }

        function actualizarProyectoresPorCurso(areaCurso) {
            const bloqueSug = document.getElementById('bloque_proy_sugeridos');
            const contSug = document.getElementById('chips_proy_sugeridos');
            const lblOtros = document.getElementById('lbl_otros_proyectores');
            const chipsGen = document.querySelectorAll('#chips_proy_generales label[data-proy-id]');

            if (!bloqueSug || !contSug) return;

            contSug.innerHTML = '';
            chipsGen.forEach(lbl => lbl.style.display = 'inline-flex');
            bloqueSug.style.display = 'none';
            if (lblOtros) lblOtros.style.display = 'none';
            const docNorm = normalizarTextoCurso(areaCurso);
            if (!docNorm) return;

            const proyectoresDpccCcss = ['1A', '31 cus', '32 cu', '33', '35'];
            const codigosPorArea = {
                'arte': ['42', '43'],
                'cyt': ['49', '50'],
                'cienciaytecnologia': ['49', '50'],
                'comunicacion': ['36', '37', '38'],
                'dpcc': proyectoresDpccCcss,
                'ccss': proyectoresDpccCcss,
                'cienciassociales': proyectoresDpccCcss,
                'educacionfisica': ['44'],
                'edfisica': ['44'],
                'ept': ['46','26'],
                'educacionparaeltrabajo': ['46','26'],
                'matematica': ['41'],
                'religion': ['45']
            };
            const codigosAsignados = (codigosPorArea[docNorm] || []).map(c => c.toLowerCase().trim());
            const sugeridos = proyectoresDisponibles.filter(p => {
                const codNorm = (p.codigo || '').toLowerCase().trim();
                const detNorm = normalizarTextoCurso(p.detalle);
                return codigosAsignados.includes(codNorm) || (docNorm.length >= 3 && detNorm.includes(docNorm));
            });

            if (sugeridos.length > 0) {
                sugeridos.forEach(p => {
                    const lblOrig = document.querySelector(`#chips_proy_generales label[data-proy-id="${p.id}"]`);
                    const estabaMarcado = lblOrig ? lblOrig.querySelector('input').checked : false;
                    if (lblOrig) lblOrig.style.display = 'none';

                    const lbl = document.createElement('label');
                    lbl.className = 'chip-box';
                    lbl.style.borderColor = '#f59e0b';
                    lbl.style.background = '#fffbeb';
                    lbl.innerHTML = `
                        <input type="checkbox" name="proyector_codigos[]" value="${p.id}" ${estabaMarcado ? 'checked' : ''}>
                        <i class="fa-solid fa-video" style="color:#d97706;"></i> Proyector N° ${p.codigo}
                    `;
                    contSug.appendChild(lbl);
                });

                bloqueSug.style.display = 'block';
                if (lblOtros) lblOtros.style.display = 'block';
            }
        }

        function activarApoyoAula() {
            const bloque = document.getElementById('bloque_apoyo_aula');
            const btn = document.getElementById('btn_mostrar_apoyo_aula');
            if (bloque) bloque.style.display = 'block';
            if (btn) btn.style.display = 'none';
        }

        function cargarLaptopsDeAulaApoyo() {
            const idAula = document.getElementById('select_aula_apoyo').value;
            const contDisp = document.getElementById('chips_aula_disponibles');
            contDisp.innerHTML = '';

            if (!idAula || !laptopsPorAula[idAula]) return;

            const infoAula = laptopsPorAula[idAula];
            infoAula.laptops.forEach(lap => {
                if (seleccionadasDeAula.has(String(lap.id))) return;

                const lbl = document.createElement('label');
                lbl.className = 'chip-box chip-box-aula';
                lbl.innerHTML = `
                    <input type="checkbox" onchange="toggleLaptopAula(${lap.id}, '${lap.codigo}', '${infoAula.nombre}', this.checked)">
                    <i class="fa-solid fa-laptop" style="color:#16a34a;"></i> N° ${lap.codigo} <small style="color:#15803d;">(${infoAula.nombre})</small>
                `;
                contDisp.appendChild(lbl);
            });
        }

        function toggleLaptopAula(id, codigo, aulaNombre, marcado) {
            const key = String(id);
            if (marcado) {
                seleccionadasDeAula.set(key, { codigo, aulaNombre });
            } else {
                seleccionadasDeAula.delete(key);
            }
            renderizarSeleccionadasDeAula();
            cargarLaptopsDeAulaApoyo();
        }

        function renderizarSeleccionadasDeAula() {
            const contSel = document.getElementById('chips_aula_seleccionadas');
            contSel.innerHTML = '';
            seleccionadasDeAula.forEach((info, idKey) => {
                const lbl = document.createElement('label');
                lbl.className = 'chip-box chip-box-aula';
                lbl.innerHTML = `
                    <input type="checkbox" name="laptop_aula_codigos[]" value="${idKey}" checked onchange="toggleLaptopAula(${idKey}, '${info.codigo}', '${info.aulaNombre}', this.checked)">
                    <i class="fa-solid fa-check-circle" style="color:#16a34a;"></i> N° ${info.codigo} <strong>(${info.aulaNombre})</strong>
                `;
                contSel.appendChild(lbl);
            });
            document.getElementById('contador_apoyo_aula').innerText = seleccionadasDeAula.size + ' seleccionadas de aula';
        }

        function obtenerDiaSemanaActual() {
            const dias = ['Domingo', 'Lunes', 'Martes', 'Miercoles', 'Jueves', 'Viernes', 'Sabado'];
            return dias[new Date().getDay()];
        }

        function obtenerNumeroHoraPedagogica(horaStr, turno) {
            if (!horaStr || !horaStr.includes(':')) return 0;
            const partes = horaStr.split(':');
            const mins = (parseInt(partes[0], 10) * 60) + parseInt(partes[1], 10);

            if (turno === 'Mañana') {
                if (mins >= 410 && mins < 465) return 1;
                if (mins >= 465 && mins < 510) return 2;
                if (mins >= 510 && mins < 555) return 3;
                if (mins >= 555 && mins < 625) return 4;
                if (mins >= 625 && mins < 670) return 5;
                if (mins >= 670 && mins < 715) return 6;
                if (mins >= 715 && mins <= 775) return 7;
            } else {
                if (mins >= 775 && mins < 830) return 1;
                if (mins >= 830 && mins < 875) return 2;
                if (mins >= 875 && mins < 920) return 3;
                if (mins >= 920 && mins < 985) return 4;
                if (mins >= 985 && mins < 1030) return 5;
                if (mins >= 1030 && mins < 1075) return 6;
                if (mins >= 1075 && mins <= 1140) return 7;
            }
            return 0;
        }

        function actualizarHorarioDocente() {
            const idDocente = document.getElementById('id_docente_hidden').value;
            const inputAula = document.getElementById('input_aula_horario');
            const badgeEstado = document.getElementById('badge_horario_estado');

            inputAula.classList.remove('horario-detectado');
            badgeEstado.style.display = 'none';

            if (!idDocente || idDocente === 'otro') {
                return;
            }

            const turno = document.getElementById('select_turno').value;
            const horaStr = document.getElementById('input_hora').value;
            const diaHoy = obtenerDiaSemanaActual();
            const numHora = obtenerNumeroHoraPedagogica(horaStr, turno);

            const horariosDelDocente = horariosDocentes[idDocente] || {};
            const claveExacta = turno + '_' + diaHoy + '_' + numHora;

            if (numHora > 0 && horariosDelDocente[claveExacta]) {
                const seccion = horariosDelDocente[claveExacta].toUpperCase();
                inputAula.value = seccion + ' (' + numHora + '° Hora)';
                inputAula.classList.add('horario-detectado');
                badgeEstado.innerHTML = '<i class="fa-solid fa-circle-check"></i> Horario registrado detectado (' + diaHoy + ' - ' + turno + ')';
                badgeEstado.style.display = 'block';
            } else {
                inputAula.value = '';
                inputAula.placeholder = 'Ej: Aula 302, Laboratorio...';
            }
        }

        function mostrarListaDocentes() {
            const lista = document.getElementById('lista_docentes');
            const items = lista.getElementsByClassName('search-item');
            for (let i = 0; i < items.length; i++) {
                items[i].style.display = 'block';
            }
            lista.style.display = 'block';
        }

        function filtrarDocentes() {
            let input = document.getElementById('input_buscar_docente').value.toLowerCase();
            let lista = document.getElementById('lista_docentes');
            let items = lista.getElementsByClassName('search-item');
            let visibles = 0;

            for (let i = 0; i < items.length; i++) {
                let texto = items[i].innerText.toLowerCase();
                if (input.trim() === '' || texto.includes(input) || items[i].dataset.fijo === '1') {
                    items[i].style.display = 'block';
                    visibles++;
                } else {
                    items[i].style.display = 'none';
                }
            }
            lista.style.display = visibles > 0 ? 'block' : 'none';
        }

        function seleccionarDocente(id, nombre, area) {
            document.getElementById('input_buscar_docente').value = nombre;
            document.getElementById('id_docente_hidden').value = id;

            document.getElementById('lbl_curso_empresa').innerText = 'Curso / Área (Automático)';
            const inputCurso = document.getElementById('input_curso_auto');
            inputCurso.value = area ? area : '';
            inputCurso.placeholder = 'Se autocompleta con el docente...';

            document.getElementById('caja_tercero').style.display = 'none';
            document.getElementById('input_nombre_tercero').required = false;
            document.getElementById('lista_docentes').style.display = 'none';

            actualizarHorarioDocente();
            actualizarProyectoresPorCurso(area);
            verificarPrestamoActivoDocente(id);
        }

        function seleccionarOtro() {
            document.getElementById('input_buscar_docente').value = 'OTRO / TERCERO / VISITANTE';
            document.getElementById('id_docente_hidden').value = 'otro';

            document.getElementById('lbl_curso_empresa').innerText = 'Empresa / Institución / De dónde viene';
            const inputCurso = document.getElementById('input_curso_auto');
            inputCurso.value = '';
            inputCurso.placeholder = 'Ej: UGEL Piura, Soporte Técnico, Dirección...';

            document.getElementById('caja_tercero').style.display = 'block';
            document.getElementById('input_nombre_tercero').required = true;
            document.getElementById('input_nombre_tercero').focus();

            const inputAula = document.getElementById('input_aula_horario');
            inputAula.value = '';
            inputAula.classList.remove('horario-detectado');
            inputAula.placeholder = 'Ej: Aula 302, Auditorio, Dirección...';
            document.getElementById('badge_horario_estado').style.display = 'none';
            document.getElementById('lista_docentes').style.display = 'none';

            actualizarProyectoresPorCurso('');
            verificarPrestamoActivoDocente(0);
        }

        function setRecurso(tipo, valor) {
            let hiddenInput = document.getElementById('input_' + tipo + '_estado');
            let detalleDiv = document.getElementById('detalle_' + tipo);
            let btnSi = document.getElementById('btn_' + tipo + '_si');
            let btnNo = document.getElementById('btn_' + tipo + '_no');

            hiddenInput.value = valor;
            btnSi.classList.remove('active-si');
            btnNo.classList.remove('active-no');

            if (valor === 'SI') {
                btnSi.classList.add('active-si');
                detalleDiv.style.display = 'block';
            } else {
                btnNo.classList.add('active-no');
                detalleDiv.style.display = 'none';       
                let inputs = detalleDiv.querySelectorAll('input[type="checkbox"]');
                inputs.forEach(chk => chk.checked = false);
                if (tipo === 'laptop') {
                    seleccionadasDeAula.clear();
                    renderizarSeleccionadasDeAula();
                    const selAula = document.getElementById('select_aula_apoyo');
                    if (selAula) selAula.value = '';
                    const contDisp = document.getElementById('chips_aula_disponibles');
                    if (contDisp) contDisp.innerHTML = '';
                }
            }
        }

        document.addEventListener('click', function(e) {
            const list = document.getElementById('lista_docentes');
            const input = document.getElementById('input_buscar_docente');
            if (e.target !== list && e.target !== input && !list.contains(e.target)) {
                list.style.display = 'none';
            }
        });
    </script>
</body>
</html>