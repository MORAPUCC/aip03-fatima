<?php
session_start();
include('../conexion.php');
date_default_timezone_set('America/Lima');

$meses_es = [
    '01' => 'Enero', '02' => 'Febrero', '03' => 'Marzo', '04' => 'Abril',
    '05' => 'Mayo', '06' => 'Junio', '07' => 'Julio', '08' => 'Agosto',
    '09' => 'Septiembre', '10' => 'Octubre', '11' => 'Noviembre', '12' => 'Diciembre'
];

// 1. OBTENER LISTA DINÁMICA DE MESES Y TODAS LAS ÁREAS DE LA TABLA DOCENTES
$meses_disponibles = [];
$q_meses_db = mysqli_query($conexion, "SELECT DISTINCT DATE_FORMAT(Fecha, '%Y-%m') AS ym FROM prestamo WHERE Fecha IS NOT NULL ORDER BY ym DESC");
if ($q_meses_db) {
    while ($rm = mysqli_fetch_assoc($q_meses_db)) {
        if (!empty($rm['ym'])) $meses_disponibles[] = $rm['ym'];
    }
}
$mes_actual_ym = date('Y-m');
if (!in_array($mes_actual_ym, $meses_disponibles)) {
    array_unshift($meses_disponibles, $mes_actual_ym);
}

// Lee dinámicamente las 13 áreas de tu tabla 'docentes' + cualquier curso en 'prestamo'
$cursos_disponibles = [];
$col_area_doc = null;
$q_cols_doc = mysqli_query($conexion, "SHOW COLUMNS FROM docentes");
if ($q_cols_doc) {
    while ($cd = mysqli_fetch_assoc($q_cols_doc)) {
        if (preg_match('/area|curso|especialidad/i', $cd['Field'])) {
            $col_area_doc = $cd['Field'];
            break;
        }
    }
}

if ($col_area_doc) {
    $q_areas_doc = mysqli_query($conexion, "SELECT DISTINCT `$col_area_doc` AS area_val FROM docentes WHERE `$col_area_doc` IS NOT NULL AND TRIM(`$col_area_doc`) != ''");
    if ($q_areas_doc) {
        while ($rad = mysqli_fetch_assoc($q_areas_doc)) {
            $a_clean = mb_strtoupper(trim($rad['area_val']), 'UTF-8');
            if ($a_clean !== '') {
                $cursos_disponibles[$a_clean] = true;
            }
        }
    }
}

$q_cursos_db = mysqli_query($conexion, "SELECT DISTINCT Observaciones FROM prestamo WHERE Observaciones LIKE '%Curso/Área:%'");
if ($q_cursos_db) {
    while ($rc = mysqli_fetch_assoc($q_cursos_db)) {
        if (preg_match('/Curso\/Área:\s*([^|•\-\[\]]+)/iu', $rc['Observaciones'], $m_c)) {
            $c_val = mb_strtoupper(trim($m_c[1]), 'UTF-8');
            if ($c_val !== '' && strcasecmp($c_val, 'NO ESPECIFICADO') !== 0) {
                $cursos_disponibles[$c_val] = true;
            }
        }
    }
}

$cursos_disponibles = array_keys($cursos_disponibles);
sort($cursos_disponibles);

// 2. PARÁMETROS DE FILTRO
$periodo = isset($_GET['periodo']) ? $_GET['periodo'] : 'mes_actual';
$mes_sel = isset($_GET['mes']) ? $_GET['mes'] : $mes_actual_ym;
$curso_sel = isset($_GET['curso']) ? trim($_GET['curso']) : 'TODOS';
$exportar_excel = (isset($_GET['export']) && $_GET['export'] === 'excel');

$where_fecha_p = "";
$where_fecha_r = "";
$titulo_periodo = "Este Mes";

if ($periodo === 'semana') {
    $where_fecha_p = "AND YEARWEEK(p.Fecha, 1) = YEARWEEK(CURDATE(), 1)";
    $where_fecha_r = "AND YEARWEEK(r.Fecha, 1) = YEARWEEK(CURDATE(), 1)";
    $titulo_periodo = "Esta Semana";
} elseif ($periodo === 'mes_especifico' && preg_match('/^\d{4}-\d{2}$/', $mes_sel)) {
    $parts = explode('-', $mes_sel);
    $where_fecha_p = "AND DATE_FORMAT(p.Fecha, '%Y-%m') = '" . mysqli_real_escape_string($conexion, $mes_sel) . "'";
    $where_fecha_r = "AND DATE_FORMAT(r.Fecha, '%Y-%m') = '" . mysqli_real_escape_string($conexion, $mes_sel) . "'";
    $titulo_periodo = ($meses_es[$parts[1]] ?? $parts[1]) . " " . $parts[0];
} elseif ($periodo === 'anio') {
    $where_fecha_p = "AND YEAR(p.Fecha) = YEAR(CURDATE())";
    $where_fecha_r = "AND YEAR(r.Fecha) = YEAR(CURDATE())";
    $titulo_periodo = "Año " . date('Y');
} elseif ($periodo === 'todo') {
    $titulo_periodo = "Todo el Historial";
} else {
    $periodo = 'mes_actual';
    $where_fecha_p = "AND MONTH(p.Fecha) = MONTH(CURDATE()) AND YEAR(p.Fecha) = YEAR(CURDATE())";
    $where_fecha_r = "AND MONTH(r.Fecha) = MONTH(CURDATE()) AND YEAR(r.Fecha) = YEAR(CURDATE())";
    $titulo_periodo = ($meses_es[date('m')] ?? 'Mes Actual') . " " . date('Y');
}

// 3. PROCESAR DATOS DE PRÉSTAMOS
// Inicializamos todas las áreas en 0 para dejar constancia completa en gráficos y Excel
$cursos_count = [];
foreach ($cursos_disponibles as $c_init) {
    $cursos_count[$c_init] = 0;
}

$docentes_count = [];
$dias_semana_count = ['Lunes' => 0, 'Martes' => 0, 'Miércoles' => 0, 'Jueves' => 0, 'Viernes' => 0];
$mapa_dias = [2 => 'Lunes', 3 => 'Martes', 4 => 'Miércoles', 5 => 'Jueves', 6 => 'Viernes'];
$horas_pedagogicas_count = [];
$grados_count = [];
$equipos_desgaste = [];
$implementos_count = [];
$detalle_filas_excel = [];

$total_laptops_pedidas = 0;
$total_proyectores_pedidos = 0;
$total_controles_pedidos = 0;
$total_prestamos_periodo = 0;

$sql_p = "SELECT p.*, DAYOFWEEK(p.Fecha) AS dia_num, IFNULL(d.Nombres_apellidos, 'TERCERO / VISITANTE') AS DocenteNombre
          FROM prestamo p
          LEFT JOIN docentes d ON p.ID_Docente = d.ID_Docente
          WHERE (p.ID_Aula IS NULL OR p.ID_Aula = 0)
          AND p.Observaciones NOT LIKE 'Apartado por Docente%'
          AND p.Observaciones NOT LIKE 'RESERVA_AULA%'
          $where_fecha_p
          ORDER BY p.Fecha DESC, p.ID_Prestamo DESC";

$res_p = mysqli_query($conexion, $sql_p);
if ($res_p) {
    while ($row = mysqli_fetch_assoc($res_p)) {
        $obs = $row['Observaciones'] ?? '';
        $doc_nombre = trim($row['DocenteNombre']);

        $curso = 'GENERAL / SIN ESPECIFICAR';
        if (preg_match('/Curso\/Área:\s*([^|•\-\[\]]+)/iu', $obs, $mc)) {
            $c_tmp = mb_strtoupper(trim($mc[1]), 'UTF-8');
            if ($c_tmp !== '' && strcasecmp($c_tmp, 'NO ESPECIFICADO') !== 0) {
                $curso = $c_tmp;
            }
        }

        $cursos_count[$curso] = ($cursos_count[$curso] ?? 0) + 1;

        if ($curso_sel !== 'TODOS' && $curso !== $curso_sel) {
            continue;
        }

        $total_prestamos_periodo++;

        $d_num = intval($row['dia_num']);
        if (isset($mapa_dias[$d_num])) {
            $dias_semana_count[$mapa_dias[$d_num]]++;
        }

        $grado_txt = 'No especificado';
        if (preg_match('/Aula\/Sección:\s*([^|•\-\[\]]+)/iu', $obs, $mg)) {
            $raw_gs = trim($mg[1]);
            if (preg_match('/\(([^)]+)\)/u', $raw_gs, $mh)) {
                $hora_label = mb_strtoupper(trim($mh[1]), 'UTF-8');
                $horas_pedagogicas_count[$hora_label] = ($horas_pedagogicas_count[$hora_label] ?? 0) + 1;
            }
            $solo_grado = trim(preg_replace('/\([^)]+\)/', '', $raw_gs));
            if ($solo_grado !== '') {
                $grado_txt = mb_strtoupper($solo_grado, 'UTF-8');
                $grados_count[$grado_txt] = ($grados_count[$grado_txt] ?? 0) + 1;
            }
        }

        if (preg_match('/(?:Implementos|Equipos\/Acc):\s*([^|•\-\[\]]+)/iu', $obs, $mimp)) {
            $imp_raw = trim($mimp[1]);
            if ($imp_raw !== '' && strcasecmp($imp_raw, 'Ninguno') !== 0) {
                foreach (preg_split('/[,\/]+/', $imp_raw) as $item_imp) {
                    $item_imp = trim($item_imp);
                    if ($item_imp !== '') {
                        $implementos_count[$item_imp] = ($implementos_count[$item_imp] ?? 0) + 1;
                    }
                }
            }
        }

        $id_p = intval($row['ID_Prestamo']);
        $laps_en_este = 0;
        $proys_en_este = 0;
        $ctrls_en_este = 0;
        $lista_equipos_txt = [];

        $q_det = mysqli_query($conexion, "SELECT rt.Tipo, rt.Codigo FROM detalle_prestamo dp INNER JOIN recurso_tecnologico rt ON dp.ID_Recurso = rt.ID_Recurso WHERE dp.ID_Prestamo = '$id_p'");
        if ($q_det && mysqli_num_rows($q_det) > 0) {
            while ($rd = mysqli_fetch_assoc($q_det)) {
                if ($rd['Tipo'] === 'Laptop') $laps_en_este++;
                elseif ($rd['Tipo'] === 'Proyector') $proys_en_este++;
                elseif ($rd['Tipo'] === 'Control') $ctrls_en_este++;
                $etq = $rd['Tipo'] . ' N° ' . $rd['Codigo'];
                $lista_equipos_txt[] = $etq;
                $equipos_desgaste[$etq] = ($equipos_desgaste[$etq] ?? 0) + 1;
            }
        } else {
            if (preg_match_all('/Laptop\s*N°\s*([^|•,\-\[\]]+)/iu', $obs, $ml)) {
                $laps_en_este += count($ml[0]);
                foreach ($ml[1] as $c_l) {
                    $etq = 'Laptop N° ' . trim($c_l);
                    $lista_equipos_txt[] = $etq;
                    $equipos_desgaste[$etq] = ($equipos_desgaste[$etq] ?? 0) + 1;
                }
            }
            if (preg_match_all('/Proyector\s*N°\s*([^|•,\-\[\]]+)/iu', $obs, $mp)) {
                $proys_en_este += count($mp[0]);
                foreach ($mp[1] as $c_p) {
                    $etq = 'Proyector N° ' . trim($c_p);
                    $lista_equipos_txt[] = $etq;
                    $equipos_desgaste[$etq] = ($equipos_desgaste[$etq] ?? 0) + 1;
                }
            }
            if (preg_match_all('/Control\s*N°\s*([^|•,\-\[\]]+)/iu', $obs, $mct)) {
                $ctrls_en_este += count($mct[0]);
                foreach ($mct[1] as $c_ct) {
                    $etq = 'Control N° ' . trim($c_ct);
                    $lista_equipos_txt[] = $etq;
                    $equipos_desgaste[$etq] = ($equipos_desgaste[$etq] ?? 0) + 1;
                }
            }
        }

        $total_laptops_pedidas += $laps_en_este;
        $total_proyectores_pedidos += $proys_en_este;
        $total_controles_pedidos += $ctrls_en_este;

        if (!isset($docentes_count[$doc_nombre])) {
            $docentes_count[$doc_nombre] = [
                'nombre' => $doc_nombre,
                'areas' => [],
                'total' => 0,
                'laptops' => 0,
                'proyectores' => 0,
                'controles' => 0
            ];
        }
        $docentes_count[$doc_nombre]['total']++;
        $docentes_count[$doc_nombre]['laptops'] += $laps_en_este;
        $docentes_count[$doc_nombre]['proyectores'] += $proys_en_este;
        $docentes_count[$doc_nombre]['controles'] += $ctrls_en_este;
        $docentes_count[$doc_nombre]['areas'][$curso] = ($docentes_count[$doc_nombre]['areas'][$curso] ?? 0) + 1;

        $detalle_filas_excel[] = [
            'fecha' => $row['Fecha'],
            'docente' => $doc_nombre,
            'curso' => $curso,
            'grado' => $grado_txt,
            'laptops' => $laps_en_este,
            'proyectores' => $proys_en_este,
            'controles' => $ctrls_en_este,
            'equipos' => !empty($lista_equipos_txt) ? implode(', ', $lista_equipos_txt) : 'Implementos / Otros',
            'estado' => $row['Estado']
        ];
    }
}

if (isset($cursos_count['GENERAL / SIN ESPECIFICAR']) && $cursos_count['GENERAL / SIN ESPECIFICAR'] === 0) {
    unset($cursos_count['GENERAL / SIN ESPECIFICAR']);
}

arsort($cursos_count);
arsort($grados_count);
arsort($equipos_desgaste);
arsort($implementos_count);
ksort($horas_pedagogicas_count);
uasort($docentes_count, function($a, $b) { return $b['total'] <=> $a['total']; });

// 4. USO DINÁMICO DE AULAS
$aulas_stats = [];
$q_aulas = mysqli_query($conexion, "SELECT ID_Aula, Numero_aula, Numero_laptops FROM aula ORDER BY Numero_aula ASC");
if ($q_aulas) {
    while ($au = mysqli_fetch_assoc($q_aulas)) {
        $id_a = intval($au['ID_Aula']);
        $c_res = 0;
        $qr1 = @mysqli_query($conexion, "SELECT COUNT(*) AS c FROM reserva_aula r WHERE r.ID_Aula = '$id_a' $where_fecha_r");
        if ($qr1 && $r1 = mysqli_fetch_assoc($qr1)) $c_res += intval($r1['c']);

        $qr2 = @mysqli_query($conexion, "SELECT COUNT(*) AS c FROM prestamo p WHERE p.ID_Aula = '$id_a' $where_fecha_p");
        if ($qr2 && $r2 = mysqli_fetch_assoc($qr2)) $c_res += intval($r2['c']);

        $aulas_stats[] = [
            'nombre' => $au['Numero_aula'],
            'capacidad' => $au['Numero_laptops'],
            'usos' => $c_res
        ];
    }
}
usort($aulas_stats, function($a, $b) { return $b['usos'] <=> $a['usos']; });

// 5. EVOLUCIÓN MENSUAL (Últimos 6 meses)
$meses_labels = [];
$meses_laptops = [];
$meses_proyectores = [];
$meses_cortos = ['01'=>'Ene','02'=>'Feb','03'=>'Mar','04'=>'Abr','05'=>'May','06'=>'Jun','07'=>'Jul','08'=>'Ago','09'=>'Sep','10'=>'Oct','11'=>'Nov','12'=>'Dic'];

for ($i = 5; $i >= 0; $i--) {
    $ts = strtotime("-$i months");
    $m_num = date('m', $ts);
    $y_num = date('Y', $ts);
    $meses_labels[] = $meses_cortos[$m_num] . ' ' . $y_num;

    $l_m = 0;
    $pr_m = 0;
    $qm = mysqli_query($conexion, "SELECT ID_Prestamo, Observaciones FROM prestamo WHERE MONTH(Fecha) = '$m_num' AND YEAR(Fecha) = '$y_num' AND (ID_Aula IS NULL OR ID_Aula = 0)");
    if ($qm) {
        while ($rm = mysqli_fetch_assoc($qm)) {
            if ($curso_sel !== 'TODOS') {
                $c_check = 'GENERAL / SIN ESPECIFICAR';
                if (preg_match('/Curso\/Área:\s*([^|•\-\[\]]+)/iu', $rm['Observaciones'], $mc2)) {
                    $c_check = mb_strtoupper(trim($mc2[1]), 'UTF-8');
                }
                if ($c_check !== $curso_sel) continue;
            }
            $idp_m = intval($rm['ID_Prestamo']);
            $qd_m = mysqli_query($conexion, "SELECT rt.Tipo FROM detalle_prestamo dp INNER JOIN recurso_tecnologico rt ON dp.ID_Recurso = rt.ID_Recurso WHERE dp.ID_Prestamo = '$idp_m'");
            if ($qd_m && mysqli_num_rows($qd_m) > 0) {
                while ($rdm = mysqli_fetch_assoc($qd_m)) {
                    if ($rdm['Tipo'] === 'Laptop') $l_m++;
                    elseif ($rdm['Tipo'] === 'Proyector') $pr_m++;
                }
            } else {
                if (preg_match_all('/Laptop\s*N°/iu', $rm['Observaciones'], $mlm)) $l_m += count($mlm[0]);
                if (preg_match_all('/Proyector\s*N°/iu', $rm['Observaciones'], $mpm)) $pr_m += count($mpm[0]);
            }
        }
    }
    $meses_laptops[] = $l_m;
    $meses_proyectores[] = $pr_m;
}

// =========================================================================
// EXPORTACIÓN DIRECTA A EXCEL (.xls)
// =========================================================================
if ($exportar_excel) {
    $nombre_archivo = "Reporte_AIP_Fatima_" . preg_replace('/[^A-Za-z0-9_\-]/', '_', $titulo_periodo) . "_" . date('Ymd_Hi') . ".xls";
    header("Content-Type: application/vnd.ms-excel; charset=UTF-8");
    header("Content-Disposition: attachment; filename=\"$nombre_archivo\"");
    header("Pragma: no-cache");
    header("Expires: 0");
    echo "\xEF\xBB\xBF";
    ?>
    <html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">
    <head><meta charset="UTF-8"></head>
    <body>
        <table border="1" cellpadding="6" cellspacing="0">
            <tr>
                <td colspan="8" style="background-color:#0f172a; color:#ffffff; font-size:16px; font-weight:bold;">
                    REPORTE ESTADÍSTICO AIP FÁTIMA — <?php echo htmlspecialchars(mb_strtoupper($titulo_periodo, 'UTF-8')); ?> (Área: <?php echo htmlspecialchars($curso_sel); ?>)
                </td>
            </tr>
            <tr>
                <td colspan="8" style="background-color:#e2e8f0; font-size:12px;">Generado el: <?php echo date('d/m/Y H:i'); ?></td>
            </tr>
            <tr><td colspan="8"></td></tr>

            <tr>
                <th style="background-color:#4f46e5; color:#ffffff;">Préstamos Realizados</th>
                <th style="background-color:#10b981; color:#ffffff;">Laptops Solicitadas</th>
                <th style="background-color:#f59e0b; color:#ffffff;">Proyectores Solicitados</th>
                <th style="background-color:#06b6d4; color:#ffffff;">Controles TV Solicitados</th>
                <th style="background-color:#6366f1; color:#ffffff;">Apartados de Aulas</th>
                <th style="background-color:#8b5cf6; color:#ffffff;">Promedio Laptops/Préstamo</th>
                <th colspan="2" style="background-color:#334155; color:#ffffff;">Filtro Aplicado</th>
            </tr>
            <tr>
                <td align="center"><b><?php echo $total_prestamos_periodo; ?></b></td>
                <td align="center"><b><?php echo $total_laptops_pedidas; ?></b></td>
                <td align="center"><b><?php echo $total_proyectores_pedidos; ?></b></td>
                <td align="center"><b><?php echo $total_controles_pedidos; ?></b></td>
                <td align="center"><b><?php echo array_sum(array_column($aulas_stats, 'usos')); ?></b></td>
                <td align="center"><b><?php echo $total_prestamos_periodo > 0 ? round($total_laptops_pedidas / $total_prestamos_periodo, 1) : 0; ?></b></td>
                <td colspan="2" align="center"><?php echo htmlspecialchars($titulo_periodo . ' | ' . $curso_sel); ?></td>
            </tr>
            <tr><td colspan="8"></td></tr>

            <tr><td colspan="8" style="background-color:#1e293b; color:#ffffff; font-weight:bold;">1. RANKING DE DOCENTES QUE MÁS SOLICITAN</td></tr>
            <tr>
                <th style="background-color:#cbd5e1;">Puesto</th>
                <th colspan="2" style="background-color:#cbd5e1;">Docente</th>
                <th style="background-color:#cbd5e1;">Área Principal</th>
                <th style="background-color:#cbd5e1;">Préstamos</th>
                <th style="background-color:#cbd5e1;">Laptops</th>
                <th style="background-color:#cbd5e1;">Proyectores</th>
                <th style="background-color:#cbd5e1;">Controles TV</th>
            </tr>
            <?php $rk = 1; foreach ($docentes_count as $d): arsort($d['areas']); $ar_top = array_key_first($d['areas']) ?? 'General'; ?>
            <tr>
                <td align="center"><?php echo $rk++; ?></td>
                <td colspan="2"><?php echo htmlspecialchars($d['nombre']); ?></td>
                <td><?php echo htmlspecialchars($ar_top); ?></td>
                <td align="center"><b><?php echo $d['total']; ?></b></td>
                <td align="center"><?php echo $d['laptops']; ?></td>
                <td align="center"><?php echo $d['proyectores']; ?></td>
                <td align="center"><?php echo $d['controles']; ?></td>
            </tr>
            <?php endforeach; ?>
            <tr><td colspan="8"></td></tr>

            <tr>
                <td colspan="3" style="background-color:#1e293b; color:#ffffff; font-weight:bold;">2. CONSTANCIA DE DEMANDA POR ÁREA (TODAS LAS ÁREAS)</td>
                <td></td>
                <td colspan="4" style="background-color:#1e293b; color:#ffffff; font-weight:bold;">3. USO DE AULAS AIP Y GRADOS</td>
            </tr>
            <tr>
                <th colspan="2" style="background-color:#cbd5e1;">Área / Curso</th>
                <th style="background-color:#cbd5e1;">Solicitudes</th>
                <td></td>
                <th style="background-color:#cbd5e1;">Aula</th>
                <th style="background-color:#cbd5e1;">Veces Apartada</th>
                <th style="background-color:#cbd5e1;">Grado/Sección Top</th>
                <th style="background-color:#cbd5e1;">Solicitudes Grado</th>
            </tr>
            <?php 
            $cursos_keys = array_keys($cursos_count);
            $grados_keys = array_keys($grados_count);
            $max_filas_mid = max(count($cursos_keys), count($aulas_stats), count($grados_keys));
            for ($idx = 0; $idx < $max_filas_mid; $idx++): 
                $c_nom = $cursos_keys[$idx] ?? '';
                $c_val = $c_nom !== '' ? $cursos_count[$c_nom] : '';
                $au_item = $aulas_stats[$idx] ?? null;
                $g_nom = $grados_keys[$idx] ?? '';
                $g_val = $g_nom !== '' ? $grados_count[$g_nom] : '';
            ?>
            <tr>
                <td colspan="2"><?php echo htmlspecialchars($c_nom); ?></td>
                <td align="center"><?php echo $c_val; ?></td>
                <td></td>
                <td><?php echo $au_item ? htmlspecialchars($au_item['nombre']) : ''; ?></td>
                <td align="center"><?php echo $au_item ? $au_item['usos'] : ''; ?></td>
                <td><?php echo htmlspecialchars($g_nom); ?></td>
                <td align="center"><?php echo $g_val; ?></td>
            </tr>
            <?php endfor; ?>
            <tr><td colspan="8"></td></tr>

            <tr><td colspan="8" style="background-color:#1e293b; color:#ffffff; font-weight:bold;">4. DETALLE COMPLETO DE PRÉSTAMOS</td></tr>
            <tr>
                <th style="background-color:#cbd5e1;">Fecha</th>
                <th style="background-color:#cbd5e1;">Docente</th>
                <th style="background-color:#cbd5e1;">Curso / Área</th>
                <th style="background-color:#cbd5e1;">Grado/Sección</th>
                <th style="background-color:#cbd5e1;">Laptops</th>
                <th style="background-color:#cbd5e1;">Proyectores</th>
                <th style="background-color:#cbd5e1;">Equipos Entregados</th>
                <th style="background-color:#cbd5e1;">Estado</th>
            </tr>
            <?php foreach ($detalle_filas_excel as $df): ?>
            <tr>
                <td align="center"><?php echo htmlspecialchars($df['fecha']); ?></td>
                <td><?php echo htmlspecialchars($df['docente']); ?></td>
                <td><?php echo htmlspecialchars($df['curso']); ?></td>
                <td align="center"><?php echo htmlspecialchars($df['grado']); ?></td>
                <td align="center"><?php echo $df['laptops']; ?></td>
                <td align="center"><?php echo $df['proyectores']; ?></td>
                <td><?php echo htmlspecialchars($df['equipos']); ?></td>
                <td align="center"><?php echo htmlspecialchars($df['estado']); ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
    </body>
    </html>
    <?php
    exit();
}

$query_excel = $_GET;
$query_excel['export'] = 'excel';
$url_descargar_excel = 'estadisticas.php?' . http_build_query($query_excel);
$promedio_laps = $total_prestamos_periodo > 0 ? round($total_laptops_pedidas / $total_prestamos_periodo, 1) : 0;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Analítica y Estadísticas - AIP Fátima</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Poppins', sans-serif; }
        body { background-color: #f1f5f9; color: #1e293b; padding-bottom: 50px; }
        .topbar { background: #0f172a; color: white; padding: 14px 30px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
        .topbar h1 { font-size: 16px; font-weight: 700; display: flex; align-items: center; gap: 10px; }
        .top-actions { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
        .btn-excel { background: #10b981; color: white; text-decoration: none; padding: 8px 15px; border-radius: 8px; font-size: 13px; font-weight: 600; display: inline-flex; align-items: center; gap: 7px; transition: 0.2s; }
        .btn-excel:hover { background: #059669; }
        .btn-print { background: #6366f1; color: white; border: none; padding: 8px 15px; border-radius: 8px; font-size: 13px; font-weight: 600; display: inline-flex; align-items: center; gap: 7px; cursor: pointer; }
        .btn-volver { background: #3b82f6; color: white; text-decoration: none; padding: 8px 15px; border-radius: 8px; font-size: 13px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px; }
        .container { max-width: 1440px; margin: 22px auto; padding: 0 20px; }

        .filter-bar { background: white; padding: 18px 22px; border-radius: 14px; box-shadow: 0 2px 10px rgba(0,0,0,0.04); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px; margin-bottom: 22px; }
        .filter-controls { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
        .filter-btns { display: flex; gap: 6px; flex-wrap: wrap; }
        .filter-btns a { text-decoration: none; padding: 7px 13px; border-radius: 8px; font-size: 12.5px; font-weight: 600; background: #f1f5f9; color: #475569; transition: 0.2s; }
        .filter-btns a.active { background: #4f46e5; color: white; }
        .select-filtro { padding: 7px 12px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 12.5px; font-weight: 600; color: #1e293b; background: #f8fafc; outline: none; cursor: pointer; }

        .kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(195px, 1fr)); gap: 15px; margin-bottom: 22px; }
        .kpi-card { background: white; padding: 18px 20px; border-radius: 14px; box-shadow: 0 2px 10px rgba(0,0,0,0.04); border-left: 4px solid #4f46e5; }
        .kpi-card.green { border-left-color: #10b981; }
        .kpi-card.amber { border-left-color: #f59e0b; }
        .kpi-card.purple { border-left-color: #8b5cf6; }
        .kpi-card.cyan { border-left-color: #06b6d4; }
        .kpi-card.rose { border-left-color: #f43f5e; }
        .kpi-title { font-size: 11px; font-weight: 700; text-transform: uppercase; color: #64748b; }
        .kpi-val { font-size: 26px; font-weight: 700; color: #0f172a; margin: 5px 0 2px; }
        .kpi-sub { font-size: 11.5px; color: #64748b; }

        .charts-grid-3 { display: grid; grid-template-columns: 1.3fr 1.1fr 0.9fr; gap: 18px; margin-bottom: 20px; }
        .charts-grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; margin-bottom: 20px; }
        @media (max-width: 1150px) { .charts-grid-3, .charts-grid-2 { grid-template-columns: 1fr; } }

        .card { background: white; padding: 20px; border-radius: 14px; box-shadow: 0 2px 10px rgba(0,0,0,0.04); margin-bottom: 20px; }
        .card h3 { font-size: 14.5px; font-weight: 700; color: #0f172a; margin-bottom: 14px; display: flex; align-items: center; gap: 8px; }

        .tables-grid-3 { display: grid; grid-template-columns: 1.45fr 1fr 1fr; gap: 18px; margin-bottom: 20px; }
        @media (max-width: 1100px) { .tables-grid-3 { grid-template-columns: 1fr; } }

        table { width: 100%; border-collapse: collapse; font-size: 12.5px; }
        th { text-align: left; padding: 10px 10px; background: #f8fafc; color: #475569; font-size: 11px; text-transform: uppercase; border-bottom: 1px solid #e2e8f0; }
        td { padding: 9px 10px; border-bottom: 1px solid #f1f5f9; }
        .badge { padding: 3px 8px; border-radius: 6px; font-size: 11px; font-weight: 600; background: #eef2ff; color: #4338ca; display: inline-block; }
        .badge-green { background: #dcfce7; color: #15803d; }
        .badge-amber { background: #fef3c7; color: #b45309; }
        .badge-rose { background: #ffe4e6; color: #be123c; }
        .search-box { padding: 7px 12px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 12.5px; width: 250px; outline: none; }

        @media print {
            .top-actions, .filter-bar form, .search-box { display: none !important; }
            body { background: white; }
            .card, .kpi-card { box-shadow: none; border: 1px solid #e2e8f0; }
        }
    </style>
</head>
<body>
    <div class="topbar">
        <h1><i class="fa-solid fa-chart-pie"></i> AIP Fátima — Panel Analítico de Gestión</h1>
        <div class="top-actions">
            <a href="<?php echo htmlspecialchars($url_descargar_excel); ?>" class="btn-excel">
                <i class="fa-solid fa-file-excel"></i> Descargar en Excel
            </a>
            <button onclick="window.print()" class="btn-print">
                <i class="fa-solid fa-print"></i> Imprimir / PDF
            </button>
            <a href="panel.php" class="btn-volver"><i class="fa-solid fa-arrow-left"></i> Volver al Panel</a>
        </div>
    </div>

    <div class="container">
        <div class="filter-bar">
            <div>
                <h2 style="font-size:17px; color:#0f172a;">
                    Reporte: <span style="color:#4f46e5;"><?php echo htmlspecialchars($titulo_periodo); ?></span>
                    <?php if ($curso_sel !== 'TODOS'): ?>
                        • Área: <span style="color:#10b981;"><?php echo htmlspecialchars($curso_sel); ?></span>
                    <?php endif; ?>
                </h2>
                <p style="font-size:12px; color:#64748b;">Constancia integral de las <?php echo count($cursos_disponibles); ?> áreas de la institución, uso de aulas y equipos</p>
            </div>

            <form method="GET" action="estadisticas.php" class="filter-controls">
                <div class="filter-btns">
                    <a href="?periodo=semana&curso=<?php echo urlencode($curso_sel); ?>" class="<?php echo $periodo==='semana'?'active':''; ?>">Semana</a>
                    <a href="?periodo=mes_actual&curso=<?php echo urlencode($curso_sel); ?>" class="<?php echo $periodo==='mes_actual'?'active':''; ?>">Mes Actual</a>
                    <a href="?periodo=anio&curso=<?php echo urlencode($curso_sel); ?>" class="<?php echo $periodo==='anio'?'active':''; ?>">Este Año</a>
                    <a href="?periodo=todo&curso=<?php echo urlencode($curso_sel); ?>" class="<?php echo $periodo==='todo'?'active':''; ?>">Todo</a>
                </div>

                <select name="mes" class="select-filtro" onchange="document.getElementById('inputPeriodo').value='mes_especifico'; this.form.submit();">
                    <option value="">-- Elegir Mes --</option>
                    <?php foreach ($meses_disponibles as $ym): 
                        $p_ym = explode('-', $ym);
                        $etiqueta_mes = ($meses_es[$p_ym[1]] ?? $p_ym[1]) . ' ' . $p_ym[0];
                    ?>
                        <option value="<?php echo $ym; ?>" <?php echo ($periodo==='mes_especifico' && $mes_sel===$ym) ? 'selected' : ''; ?>>
                            📅 <?php echo $etiqueta_mes; ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select name="curso" class="select-filtro" onchange="this.form.submit();">
                    <option value="TODOS" <?php echo $curso_sel==='TODOS'?'selected':''; ?>>📚 Todas las Áreas (<?php echo count($cursos_disponibles); ?>)</option>
                    <?php foreach ($cursos_disponibles as $c_opt): 
                        $cant_c_opt = $cursos_count[$c_opt] ?? 0;
                    ?>
                        <option value="<?php echo htmlspecialchars($c_opt); ?>" <?php echo $curso_sel===$c_opt?'selected':''; ?>>
                            <?php echo htmlspecialchars($c_opt) . " ($cant_c_opt)"; ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <input type="hidden" name="periodo" id="inputPeriodo" value="<?php echo htmlspecialchars($periodo); ?>">
            </form>
        </div>

        <div class="kpi-grid">
            <div class="kpi-card">
                <div class="kpi-title">Préstamos Realizados</div>
                <div class="kpi-val"><?php echo $total_prestamos_periodo; ?></div>
                <div class="kpi-sub">Solicitudes de equipos</div>
            </div>
            <div class="kpi-card green">
                <div class="kpi-title">Laptops Solicitadas</div>
                <div class="kpi-val"><?php echo $total_laptops_pedidas; ?></div>
                <div class="kpi-sub">Promedio: <?php echo $promedio_laps; ?> por clase</div>
            </div>
            <div class="kpi-card amber">
                <div class="kpi-title">Proyectores Solicitados</div>
                <div class="kpi-val"><?php echo $total_proyectores_pedidos; ?></div>
                <div class="kpi-sub">Equipos multimedia</div>
            </div>
            <div class="kpi-card purple">
                <div class="kpi-title">Implementos / Controles</div>
                <div class="kpi-val"><?php echo $total_controles_pedidos + array_sum($implementos_count); ?></div>
                <div class="kpi-sub">Extensiones, controles, etc.</div>
            </div>
            <div class="kpi-card cyan">
                <div class="kpi-title">Apartados de Aulas</div>
                <div class="kpi-val"><?php echo array_sum(array_column($aulas_stats, 'usos')); ?></div>
                <div class="kpi-sub">Sesiones en aulas AIP</div>
            </div>
            <div class="kpi-card rose">
                <div class="kpi-title">Docentes Activos</div>
                <div class="kpi-val"><?php echo count($docentes_count); ?></div>
                <div class="kpi-sub">Profesores solicitantes</div>
            </div>
        </div>

        <div class="charts-grid-3">
            <div class="card" style="margin-bottom:0;">
                <h3><i class="fa-solid fa-book-open" style="color:#4f46e5;"></i> Comparativa de Todas las Áreas (<?php echo count($cursos_count); ?>)</h3>
                <canvas id="chartCursos" height="195"></canvas>
            </div>
            <div class="card" style="margin-bottom:0;">
                <h3><i class="fa-solid fa-chart-line" style="color:#10b981;"></i> Laptops vs Proyectores (6 Meses)</h3>
                <canvas id="chartEquiposMes" height="195"></canvas>
            </div>
            <div class="card" style="margin-bottom:0;">
                <h3><i class="fa-solid fa-calendar-day" style="color:#f59e0b;"></i> Días de Mayor Demanda</h3>
                <canvas id="chartDias" height="195"></canvas>
            </div>
        </div>

        <div class="charts-grid-2">
            <div class="card" style="margin-bottom:0;">
                <h3><i class="fa-solid fa-clock" style="color:#8b5cf6;"></i> Horas Pedagógicas con Mayor Solicitud</h3>
                <canvas id="chartHoras" height="120"></canvas>
            </div>
            <div class="card" style="margin-bottom:0;">
                <h3><i class="fa-solid fa-graduation-cap" style="color:#06b6d4;"></i> Top Grados / Secciones que Usan Equipos</h3>
                <canvas id="chartGrados" height="120"></canvas>
            </div>
        </div>

        <div class="tables-grid-3">
            <div class="card" style="margin-bottom:0;">
                <h3><i class="fa-solid fa-chalkboard-user" style="color:#4f46e5;"></i> Ranking de Docentes</h3>
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Docente</th>
                            <th>Área</th>
                            <th>Prést.</th>
                            <th>Laps</th>
                            <th>Proy</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($docentes_count)): ?>
                            <tr><td colspan="6" style="text-align:center; color:#94a3b8; padding:20px;">Sin solicitudes registradas en esta área/periodo.</td></tr>
                        <?php else: ?>
                            <?php $rank = 1; foreach (array_slice($docentes_count, 0, 12) as $doc): 
                                arsort($doc['areas']);
                                $area_top = !empty($doc['areas']) ? array_key_first($doc['areas']) : 'GENERAL';
                            ?>
                            <tr>
                                <td><strong>#<?php echo $rank++; ?></strong></td>
                                <td><strong><?php echo htmlspecialchars($doc['nombre']); ?></strong></td>
                                <td><span class="badge"><?php echo htmlspecialchars($area_top); ?></span></td>
                                <td><strong><?php echo $doc['total']; ?></strong></td>
                                <td><?php echo $doc['laptops']; ?></td>
                                <td><?php echo $doc['proyectores']; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="card" style="margin-bottom:0;">
                <h3><i class="fa-solid fa-door-open" style="color:#06b6d4;"></i> Uso de Aulas AIP</h3>
                <table>
                    <thead>
                        <tr>
                            <th>Aula</th>
                            <th>Capacidad</th>
                            <th>Usos</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($aulas_stats)): ?>
                            <tr><td colspan="3" style="text-align:center; color:#94a3b8; padding:20px;">Sin aulas.</td></tr>
                        <?php else: ?>
                            <?php foreach ($aulas_stats as $au): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($au['nombre']); ?></strong></td>
                                <td><?php echo intval($au['capacidad']); ?> carp.</td>
                                <td><span class="badge badge-green"><?php echo $au['usos']; ?> veces</span></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>

                <?php if (!empty($implementos_count)): ?>
                <h3 style="margin-top:20px;"><i class="fa-solid fa-plug" style="color:#8b5cf6;"></i> Accesorios Pedidos</h3>
                <table>
                    <thead><tr><th>Implemento</th><th>Cantidad</th></tr></thead>
                    <tbody>
                        <?php foreach (array_slice($implementos_count, 0, 6) as $imp_n => $imp_c): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($imp_n); ?></td>
                            <td><span class="badge"><?php echo $imp_c; ?></span></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>

            <div class="card" style="margin-bottom:0;">
                <h3><i class="fa-solid fa-wrench" style="color:#f43f5e;"></i> Equipos con Más Rotación</h3>
                <p style="font-size:11px; color:#64748b; margin-top:-8px; margin-bottom:10px;">Útil para mantenimiento preventivo</p>
                <table>
                    <thead>
                        <tr>
                            <th>Equipo</th>
                            <th>Veces Prestado</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($equipos_desgaste)): ?>
                            <tr><td colspan="2" style="text-align:center; color:#94a3b8; padding:20px;">Sin datos.</td></tr>
                        <?php else: ?>
                            <?php foreach (array_slice($equipos_desgaste, 0, 12) as $eq_nom => $eq_usos): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($eq_nom); ?></strong></td>
                                <td><span class="badge badge-rose"><?php echo $eq_usos; ?> usos</span></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px; flex-wrap:wrap; gap:10px;">
                <h3 style="margin-bottom:0;"><i class="fa-solid fa-table-list" style="color:#10b981;"></i> Detalle de Préstamos Filtrados (<?php echo count($detalle_filas_excel); ?> registros)</h3>
                <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
                    <input type="text" id="buscadorTabla" class="search-box" placeholder="🔍 Buscar docente, equipo o grado..." onkeyup="filtrarTablaDetalle()">
                    <a href="<?php echo htmlspecialchars($url_descargar_excel); ?>" class="btn-excel" style="padding:7px 12px; font-size:12px;">
                        <i class="fa-solid fa-download"></i> Exportar Excel
                    </a>
                </div>
            </div>
            <div style="overflow-x:auto;">
                <table id="tablaDetalle">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th>Docente</th>
                            <th>Curso / Área</th>
                            <th>Grado</th>
                            <th>Laptops</th>
                            <th>Proyectores</th>
                            <th>Equipos Entregados</th>
                            <th>Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($detalle_filas_excel)): ?>
                            <tr><td colspan="8" style="text-align:center; color:#94a3b8; padding:20px;">No hay movimientos registrados con los filtros actuales.</td></tr>
                        <?php else: ?>
                            <?php foreach ($detalle_filas_excel as $fila): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($fila['fecha']); ?></td>
                                <td><strong><?php echo htmlspecialchars($fila['docente']); ?></strong></td>
                                <td><span class="badge"><?php echo htmlspecialchars($fila['curso']); ?></span></td>
                                <td><?php echo htmlspecialchars($fila['grado']); ?></td>
                                <td><strong><?php echo $fila['laptops']; ?></strong></td>
                                <td><strong><?php echo $fila['proyectores']; ?></strong></td>
                                <td style="font-size:11.5px; color:#475569;"><?php echo htmlspecialchars($fila['equipos']); ?></td>
                                <td>
                                    <span class="badge <?php echo $fila['estado']==='Devuelto' ? 'badge-green' : 'badge-amber'; ?>">
                                        <?php echo htmlspecialchars($fila['estado']); ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        function filtrarTablaDetalle() {
            const texto = document.getElementById('buscadorTabla').value.toLowerCase();
            const filas = document.querySelectorAll('#tablaDetalle tbody tr');
            filas.forEach(tr => {
                tr.style.display = tr.innerText.toLowerCase().includes(texto) ? '' : 'none';
            });
        }

        const cursosLabels = <?php echo json_encode(array_keys($cursos_count)); ?>;
        const cursosData = <?php echo json_encode(array_values($cursos_count)); ?>;
        const cursoSeleccionado = <?php echo json_encode($curso_sel); ?>;
        const paletaBase = ['#4f46e5', '#10b981', '#f59e0b', '#ef4444', '#06b6d4', '#8b5cf6', '#ec4899', '#14b8a6', '#f97316', '#6366f1', '#64748b'];

        const coloresCursos = cursosLabels.map((nombre, idx) => {
            if (cursoSeleccionado === 'TODOS') return paletaBase[idx % paletaBase.length];
            return (nombre === cursoSeleccionado) ? '#10b981' : '#cbd5e1';
        });

        new Chart(document.getElementById('chartCursos'), {
            type: 'bar',
            data: {
                labels: cursosLabels.length ? cursosLabels : ['Sin datos'],
                datasets: [{
                    label: 'Solicitudes',
                    data: cursosData.length ? cursosData : [0],
                    backgroundColor: coloresCursos,
                    borderRadius: 6
                }]
            },
            options: { responsive: true, plugins: { legend: { display: false } } }
        });

        new Chart(document.getElementById('chartEquiposMes'), {
            type: 'line',
            data: {
                labels: <?php echo json_encode($meses_labels); ?>,
                datasets: [
                    {
                        label: 'Laptops',
                        data: <?php echo json_encode($meses_laptops); ?>,
                        borderColor: '#10b981',
                        backgroundColor: 'rgba(16, 185, 129, 0.15)',
                        fill: true,
                        tension: 0.35
                    },
                    {
                        label: 'Proyectores',
                        data: <?php echo json_encode($meses_proyectores); ?>,
                        borderColor: '#f59e0b',
                        backgroundColor: 'rgba(245, 158, 11, 0.15)',
                        fill: true,
                        tension: 0.35
                    }
                ]
            },
            options: { responsive: true }
        });

        new Chart(document.getElementById('chartDias'), {
            type: 'doughnut',
            data: {
                labels: <?php echo json_encode(array_keys($dias_semana_count)); ?>,
                datasets: [{
                    data: <?php echo json_encode(array_values($dias_semana_count)); ?>,
                    backgroundColor: ['#6366f1', '#10b981', '#f59e0b', '#06b6d4', '#ec4899']
                }]
            },
            options: { responsive: true, plugins: { legend: { position: 'bottom' } } }
        });

        const horasLabels = <?php echo json_encode(array_keys($horas_pedagogicas_count)); ?>;
        const horasData = <?php echo json_encode(array_values($horas_pedagogicas_count)); ?>;
        new Chart(document.getElementById('chartHoras'), {
            type: 'bar',
            data: {
                labels: horasLabels.length ? horasLabels : ['Sin datos'],
                datasets: [{
                    label: 'Préstamos',
                    data: horasData.length ? horasData : [0],
                    backgroundColor: '#8b5cf6',
                    borderRadius: 6
                }]
            },
            options: { responsive: true, plugins: { legend: { display: false } } }
        });

        const gradosLabels = <?php echo json_encode(array_slice(array_keys($grados_count), 0, 10)); ?>;
        const gradosData = <?php echo json_encode(array_slice(array_values($grados_count), 0, 10)); ?>;
        new Chart(document.getElementById('chartGrados'), {
            type: 'bar',
            data: {
                labels: gradosLabels.length ? gradosLabels : ['Sin datos'],
                datasets: [{
                    label: 'Solicitudes',
                    data: gradosData.length ? gradosData : [0],
                    backgroundColor: '#06b6d4',
                    borderRadius: 6
                }]
            },
            options: { responsive: true, plugins: { legend: { display: false } } }
        });
    </script>
</body>
</html>