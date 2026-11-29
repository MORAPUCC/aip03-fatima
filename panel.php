<?php
session_start();
include('../conexion.php');
date_default_timezone_set('America/Lima');
// SINCRONIZACIÓN INTELIGENTE: Mantiene 'Prestado' solo los equipos en préstamos activos O en aulas apartadas activas
$equipos_en_uso_sql = [];
$q_activos_sync = mysqli_query($conexion, "SELECT p.ID_Prestamo, p.Observaciones FROM prestamo p WHERE p.Estado IN ('Pendiente', 'Apartado')");
if ($q_activos_sync) {
    while ($pa = mysqli_fetch_assoc($q_activos_sync)) {
        $id_pa = intval($pa['ID_Prestamo']);
        $q_dp = mysqli_query($conexion, "SELECT ID_Recurso FROM detalle_prestamo WHERE ID_Prestamo = '$id_pa'");
        if ($q_dp) {
            while ($rdp = mysqli_fetch_assoc($q_dp)) {
                $equipos_en_uso_sql[] = intval($rdp['ID_Recurso']);
            }
        }
        if (preg_match('/\[IDS:([0-9,]+)\]/', $pa['Observaciones'], $m_ids_p)) {
            foreach (explode(',', $m_ids_p[1]) as $id_r_p) {
                if (intval($id_r_p) > 0) $equipos_en_uso_sql[] = intval($id_r_p);
            }
        }
      if (preg_match_all('/(Laptop|Proyector|Control)\s*N°\s*([^|•,\-\[\]\(]+)(?:\s*\(([^)]+)\))?/iu', $pa['Observaciones'], $m_act, PREG_SET_ORDER)) {
         foreach ($m_act as $ma) {
             $t_ma = mysqli_real_escape_string($conexion, ucfirst(strtolower(trim($ma[1]))));
             $c_ma = mysqli_real_escape_string($conexion, trim($ma[2]));
             $aula_txt = isset($ma[3]) ? mysqli_real_escape_string($conexion, trim($ma[3])) : '';

             if ($aula_txt !== '') {
                 $q_id_r = mysqli_query($conexion, "SELECT r.ID_Recurso FROM recurso_tecnologico r INNER JOIN aula a ON r.ID_Aula = a.ID_Aula WHERE r.Tipo = '$t_ma' AND r.Codigo = '$c_ma' AND a.Numero_aula = '$aula_txt' LIMIT 1");
             } else {
                 $q_id_r = mysqli_query($conexion, "SELECT ID_Recurso FROM recurso_tecnologico WHERE Tipo = '$t_ma' AND Codigo = '$c_ma' AND (ID_Aula IS NULL OR ID_Aula = 0) LIMIT 1");
             }

             if ($q_id_r && $r_id_r = mysqli_fetch_assoc($q_id_r)) {
                 $equipos_en_uso_sql[] = intval($r_id_r['ID_Recurso']);
             }
         }
     }
    }
}
$q_aulas_sync = @mysqli_query($conexion, "SELECT Observaciones FROM reserva_aula WHERE Estado_devolucion != 'Devuelto' OR Estado_devolucion IS NULL");
if ($q_aulas_sync) {
    while ($ra_s = mysqli_fetch_assoc($q_aulas_sync)) {
        if (preg_match('/\[IDS:([0-9,]+)\]/', $ra_s['Observaciones'], $m_ids)) {
            foreach (explode(',', $m_ids[1]) as $id_r_a) {
                if (intval($id_r_a) > 0) $equipos_en_uso_sql[] = intval($id_r_a);
            }
        }
    }
}
$equipos_en_uso_sql = array_unique($equipos_en_uso_sql);
if (!empty($equipos_en_uso_sql)) {
    $ids_str = implode(',', $equipos_en_uso_sql);
    @mysqli_query($conexion, "UPDATE recurso_tecnologico SET Estado = 'Prestado' WHERE ID_Recurso IN ($ids_str)");
    @mysqli_query($conexion, "UPDATE recurso_tecnologico SET Estado = 'Disponible' WHERE Estado = 'Prestado' AND ID_Recurso NOT IN ($ids_str)");
} else {
    @mysqli_query($conexion, "UPDATE recurso_tecnologico SET Estado = 'Disponible' WHERE Estado = 'Prestado'");
}
// PROCESAR ACCIÓN DE NOTA RÁPIDA ENTRE TURNOS
if (isset($_POST['guardar_nota_rapida'])) {
    $id_p_nota = intval($_POST['id_prestamo_nota']);
    $nota_txt = mysqli_real_escape_string($conexion, trim($_POST['nota_turno']));
    $q_o = mysqli_query($conexion, "SELECT Observaciones FROM prestamo WHERE ID_Prestamo = '$id_p_nota'");
    $r_o = mysqli_fetch_assoc($q_o);
    $obs_actual = $r_o['Observaciones'];
    $obs_limpia = preg_replace('/-\s*Nota:\s*.+$/', '', $obs_actual);
    $obs_nueva = trim($obs_limpia) . " - Nota: " . $nota_txt;
    mysqli_query($conexion, "UPDATE prestamo SET Observaciones = '$obs_nueva' WHERE ID_Prestamo = '$id_p_nota'");
    header("Location: panel.php");
    exit();
} 
// PROCESAR ACCIONES RÁPIDAS (DEVUELTO / APARTADO / LIBERAR AULA)
if (isset($_GET['accion']) && isset($_GET['id'])) {
    $id_p = intval($_GET['id']);
    $accion = $_GET['accion'];
    if ($accion === 'devuelto' || $accion === 'liberar_aula_prestamo') {
        $q_obs_dev = mysqli_query($conexion, "SELECT Observaciones FROM prestamo WHERE ID_Prestamo = '$id_p'");
        $obs_prev = ($q_obs_dev && $r_od = mysqli_fetch_assoc($q_obs_dev)) ? $r_od['Observaciones'] : '';
        $obs_nueva_dev = mysqli_real_escape_string($conexion, $obs_prev . " • Devuelto el: " . date('d/m/Y H:i'));
        mysqli_query($conexion, "UPDATE prestamo SET Estado = 'Devuelto', Observaciones = '$obs_nueva_dev' WHERE ID_Prestamo = '$id_p'");
        $res_det = mysqli_query($conexion, "SELECT ID_Recurso FROM detalle_prestamo WHERE ID_Prestamo = '$id_p'");
        if ($res_det) {
            while ($row = mysqli_fetch_assoc($res_det)) {
                $id_rec = intval($row['ID_Recurso']);
                mysqli_query($conexion, "UPDATE recurso_tecnologico SET Estado = 'Disponible' WHERE ID_Recurso = '$id_rec'");
            }
        }
        if (preg_match('/\[IDS:([0-9,]+)\]/', $obs_prev, $m_ids_lib_p)) {
            $ids_lib_p = implode(',', array_map('intval', explode(',', $m_ids_lib_p[1])));
            if (!empty($ids_lib_p)) {
                mysqli_query($conexion, "UPDATE recurso_tecnologico SET Estado = 'Disponible' WHERE ID_Recurso IN ($ids_lib_p)");
            }
        }
        if (preg_match_all('/(Laptop|Proyector|Control)\s*N°\s*([^|•,\-\[\]\(]+)(?:\s*\(([^)]+)\))?/iu', $obs_prev, $m_dev, PREG_SET_ORDER)) {
         foreach ($m_dev as $md) {
             $t_md = mysqli_real_escape_string($conexion, ucfirst(strtolower(trim($md[1]))));
             $c_md = mysqli_real_escape_string($conexion, trim($md[2]));
             $aula_md = isset($md[3]) ? mysqli_real_escape_string($conexion, trim($md[3])) : '';
             if ($aula_md !== '') {
                 mysqli_query($conexion, "UPDATE recurso_tecnologico r INNER JOIN aula a ON r.ID_Aula = a.ID_Aula SET r.Estado = 'Disponible' WHERE r.Tipo = '$t_md' AND r.Codigo = '$c_md' AND a.Numero_aula = '$aula_md'");
             } else {
                 mysqli_query($conexion, "UPDATE recurso_tecnologico SET Estado = 'Disponible' WHERE Tipo = '$t_md' AND Codigo = '$c_md' AND (ID_Aula IS NULL OR ID_Aula = 0)");
             }
         }
     }
    } elseif ($accion === 'apartado') {
        mysqli_query($conexion, "UPDATE prestamo SET Estado = 'Apartado' WHERE ID_Prestamo = '$id_p'");
    } elseif ($accion === 'liberar_aula') {
        $q_ra_lib = @mysqli_query($conexion, "SELECT Observaciones FROM reserva_aula WHERE ID_Reserva = '$id_p'");
        if ($q_ra_lib && $r_ra_lib = mysqli_fetch_assoc($q_ra_lib)) {
            if (preg_match('/\[IDS:([0-9,]+)\]/', $r_ra_lib['Observaciones'], $m_ids_lib)) {
                $ids_lib_clean = implode(',', array_map('intval', explode(',', $m_ids_lib[1])));
                if (!empty($ids_lib_clean)) {
                    mysqli_query($conexion, "UPDATE recurso_tecnologico SET Estado = 'Disponible' WHERE ID_Recurso IN ($ids_lib_clean)");
                }
            }
        }
        @mysqli_query($conexion, "UPDATE reserva_aula SET Estado_devolucion = 'Devuelto' WHERE ID_Reserva = '$id_p'");
    }
    header("Location: panel.php");
    exit();
}
// FILTRO SQL PARA DISTINGUIR PRÉSTAMOS NORMALES VS APARTADOS DE AULA
$condicion_solo_prestamo = "(p.ID_Aula IS NULL OR p.ID_Aula = 0) AND p.Observaciones NOT LIKE 'Apartado por Docente%' AND p.Observaciones NOT LIKE 'RESERVA_AULA%'";
$condicion_solo_aula     = "((p.ID_Aula IS NOT NULL AND p.ID_Aula > 0) OR p.Observaciones LIKE 'Apartado por Docente%' OR p.Observaciones LIKE 'RESERVA_AULA%')";
// CONTADORES SUPERIORES
$sql_prestamos_activos = "SELECT COUNT(*) AS total FROM prestamo p WHERE (p.Estado = 'Pendiente' OR p.Estado = 'Apartado') AND $condicion_solo_prestamo";
$res_prestamos = mysqli_query($conexion, $sql_prestamos_activos);
$prestamos_activos = ($res_prestamos) ? mysqli_fetch_assoc($res_prestamos)['total'] : 0;
$sql_laps_prestacion = "SELECT COUNT(*) AS total_general, 
                        SUM(CASE WHEN Estado = 'Disponible' THEN 1 ELSE 0 END) AS disponibles 
                        FROM recurso_tecnologico 
                        WHERE Tipo = 'Laptop' AND (ID_Aula IS NULL OR ID_Aula = 0) AND Estado != 'Sin Asignar'";
$res_laps_kpi = mysqli_query($conexion, $sql_laps_prestacion);
$kpi_laps = ($res_laps_kpi) ? mysqli_fetch_assoc($res_laps_kpi) : ['total_general' => 0, 'disponibles' => 0];
$sql_equipos = "SELECT Tipo, COUNT(*) AS total_general, SUM(CASE WHEN Estado = 'Disponible' THEN 1 ELSE 0 END) AS disponibles FROM recurso_tecnologico GROUP BY Tipo";
$res_equipos = mysqli_query($conexion, $sql_equipos);
$totales_equipos = [
    'Laptop' => ['total' => (int)$kpi_laps['total_general'], 'disponibles' => (int)$kpi_laps['disponibles']],
    'Proyector' => ['total' => 0, 'disponibles' => 0],
    'Control' => ['total' => 0, 'disponibles' => 0]
];
if ($res_equipos) {
    while ($row = mysqli_fetch_assoc($res_equipos)) {
        $tipo = $row['Tipo'];
        if ($tipo !== 'Laptop' && isset($totales_equipos[$tipo])) {
            $totales_equipos[$tipo]['total'] = (int)$row['total_general'];
            $totales_equipos[$tipo]['disponibles'] = (int)$row['disponibles'];
        }
    }
}
$sql_docentes = "SELECT COUNT(*) AS total FROM docentes";
$res_docentes = mysqli_query($conexion, $sql_docentes);
$total_docentes = ($res_docentes) ? mysqli_fetch_assoc($res_docentes)['total'] : 0;
// TABLA 1: SOLO PRÉSTAMOS ACTIVOS DE EQUIPOS + DETECCIÓN DE VENCIDOS PASADAS LAS 19:00 (7:00 PM)
$sql_pendientes = "SELECT p.*, IFNULL(d.Nombres_apellidos, 'TERCERO / VISITANTE') AS Nombres_apellidos 
                   FROM prestamo p 
                   LEFT JOIN docentes d ON p.ID_Docente = d.ID_Docente 
                   WHERE (p.Estado = 'Pendiente' OR p.Estado = 'Apartado')
                   AND $condicion_solo_prestamo
                   ORDER BY p.Fecha ASC, p.ID_Prestamo DESC LIMIT 25";
$res_pendientes = mysqli_query($conexion, $sql_pendientes);
$fecha_hoy_actual = date('Y-m-d');
$hora_actual_str  = date('H:i:s');
$es_despues_7pm   = ($hora_actual_str >= '19:00:00');
$lista_pendientes_procesada = [];
$alertas_vencidas = [];
if ($res_pendientes && mysqli_num_rows($res_pendientes) > 0) {
    while ($p = mysqli_fetch_assoc($res_pendientes)) {
        $id_p = intval($p['ID_Prestamo']);
        $fecha_p = trim($p['Fecha']);
        $hora_p  = trim($p['Hora']);
        // Regla: vencido si es de días anteriores, o si es de hoy después de las 19:00 (7:00 PM)
        $esta_vencido = false;
        $motivo_vencido = '';
        if ($fecha_p < $fecha_hoy_actual) {
            $esta_vencido = true;
            $motivo_vencido = 'No devuelto (' . date('d/m/Y', strtotime($fecha_p)) . ')';
        } elseif ($fecha_p === $fecha_hoy_actual && $es_despues_7pm && $hora_p < '19:00:00') {
            $esta_vencido = true;
            $motivo_vencido = 'Pasó cierre 7:00 PM';
        }

        // Obtener equipos asociados
        $equipos_items = [];
        $equipos_texto_alerta = [];

        $sql_det_equipos = "SELECT r.Codigo, r.Tipo 
                            FROM detalle_prestamo dp 
                            INNER JOIN recurso_tecnologico r ON dp.ID_Recurso = r.ID_Recurso 
                            WHERE dp.ID_Prestamo = '$id_p'";
        $res_det_equipos = mysqli_query($conexion, $sql_det_equipos);
        if ($res_det_equipos && mysqli_num_rows($res_det_equipos) > 0) {
            while ($rec = mysqli_fetch_assoc($res_det_equipos)) {
                $equipos_items[] = ['Tipo' => $rec['Tipo'], 'Codigo' => $rec['Codigo']];
                $equipos_texto_alerta[] = $rec['Tipo'] . ' N° ' . $rec['Codigo'];
            }
        }

        $obs_panel = preg_replace('/.ert\{\}/u', ' • ', $p['Observaciones']);
        $eq_resp_panel = [];
        if (preg_match('/(?:[|•]\s*)?Equipos:\s*([^|•\-]+)/u', $obs_panel, $m_eq_p)) {
            $eq_resp_panel = array_map('trim', explode(',', $m_eq_p[1]));
            $obs_panel = trim(str_replace($m_eq_p[0], '', $obs_panel));
            $obs_panel = trim($obs_panel, " |•-");
        }

        if (empty($equipos_texto_alerta) && !empty($eq_resp_panel)) {
            foreach ($eq_resp_panel as $eq_r_txt) {
                if ($eq_r_txt !== '') $equipos_texto_alerta[] = $eq_r_txt;
            }
        }

        $nom_docente = (!empty($p['Nombres_apellidos']) && $p['Nombres_apellidos'] !== 'No registrado')
            ? $p['Nombres_apellidos']
            : 'TERCERO / VISITANTE';

        // Extraer curso/área para la alerta
        $curso_alerta = 'No especificado';
        if (preg_match('/Curso\/Área:\s*([^|•\-]+)/u', $obs_panel, $mc_alerta)) {
            $curso_alerta = trim($mc_alerta[1]);
        }

        $p['esta_vencido']    = $esta_vencido;
        $p['motivo_vencido']  = $motivo_vencido;
        $p['obs_panel']       = $obs_panel;
        $p['equipos_items']   = $equipos_items;
        $p['eq_resp_panel']   = $eq_resp_panel;
        $p['nom_docente']     = $nom_docente;
        $lista_pendientes_procesada[] = $p;

        if ($esta_vencido) {
            $alertas_vencidas[] = [
                'id'      => $id_p,
                'docente' => $nom_docente,
                'curso'   => $curso_alerta,
                'obs'     => $obs_panel,
                'equipos' => !empty($equipos_texto_alerta) ? implode(', ', $equipos_texto_alerta) : 'Equipos registrados en observación',
                'fecha'   => date('d/m/Y', strtotime($fecha_p)),
                'hora'    => substr($hora_p, 0, 5),
                'turno'   => $p['Turno'] ?? '',
                'motivo'  => $motivo_vencido
            ];
        }
    }
}

// TABLA 2: AULAS APARTADAS / RESERVADAS ACTIVAS
$sql_aulas_en_prestamo = "SELECT p.*, a.Numero_aula, IFNULL(d.Nombres_apellidos, 'No asignado') AS Nombres_apellidos
                          FROM prestamo p
                          LEFT JOIN aula a ON p.ID_Aula = a.ID_Aula
                          LEFT JOIN docentes d ON p.ID_Docente = d.ID_Docente
                          WHERE (p.Estado = 'Pendiente' OR p.Estado = 'Apartado')
                          AND $condicion_solo_aula
                          ORDER BY p.ID_Prestamo DESC LIMIT 15";
$res_aulas_en_prestamo = mysqli_query($conexion, $sql_aulas_en_prestamo);

$sql_reservas_aula = "SELECT r.*, a.Numero_aula, IFNULL(d.Nombres_apellidos, 'No asignado') AS Nombres_apellidos
                      FROM reserva_aula r
                      INNER JOIN aula a ON r.ID_Aula = a.ID_Aula
                      LEFT JOIN docentes d ON r.ID_Docente = d.ID_Docente
                      WHERE r.Estado_devolucion != 'Devuelto' OR r.Estado_devolucion IS NULL
                      ORDER BY r.ID_Reserva DESC LIMIT 15";
$res_reservas_aula = @mysqli_query($conexion, $sql_reservas_aula);

// GRÁFICA SEMANAL + CURSOS FRECUENTES (TOP 5 POR SEMANA Y POR DÍA AL HACER CLIC)
$offset_sem = isset($_GET['sem']) ? intval($_GET['sem']) : 0;
$datos_semana = [0, 0, 0, 0, 0];
$sql_sem = "SELECT DAYOFWEEK(Fecha) as dia_num, COUNT(*) as total 
            FROM prestamo 
            WHERE YEARWEEK(Fecha, 1) = YEARWEEK(DATE_SUB(CURDATE(), INTERVAL $offset_sem WEEK), 1) 
            GROUP BY DAYOFWEEK(Fecha)";
$res_sem = mysqli_query($conexion, $sql_sem);
if ($res_sem) {
    while ($row = mysqli_fetch_assoc($res_sem)) {
        $d = (int)$row['dia_num'];
        if ($d >= 2 && $d <= 6) { $datos_semana[$d - 2] = (int)$row['total']; }
    }
}

$conteo_cursos_semana = [];
$conteo_cursos_por_dia = [0 => [], 1 => [], 2 => [], 3 => [], 4 => []];

$sql_cursos_sem = "SELECT DAYOFWEEK(Fecha) as dia_num, Observaciones 
                   FROM prestamo 
                   WHERE Observaciones LIKE 'Curso/Área:%' 
                   AND YEARWEEK(Fecha, 1) = YEARWEEK(DATE_SUB(CURDATE(), INTERVAL $offset_sem WEEK), 1)";
$res_cs = mysqli_query($conexion, $sql_cursos_sem);
if ($res_cs) {
    while ($rcs = mysqli_fetch_assoc($res_cs)) {
        $obs_c = preg_replace('/.ert\{\}/u', ' • ', $rcs['Observaciones']);
        if (preg_match('/Curso\/Área:\s*([^|•\-]+)/u', $obs_c, $mc)) {
            $nombre_curso = trim($mc[1]);
            if ($nombre_curso === '' || strcasecmp($nombre_curso, 'No especificado') === 0) {
                $nombre_curso = 'General';
            }
            $conteo_cursos_semana[$nombre_curso] = ($conteo_cursos_semana[$nombre_curso] ?? 0) + 1;
            $idx_dia = intval($rcs['dia_num']) - 2;
            if ($idx_dia >= 0 && $idx_dia <= 4) {
                $conteo_cursos_por_dia[$idx_dia][$nombre_curso] = ($conteo_cursos_por_dia[$idx_dia][$nombre_curso] ?? 0) + 1;
            }
        }
    }
}

arsort($conteo_cursos_semana);
$top5_semana = array_slice($conteo_cursos_semana, 0, 5, true);
$cursos_semana_labels = !empty($top5_semana) ? array_keys($top5_semana) : ['Sin datos'];
$cursos_semana_data   = !empty($top5_semana) ? array_values($top5_semana) : [0];
$cursos_dias_json = [];
for ($i_d = 0; $i_d < 5; $i_d++) {
    arsort($conteo_cursos_por_dia[$i_d]);
    $top5_d = array_slice($conteo_cursos_por_dia[$i_d], 0, 5, true);
    $cursos_dias_json[$i_d] = [
        'labels' => !empty($top5_d) ? array_keys($top5_d) : ['Sin datos'],
        'data'   => !empty($top5_d) ? array_values($top5_d) : [0]
    ];
}

// GRÁFICA MENSUAL
$meses_labels = []; $datos_meses = [];
for ($i = 5; $i >= 0; $i--) {
    $mes_str = date('Y-m', strtotime("-$i months"));
    $meses_labels[] = date('M', strtotime("-$i months"));
    $sql_m = "SELECT COUNT(*) as total FROM prestamo WHERE DATE_FORMAT(Fecha, '%Y-%m') = '$mes_str'";
    $res_m = mysqli_query($conexion, $sql_m);
    $row_m = mysqli_fetch_assoc($res_m);
    $datos_meses[] = $row_m ? (int)$row_m['total'] : 0;
}

// RECURSOS LIBRES CLASIFICADOS
$q_laps_prest = mysqli_query($conexion, "SELECT Codigo FROM recurso_tecnologico WHERE Tipo = 'Laptop' AND Estado = 'Disponible' AND (ID_Aula IS NULL OR ID_Aula = 0) ORDER BY Codigo + 0 ASC, Codigo ASC");
$q_aulas = mysqli_query($conexion, "SELECT ID_Aula, Numero_aula FROM aula ORDER BY Numero_aula ASC");
$q_proy = mysqli_query($conexion, "SELECT Codigo FROM recurso_tecnologico WHERE Tipo = 'Proyector' AND Estado = 'Disponible' ORDER BY Codigo ASC");
$q_cont = mysqli_query($conexion, "SELECT Codigo FROM recurso_tecnologico WHERE Tipo = 'Control' AND Estado = 'Disponible' ORDER BY Codigo ASC");
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel de Control - AIP Fátima</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Poppins', sans-serif; }
        body { background-color: #f1f5f9; color: #334155; min-height: 100vh; font-size: 16px; }
        .navbar { background: #0f172a; color: white; padding: 14px 28px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 4px 10px rgba(0,0,0,0.1); }
        .navbar-brand { display: flex; align-items: center; gap: 15px; }
        .navbar-brand img { height: 48px; width: auto; object-fit: contain; }
        .navbar-brand h1 { font-size: 21px; font-weight: 600; }
        .user-info { display: flex; align-items: center; gap: 12px; font-size: 15px; }
        .user-info img.virgen-logo { height: 44px; width: 44px; border-radius: 50%; object-fit: cover; background: #ffffff22; border: 2px solid #38bdf8; }
        
        .main-layout { display: grid; grid-template-columns: 270px 1fr 275px; gap: 18px; max-width: 1850px; margin: 20px auto; padding: 0 18px; }
        
        .sidebar-left { background: white; border-radius: 12px; padding: 18px; box-shadow: 0 4px 15px rgba(0,0,0,0.03); height: fit-content; border-top: 4px solid #10b981; }
        .sidebar-left h3 { font-size: 13.5px; font-weight: 700; color: #1e293b; margin-bottom: 14px; text-transform: uppercase; border-bottom: 2px solid #f1f5f9; padding-bottom: 8px; }
        .recurso-sec { margin-bottom: 16px; }
        .recurso-sec strong.titulo-sec { display: block; font-size: 13.5px; color: #334155; margin-bottom: 7px; }
        .chip-item { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 3.5px 7px; border-radius: 6px; display: inline-block; margin: 2px; font-size: 12px; font-weight: 600; color: #334155; }
        .chip-lap { background: #e0e7ff; color: #3730a3; border-color: #c7d2fe; }
        .chip-lap-aula { background: #f0fdf4; color: #166534; border-color: #bbf7d0; }
        .chip-proy { background: #fef3c7; color: #92400e; border-color: #fde68a; }
        .chip-cont { background: #cffafe; color: #155e75; border-color: #a5f3fc; }

        details.aula-acordeon { border: 1px solid #e2e8f0; border-radius: 8px; margin-bottom: 8px; background: #f8fafc; overflow: hidden; }
        details.aula-acordeon summary { padding: 9px 11px; font-size: 13px; font-weight: 600; color: #1e293b; cursor: pointer; display: flex; justify-content: space-between; align-items: center; list-style: none; user-select: none; }
        details.aula-acordeon summary::-webkit-details-marker { display: none; }
        details.aula-acordeon summary:hover { background: #f1f5f9; color: #4f46e5; }
        details.aula-acordeon[open] summary { border-bottom: 1px solid #e2e8f0; background: #eef2ff; color: #3730a3; }
        .aula-acordeon-body { padding: 9px; background: white; }
        .badge-count-aula { background: #e2e8f0; color: #334155; font-size: 11px; padding: 2px 7px; border-radius: 10px; font-weight: 700; }

        .kpi-grid { display: grid; grid-template-columns: repeat(5, 1fr); gap: 12px; margin-bottom: 18px; }
        .kpi-card { background: white; padding: 15px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.03); border-left: 5px solid #cbd5e1; display: flex; justify-content: space-between; align-items: center; }
        .kpi-card.prestamos { border-left-color: #3b82f6; }
        .kpi-card.laptops { border-left-color: #6366f1; }
        .kpi-card.proyectores { border-left-color: #f59e0b; }
        .kpi-card.controles { border-left-color: #06b6d4; }
        .kpi-card.docentes { border-left-color: #8b5cf6; }
        .kpi-info h4 { font-size: 11px; text-transform: uppercase; color: #64748b; font-weight: 700; margin-bottom: 3px; }
        .kpi-info span { font-size: 20px; font-weight: 700; color: #1e293b; }
        .kpi-info small { display: block; font-size: 11px; color: #64748b; font-weight: 500; }
        .kpi-icon { font-size: 22px; opacity: 0.85; }
        
        .charts-grid { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 14px; margin-bottom: 20px; }
        .card-box { background: white; border-radius: 12px; padding: 16px; box-shadow: 0 4px 15px rgba(0,0,0,0.03); }
        .card-title { font-size: 15px; font-weight: 600; color: #1e293b; margin-bottom: 12px; display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; }
        .hint-click { font-size: 11px; color: #64748b; font-weight: 400; margin-top: -6px; margin-bottom: 8px; }
        
        .tablas-paralelo-grid { display: grid; grid-template-columns: 1.35fr 1fr; gap: 16px; align-items: start; }
        @media (max-width: 1380px) {
            .tablas-paralelo-grid { grid-template-columns: 1fr; }
        }

        .sidebar-area { width: 100%; }
        .sidebar-menu { background: white; border-radius: 12px; padding: 18px; box-shadow: 0 4px 15px rgba(0,0,0,0.03); }
        .sidebar-title { font-size: 16px; font-weight: 600; color: #1e293b; margin-bottom: 14px; display: flex; align-items: center; gap: 8px; }
        .menu-group { margin-bottom: 12px; border: 1px solid #e2e8f0; border-radius: 8px; overflow: hidden; }
        .menu-header { background: #f8fafc; padding: 10px 13px; font-weight: 600; font-size: 14px; color: #334155; }
        .menu-links { display: flex; flex-direction: column; background: white; }
        .menu-links a { padding: 10px 13px 10px 24px; text-decoration: none; color: #475569; font-size: 13.5px; font-weight: 500; border-top: 1px solid #f1f5f9; display: flex; justify-content: space-between; align-items: center; }
        .menu-links a:hover { background: #f8fafc; color: #4f46e5; }
        
        table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
        th { background-color: #f8fafc; color: #475569; padding: 10px 10px; text-align: left; font-weight: 600; font-size: 13px; }
        td { padding: 11px 10px; border-bottom: 1px solid #f1f5f9; color: #334155; vertical-align: middle; }
        .empty-text { text-align: center; color: #94a3b8; padding: 22px 10px; font-size: 14px; }
        
        /* FILA VENCIDA DESPUÉS DE LAS 7:00 PM */
        tr.fila-vencida { background-color: #fef2f2 !important; border-left: 4px solid #ef4444; }
        tr.fila-vencida td { border-bottom-color: #fecaca; }
        .badge-vencido { background: #dc2626; color: white; padding: 3px 7px; border-radius: 5px; font-size: 10px; font-weight: 700; display: inline-flex; align-items: center; gap: 4px; margin-top: 4px; animation: pulseRed 1.8s infinite; }
        @keyframes pulseRed { 0%, 100% { opacity: 1; } 50% { opacity: 0.72; } }

        .btn-ver-alertas { background: #dc2626; color: white; border: none; padding: 5px 10px; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 5px; }
        .btn-ver-alertas:hover { background: #b91c1c; }

        .acciones-wrap { display: flex; flex-wrap: wrap; gap: 4px; justify-content: center; }
        .btn-dev { background: #10b981; color: white; padding: 5px 8px; border-radius: 6px; text-decoration: none; font-size: 12px; font-weight: 600; display: inline-flex; align-items: center; gap: 3px; }
        .btn-apartado { background: #f59e0b; color: white; padding: 5px 8px; border-radius: 6px; text-decoration: none; font-size: 12px; font-weight: 600; display: inline-flex; align-items: center; gap: 3px; }
        .btn-editar { background: #3b82f6; color: white; padding: 5px 8px; border-radius: 6px; text-decoration: none; font-size: 12px; font-weight: 600; display: inline-flex; align-items: center; gap: 3px; }
        .btn-nota { background: #8b5cf6; color: white; padding: 5px 8px; border-radius: 6px; border: none; font-size: 12px; font-weight: 600; display: inline-flex; align-items: center; gap: 3px; cursor: pointer; }
        .btn-agregar-mas { background: #3b82f6; color: white; padding: 7px 12px; border-radius: 6px; text-decoration: none; font-size: 13px; font-weight: 600; display: inline-flex; align-items: center; gap: 5px; }
        .btn-ver-mas { background: #6366f1; color: white; padding: 4px 9px; border-radius: 6px; text-decoration: none; font-size: 12px; font-weight: 600; display: inline-flex; align-items: center; gap: 4px; }
        .btn-reset-dia { background: #e2e8f0; color: #334155; border: none; padding: 4px 8px; border-radius: 6px; font-size: 11.5px; font-weight: 600; cursor: pointer; display: none; }
        .btn-reset-dia:hover { background: #cbd5e1; }
        
        .recursos-tag { background: #e0e7ff; color: #3730a3; padding: 4px 8px; border-radius: 6px; font-size: 11.5px; font-weight: 600; display: inline-flex; align-items: center; gap: 4px; margin: 2px 3px 2px 0; border: 1px solid #c7d2fe; }
        .chip-proyector-item { background: #fef3c7; color: #92400e; border-color: #fde68a; }
        .chip-control-item { background: #cffafe; color: #155e75; border-color: #a5f3fc; }
        .implementos-tag { background: #f3e8ff; color: #6b21a8; padding: 4px 8px; border-radius: 6px; font-size: 11.5px; display: inline-flex; align-items: center; gap: 4px; margin: 2px 3px 2px 0; font-weight: 600; border: 1px solid #e9d5ff; }
        
        .badge-estado { padding: 4px 8px; border-radius: 6px; font-size: 11px; font-weight: 700; text-transform: uppercase; display: inline-block; }
        .badge-pendiente { background: #fef3c7; color: #d97706; }
        .badge-apartado { background: #ffedd5; color: #c2410c; }
        .badge-aula { background: #dcfce7; color: #15803d; }
        .filter-select { font-size: 12px; padding: 4px 7px; border-radius: 5px; border: 1px solid #cbd5e1; outline: none; }

        /* MODALES PERSONALIZADOS SIN "LOCALHOST DICE" */
        .modal-overlay { display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.58); z-index: 9999; align-items: center; justify-content: center; padding: 15px; }
        .modal-overlay.activo { display: flex; }
        .modal-card { background: white; width: 100%; max-width: 440px; border-radius: 14px; padding: 24px; box-shadow: 0 20px 35px rgba(0,0,0,0.22); animation: modalPop 0.18s ease-out; }
        .modal-card.alerta-roja { max-width: 560px; border-top: 6px solid #dc2626; }
        @keyframes modalPop { from { transform: scale(0.94); opacity: 0; } to { transform: scale(1); opacity: 1; } }
        .modal-header { display: flex; align-items: center; gap: 10px; font-size: 16.5px; font-weight: 700; color: #0f172a; margin-bottom: 10px; }
        .modal-body { font-size: 14px; color: #475569; margin-bottom: 20px; line-height: 1.5; max-height: 60vh; overflow-y: auto; }
        .modal-input { width: 100%; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 14px; outline: none; margin-top: 8px; }
        .modal-input:focus { border-color: #6366f1; }
        .modal-footer { display: flex; justify-content: flex-end; gap: 10px; }
        .btn-modal-cancel { background: #e2e8f0; color: #334155; border: none; padding: 9px 16px; border-radius: 8px; font-size: 13.5px; font-weight: 600; cursor: pointer; }
        .btn-modal-ok { background: #10b981; color: white; border: none; padding: 9px 18px; border-radius: 8px; font-size: 13.5px; font-weight: 600; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 5px; }

        .item-alerta-vencida { background: #fef2f2; border: 1px solid #fecaca; border-left: 4px solid #dc2626; border-radius: 8px; padding: 11px 13px; margin-bottom: 10px; }
        .item-alerta-vencida:last-child { margin-bottom: 0; }
        .item-alerta-titulo { font-weight: 700; color: #991b1b; font-size: 13.5px; display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px; }
        .item-alerta-detalle { font-size: 12.5px; color: #334155; }
    </style>
</head>
<body>
    <header class="navbar">
        <div class="navbar-brand">
            <img src="../img/logocolegio.png" alt="Logo Colegio" onerror="this.style.display='none'">
            <h1>AIP Fátima — Sistema de Gestión</h1>
        </div>
        <div class="user-info">
            <img src="../img/imagenvirgen.jpg" alt="Virgen María" class="virgen-logo" onerror="this.style.display='none'">
            <span>Usuario: <strong>Administrador</strong></span>
            <a href="../login.php" style="background-color: #ef4444; color: #ffffff; padding: 6px 14px; border-radius: 6px; text-decoration: none; font-size: 13px; font-weight: 600;">
                Salir
            </a>
        </div>
    </header>

    <div class="main-layout">
        <!-- COLUMNA IZQUIERDA: RECURSOS LIBRES CLASIFICADOS -->
        <aside class="sidebar-left">
            <h3><i class="fa-solid fa-boxes-stacked" style="color: #10b981;"></i> Recursos Libres</h3>
            
            <div class="recurso-sec">
                <strong class="titulo-sec"><i class="fa-solid fa-laptop" style="color: #6366f1;"></i> Laptops de Prestación:</strong>
                <div>
                    <?php 
                    if ($q_laps_prest && mysqli_num_rows($q_laps_prest) > 0) {
                        while ($jl = mysqli_fetch_assoc($q_laps_prest)) {
                            echo '<span class="chip-item chip-lap">N° ' . htmlspecialchars($jl['Codigo']) . '</span>';
                        }
                    } else {
                        echo '<small style="color:#94a3b8; font-size:13px;">Sin stock libre</small>';
                    }
                    ?>
                </div>
            </div>

            <div class="recurso-sec">
                <strong class="titulo-sec"><i class="fa-solid fa-school" style="color: #10b981;"></i> Laptops por Aula:</strong>
                <?php 
                if ($q_aulas && mysqli_num_rows($q_aulas) > 0):
                    while ($aula = mysqli_fetch_assoc($q_aulas)):
                        $id_aula_actual = intval($aula['ID_Aula']);
                        $q_laps_aula = mysqli_query($conexion, "SELECT Codigo FROM recurso_tecnologico WHERE Tipo = 'Laptop' AND Estado = 'Disponible' AND ID_Aula = '$id_aula_actual' ORDER BY Codigo + 0 ASC, Codigo ASC");
                        $cant_aula = ($q_laps_aula) ? mysqli_num_rows($q_laps_aula) : 0;
                ?>
                    <details class="aula-acordeon">
                        <summary>
                            <span><i class="fa-solid fa-chevron-right" style="font-size:11px; margin-right:5px;"></i> Laptops <?php echo htmlspecialchars($aula['Numero_aula']); ?></span>
                            <span class="badge-count-aula"><?php echo $cant_aula; ?></span>
                        </summary>
                        <div class="aula-acordeon-body">
                            <?php 
                            if ($cant_aula > 0) {
                                while ($la = mysqli_fetch_assoc($q_laps_aula)) {
                                    echo '<span class="chip-item chip-lap-aula">N° ' . htmlspecialchars($la['Codigo']) . '</span>';
                                }
                            } else {
                                echo '<small style="color:#94a3b8; font-size:12.5px;">Sin laptops libres en esta aula</small>';
                            }
                            ?>
                        </div>
                    </details>
                <?php 
                    endwhile;
                else:
                    echo '<small style="color:#94a3b8; font-size:13px;">No hay aulas registradas</small>';
                endif;
                ?>
            </div>

            <div class="recurso-sec">
                <strong class="titulo-sec"><i class="fa-solid fa-video" style="color: #f59e0b;"></i> Proyectores:</strong>
                <div>
                    <?php 
                    if ($q_proy && mysqli_num_rows($q_proy) > 0) {
                        while ($jp = mysqli_fetch_assoc($q_proy)) {
                            echo '<span class="chip-item chip-proy">N° ' . htmlspecialchars($jp['Codigo']) . '</span>';
                        }
                    } else { echo '<small style="color:#94a3b8; font-size:13px;">Sin stock</small>'; }
                    ?>
                </div>
            </div>

            <div class="recurso-sec">
                <strong class="titulo-sec"><i class="fa-solid fa-gamepad" style="color: #06b6d4;"></i> Controles TV:</strong>
                <div>
                    <?php 
                    if ($q_cont && mysqli_num_rows($q_cont) > 0) {
                        while ($jc = mysqli_fetch_assoc($q_cont)) {
                            echo '<span class="chip-item chip-cont">N° ' . htmlspecialchars($jc['Codigo']) . '</span>';
                        }
                    } else { echo '<small style="color:#94a3b8; font-size:13px;">Sin stock</small>'; }
                    ?>
                </div>
            </div>
        </aside>

        <!-- COLUMNA CENTRAL: KPIS, GRÁFICAS Y TABLAS EN PARALELO -->
        <div class="content-area">
            <h2 style="font-size: 20px; margin-bottom: 14px; color: #1e293b;"><i class="fa-solid fa-chart-line" style="color: #4f46e5;"></i> Resumen Real del Sistema</h2>
            
            <div class="kpi-grid">
                <div class="kpi-card prestamos">
                    <div class="kpi-info"><h4>Activos / Apartados</h4><span><?php echo $prestamos_activos; ?></span></div>
                    <div class="kpi-icon" style="color: #3b82f6;"><i class="fa-solid fa-handshake"></i></div>
                </div>
                <div class="kpi-card laptops">
                    <div class="kpi-info">
                        <h4>Laptops Prestación</h4>
                        <span><?php echo $totales_equipos['Laptop']['disponibles']; ?> / <?php echo $totales_equipos['Laptop']['total']; ?></span>
                        <small>Disponibles / Total</small>
                    </div>
                    <div class="kpi-icon" style="color: #6366f1;"><i class="fa-solid fa-laptop"></i></div>
                </div>
                <div class="kpi-card proyectores">
                    <div class="kpi-info"><h4>Proyectores</h4><span><?php echo $totales_equipos['Proyector']['disponibles']; ?> / <?php echo $totales_equipos['Proyector']['total']; ?></span><small>Disponibles / Total</small></div>
                    <div class="kpi-icon" style="color: #f59e0b;"><i class="fa-solid fa-video"></i></div>
                </div>
                <div class="kpi-card controles">
                    <div class="kpi-info"><h4>Controles TV</h4><span><?php echo $totales_equipos['Control']['disponibles']; ?> / <?php echo $totales_equipos['Control']['total']; ?></span><small>Disponibles / Total</small></div>
                    <div class="kpi-icon" style="color: #06b6d4;"><i class="fa-solid fa-gamepad"></i></div>
                </div>
                <div class="kpi-card docentes">
                    <div class="kpi-info"><h4>Total Docentes</h4><span><?php echo $total_docentes; ?></span></div>
                    <div class="kpi-icon" style="color: #8b5cf6;"><i class="fa-solid fa-users"></i></div>
                </div>
            </div>

            <div class="charts-grid">
                <!-- GRÁFICA 1: SEMANAL -->
                <div class="card-box">
                    <div class="card-title">
                        <span><i class="fa-solid fa-chart-column" style="color:#6366f1;"></i> Semanal</span>
                        <select class="filter-select" onchange="location.href='panel.php?sem='+this.value">
                            <option value="0" <?php echo $offset_sem == 0 ? 'selected' : ''; ?>>Esta Semana</option>
                            <option value="1" <?php echo $offset_sem == 1 ? 'selected' : ''; ?>>Semana Pasada</option>
                        </select>
                    </div>
                    <div class="hint-click"><i class="fa-solid fa-hand-pointer"></i> Clic en un día para ver su Top 5 de cursos</div>
                    <canvas id="chartSemanal" height="155" style="cursor:pointer;"></canvas>
                </div>
                <!-- GRÁFICA 2: MENSUAL -->
                <div class="card-box">
                    <div class="card-title"><span><i class="fa-solid fa-chart-line" style="color:#10b981;"></i> Mensual</span></div>
                    <div class="hint-click">&nbsp;</div>
                    <canvas id="chartMensual" height="155"></canvas>
                </div>
                <!-- GRÁFICA 3: CURSOS FRECUENTES TOP 5 DINÁMICO -->
                <div class="card-box">
                    <div class="card-title">
                        <span id="tituloCursosFrecuentes"><i class="fa-solid fa-chart-pie" style="color:#f59e0b;"></i> Top 5 Cursos (Semana)</span>
                        <div style="display:flex; gap:5px; align-items:center;">
                            <button type="button" id="btnResetDia" class="btn-reset-dia" onclick="mostrarCursosSemana()">Ver Semana</button>
                            <a href="../reportes/estadisticas.php" class="btn-ver-mas"><i class="fa-solid fa-chart-pie"></i> Ver más</a>
                        </div>
                    </div>
                    <div class="hint-click" id="subtituloCursos">Mostrando los 5 más recurrentes de la semana</div>
                    <canvas id="chartCursos" height="155"></canvas>
                </div>
            </div>

            <!-- DOS TABLAS LADO A LADO -->
            <div class="tablas-paralelo-grid">
                
                <!-- PANEL IZQUIERDO: CONTROL DE PRÉSTAMOS Y DEVOLUCIONES -->
                <div class="card-box" style="border-top: 4px solid <?php echo !empty($alertas_vencidas) ? '#dc2626' : '#3b82f6'; ?>;">
                    <div class="card-title">
                        <span>
                            <i class="fa-solid fa-rotate-left" style="color: #ef4444;"></i> Control de Préstamos y Devoluciones
                            <?php if (!empty($alertas_vencidas)): ?>
                                <button type="button" class="btn-ver-alertas" onclick="abrirModalVencidos()" style="margin-left: 6px;">
                                    <i class="fa-solid fa-triangle-exclamation"></i> <?php echo count($alertas_vencidas); ?> sin devolver (+7 PM)
                                </button>
                            <?php endif; ?>
                        </span>
                        <a href="../prestamos/regristrarprestamos.php" class="btn-agregar-mas"><i class="fa-solid fa-plus"></i> Nuevo Préstamo</a>
                    </div>
                    <div style="overflow-x: auto;">
                        <table>
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Docente</th>
                                    <th>Equipos / Observaciones</th>
                                    <th>Hora / Fecha</th>
                                    <th>Estado</th>
                                    <th style="text-align: center;">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($lista_pendientes_procesada)): ?>
                                    <?php $num_fila_p = 1; foreach ($lista_pendientes_procesada as $p): 
                                        $id_p = intval($p['ID_Prestamo']);
                                        $fue_editado = (strpos($p['Observaciones'], 'Nota:') !== false || strpos($p['Observaciones'], 'Editado') !== false);
                                    ?>
                                        <tr class="<?php echo $p['esta_vencido'] ? 'fila-vencida' : ''; ?>">
                                            <td><b>#<?php echo $num_fila_p++; ?></b></td>
                                            <td>
                                                <strong style="font-size: 13px; color: <?php echo $p['esta_vencido'] ? '#991b1b' : '#1e293b'; ?>;">
                                                    <?php 
                                                    if ($p['nom_docente'] === 'TERCERO / VISITANTE') {
                                                        echo '<span style="color: #6366f1;"><i class="fa-solid fa-user-gear"></i> TERCERO</span>';
                                                    } else {
                                                        echo htmlspecialchars($p['nom_docente']);
                                                    }
                                                    ?>
                                                </strong>
                                                <?php if ($p['esta_vencido']): ?>
                                                    <div>
                                                        <span class="badge-vencido">
                                                            <i class="fa-solid fa-circle-exclamation"></i> <?php echo htmlspecialchars($p['motivo_vencido']); ?>
                                                        </span>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if (!empty($p['obs_panel'])): ?>
                                                    <div style="font-weight: 500; color: #334155; font-size: 12.5px; margin-bottom: 4px;">
                                                        <?php echo htmlspecialchars($p['obs_panel']); ?>
                                                    </div>
                                                <?php endif; ?>
                                                
                                                <div style="display: flex; flex-wrap: wrap; align-items: center;">
                                                    <?php if (!empty($p['equipos_items'])): ?>
                                                        <?php foreach ($p['equipos_items'] as $rec): 
                                                            $clase_chip = 'recursos-tag';
                                                            $ico = 'fa-laptop';
                                                            if (strcasecmp($rec['Tipo'], 'Proyector') === 0) { 
                                                                $ico = 'fa-video'; 
                                                                $clase_chip = 'recursos-tag chip-proyector-item'; 
                                                            } elseif (strcasecmp($rec['Tipo'], 'Control') === 0) { 
                                                                $ico = 'fa-gamepad'; 
                                                                $clase_chip = 'recursos-tag chip-control-item'; 
                                                            }
                                                        ?>
                                                            <span class="<?php echo $clase_chip; ?>">
                                                                <i class="fa-solid <?php echo $ico; ?>"></i> <?php echo htmlspecialchars($rec['Tipo'] . ' N° ' . $rec['Codigo']); ?>
                                                            </span>
                                                        <?php endforeach; ?>
                                                    <?php elseif (!empty($p['eq_resp_panel'])): ?>
                                                        <?php foreach ($p['eq_resp_panel'] as $eq_p): 
                                                            if ($eq_p === '') continue;
                                                            $clase_chip = 'recursos-tag';
                                                            $ico = 'fa-laptop';
                                                            if (stripos($eq_p, 'Proyector') !== false) {
                                                                $ico = 'fa-video';
                                                                $clase_chip = 'recursos-tag chip-proyector-item';
                                                            } elseif (stripos($eq_p, 'Control') !== false) {
                                                                $ico = 'fa-gamepad';
                                                                $clase_chip = 'recursos-tag chip-control-item';
                                                            }
                                                        ?>
                                                            <span class="<?php echo $clase_chip; ?>">
                                                                <i class="fa-solid <?php echo $ico; ?>"></i> <?php echo htmlspecialchars($eq_p); ?>
                                                            </span>
                                                        <?php endforeach; ?>
                                                    <?php endif; ?>
                                                    
                                                    <?php 
                                                    if (!empty($p['Implementos']) && $p['Implementos'] !== 'Ninguno') {
                                                        $imps = explode(',', $p['Implementos']);
                                                        foreach ($imps as $imp_item) {
                                                            echo '<span class="implementos-tag"><i class="fa-solid fa-plug"></i> + ' . htmlspecialchars(trim($imp_item)) . '</span>';
                                                        }
                                                    }
                                                    ?>
                                                </div>
                                            </td>
                                            <td style="white-space: nowrap;">
                                                <div style="font-weight: 600; font-size: 13px; color: <?php echo $p['esta_vencido'] ? '#dc2626' : '#1e293b'; ?>;">
                                                    <i class="fa-regular fa-clock"></i> <?php echo $p['Hora']; ?>
                                                </div>
                                                <div style="font-size: 11px; color: <?php echo $p['esta_vencido'] ? '#991b1b' : '#94a3b8'; ?>;">
                                                    <?php echo $p['Fecha']; ?>
                                                    <?php if ($fue_editado): ?>
                                                        <span style="background: #ffedd5; color: #c2410c; padding: 1px 4px; border-radius: 4px; font-size: 9.5px; font-weight: 700;">Editado</span>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            <td>
                                                <span class="badge-estado badge-<?php echo strtolower($p['Estado']); ?>">
                                                    <?php echo $p['Estado']; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="acciones-wrap">
                                                    <a href="panel.php?accion=devuelto&id=<?php echo $id_p; ?>" class="btn-dev" title="Marcar Devuelto" onclick="return abrirModalConfirm(event, this.href, 'Confirmar Devolución', '¿Confirmar devolución completa de equipos?', '#10b981')">
                                                        <i class="fa-solid fa-check"></i> Devuelto
                                                    </a>
                                                    <a href="panel.php?accion=apartado&id=<?php echo $id_p; ?>" class="btn-apartado" title="Dejar Apartado" onclick="return abrirModalConfirm(event, this.href, 'Dejar Apartado', '¿Dejar este equipo apartado/reservado?', '#f59e0b')">
                                                        <i class="fa-solid fa-bookmark"></i> Apartado
                                                    </a>
                                                    <button type="button" class="btn-nota" title="Agregar Nota" onclick="agregarNotaRapida(<?php echo $id_p; ?>)">
                                                        <i class="fa-solid fa-comment-dots"></i> Nota
                                                    </button>
                                                    <a href="../prestamos/editarprestamos.php?id=<?php echo $id_p; ?>" class="btn-editar" title="Editar Préstamo">
                                                        <i class="fa-solid fa-pen"></i> Editar
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="6" class="empty-text">No hay préstamos pendientes ni apartados actualmente.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- PANEL DERECHO: CONTROL DE AULAS APARTADAS / RESERVADAS -->
                <div class="card-box" style="border-top: 4px solid #10b981;">
                    <div class="card-title">
                        <span><i class="fa-solid fa-chalkboard-user" style="color: #10b981;"></i> Aulas Apartadas / Reservadas</span>
                        <a href="../aulas/reservar.php" class="btn-agregar-mas" style="background: #10b981;"><i class="fa-solid fa-calendar-plus"></i> Apartar Aula</a>
                    </div>
                    <div style="overflow-x: auto;">
                        <table>
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Aula</th>
                                    <th>Docente</th>
                                    <th>Horario / Detalle</th>
                                    <th style="text-align: center;">Acción</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                $hay_aulas_apartadas = false;
                                $num_fila_a = 1;

                                if ($res_reservas_aula && mysqli_num_rows($res_reservas_aula) > 0):
                                    $hay_aulas_apartadas = true;
                                    while ($ra = mysqli_fetch_assoc($res_reservas_aula)): 
                                        $obs_ra_limpia = trim(preg_replace('/[|•]\s*\[IDS:[0-9,]+\]/', '', $ra['Observaciones'] ?? ''));
                                ?>
                                        <tr>
                                            <td><b>#<?php echo $num_fila_a++; ?></b></td>
                                            <td>
                                                <span class="badge-estado badge-aula">
                                                    <i class="fa-solid fa-door-open"></i> <?php echo htmlspecialchars($ra['Numero_aula']); ?>
                                                </span>
                                            </td>
                                            <td><strong style="font-size: 13px;"><?php echo htmlspecialchars($ra['Nombres_apellidos']); ?></strong></td>
                                            <td>
                                                <div style="font-weight: 600; font-size: 12.5px; color: #1e293b;">
                                                    <i class="fa-regular fa-clock"></i> <?php echo htmlspecialchars($ra['Hora_inicio'] . ' - ' . $ra['Hora_fin']); ?>
                                                </div>
                                                <div style="font-size: 11.5px; color: #64748b;"><?php echo htmlspecialchars($ra['Fecha']); ?></div>
                                                <?php if (!empty($obs_ra_limpia)): ?>
                                                    <div style="font-size: 11.5px; color: #475569; margin-top: 2px;"><?php echo htmlspecialchars($obs_ra_limpia); ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td style="text-align: center;">
                                                <a href="panel.php?accion=liberar_aula&id=<?php echo $ra['ID_Reserva']; ?>" class="btn-dev" onclick="return abrirModalConfirm(event, this.href, 'Liberar Aula', '¿Confirmar liberación del aula y devolución de sus equipos?', '#10b981')">
                                                    <i class="fa-solid fa-check"></i> Liberar
                                                </a>
                                            </td>
                                        </tr>
                                <?php 
                                    endwhile;
                                endif;

                                if ($res_aulas_en_prestamo && mysqli_num_rows($res_aulas_en_prestamo) > 0):
                                    $hay_aulas_apartadas = true;
                                    while ($ap = mysqli_fetch_assoc($res_aulas_en_prestamo)):
                                        $obs_ap = $ap['Observaciones'] ?? '';
                                        $obs_ap_limpia = trim(preg_replace('/[|•]\s*\[IDS:[0-9,]+\]/', '', $obs_ap));
                                        $obs_ap_limpia = trim(preg_replace('/^RESERVA_AULA\s*[|•]\s*Aula ID #\d+\s*[|•]\s*/', '', $obs_ap_limpia));
                                        $horario_ap = $ap['Hora'] . ' (' . $ap['Turno'] . ')';
                                        if (preg_match('/Horario:\s*([^|•]+)/', $obs_ap_limpia, $m_hor)) {
                                            $horario_ap = trim($m_hor[1]);
                                        }
                                        $nombre_aula_ap = !empty($ap['Numero_aula']) ? $ap['Numero_aula'] : 'Aula AIP';
                                ?>
                                        <tr>
                                            <td><b>#<?php echo $num_fila_a++; ?></b></td>
                                            <td>
                                                <span class="badge-estado badge-aula">
                                                    <i class="fa-solid fa-door-open"></i> <?php echo htmlspecialchars($nombre_aula_ap); ?>
                                                </span>
                                            </td>
                                            <td><strong style="font-size: 13px;"><?php echo htmlspecialchars($ap['Nombres_apellidos']); ?></strong></td>
                                            <td>
                                                <div style="font-weight: 600; font-size: 12.5px; color: #1e293b;">
                                                    <i class="fa-regular fa-clock"></i> <?php echo htmlspecialchars($horario_ap); ?>
                                                </div>
                                                <div style="font-size: 11.5px; color: #64748b;"><?php echo htmlspecialchars($ap['Fecha']); ?></div>
                                                <?php if (!empty($obs_ap_limpia)): ?>
                                                    <div style="font-size: 11.5px; color: #475569; margin-top: 2px;"><?php echo htmlspecialchars($obs_ap_limpia); ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td style="text-align: center;">
                                                <a href="panel.php?accion=liberar_aula_prestamo&id=<?php echo $ap['ID_Prestamo']; ?>" class="btn-dev" onclick="return abrirModalConfirm(event, this.href, 'Liberar Aula', '¿Confirmar liberación del aula y devolución de sus equipos?', '#10b981')">
                                                    <i class="fa-solid fa-check"></i> Liberar
                                                </a>
                                            </td>
                                        </tr>
                                <?php 
                                    endwhile;
                                endif;

                                if (!$hay_aulas_apartadas):
                                ?>
                                    <tr>
                                        <td colspan="5" class="empty-text">No hay aulas apartadas en este momento.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>
        </div>

        <!-- COLUMNA DERECHA: MÓDULOS DE GESTIÓN -->
        <div class="sidebar-area">
            <div class="sidebar-menu">
                <div class="sidebar-title"><i class="fa-solid fa-cubes"></i> Módulos de Gestión</div>
                <div class="menu-group">
                    <div class="menu-header"><i class="fa-solid fa-handshake"></i> Préstamos</div>
                    <div class="menu-links">
                        <a href="../prestamos/panelprestamos.php">Listado General <i class="fa-solid fa-arrow-right"></i></a>
                        <a href="../prestamos/regristrarprestamos.php">Registrar Préstamo <i class="fa-solid fa-arrow-right"></i></a>
                    </div>
                </div>
                <div class="menu-group">
                    <div class="menu-header"><i class="fa-solid fa-chalkboard-user"></i> Aulas</div>
                    <div class="menu-links">
                        <a href="../aulas/reservar.php"> Apartar Aula <i class="fa-solid fa-arrow-right"></i></a>
                        <a href="../aulas/indexaula.php"> Regristro de aula <i class="fa-solid fa-arrow-right"></i></a>
                    </div>
                </div>
                <div class="menu-group">
                    <div class="menu-header"><i class="fa-solid fa-laptop"></i> Equipos</div>
                    <div class="menu-links">
                        <a href="../equipos/listarequipos.php">Inventario General <i class="fa-solid fa-arrow-right"></i></a>
                        <a href="../equipos/agregarequipos.php">Registrar Recurso <i class="fa-solid fa-arrow-right"></i></a>
                    </div>
                </div>
                <div class="menu-group">
                    <div class="menu-header"><i class="fa-solid fa-user-tie"></i> Docentes</div>
                    <div class="menu-links">
                        <a href="../docentes/listardocente.php">Listado Docentes <i class="fa-solid fa-arrow-right"></i></a>
                        <a href="../docentes/agregardocente.php">Registrar Docente <i class="fa-solid fa-arrow-right"></i></a>
                    </div>
                </div>
                <div class="menu-group">
                    <div class="menu-header"><i class="fa-solid fa-folder-plus"></i> Otros</div>
                    <div class="menu-links">
                        <a href="../otros/horarios.php">Registro de horario por docente <i class="fa-solid fa-arrow-right"></i></a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL AUTOMÁTICO DE ALERTA DE PRÉSTAMOS SIN DEVOLVER (+7:00 PM) -->
    <?php if (!empty($alertas_vencidas)): ?>
    <div id="modalAlertaVencidos" class="modal-overlay activo" onclick="if(event.target===this) cerrarModalVencidos()">
        <div class="modal-card alerta-roja">
            <div class="modal-header" style="color: #dc2626;">
                <i class="fa-solid fa-triangle-exclamation" style="font-size: 22px;"></i>
                <span>Alerta de Recursos No Devueltos (Cierre 7:00 PM)</span>
            </div>
            <div class="modal-body">
                <p style="margin-bottom: 12px; color: #334155;">
                    Los siguientes préstamos superaron el cierre de jornada de las <strong>7:00 PM</strong> y aún figuran sin devolución:
                </p>
                <?php foreach ($alertas_vencidas as $av): ?>
                    <div class="item-alerta-vencida">
                        <div class="item-alerta-titulo">
                            <span><i class="fa-solid fa-user-clock"></i> <?php echo htmlspecialchars($av['docente']); ?></span>
                            <span style="font-size: 11px; background: #fee2e2; padding: 2px 7px; border-radius: 5px;"><?php echo htmlspecialchars($av['motivo']); ?></span>
                        </div>
                        <div class="item-alerta-detalle">
                            <strong>Curso / Área:</strong> <?php echo htmlspecialchars($av['curso']); ?><br>
                            <strong>Recursos pendientes:</strong> <span style="color: #b91c1c; font-weight: 600;"><?php echo htmlspecialchars($av['equipos']); ?></span><br>
                            <strong>Fecha y hora del préstamo:</strong> <?php echo htmlspecialchars($av['fecha'] . ' a las ' . $av['hora'] . ($av['turno'] ? ' (' . $av['turno'] . ')' : '')); ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-modal-ok" style="background: #dc2626;" onclick="cerrarModalVencidos()">
                    <i class="fa-solid fa-check"></i> Entendido, revisar en tabla
                </button>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- MODAL PERSONALIZADO DE CONFIRMACIÓN -->
    <div id="modalConfirmacion" class="modal-overlay" onclick="if(event.target===this) cerrarModalConfirm()">
        <div class="modal-card">
            <div class="modal-header">
                <i class="fa-solid fa-circle-question" id="modalConfirmIcono" style="color: #10b981; font-size: 20px;"></i>
                <span id="modalConfirmTitulo">AIP Fátima — Confirmación</span>
            </div>
            <div class="modal-body" id="modalConfirmMensaje">¿Estás seguro de realizar esta acción?</div>
            <div class="modal-footer">
                <button type="button" class="btn-modal-cancel" onclick="cerrarModalConfirm()">Cancelar</button>
                <a href="#" id="modalConfirmBtnAceptar" class="btn-modal-ok">Aceptar</a>
            </div>
        </div>
    </div>

    <!-- MODAL PERSONALIZADO DE NOTA RÁPIDA -->
    <div id="modalNota" class="modal-overlay" onclick="if(event.target===this) cerrarModalNota()">
        <div class="modal-card">
            <div class="modal-header">
                <i class="fa-solid fa-comment-dots" style="color: #8b5cf6; font-size: 20px;"></i>
                <span>Nota rápida entre turnos</span>
            </div>
            <div class="modal-body">
                Escribe una observación breve para el otro turno:
                <input type="text" id="inputModalNotaTxt" class="modal-input" placeholder="Ej: Lo devuelve mañana, Se avisó al docente..." onkeydown="if(event.key==='Enter'){ event.preventDefault(); confirmarModalNota(); }">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-modal-cancel" onclick="cerrarModalNota()">Cancelar</button>
                <button type="button" class="btn-modal-ok" style="background:#8b5cf6;" onclick="confirmarModalNota()">Guardar Nota</button>
            </div>
        </div>
    </div>

    <!-- FORMULARIO OCULTO NOTAS RÁPIDAS -->
    <form id="formNotaRapida" method="POST" style="display:none;">
        <input type="hidden" name="guardar_nota_rapida" value="1">
        <input type="hidden" name="id_prestamo_nota" id="id_prestamo_nota">
        <input type="hidden" name="nota_turno" id="nota_turno">
    </form>

    <script>
        let idPrestamoNotaActual = 0;

        function abrirModalVencidos() {
            const modalV = document.getElementById('modalAlertaVencidos');
            if (modalV) modalV.classList.add('activo');
        }

        function cerrarModalVencidos() {
            const modalV = document.getElementById('modalAlertaVencidos');
            if (modalV) modalV.classList.remove('activo');
        }

        function abrirModalConfirm(e, url, titulo, mensaje, colorBtn) {
            e.preventDefault();
            document.getElementById('modalConfirmTitulo').innerText = titulo;
            document.getElementById('modalConfirmMensaje').innerText = mensaje;
            const btnOk = document.getElementById('modalConfirmBtnAceptar');
            const icono = document.getElementById('modalConfirmIcono');
            btnOk.href = url;
            btnOk.style.backgroundColor = colorBtn || '#10b981';
            icono.style.color = colorBtn || '#10b981';
            document.getElementById('modalConfirmacion').classList.add('activo');
            return false;
        }

        function cerrarModalConfirm() {
            document.getElementById('modalConfirmacion').classList.remove('activo');
        }

        function agregarNotaRapida(idPrestamo) {
            idPrestamoNotaActual = idPrestamo;
            const inp = document.getElementById('inputModalNotaTxt');
            inp.value = '';
            document.getElementById('modalNota').classList.add('activo');
            setTimeout(() => inp.focus(), 50);
        }

        function cerrarModalNota() {
            document.getElementById('modalNota').classList.remove('activo');
        }

        function confirmarModalNota() {
            const nota = document.getElementById('inputModalNotaTxt').value.trim();
            if (nota !== "") {
                document.getElementById('id_prestamo_nota').value = idPrestamoNotaActual;
                document.getElementById('nota_turno').value = nota;
                document.getElementById('formNotaRapida').submit();
            }
        }

        const nombresDias = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes'];
        const cursosSemana = {
            labels: <?php echo json_encode($cursos_semana_labels); ?>,
            data: <?php echo json_encode($cursos_semana_data); ?>
        };
        const cursosPorDia = <?php echo json_encode($cursos_dias_json); ?>;
        const coloresCursos = ['#3b82f6', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6'];

        const ctxCursos = document.getElementById('chartCursos').getContext('2d');
        const chartCursos = new Chart(ctxCursos, {
            type: 'bar',
            data: {
                labels: cursosSemana.labels,
                datasets: [{
                    label: 'Solicitudes',
                    data: cursosSemana.data,
                    backgroundColor: coloresCursos,
                    borderRadius: 6
                }]
            },
            options: {
                responsive: true,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
            }
        });

        const ctxSemanal = document.getElementById('chartSemanal').getContext('2d');
        const coloresSemanaDefault = ['#6366f1', '#6366f1', '#6366f1', '#6366f1', '#6366f1'];
        const chartSemanal = new Chart(ctxSemanal, {
            type: 'bar',
            data: {
                labels: ['Lun', 'Mar', 'Mié', 'Jue', 'Vie'],
                datasets: [{
                    label: 'Préstamos',
                    data: <?php echo json_encode($datos_semana); ?>,
                    backgroundColor: [...coloresSemanaDefault],
                    borderRadius: 6
                }]
            },
            options: {
                responsive: true,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
                onClick: function(evt, elements) {
                    if (elements && elements.length > 0) {
                        const idx = elements[0].index;
                        filtrarCursosPorDia(idx);
                    }
                }
            }
        });

        function filtrarCursosPorDia(idxDia) {
            chartSemanal.data.datasets[0].backgroundColor = coloresSemanaDefault.map((c, i) => i === idxDia ? '#10b981' : '#cbd5e1');
            chartSemanal.update();

            const datosDia = cursosPorDia[idxDia] || { labels: ['Sin datos'], data: [0] };
            chartCursos.data.labels = datosDia.labels;
            chartCursos.data.datasets[0].data = datosDia.data;
            chartCursos.update();

            document.getElementById('tituloCursosFrecuentes').innerHTML = '<i class="fa-solid fa-chart-pie" style="color:#10b981;"></i> Top 5 Cursos (' + nombresDias[idxDia] + ')';
            document.getElementById('subtituloCursos').innerText = 'Más recurrentes el día ' + nombresDias[idxDia];
            document.getElementById('btnResetDia').style.display = 'inline-block';
        }

        function mostrarCursosSemana() {
            chartSemanal.data.datasets[0].backgroundColor = [...coloresSemanaDefault];
            chartSemanal.update();

            chartCursos.data.labels = cursosSemana.labels;
            chartCursos.data.datasets[0].data = cursosSemana.data;
            chartCursos.update();

            document.getElementById('tituloCursosFrecuentes').innerHTML = '<i class="fa-solid fa-chart-pie" style="color:#f59e0b;"></i> Top 5 Cursos (Semana)';
            document.getElementById('subtituloCursos').innerText = 'Mostrando los 5 más recurrentes de la semana';
            document.getElementById('btnResetDia').style.display = 'none';
        }

        const ctxMensual = document.getElementById('chartMensual').getContext('2d');
        new Chart(ctxMensual, {
            type: 'line',
            data: { labels: <?php echo json_encode($meses_labels); ?>, datasets: [{ label: 'Préstamos', data: <?php echo json_encode($datos_meses); ?>, borderColor: '#10b981', backgroundColor: 'rgba(16, 185, 129, 0.1)', fill: true, tension: 0.3 }] },
            options: { responsive: true, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
        });
    </script>
</body>
</html>