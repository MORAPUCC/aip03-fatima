<?php
session_start();
include('../conexion.php');
$mensaje = "";
$error = "";
// Procesar el guardado o actualización de mantenimiento
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id_recurso'])) {
    $id_recurso = intval($_POST['id_recurso']);
    $antivirus  = mysqli_real_escape_string($conexion, trim($_POST['antivirus']));
    $windows    = mysqli_real_escape_string($conexion, trim($_POST['windows_actualizado']));
    $programas  = mysqli_real_escape_string($conexion, trim($_POST['programas_instalados']));
    $fecha      = mysqli_real_escape_string($conexion, trim($_POST['fecha_mantenimiento']));
    // Verificar si ya existe registro en la tabla laptop_detalle
    $check = mysqli_query($conexion, "SELECT ID_Laptop FROM laptop_detalle WHERE ID_Recurso = $id_recurso");
    if (mysqli_num_rows($check) > 0) {
        $sql = "UPDATE laptop_detalle SET 
                    antivirus = '$antivirus',
                    windows_actualizado = '$windows',
                    programas_instalados = '$programas',
                    fecha_mantenimiento = " . ($fecha ? "'$fecha'" : "NULL") . "
                WHERE ID_Recurso = $id_recurso";
    } else {
        $sql = "INSERT INTO laptop_detalle (ID_Recurso, antivirus, windows_actualizado, programas_instalados, fecha_mantenimiento)
                VALUES ($id_recurso, '$antivirus', '$windows', '$programas', " . ($fecha ? "'$fecha'" : "NULL") . ")";
    }
    if (mysqli_query($conexion, $sql)) {
        $mensaje = "Información técnica actualizada correctamente.";
    } else {
        $error = "Error al actualizar: " . mysqli_error($conexion);
    }
}
// 1. Obtener todas las aulas registradas dinámicamente (incluyendo futuras)
$aulas_lista = [];
$res_aulas = mysqli_query($conexion, "SELECT ID_Aula, Numero_aula FROM aula ORDER BY Numero_aula ASC");
if ($res_aulas) {
    while ($a = mysqli_fetch_assoc($res_aulas)) {
        $aulas_lista[intval($a['ID_Aula'])] = $a['Numero_aula'];
    }
}
// 2. Consultar Laptops uniendo con laptop_detalle y aula
$sql_laptops = "SELECT r.ID_Recurso, r.Codigo, r.Estado, r.ID_Aula,
                       a.Numero_aula,
                       l.es_predeterminado, l.profesor_predeterminado, l.accesorios,
                       l.antivirus, l.windows_actualizado, l.programas_instalados, l.fecha_mantenimiento
                FROM recurso_tecnologico r
                LEFT JOIN laptop_detalle l ON r.ID_Recurso = l.ID_Recurso
                LEFT JOIN aula a ON r.ID_Aula = a.ID_Aula
                WHERE LOWER(TRIM(r.Tipo)) = 'laptop'
                ORDER BY CAST(r.Codigo AS UNSIGNED) ASC, r.Codigo ASC";
$res_laptops = mysqli_query($conexion, $sql_laptops);
$laptops_todas = [];
$conteo_por_grupo = ['prestacion' => 0];
foreach ($aulas_lista as $id_a => $nom_a) {
    $conteo_por_grupo['aula_' . $id_a] = 0;
}
if ($res_laptops) {
    while ($lap = mysqli_fetch_assoc($res_laptops)) {
        $id_aula_lap = intval($lap['ID_Aula'] ?? 0);
        if ($id_aula_lap > 0 && isset($aulas_lista[$id_aula_lap])) {
            $lap['grupo_key'] = 'aula_' . $id_aula_lap;
            $lap['grupo_label'] = 'Aula ' . $aulas_lista[$id_aula_lap];
            $conteo_por_grupo['aula_' . $id_aula_lap]++;
        } else {
            $lap['grupo_key'] = 'prestacion';
            $lap['grupo_label'] = 'Laptops de Prestación';
            $conteo_por_grupo['prestacion']++;
        }
        $laptops_todas[] = $lap;
    }
}
$tab_activa = isset($_POST['tab_activa']) ? htmlspecialchars($_POST['tab_activa']) : 'todas';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mantenimiento de Laptops - AIP Fátima</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Poppins', sans-serif; }
        body { background-color: #f1f5f9; color: #334155; min-height: 100vh; padding: 25px 20px; }
        .container { max-width: 1280px; margin: 0 auto; background: white; padding: 25px; border-radius: 14px; box-shadow: 0 4px 20px rgba(0,0,0,0.05); }
        
        .header-actions { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; border-bottom: 2px solid #f1f5f9; padding-bottom: 15px; flex-wrap: wrap; gap: 12px; }
        .header-actions h2 { font-size: 20px; color: #1e293b; display: flex; align-items: center; gap: 10px; }
        .btn-panel { background-color: #3b82f6; color: white; padding: 8px 14px; border-radius: 6px; text-decoration: none; font-size: 13px; font-weight: 500; display: inline-flex; align-items: center; gap: 6px; }
        
        .alert { padding: 12px 15px; border-radius: 8px; font-size: 13px; margin-bottom: 18px; display: flex; align-items: center; gap: 8px; }
        .alert-success { background: #d1fae5; color: #065f46; }
        .alert-danger { background: #fee2e2; color: #991b1b; }

        /* Barra de filtros y pestañas */
        .toolbar { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px; margin-bottom: 20px; background: #f8fafc; padding: 12px 15px; border-radius: 10px; border: 1px solid #e2e8f0; }
        .tabs-container { display: flex; flex-wrap: wrap; gap: 8px; }
        .tab-btn { background: white; border: 1px solid #cbd5e1; color: #475569; padding: 7px 14px; border-radius: 8px; font-size: 13px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 7px; transition: 0.2s; }
        .tab-btn:hover { border-color: #8b5cf6; color: #7c3aed; }
        .tab-btn.active { background: #8b5cf6; border-color: #8b5cf6; color: white; }
        .tab-badge { background: rgba(0,0,0,0.08); padding: 2px 7px; border-radius: 10px; font-size: 11px; }
        .tab-btn.active .tab-badge { background: rgba(255,255,255,0.25); color: white; }

        .search-box { position: relative; min-width: 240px; }
        .search-box i { position: absolute; left: 11px; top: 50%; transform: translateY(-50%); color: #94a3b8; font-size: 13px; }
        .search-box input { width: 100%; padding: 8px 12px 8px 32px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 13px; outline: none; }
        .search-box input:focus { border-color: #8b5cf6; }

        /* Cuadrícula de 2 columnas para las tarjetas */
        .laptops-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(520px, 1fr)); gap: 18px; }
        .laptop-card { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 18px; transition: 0.2s; }
        .laptop-card:hover { border-color: #cbd5e1; box-shadow: 0 4px 12px rgba(0,0,0,0.04); }
        
        .laptop-header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 1px solid #e2e8f0; padding-bottom: 10px; margin-bottom: 14px; gap: 10px; flex-wrap: wrap; }
        .laptop-title { display: flex; align-items: center; gap: 8px; }
        .laptop-title h3 { font-size: 16px; color: #1e293b; }
        
        .badge-grupo { font-size: 11px; font-weight: 600; padding: 3px 9px; border-radius: 6px; }
        .badge-prestacion { background: #dbeafe; color: #1e40af; }
        .badge-aula { background: #ede9fe; color: #5b21b6; }

        .meta-info { font-size: 12px; color: #64748b; text-align: right; }
        .grid-3 { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; }
        .form-group label { display: block; font-size: 11px; font-weight: 600; margin-bottom: 4px; color: #475569; }
        .form-control { width: 100%; padding: 7px 9px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 12px; outline: none; background: white; }
        .form-control:focus { border-color: #8b5cf6; }
        
        .card-footer { display: flex; justify-content: space-between; align-items: center; margin-top: 12px; gap: 10px; }
        .btn-update { background-color: #8b5cf6; color: white; border: none; padding: 8px 14px; border-radius: 6px; font-size: 12px; cursor: pointer; font-weight: 600; display: inline-flex; align-items: center; gap: 6px; }
        .btn-update:hover { background-color: #7c3aed; }
        
        .estado-pill { font-size: 11px; font-weight: 600; padding: 3px 8px; border-radius: 6px; background: #dcfce7; color: #166534; }
        .estado-pill.prestado { background: #fef3c7; color: #92400e; }

        .empty-filter { display: none; text-align: center; color: #94a3b8; padding: 40px 20px; font-size: 14px; }

        @media (max-width: 600px) {
            .laptops-grid { grid-template-columns: 1fr; }
            .grid-3 { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>

    <div class="container">
        <div class="header-actions">
            <h2><i class="fa-solid fa-laptop-code" style="color: #8b5cf6;"></i> Mantenimiento y Control Técnico de Laptops</h2>
            <a href="listarequipos.php" class="btn-panel"><i class="fa-solid fa-arrow-left"></i> Volver al Lista</a>
        </div>

        <?php if (!empty($mensaje)): ?>
            <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> <?php echo $mensaje; ?></div>
        <?php endif; ?>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger"><i class="fa-solid fa-triangle-exclamation"></i> <?php echo $error; ?></div>
        <?php endif; ?>

        <?php if (!empty($laptops_todas)): ?>
            <!-- BARRA DE PESTAÑAS Y BUSCADOR -->
            <div class="toolbar">
                <div class="tabs-container" id="tabs_container">
                    <button type="button" class="tab-btn active" data-grupo="todas" onclick="seleccionarGrupo('todas', this)">
                        <i class="fa-solid fa-layer-group"></i> Todas
                        <span class="tab-badge"><?php echo count($laptops_todas); ?></span>
                    </button>

                    <button type="button" class="tab-btn" data-grupo="prestacion" onclick="seleccionarGrupo('prestacion', this)">
                        <i class="fa-solid fa-hand-holding-hand"></i> Laptops de Prestación
                        <span class="tab-badge"><?php echo $conteo_por_grupo['prestacion']; ?></span>
                    </button>

                    <?php foreach ($aulas_lista as $id_a => $nom_a): ?>
                        <?php $key_a = 'aula_' . $id_a; ?>
                        <button type="button" class="tab-btn" data-grupo="<?php echo $key_a; ?>" onclick="seleccionarGrupo('<?php echo $key_a; ?>', this)">
                            <i class="fa-solid fa-chalkboard-user"></i> Aula <?php echo htmlspecialchars($nom_a); ?>
                            <span class="tab-badge"><?php echo $conteo_por_grupo[$key_a]; ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>

                <div class="search-box">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="text" id="input_buscar" placeholder="Buscar por código..." onkeyup="filtrarLaptops()">
                </div>
            </div>

            <!-- CUADRÍCULA DE TARJETAS -->
            <div class="laptops-grid" id="laptops_grid">
                <?php foreach ($laptops_todas as $lap): ?>
                    <?php 
                        $es_aula = ($lap['grupo_key'] !== 'prestacion');
                        $estado_lower = strtolower(trim($lap['Estado']));
                    ?>
                    <div class="laptop-card" 
                         data-grupo="<?php echo $lap['grupo_key']; ?>" 
                         data-codigo="<?php echo strtolower(htmlspecialchars($lap['Codigo'])); ?>">
                        <form method="POST" action="">
                            <input type="hidden" name="id_recurso" value="<?php echo $lap['ID_Recurso']; ?>">
                            <input type="hidden" name="tab_activa" class="input-tab-activa" value="<?php echo $tab_activa; ?>">
                            <div class="laptop-header">
                                <div class="laptop-title">
                                    <h3><i class="fa-solid fa-laptop" style="color:#64748b;"></i> Laptop: <?php echo htmlspecialchars($lap['Codigo']); ?></h3>
                                    <span class="badge-grupo <?php echo $es_aula ? 'badge-aula' : 'badge-prestacion'; ?>">
                                        <?php echo htmlspecialchars($lap['grupo_label']); ?>
                                    </span>
                                </div>
                                <div class="meta-info">
                                    Predeterminada: <strong><?php echo ($lap['es_predeterminado'] === 'Si') ? htmlspecialchars($lap['profesor_predeterminado']) : 'No'; ?></strong><br>
                                    Accesorios: <strong><?php echo htmlspecialchars($lap['accesorios'] ?: 'No especificados'); ?></strong>
                                </div>
                            </div>
                            <div class="grid-3">
                                <div class="form-group">
                                    <label>Antivirus Instalado</label>
                                    <input type="text" name="antivirus" class="form-control" value="<?php echo htmlspecialchars($lap['antivirus'] ?: 'Windows Defender'); ?>">
                                </div>
                                <div class="form-group">
                                    <label>Windows Actualizado</label>
                                    <select name="windows_actualizado" class="form-control">
                                        <option value="Sí" <?php echo ($lap['windows_actualizado'] === 'Sí' || empty($lap['windows_actualizado'])) ? 'selected' : ''; ?>>Sí (Al día)</option>
                                        <option value="No" <?php echo ($lap['windows_actualizado'] === 'No') ? 'selected' : ''; ?>>No (Pendiente)</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label>Fecha Mantenimiento</label>
                                    <input type="date" name="fecha_mantenimiento" class="form-control" value="<?php echo $lap['fecha_mantenimiento']; ?>">
                                </div>
                            </div>
                            <div class="form-group" style="margin-top: 10px;">
                                <label>Programas Instalados / Observaciones Técnicas</label>
                                <input type="text" name="programas_instalados" class="form-control" placeholder="Ej: Office, Chrome, Acrobat Reader" value="<?php echo htmlspecialchars($lap['programas_instalados'] ?: ''); ?>">
                            </div>
                            <div class="card-footer">
                                <button type="submit" class="btn-update">
                                    <i class="fa-solid fa-floppy-disk"></i> Guardar Ficha Técnica
                                </button>
                                <span class="estado-pill <?php echo ($estado_lower === 'prestado') ? 'prestado' : ''; ?>">
                                    <?php echo htmlspecialchars($lap['Estado']); ?>
                                </span>
                            </div>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
            <div id="empty_filter_msg" class="empty-filter">
                No hay laptops registradas en esta sección o con ese código de búsqueda.
            </div>
        <?php else: ?>
            <p style="text-align: center; color: #94a3b8; padding: 40px;">No hay laptops registradas actualmente en el inventario.</p>
        <?php endif; ?>
    </div>
    <script>
        let grupoActual = "<?php echo $tab_activa; ?>";
        function seleccionarGrupo(grupo, btnElement) {
            grupoActual = grupo;
            document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
            if (btnElement) {
                btnElement.classList.add('active');
            }
            // Recordar pestaña activa en los formularios al guardar
            document.querySelectorAll('.input-tab-activa').forEach(inp => inp.value = grupo);
            filtrarLaptops();
        }
        function filtrarLaptops() {
            const texto = document.getElementById('input_buscar').value.toLowerCase().trim();
            const cards = document.querySelectorAll('.laptop-card');
            let visibles = 0;
            cards.forEach(card => {
                const grupoCard = card.getAttribute('data-grupo');
                const codigoCard = card.getAttribute('data-codigo');
                const coincideGrupo = (grupoActual === 'todas' || grupoCard === grupoActual);
                const coincideTexto = (texto === '' || codigoCard.includes(texto));
                if (coincideGrupo && coincideTexto) {
                    card.style.display = 'block';
                    visibles++;
                } else {
                    card.style.display = 'none';
                }
            });
            const emptyMsg = document.getElementById('empty_filter_msg');
            if (emptyMsg) {
                emptyMsg.style.display = (visibles === 0) ? 'block' : 'none';
            }
        }
        window.onload = function() {
            const btnInicial = document.querySelector(`.tab-btn[data-grupo="${grupoActual}"]`);
            if (btnInicial) {
                seleccionarGrupo(grupoActual, btnInicial);
            }
        };
    </script>
</body>
</html>
