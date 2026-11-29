<?php
session_start();
include('../conexion.php');

$id_prestamo = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($id_prestamo <= 0) {
    header("Location: ../reportes/panel.php");
    exit();
}

// 1. Obtener datos actuales del préstamo
$sql_p = "SELECT p.*, IFNULL(d.Nombres_apellidos, 'TERCERO / VISITANTE') AS Nombres_apellidos 
          FROM prestamo p 
          LEFT JOIN docentes d ON p.ID_Docente = d.ID_Docente 
          WHERE p.ID_Prestamo = '$id_prestamo'";
$res_p = mysqli_query($conexion, $sql_p);
$prestamo = mysqli_fetch_assoc($res_p);

if (!$prestamo) {
    header("Location: ../reportes/panel.php");
    exit();
}

// 2. Obtener IDs de equipos actualmente asignados a este préstamo
$equipos_actuales_ids = [];
$q_det = mysqli_query($conexion, "SELECT ID_Recurso FROM detalle_prestamo WHERE ID_Prestamo = '$id_prestamo'");
if ($q_det) {
    while ($rd = mysqli_fetch_assoc($q_det)) {
        $equipos_actuales_ids[] = intval($rd['ID_Recurso']);
    }
}

// Respaldo: si no había detalle_prestamo, detectar desde Observaciones
if (empty($equipos_actuales_ids) && !empty($prestamo['Observaciones'])) {
    if (preg_match_all('/(Laptop|Proyector|Control)\s*N°\s*([^|•,\-\[\]\(\)]+)/iu', $prestamo['Observaciones'], $m_eq, PREG_SET_ORDER)) {
        foreach ($m_eq as $m) {
            $t_eq = mysqli_real_escape_string($conexion, ucfirst(strtolower(trim($m[1]))));
            $c_eq = mysqli_real_escape_string($conexion, trim($m[2]));
            $q_r = mysqli_query($conexion, "SELECT ID_Recurso FROM recurso_tecnologico WHERE Tipo = '$t_eq' AND Codigo = '$c_eq' LIMIT 1");
            if ($q_r && $rr = mysqli_fetch_assoc($q_r)) {
                $equipos_actuales_ids[] = intval($rr['ID_Recurso']);
            }
        }
    }
}

// 3. Procesar guardado al enviar formulario
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $curso_nuevo = trim($_POST['curso'] ?? '');
    $aula_nueva  = trim($_POST['aula'] ?? '');
    $turno_nuevo = mysqli_real_escape_string($conexion, $_POST['turno'] ?? $prestamo['Turno']);
    $nota_nueva  = trim($_POST['nota_turno'] ?? '');
    $implementos_nuevos = isset($_POST['implementos']) && is_array($_POST['implementos'])
                          ? implode(', ', $_POST['implementos'])
                          : 'Ninguno';

    // Nuevos equipos seleccionados (incluye prestación, laptops de aula, proyectores y controles)
    $nuevos_ids = isset($_POST['equipos']) && is_array($_POST['equipos'])
                  ? array_unique(array_map('intval', $_POST['equipos']))
                  : [];

    // Liberar equipos que estaban antes y fueron desmarcados
    foreach ($equipos_actuales_ids as $id_viejo) {
        if (!in_array($id_viejo, $nuevos_ids)) {
            mysqli_query($conexion, "UPDATE recurso_tecnologico SET Estado = 'Disponible' WHERE ID_Recurso = '$id_viejo'");
        }
    }

    // Reconstruir detalle_prestamo y marcar nuevos como Prestado
    mysqli_query($conexion, "DELETE FROM detalle_prestamo WHERE ID_Prestamo = '$id_prestamo'");
    $lista_nombres_eq = [];
    foreach ($nuevos_ids as $id_nuevo) {
        if ($id_nuevo > 0) {
            mysqli_query($conexion, "INSERT INTO detalle_prestamo (ID_Prestamo, ID_Recurso) VALUES ('$id_prestamo', '$id_nuevo')");
            mysqli_query($conexion, "UPDATE recurso_tecnologico SET Estado = 'Prestado' WHERE ID_Recurso = '$id_nuevo'");

            $q_info = mysqli_query($conexion, "SELECT r.Tipo, r.Codigo, a.Numero_aula 
                                                FROM recurso_tecnologico r 
                                                LEFT JOIN aula a ON r.ID_Aula = a.ID_Aula 
                                                WHERE r.ID_Recurso = '$id_nuevo'");
            if ($q_info && $ri = mysqli_fetch_assoc($q_info)) {
                $etiqueta = $ri['Tipo'] . " N° " . $ri['Codigo'];
                if (!empty($ri['Numero_aula'])) {
                    $etiqueta .= " (" . $ri['Numero_aula'] . ")";
                }
                $lista_nombres_eq[] = $etiqueta;
            }
        }
    }

    // Reconstruir Observaciones limpias
    $obs_limpia_base = preg_replace('/.ert\{\}/u', ' • ', $prestamo['Observaciones']);
    $es_tercero = (stripos($obs_limpia_base, 'Tercero/Visitante:') !== false);

    $partes_obs = [];
    if ($es_tercero && preg_match('/Tercero\/Visitante:\s*([^|•\-]+)/u', $obs_limpia_base, $mt)) {
        $partes_obs[] = "Tercero/Visitante: " . trim($mt[1]);
        $partes_obs[] = "Empresa/Procedencia: " . ($curso_nuevo !== '' ? $curso_nuevo : 'No especificada');
    } else {
        $partes_obs[] = "Curso/Área: " . ($curso_nuevo !== '' ? $curso_nuevo : 'No especificado');
    }
    $partes_obs[] = "Aula/Sección: " . ($aula_nueva !== '' ? $aula_nueva : 'No especificada');

    if (!empty($lista_nombres_eq)) {
        $partes_obs[] = "Equipos: " . implode(", ", $lista_nombres_eq);
    }

    $obs_final = implode(" • ", $partes_obs);
    if ($nota_nueva !== '') {
        $obs_final .= " - Nota: " . $nota_nueva;
    }

    $obs_sql = mysqli_real_escape_string($conexion, $obs_final);
    $imp_sql = mysqli_real_escape_string($conexion, $implementos_nuevos);

    mysqli_query($conexion, "UPDATE prestamo SET Turno = '$turno_nuevo', Implementos = '$imp_sql', Observaciones = '$obs_sql' WHERE ID_Prestamo = '$id_prestamo'");

    header("Location: ../reportes/panel.php?editado=1");
    exit();
}

// 4. Extraer valores actuales limpios para rellenar inputs
$obs_actual = preg_replace('/.ert\{\}/u', ' • ', $prestamo['Observaciones']);
$curso_val = '';
if (preg_match('/(?:Curso\/Área|Empresa\/Procedencia):\s*([^|•\-]+)/u', $obs_actual, $mc)) {
    $curso_val = trim($mc[1]);
}
$aula_val = '';
if (preg_match('/Aula\/Sección:\s*([^|•\-]+)/u', $obs_actual, $ma)) {
    $aula_val = trim($ma[1]);
}
$nota_val = '';
if (preg_match('/-\s*Nota:\s*(.+)$/u', $obs_actual, $mn)) {
    $nota_val = trim($mn[1]);
}

$imps_actuales = array_map('trim', explode(',', $prestamo['Implementos'] ?? ''));

$ids_in_sql = !empty($equipos_actuales_ids) ? implode(',', $equipos_actuales_ids) : '0';

// 5. Consultar Laptops de Prestación (disponibles + asignadas a este préstamo)
$q_laps_prest = mysqli_query($conexion, "SELECT ID_Recurso, Codigo FROM recurso_tecnologico 
                                         WHERE Tipo = 'Laptop' 
                                         AND (ID_Aula IS NULL OR ID_Aula = 0) 
                                         AND (Estado = 'Disponible' OR ID_Recurso IN ($ids_in_sql)) 
                                         ORDER BY CAST(Codigo AS UNSIGNED) ASC, Codigo ASC");

// 6. Consultar Laptops de Aulas que YA están asignadas a este préstamo + catálogo de aulas para cambio/apoyo
$laptops_aula_ya_asignadas = [];
$q_laps_aula_asignadas = mysqli_query($conexion, "SELECT r.ID_Recurso, r.Codigo, IFNULL(a.Numero_aula, 'Aula') AS Numero_aula 
                                                  FROM recurso_tecnologico r 
                                                  LEFT JOIN aula a ON r.ID_Aula = a.ID_Aula 
                                                  WHERE r.Tipo = 'Laptop' AND r.ID_Aula IS NOT NULL AND r.ID_Aula > 0 
                                                  AND r.ID_Recurso IN ($ids_in_sql)
                                                  ORDER BY CAST(r.Codigo AS UNSIGNED) ASC, r.Codigo ASC");
if ($q_laps_aula_asignadas) {
    while ($rla_asig = mysqli_fetch_assoc($q_laps_aula_asignadas)) {
        $laptops_aula_ya_asignadas[] = [
            'id' => intval($rla_asig['ID_Recurso']),
            'codigo' => $rla_asig['Codigo'],
            'aulaNombre' => $rla_asig['Numero_aula']
        ];
    }
}

$aulas_lista = [];
$laptops_por_aula = [];
$q_aulas = mysqli_query($conexion, "SELECT ID_Aula, Numero_aula FROM aula ORDER BY Numero_aula ASC");
if ($q_aulas) {
    while ($au = mysqli_fetch_assoc($q_aulas)) {
        $id_a = intval($au['ID_Aula']);
        $q_la = mysqli_query($conexion, "SELECT ID_Recurso, Codigo FROM recurso_tecnologico 
                                          WHERE Tipo = 'Laptop' AND ID_Aula = '$id_a' 
                                          AND (Estado = 'Disponible' OR ID_Recurso IN ($ids_in_sql))
                                          ORDER BY CAST(Codigo AS UNSIGNED) ASC, Codigo ASC");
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

$q_proy = mysqli_query($conexion, "SELECT ID_Recurso, Codigo FROM recurso_tecnologico WHERE Tipo = 'Proyector' AND (Estado = 'Disponible' OR ID_Recurso IN ($ids_in_sql)) ORDER BY CAST(Codigo AS UNSIGNED) ASC, Codigo ASC");
$q_cont = mysqli_query($conexion, "SELECT ID_Recurso, Codigo FROM recurso_tecnologico WHERE Tipo = 'Control' AND (Estado = 'Disponible' OR ID_Recurso IN ($ids_in_sql)) ORDER BY CAST(Codigo AS UNSIGNED) ASC, Codigo ASC");
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar Préstamo - AIP Fátima</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Poppins', sans-serif; }
        body { background-color: #f1f5f9; color: #334155; padding: 25px 15px; font-size: 15px; }
        .container { max-width: 900px; margin: 0 auto; background: white; padding: 30px; border-radius: 14px; box-shadow: 0 4px 20px rgba(0,0,0,0.05); }
        .header { display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #f1f5f9; padding-bottom: 15px; margin-bottom: 22px; flex-wrap: wrap; gap: 10px; }
        .header h2 { font-size: 20px; color: #1e293b; display: flex; align-items: center; gap: 8px; }
        .docente-sub { font-size: 13.5px; color: #64748b; margin-top: 3px; }
        .btn-volver { background: #64748b; color: white; padding: 9px 15px; border-radius: 8px; text-decoration: none; font-size: 13.5px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px; }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 16px; }
        .form-group label { display: block; font-size: 12.5px; font-weight: 700; color: #475569; text-transform: uppercase; margin-bottom: 6px; }
        .form-control { width: 100%; padding: 10px 13px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 14.5px; outline: none; background: white; }
        .form-control:focus { border-color: #3b82f6; }

        .box-sec { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 16px; margin-bottom: 18px; }
        .box-sec-title { font-size: 13px; font-weight: 700; color: #334155; text-transform: uppercase; margin-bottom: 12px; display: flex; align-items: center; gap: 6px; }
        .sub-cat { font-size: 13.5px; font-weight: 700; color: #4f46e5; margin: 12px 0 8px 0; display: flex; align-items: center; gap: 6px; }

        .chips-wrap { display: flex; flex-wrap: wrap; gap: 8px; }
        .chip-chk { display: inline-flex; align-items: center; gap: 6px; background: white; border: 1.5px solid #cbd5e1; padding: 6px 12px; border-radius: 7px; font-size: 13px; font-weight: 600; color: #334155; cursor: pointer; transition: 0.15s; user-select: none; }
        .chip-chk input { width: 15px; height: 15px; cursor: pointer; accent-color: #2563eb; }
        .chip-chk:has(input:checked) { background: #eef2ff; border-color: #4f46e5; color: #3730a3; }
        .chip-proy:has(input:checked) { background: #fef3c7; border-color: #f59e0b; color: #92400e; }
        .chip-cont:has(input:checked) { background: #cffafe; border-color: #06b6d4; color: #155e75; }
        .chip-imp:has(input:checked) { background: #f3e8ff; border-color: #8b5cf6; color: #6b21a8; }

        /* BLOQUE APOYO / CAMBIO DE LAPTOPS DE AULAS */
        .apoyo-aula-box { margin-top: 14px; padding: 14px; background: #f0fdf4; border: 1px solid #86efac; border-radius: 9px; }
        .apoyo-aula-header { display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 9px; }
        .apoyo-aula-title { font-size: 13px; font-weight: 700; color: #166534; display: flex; align-items: center; gap: 6px; }
        .chip-aula { border-color: #86efac; color: #166534; }
        .chip-aula input { accent-color: #16a34a; }
        .chip-aula:has(input:checked) { background: #dcfce7; border-color: #16a34a; color: #14532d; }

        .footer-btns { display: flex; gap: 12px; margin-top: 22px; }
        .btn-guardar { flex: 1; background: #2563eb; color: white; border: none; padding: 13px; border-radius: 9px; font-size: 15.5px; font-weight: 600; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px; }
        .btn-guardar:hover { background: #1d4ed8; }
        .btn-cancelar { background: #e2e8f0; color: #475569; padding: 13px 22px; border-radius: 9px; text-decoration: none; font-size: 15px; font-weight: 600; display: inline-flex; align-items: center; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <div>
                <h2><i class="fa-solid fa-pen-to-square" style="color: #2563eb;"></i> Editar Préstamo</h2>
                <div class="docente-sub"><i class="fa-solid fa-user-tie"></i> Solicitante: <strong><?php echo htmlspecialchars($prestamo['Nombres_apellidos']); ?></strong></div>
            </div>
            <a href="../reportes/panel.php" class="btn-volver"><i class="fa-solid fa-arrow-left"></i> Volver al Panel</a>
        </div>

        <form method="POST">
            <div class="grid-2">
                <div class="form-group">
                    <label>Curso / Área:</label>
                    <input type="text" name="curso" class="form-control" value="<?php echo htmlspecialchars($curso_val); ?>">
                </div>
                <div class="form-group">
                    <label>Aula:</label>
                    <input type="text" name="aula" class="form-control" value="<?php echo htmlspecialchars($aula_val); ?>">
                </div>
            </div>

            <div class="grid-2">
                <div class="form-group">
                    <label>Turno:</label>
                    <select name="turno" class="form-control">
                        <option value="Mañana" <?php echo ($prestamo['Turno'] === 'Mañana') ? 'selected' : ''; ?>>Mañana</option>
                        <option value="Tarde" <?php echo ($prestamo['Turno'] === 'Tarde') ? 'selected' : ''; ?>>Tarde</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Nota Adicional / Mensaje Turno:</label>
                    <input type="text" name="nota_turno" class="form-control" value="<?php echo htmlspecialchars($nota_val); ?>" placeholder="Ej: Cambió laptop por falla">
                </div>
            </div>

            <div class="box-sec">
                <div class="box-sec-title"><i class="fa-solid fa-plug" style="color: #8b5cf6;"></i> Implementos Adicionales:</div>
                <div class="chips-wrap">
                    <?php 
                    $lista_imps = ['Extensión grande', 'Extensión mediana', 'Parlante Amarillo', 'Adaptador', 'Cargador', 'Cable HDMI',];
                    foreach ($lista_imps as $imp):
                        $checked = in_array($imp, $imps_actuales) ? 'checked' : '';
                    ?>
                        <label class="chip-chk chip-imp">
                            <input type="checkbox" name="implementos[]" value="<?php echo $imp; ?>" <?php echo $checked; ?>>
                            <?php echo $imp; ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="box-sec">
                <div class="box-sec-title"><i class="fa-solid fa-laptop" style="color: #2563eb;"></i> Equipos Asignados (Haz clic para marcar o desmarcar):</div>

                <div class="sub-cat"><i class="fa-solid fa-laptop"></i> Laptops de Prestación:</div>
                <div class="chips-wrap">
                    <?php 
                    if ($q_laps_prest && mysqli_num_rows($q_laps_prest) > 0):
                        while ($lp = mysqli_fetch_assoc($q_laps_prest)):
                            $chk = in_array(intval($lp['ID_Recurso']), $equipos_actuales_ids) ? 'checked' : '';
                    ?>
                        <label class="chip-chk">
                            <input type="checkbox" name="equipos[]" value="<?php echo $lp['ID_Recurso']; ?>" <?php echo $chk; ?>>
                            <i class="fa-solid fa-laptop" style="color:#4f46e5;"></i> N° <?php echo htmlspecialchars($lp['Codigo']); ?>
                        </label>
                    <?php 
                        endwhile;
                    else:
                        echo '<small style="color:#94a3b8;">No hay laptops de prestación disponibles</small>';
                    endif;
                    ?>
                </div>

                <!-- LAPTOPS DE AULAS (ASIGNADAS ACTUALMENTE + CAMBIO/APOYO DESDE AULA) -->
                <?php if (!empty($aulas_lista) || !empty($laptops_aula_ya_asignadas)): ?>
                    <div class="apoyo-aula-box">
                        <div class="apoyo-aula-header">
                            <span class="apoyo-aula-title">
                                <i class="fa-solid fa-school"></i> Laptops de Aulas (Marcadas o para cambio por falla)
                            </span>
                            <span id="contador_apoyo_aula" style="font-size:12px; font-weight:700; color:#15803d;">0 de aula</span>
                        </div>

                        <?php if (!empty($aulas_lista)): ?>
                            <select id="select_aula_apoyo" class="form-control" style="margin-bottom: 10px; font-size: 13.5px;" onchange="cargarLaptopsDeAulaApoyo()">
                                <option value="">-- Elegir Aula para agregar o cambiar laptop --</option>
                                <?php foreach ($aulas_lista as $au_item): ?>
                                    <option value="<?php echo $au_item['id']; ?>">
                                        <?php echo htmlspecialchars($au_item['nombre']); ?> (<?php echo $au_item['disponibles']; ?> disponibles)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>

                        <div id="chips_aula_seleccionadas" class="chips-wrap" style="margin-bottom: 6px;"></div>
                        <div id="chips_aula_disponibles" class="chips-wrap"></div>
                    </div>
                <?php endif; ?>

                <div class="sub-cat" style="color:#d97706;"><i class="fa-solid fa-video"></i> Proyectores:</div>
                <div class="chips-wrap">
                    <?php 
                    if ($q_proy && mysqli_num_rows($q_proy) > 0):
                        while ($pr = mysqli_fetch_assoc($q_proy)):
                            $chk = in_array(intval($pr['ID_Recurso']), $equipos_actuales_ids) ? 'checked' : '';
                    ?>
                        <label class="chip-chk chip-proy">
                            <input type="checkbox" name="equipos[]" value="<?php echo $pr['ID_Recurso']; ?>" <?php echo $chk; ?>>
                            <i class="fa-solid fa-video" style="color:#f59e0b;"></i> N° <?php echo htmlspecialchars($pr['Codigo']); ?>
                        </label>
                    <?php 
                        endwhile;
                    else:
                        echo '<small style="color:#94a3b8;">No hay proyectores disponibles</small>';
                    endif;
                    ?>
                </div>

                <div class="sub-cat" style="color:#0891b2;"><i class="fa-solid fa-gamepad"></i> Controles TV:</div>
                <div class="chips-wrap">
                    <?php 
                    if ($q_cont && mysqli_num_rows($q_cont) > 0):
                        while ($ct = mysqli_fetch_assoc($q_cont)):
                            $chk = in_array(intval($ct['ID_Recurso']), $equipos_actuales_ids) ? 'checked' : '';
                    ?>
                        <label class="chip-chk chip-cont">
                            <input type="checkbox" name="equipos[]" value="<?php echo $ct['ID_Recurso']; ?>" <?php echo $chk; ?>>
                            <i class="fa-solid fa-gamepad" style="color:#06b6d4;"></i> N° <?php echo htmlspecialchars($ct['Codigo']); ?>
                        </label>
                    <?php 
                        endwhile;
                    else:
                        echo '<small style="color:#94a3b8;">No hay controles disponibles</small>';
                    endif;
                    ?>
                </div>
            </div>

            <div class="footer-btns">
                <button type="submit" class="btn-guardar"><i class="fa-solid fa-floppy-disk"></i> Guardar Cambios</button>
                <a href="../reportes/panel.php" class="btn-cancelar">Cancelar</a>
            </div>
        </form>
    </div>

    <script>
        const laptopsPorAula = <?php echo json_encode($laptops_por_aula); ?>;
        const laptopsAulaIniciales = <?php echo json_encode($laptops_aula_ya_asignadas); ?>;
        const seleccionadasDeAula = new Map();

        // Precargar las laptops de aula que ya tiene asignadas este préstamo
        laptopsAulaIniciales.forEach(item => {
            seleccionadasDeAula.set(String(item.id), {
                codigo: item.codigo,
                aulaNombre: item.aulaNombre
            });
        });

        function cargarLaptopsDeAulaApoyo() {
            const sel = document.getElementById('select_aula_apoyo');
            const contDisp = document.getElementById('chips_aula_disponibles');
            if (!sel || !contDisp) return;

            const idAula = sel.value;
            contDisp.innerHTML = '';
            if (!idAula || !laptopsPorAula[idAula]) return;

            const infoAula = laptopsPorAula[idAula];
            infoAula.laptops.forEach(lap => {
                if (seleccionadasDeAula.has(String(lap.id))) return;

                const lbl = document.createElement('label');
                lbl.className = 'chip-chk chip-aula';
                lbl.innerHTML = `
                    <input type="checkbox" onchange="toggleLaptopAula(${lap.id}, '${lap.codigo}', '${infoAula.nombre}', this.checked)">
                    <i class="fa-solid fa-laptop" style="color:#16a34a;"></i> N° ${lap.codigo} <small>(${infoAula.nombre})</small>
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
            const contador = document.getElementById('contador_apoyo_aula');
            if (!contSel) return;

            contSel.innerHTML = '';
            seleccionadasDeAula.forEach((info, idKey) => {
                const lbl = document.createElement('label');
                lbl.className = 'chip-chk chip-aula';
                lbl.innerHTML = `
                    <input type="checkbox" name="equipos[]" value="${idKey}" checked onchange="toggleLaptopAula(${idKey}, '${info.codigo}', '${info.aulaNombre}', this.checked)">
                    <i class="fa-solid fa-laptop" style="color:#16a34a;"></i> N° ${info.codigo} <strong>(${info.aulaNombre})</strong>
                `;
                contSel.appendChild(lbl);
            });
            if (contador) {
                contador.innerText = seleccionadasDeAula.size + ' de aula';
            }
        }

        // Renderizar al abrir la pantalla de edición
        renderizarSeleccionadasDeAula();
    </script>
</body>
</html>