<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

if (file_exists('conexion.php')) {
    include('conexion.php');
} else {
    die("Error: No se encontró el archivo conexion.php");
}

$mensaje = "";
$error = "";

// ==========================================
// VALIDACIÓN DE PARÁMETROS DE HORARIO
// ==========================================
function normalizarYValidarCelda($valor) {
    $v = strtoupper(trim(preg_replace('/\s+/', ' ', $valor)));
    if ($v === '') {
        return ['valido' => true, 'valor' => ''];
    }

    // 1. Códigos administrativos solos: AP, AE, TC, RE
    if (in_array($v, ['AP', 'AE', 'TC', 'RE'], true)) {
        return ['valido' => true, 'valor' => $v];
    }

    // 2. Grado + Sección + Sufijo opcional (ej: "3F", "3F T", "3FT", "2A RE", "2ARE", "4I DPCC")
    if (preg_match('/^([1-5])([A-Z])(?:\s*([A-Z]{1,6}))?$/', $v, $m)) {
        $grado = intval($m[1]);
        $seccion = $m[2];
        $sufijo = isset($m[3]) ? $m[3] : '';

        // Regla: 1°, 2° y 3° solo A-L | 4° y 5° solo A-J
        if ($grado <= 3 && ($seccion < 'A' || $seccion > 'L')) {
            return ['valido' => false, 'valor' => $v];
        }
        if ($grado >= 4 && ($seccion < 'A' || $seccion > 'J')) {
            return ['valido' => false, 'valor' => $v];
        }

        // Si tiene sufijo (T, RE, DPCC, EPT, MAT, CYT, etc.), formatear con espacio: "3F T", "2A RE"
        $formateado = $grado . $seccion . ($sufijo !== '' ? ' ' . $sufijo : '');
        return ['valido' => true, 'valor' => $formateado];
    }

    return ['valido' => false, 'valor' => $v];
}

// Generar sugerencias rápidas para el autocompletado
function generarSugerencias() {
    $sug = [];
    foreach ([1, 2, 3] as $g) {
        foreach (range('A', 'L') as $s) {
            $sug[] = $g . $s;
            $sug[] = $g . $s . ' T';
            $sug[] = $g . $s . ' RE';
        }
    }
    foreach ([4, 5] as $g) {
        foreach (range('A', 'J') as $s) {
            $sug[] = $g . $s;
            $sug[] = $g . $s . ' T';
            $sug[] = $g . $s . ' RE';
        }
    }
    return array_merge($sug, ['AP', 'AE', 'TC', 'RE']);
}
$sugerencias_lista = generarSugerencias();

// Cargar la lista de profesores
$q_docentes = mysqli_query($conexion, "SELECT * FROM docentes");
if (!$q_docentes) {
    $error = "Error al consultar la tabla docentes: " . mysqli_error($conexion);
}

$docente_sel = isset($_GET['id_docente']) ? intval($_GET['id_docente']) : 0;
$turno_sel = isset($_GET['turno']) ? $_GET['turno'] : 'Tarde';

// Consultar qué turnos ya tienen horario registrado para cada docente
$turnos_por_docente = [];
$q_turnos_doc = mysqli_query($conexion, "SELECT ID_Docente, Turno, COUNT(*) AS total FROM horario_docente WHERE TRIM(Seccion) != '' GROUP BY ID_Docente, Turno");
if ($q_turnos_doc) {
    while ($td = mysqli_fetch_assoc($q_turnos_doc)) {
        $id_d = intval($td['ID_Docente']);
        $t_nom = ucfirst(strtolower(trim($td['Turno'])));
        if (!isset($turnos_por_docente[$id_d])) {
            $turnos_por_docente[$id_d] = [];
        }
        $turnos_por_docente[$id_d][] = $t_nom;
    }
}
$tiene_horario_registrado = ($docente_sel > 0 && !empty($turnos_por_docente[$docente_sel]));

if ($docente_sel > 0 && !isset($_GET['turno_manual']) && $tiene_horario_registrado) {
    $turnos_del_doc = $turnos_por_docente[$docente_sel];
    if (!in_array($turno_sel, $turnos_del_doc)) {
        $turno_sel = $turnos_del_doc[0];
    }
}

// GUARDAR HORARIO DOCENTE EN BASE DE DATOS
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_horario'])) {
    $id_docente_post = intval($_POST['id_docente']);
    $turno_post = mysqli_real_escape_string($conexion, $_POST['turno']);
    $matriz_horario = isset($_POST['horario']) ? $_POST['horario'] : [];

    if ($id_docente_post > 0) {
        $errores_celdas = [];
        $registros_limpios = [];

        foreach ($matriz_horario as $dia => $horas) {
            foreach ($horas as $num_hora => $seccion) {
                $res_val = normalizarYValidarCelda($seccion);
                if (!$res_val['valido']) {
                    $errores_celdas[] = "$dia ({$num_hora}° hora): '{$res_val['valor']}'";
                } elseif ($res_val['valor'] !== '') {
                    $registros_limpios[] = [
                        'dia' => mysqli_real_escape_string($conexion, $dia),
                        'hora' => intval($num_hora),
                        'seccion' => mysqli_real_escape_string($conexion, $res_val['valor'])
                    ];
                }
            }
        }

        if (!empty($errores_celdas)) {
            $error = "Valores fuera de parámetro: " . implode(", ", $errores_celdas) . ". Recuerda: 1° a 3° (A-L), 4° a 5° (A-J) con sufijo opcional (T, RE, etc.) o AP, AE, TC, RE.";
            $docente_sel = $id_docente_post;
            $turno_sel = $_POST['turno'];
        } else {
            mysqli_query($conexion, "DELETE FROM horario_docente WHERE ID_Docente = '$id_docente_post' AND Turno = '$turno_post'");

            foreach ($registros_limpios as $reg) {
                mysqli_query($conexion, "INSERT INTO horario_docente (ID_Docente, Turno, Dia_Semana, Numero_Hora, Seccion) 
                                         VALUES ('$id_docente_post', '$turno_post', '{$reg['dia']}', '{$reg['hora']}', '{$reg['seccion']}')");
            }
            $mensaje = "¡El horario del docente se ha guardado exitosamente!";
            $docente_sel = $id_docente_post;
            $turno_sel = $_POST['turno'];
            $tiene_horario_registrado = true;
            $turnos_por_docente[$docente_sel] = [$turno_sel];
        }
    }
}

// CARGAR HORARIO REGISTRADO SI SE SELECCIONÓ UN DOCENTE
$horario_map = [];
if ($docente_sel > 0) {
    $q_h = mysqli_query($conexion, "SELECT * FROM horario_docente WHERE ID_Docente = '$docente_sel' AND Turno = '$turno_sel'");
    if ($q_h) {
        while ($r = mysqli_fetch_assoc($q_h)) {
            $key = $r['Dia_Semana'] . '_' . $r['Numero_Hora'];
            $horario_map[$key] = strtoupper(trim($r['Seccion']));
        }
    }
}

$dias = ['Lunes', 'Martes', 'Miercoles', 'Jueves', 'Viernes'];

if ($turno_sel === 'Mañana') {
    $horas_bloques = [
        1 => '1° Hora (07:00 - 07:45)',
        2 => '2° Hora (07:45 - 08:30)',
        3 => '3° Hora (08:30 - 09:15)',
        4 => '4° Hora (09:15 - 10:05)',
        5 => '5° Hora (10:25 - 11:10)',
        6 => '6° Hora (11:10 - 11:55)',
        7 => '7° Hora (11:55 - 12:40)'
    ];
} else {
    $horas_bloques = [
        1 => '1° Hora (1:05 - 1:50)',
        2 => '2° Hora (1:50 - 2:35)',
        3 => '3° Hora (2:35 - 3:20)',
        4 => '4° Hora (3:20 - 4:05)',
        5 => '5° Hora (4:25 - 5:10)',
        6 => '6° Hora (5:10 - 5:55)',
        7 => '7° Hora (5:55 - 6:40)'
    ];
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Asignación de Horarios - AIP Fátima</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />

    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Poppins', sans-serif; }
        body { 
            background-color: #f1f5f9; 
            color: #1e293b; 
            min-height: 100vh; 
            padding: 30px 20px; 
            display: flex; 
            flex-direction: column; 
            align-items: center; 
            font-size: 15px;
        }
        .main-card { 
            background: #ffffff; 
            border-radius: 16px; 
            width: 100%; 
            max-width: 1350px; 
            padding: 35px; 
            box-shadow: 0 8px 25px rgba(15, 23, 42, 0.06); 
            border: 1px solid #e2e8f0; 
        }
        .header-title { 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            margin-bottom: 20px; 
            border-bottom: 2px solid #f1f5f9; 
            padding-bottom: 18px; 
            flex-wrap: wrap;
            gap: 12px;
        }
        .header-title h1 { 
            font-size: 22px; 
            font-weight: 700; 
            color: #0f172a; 
            text-transform: uppercase; 
            letter-spacing: 0.5px; 
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .btn-top { 
            background: #4f46e5; 
            color: white; 
            padding: 11px 18px; 
            border-radius: 9px; 
            text-decoration: none; 
            font-size: 14.5px; 
            font-weight: 600; 
            transition: 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 7px;
        }
        .btn-top:hover { background: #4338ca; }

        .parametros-banner {
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            color: #1e40af;
            padding: 12px 18px;
            border-radius: 10px;
            font-size: 13.5px;
            margin-bottom: 20px;
            display: flex;
            flex-wrap: wrap;
            gap: 14px;
            align-items: center;
        }
        .param-badge {
            background: #ffffff;
            border: 1px solid #93c5fd;
            padding: 3px 10px;
            border-radius: 6px;
            font-weight: 700;
            color: #1d4ed8;
        }

        .selector-box { 
            display: flex; 
            gap: 24px; 
            background: #f8fafc; 
            padding: 22px; 
            border-radius: 12px; 
            margin-bottom: 28px; 
            align-items: flex-end; 
            flex-wrap: wrap; 
            border: 1px solid #e2e8f0;
        }
        .selector-box > div { flex: 1; min-width: 280px; }
        .selector-box label { 
            font-size: 14px; 
            font-weight: 700; 
            color: #334155; 
            display: block; 
            margin-bottom: 8px; 
        }
        
        .select2-container { width: 100% !important; }
        .select2-container--default .select2-selection--single {
            background-color: #ffffff !important;
            border: 1.5px solid #cbd5e1 !important;
            border-radius: 9px !important;
            height: 48px !important;
            display: flex !important;
            align-items: center !important;
        }
        .select2-container--default .select2-selection--single .select2-selection__rendered {
            color: #0f172a !important;
            font-size: 15px !important;
            font-weight: 600 !important;
            padding-left: 14px !important;
        }
        .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 46px !important;
            right: 10px !important;
        }

        .select-turno { 
            width: 100%;
            background: #ffffff; 
            color: #0f172a; 
            border: 1.5px solid #cbd5e1; 
            padding: 10px 14px; 
            border-radius: 9px; 
            font-weight: 600; 
            outline: none; 
            font-size: 15px; 
            height: 48px; 
            cursor: pointer;
        }

        table { 
            width: 100%; 
            border-collapse: collapse; 
            margin-top: 10px; 
            border-radius: 12px;
            overflow: hidden;
        }
        th { 
            background: #eef2ff; 
            color: #3730a3; 
            padding: 16px 12px; 
            font-size: 15px; 
            font-weight: 700;
            text-transform: uppercase; 
            border: 1px solid #cbd5e1; 
            text-align: center; 
        }
        td { 
            padding: 12px 10px; 
            border: 1px solid #cbd5e1; 
            text-align: center; 
            background: #ffffff; 
            color: #1e293b;
            font-size: 15px;
        }
        td:first-child {
            background: #f8fafc;
            font-weight: 700;
            font-size: 15.5px;
            min-width: 175px;
        }
        
        .receso-row td { 
            background: #fef3c7 !important; 
            color: #92400e !important; 
            font-size: 13.5px; 
            font-weight: 700; 
            text-transform: uppercase; 
            letter-spacing: 1px; 
            padding: 10px; 
        }

        .hora-tag { 
            font-size: 13px; 
            color: #64748b; 
            font-weight: 500; 
            display: block; 
            margin-top: 3px;
        }
        .input-sec { 
            width: 100%; 
            background: #f8fafc; 
            color: #1d4ed8; 
            border: 1.5px solid #cbd5e1; 
            border-radius: 8px; 
            padding: 12px 10px; 
            text-align: center; 
            font-weight: 700; 
            font-size: 16px; 
            outline: none; 
            text-transform: uppercase; 
            transition: 0.15s;
        }
        .input-sec::placeholder {
            color: #94a3b8;
            font-weight: 500;
            font-size: 13px;
        }
        .input-sec:focus { 
            border-color: #2563eb; 
            background: #eff6ff; 
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
        }
        .input-sec.invalido {
            border-color: #ef4444 !important;
            background: #fef2f2 !important;
            color: #b91c1c !important;
        }
        .input-sec.especial {
            background: #f0fdf4;
            border-color: #86efac;
            color: #15803d;
        }

        .btn-guardar { 
            background: #10b981; 
            color: white; 
            border: none; 
            padding: 14px 34px; 
            border-radius: 10px; 
            font-weight: 700; 
            font-size: 16px; 
            cursor: pointer; 
            float: right; 
            margin-top: 24px; 
            display: inline-flex; 
            align-items: center; 
            gap: 9px; 
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.25);
            transition: 0.2s;
        }
        .btn-guardar:hover { background: #059669; transform: translateY(-1px); }

        .alert { padding: 15px; border-radius: 10px; font-weight: 600; font-size: 14.5px; width: 100%; text-align: center; margin-bottom: 22px; }
        .alert-success { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
        .alert-danger { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
    </style>
</head>
<body>

    <div class="main-card">
        <?php if (!empty($mensaje)): ?><div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> <?php echo $mensaje; ?></div><?php endif; ?>
        <?php if (!empty($error)): ?><div class="alert alert-danger"><i class="fa-solid fa-triangle-exclamation"></i> <?php echo $error; ?></div><?php endif; ?>
        <div id="alerta_js" class="alert alert-danger" style="display:none;"></div>

        <div class="header-title">
            <h1><i class="fa-solid fa-calendar-days"></i> Registro de Horario por Docente</h1>
            <a href="panel.php" class="btn-top"><i class="fa-solid fa-arrow-left"></i> Volver al Panel</a>
        </div>

        <!-- LEYENDA DE PARÁMETROS PERMITIDOS -->
        <div class="parametros-banner">
            <span><i class="fa-solid fa-shield-halved"></i> <strong>Parámetros permitidos:</strong></span>
            <span>1°, 2° y 3°: <span class="param-badge">A hasta L</span> (Ej: 1A, 3F T, 2A RE)</span>
            <span>4° y 5°: <span class="param-badge">A hasta J</span> (Ej: 4A, 5C RE, 4J T)</span>
            <span>Bloques: <span class="param-badge">AP / AE / TC / RE</span></span>
        </div>

        <form method="GET" action="horarios.php" id="form_filtro">
            <div class="selector-box">
                <div>
                    <label><i class="fa-solid fa-magnifying-glass"></i> Buscar Docente por Apellido o Nombre:</label>
                    <select name="id_docente" id="select_docente" onchange="document.getElementById('form_filtro').submit()">
                        <option value="0">-- Escribe un nombre o apellido --</option>
                        <?php if ($q_docentes && mysqli_num_rows($q_docentes) > 0): ?>
                            <?php while($d = mysqli_fetch_assoc($q_docentes)): ?>
                                <?php 
                                    $id_doc = 0;
                                    foreach (['ID_Docente', 'id_docente', 'ID', 'id'] as $k) {
                                        if (isset($d[$k])) { $id_doc = $d[$k]; break; }
                                    }

                                    $partes_nombre = [];
                                    foreach ($d as $col => $val) {
                                        if ($col !== 'ID_Docente' && $col !== 'id_docente' && $col !== 'ID' && $col !== 'id') {
                                            $val_t = trim($val);
                                            if (!empty($val_t) && !is_numeric($val_t)) {
                                                $partes_nombre[] = $val_t;
                                            }
                                        }
                                    }

                                    $nombre_display = !empty($partes_nombre) ? implode(' ', $partes_nombre) : "Docente #" . $id_doc;
                                ?>
                                <option value="<?php echo $id_doc; ?>" <?php echo $docente_sel == $id_doc ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($nombre_display); ?>
                                </option>
                            <?php endwhile; ?>
                        <?php endif; ?>
                    </select>
                </div>

                <div>
                    <label><i class="fa-solid fa-clock"></i> Turno:</label>
                    <input type="hidden" name="turno_manual" value="1">
                    <select name="turno" class="select-turno" onchange="document.getElementById('form_filtro').submit()">
                        <option value="Tarde" <?php echo $turno_sel == 'Tarde' ? 'selected' : ''; ?>>Turno Tarde (1:05 PM - 6:40 PM)</option>
                        <option value="Mañana" <?php echo $turno_sel == 'Mañana' ? 'selected' : ''; ?>>Turno Mañana (7:00 AM - 12:40 PM)</option>
                    </select>
                </div>
            </div>
        </form>

        <!-- LISTA AUTOCOMPLETADA DE SECCIONES Y CÓDIGOS VÁLIDOS -->
        <datalist id="lista_secciones_validas">
            <?php foreach($sugerencias_lista as $op): ?>
                <option value="<?php echo $op; ?>">
            <?php endforeach; ?>
        </datalist>

        <?php if ($docente_sel > 0): ?>
            <form method="POST" action="horarios.php?id_docente=<?php echo $docente_sel; ?>&turno=<?php echo urlencode($turno_sel); ?>" onsubmit="return validarTablaCompleta(event)">
                <input type="hidden" name="guardar_horario" value="1">
                <input type="hidden" name="id_docente" value="<?php echo $docente_sel; ?>">
                <input type="hidden" name="turno" value="<?php echo htmlspecialchars($turno_sel); ?>">

                <table>
                    <thead>
                        <tr>
                            <th style="width: 200px;">Hora Pedagógica</th>
                            <?php foreach($dias as $dia): ?>
                                <th><?php echo $dia; ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($horas_bloques as $num_h => $lbl_hora): ?>
                            <tr>
                                <td>
                                    <strong><?php echo $num_h; ?>° Hora</strong>
                                    <span class="hora-tag"><?php echo $lbl_hora; ?></span>
                                </td>
                                <?php foreach($dias as $dia): ?>
                                    <?php 
                                        $key = $dia . '_' . $num_h; 
                                        $val = isset($horario_map[$key]) ? $horario_map[$key] : '';
                                        $es_esp = in_array($val, ['AP', 'AE', 'TC', 'RE']);
                                    ?>
                                    <td>
                                        <input type="text" 
                                               list="lista_secciones_validas"
                                               class="input-sec <?php echo $es_esp ? 'especial' : ''; ?>" 
                                               name="horario[<?php echo $dia; ?>][<?php echo $num_h; ?>]" 
                                               value="<?php echo htmlspecialchars($val); ?>" 
                                               maxlength="10"
                                               placeholder="Ej: 3F T"
                                               oninput="validarCeldaEnVivo(this, false)"
                                               onblur="validarCeldaEnVivo(this, true)">
                                    </td>
                                <?php endforeach; ?>
                            </tr>

                            <!-- SEPARADOR DE RECESO EN LA 4° HORA -->
                            <?php if ($num_h == 4): ?>
                                <tr class="receso-row">
                                    <td><i class="fa-solid fa-mug-hot"></i> RECESO</td>
                                    <td colspan="5">
                                        <?php echo ($turno_sel === 'Mañana') ? '10:05 AM - 10:25 AM (20 MIN)' : '4:05 PM - 4:25 PM (20 MIN)'; ?>
                                    </td>
                                </tr>
                            <?php endif; ?>

                        <?php endforeach; ?>
                    </tbody>
                </table>

                <button type="submit" class="btn-guardar"><i class="fa-solid fa-floppy-disk"></i> Guardar Horario Docente</button>
            </form>
        <?php else: ?>
            <div style="text-align: center; color: #94a3b8; padding: 50px 20px;">
                <i class="fa-solid fa-magnifying-glass" style="font-size: 35px; margin-bottom: 12px; color: #38bdf8;"></i>
                <p style="font-size: 14px;">Escribe el apellido o nombre del docente arriba para filtrar y editar su matriz de horario.</p>
            </div>
        <?php endif; ?>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script>
        const CODIGOS_ESPECIALES = new Set(['AP', 'AE', 'TC', 'RE']);

        function evaluarCelda(rawValor, formatear) {
            let v = rawValor.toUpperCase().replace(/\s+/g, ' ');
            let vTrim = v.trim();

            if (vTrim === '') {
                return { valido: true, texto: '', especial: false };
            }

            if (CODIGOS_ESPECIALES.has(vTrim)) {
                return { valido: true, texto: vTrim, especial: true };
            }

            let m = vTrim.match(/^([1-5])([A-Z])(?:\s*([A-Z]{1,6}))?$/);
            if (m) {
                let grado = parseInt(m[1], 10);
                let sec = m[2];
                let suf = m[3] || '';

                if (grado <= 3 && (sec < 'A' || sec > 'L')) {
                    return { valido: false, texto: v, especial: false };
                }
                if (grado >= 4 && (sec < 'A' || sec > 'J')) {
                    return { valido: false, texto: v, especial: false };
                }

                let textoFinal = formatear ? (grado + sec + (suf ? ' ' + suf : '')) : v;
                return { valido: true, texto: textoFinal, especial: false };
            }

            return { valido: false, texto: v, especial: false };
        }

        function validarCeldaEnVivo(input, formatear) {
            let res = evaluarCelda(input.value, formatear);
            input.value = res.texto;

            input.classList.remove('invalido', 'especial');
            if (res.texto.trim() !== '') {
                if (!res.valido) {
                    input.classList.add('invalido');
                } else if (res.especial) {
                    input.classList.add('especial');
                }
            }
            return res.valido;
        }

        function validarTablaCompleta(e) {
            let inputs = document.querySelectorAll('.input-sec');
            let errores = [];

            inputs.forEach(inp => {
                if (!validarCeldaEnVivo(inp, true)) {
                    errores.push(inp.value);
                }
            });

            let alertaJs = document.getElementById('alerta_js');
            if (errores.length > 0) {
                e.preventDefault();
                alertaJs.innerHTML = `<i class="fa-solid fa-triangle-exclamation"></i> Hay casillas marcadas en rojo con valores no permitidos (<strong>${errores.join(', ')}</strong>). Solo se acepta: <strong>1° a 3° (A hasta L)</strong>, <strong>4° a 5° (A hasta J)</strong> con sufijo opcional (T, RE, etc.) o <strong>AP, AE, TC, RE</strong>.`;
                alertaJs.style.display = 'block';
                alertaJs.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return false;
            }

            alertaJs.style.display = 'none';
            return true;
        }

        $(document).ready(function() {
            $('#select_docente').select2({
                placeholder: "-- Escribe apellido o nombre --",
                allowClear: true
            });

            document.querySelectorAll('.input-sec').forEach(inp => validarCeldaEnVivo(inp, true));
        });
    </script>
</body>
</html>
