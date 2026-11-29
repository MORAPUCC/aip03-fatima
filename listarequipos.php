<?php
session_start();
include('../conexion.php');
// 1. OBTENER TOTALES GENERALES PARA LAS TARJETAS (KPIs)
$sql_totales = "SELECT Tipo, COUNT(*) as total FROM recurso_tecnologico GROUP BY Tipo";
$res_totales = mysqli_query($conexion, $sql_totales);
$totales = [
    'Laptop' => 0,
    'Proyector' => 0,
    'Control' => 0
];
if ($res_totales) {
    while ($row = mysqli_fetch_assoc($res_totales)) {
        $totales[$row['Tipo']] = (int)$row['total'];
    }
}
// 2. FILTRO DE PESTAÑA SELECCIONADA
$filtro = isset($_GET['tipo']) ? $_GET['tipo'] : 'Todos';
// 3. CONSULTA PRINCIPAL DE RECURSOS
$sql = "SELECT r.*, l.es_predeterminado, l.profesor_predeterminado, l.accesorios 
        FROM recurso_tecnologico r 
        LEFT JOIN laptop_detalle l ON r.ID_Recurso = l.ID_Recurso ";
if ($filtro === 'Laptop') {
    $sql .= "WHERE r.Tipo = 'Laptop' ";
} elseif ($filtro === 'Proyector') {
    $sql .= "WHERE r.Tipo = 'Proyector' ";
} elseif ($filtro === 'Control') {
    $sql .= "WHERE r.Tipo = 'Control' ";
}
$sql .= "ORDER BY r.Area_referencia ASC, r.ID_Recurso DESC";
$resultado = mysqli_query($conexion, $sql);
// 4. AGRUPAR REGISTROS POR CURSO / UBICACIÓN
$equipos_agrupados = [];
if ($resultado && mysqli_num_rows($resultado) > 0) {
    while ($row = mysqli_fetch_assoc($resultado)) {
        $ubicacion = !empty($row['Area_referencia']) ? $row['Area_referencia'] : 'Sin Asignar / General';
        $equipos_agrupados[$ubicacion][] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventario de Recursos Tecnológicos - AIP Fátima</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Poppins', sans-serif; }
        body { background-color: #f1f5f9; color: #334155; min-height: 100vh; padding: 30px 20px; }
        .container { max-width: 1100px; margin: 0 auto; }
        
        /* Encabezado */
        .card-main { background: white; padding: 25px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); margin-bottom: 25px; }
        .header-actions { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 20px; }
        .header-actions h2 { font-size: 20px; color: #1e293b; display: flex; align-items: center; gap: 10px; }
        .btn-group { display: flex; gap: 10px; }
        
        .btn-primary { background-color: #4f46e5; color: white; padding: 9px 16px; border-radius: 8px; text-decoration: none; font-size: 13px; font-weight: 500; display: inline-flex; align-items: center; gap: 6px; }
        .btn-maint { background-color: #8b5cf6; color: white; padding: 9px 16px; border-radius: 8px; text-decoration: none; font-size: 13px; font-weight: 500; display: inline-flex; align-items: center; gap: 6px; }
        .btn-panel { background-color: #64748b; color: white; padding: 9px 16px; border-radius: 8px; text-decoration: none; font-size: 13px; font-weight: 500; display: inline-flex; align-items: center; gap: 6px; }
        .btn-primary:hover { background-color: #4338ca; }
        .btn-maint:hover { background-color: #7c3aed; }
        .btn-panel:hover { background-color: #475569; }

        /* Tarjetas Resumen de Totales (KPIs) */
        .kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 15px; margin-bottom: 20px; }
        .kpi-card { background: white; padding: 18px 20px; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.03); display: flex; align-items: center; justify-content: space-between; border-left: 5px solid #cbd5e1; }
        .kpi-card.laptop { border-left-color: #4f46e5; }
        .kpi-card.proyector { border-left-color: #f59e0b; }
        .kpi-card.control { border-left-color: #0284c7; }
        .kpi-info h4 { font-size: 12px; color: #64748b; text-transform: uppercase; font-weight: 600; }
        .kpi-info span { font-size: 26px; font-weight: 700; color: #0f172a; }
        .kpi-icon { font-size: 28px; opacity: 0.8; }

        /* Pestañas de filtrado */
        .tabs { display: flex; gap: 10px; border-bottom: 2px solid #e2e8f0; margin-bottom: 15px; }
        .tab-item { padding: 10px 18px; font-size: 14px; font-weight: 600; text-decoration: none; color: #64748b; border-bottom: 3px solid transparent; transition: all 0.2s; }
        .tab-item:hover { color: #4f46e5; }
        .tab-item.active { color: #4f46e5; border-bottom-color: #4f46e5; }

        /* Tablas Agrupadas por Curso */
        .group-card { background: white; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.04); margin-bottom: 25px; overflow: hidden; border: 1px solid #e2e8f0; }
        .group-header { background: #f8fafc; padding: 14px 20px; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; }
        .group-header h3 { font-size: 15px; color: #334155; font-weight: 600; display: flex; align-items: center; gap: 8px; }
        .badge-count { background: #e0e7ff; color: #3730a3; font-size: 12px; font-weight: 700; padding: 4px 10px; border-radius: 20px; }

        .table-responsive { width: 100%; overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; text-align: left; font-size: 13px; }
        th { background-color: #ffffff; color: #64748b; padding: 12px 15px; font-weight: 600; border-bottom: 2px solid #f1f5f9; }
        td { padding: 12px 15px; border-bottom: 1px solid #f1f5f9; color: #334155; vertical-align: middle; }

        .badge-tipo { padding: 4px 10px; border-radius: 12px; font-weight: 600; font-size: 11px; display: inline-block; }
        .badge-laptop { background: #e0e7ff; color: #3730a3; }
        .badge-proyector { background: #fef3c7; color: #92400e; }
        .badge-control { background: #e0f2fe; color: #075985; }

        .badge-estado { padding: 4px 10px; border-radius: 12px; font-weight: 600; font-size: 11px; }
        .estado-disponible { background: #dcfce7; color: #166534; }
        .estado-mantenimiento { background: #fee2e2; color: #991b1b; }
        .estado-prestado { background: #fef3c7; color: #92400e; }

        .btn-action { display: inline-flex; align-items: center; justify-content: center; width: 32px; height: 32px; border-radius: 6px; text-decoration: none; font-size: 13px; color: white; margin-right: 4px; }
        .btn-edit { background-color: #f59e0b; }
        .btn-delete { background-color: #ef4444; }
        .empty-box { background: white; padding: 40px; text-align: center; border-radius: 12px; color: #94a3b8; }
        .phrase-container {
            text-align: center;
            font-style: italic;
            font-size: 13px;
            color: #38bdf8;
            font-weight: 500;
            background: rgba(255, 255, 255, 0.05);
            padding: 5px 15px;
            border-radius: 20px;
            border: 1px solid rgba(56, 189, 248, 0.2);
        }
    </style>
</head>
<body>
    <div class="container">      
        <!-- TARJETAS CON TOTALES SUMADOS (KPIs,arriba se puede poner los logos al final vemos) -->
        <div class="kpi-grid">
            <div class="kpi-card laptop">
                <div class="kpi-info">
                    <h4>Total Laptops</h4>
                    <span><?php echo $totales['Laptop']; ?></span>
                </div>
                <div class="kpi-icon" style="color: #4f46e5;"><i class="fa-solid fa-laptop"></i></div>
            </div>
            <div class="kpi-card proyector">
                <div class="kpi-info">
                    <h4>Total Proyectores</h4>
                    <span><?php echo $totales['Proyector']; ?></span>
                </div>
                <div class="kpi-icon" style="color: #f59e0b;"><i class="fa-solid fa-video"></i></div>
            </div>

            <div class="kpi-card control">
                <div class="kpi-info">
                    <h4>Total Controles TV/Proyector</h4>
                    <span><?php echo $totales['Control']; ?></span>
                </div>
                <div class="kpi-icon" style="color: #0284c7;"><i class="fa-solid fa-gamepad"></i></div>
            </div>
        </div>

        <!-- TARJETA PRINCIPAL CON PESTAÑAS Y ACCIONES -->
        <div class="card-main">
            <div class="header-actions">
                <h2><i class="fa-solid fa-boxes-stacked" style="color: #4f46e5;"></i> Inventario de Recursos Tecnológicos</h2>
                <div class="btn-group">
                    <a href="agregarequipos.php" class="btn-primary"><i class="fa-solid fa-plus"></i> Agregar Recurso</a>  
                    <?php if ($filtro === 'Laptop'): ?>
                        <a href="mantenimiento_laptops.php" class="btn-maint"><i class="fa-solid fa-laptop-medical"></i> Mantenimiento Laptops</a>
                    <?php endif; ?>

                    <a href="../reportes/panel.php" class="btn-panel"><i class="fa-solid fa-house"></i> Panel</a>
                </div>
            </div>

            <!-- PESTAÑAS DE NAVEGACIÓN Y FILTRADO -->
            <div class="tabs">
                <a href="listarequipos.php?tipo=Todos" class="tab-item <?php echo ($filtro === 'Todos') ? 'active' : ''; ?>">
                    <i class="fa-solid fa-layer-group"></i> Todos
                </a>
                <a href="listarequipos.php?tipo=Laptop" class="tab-item <?php echo ($filtro === 'Laptop') ? 'active' : ''; ?>">
                    <i class="fa-solid fa-laptop"></i> Laptops
                </a>
                <a href="listarequipos.php?tipo=Proyector" class="tab-item <?php echo ($filtro === 'Proyector') ? 'active' : ''; ?>">
                    <i class="fa-solid fa-video"></i> Proyectores
                </a>
                <a href="listarequipos.php?tipo=Control" class="tab-item <?php echo ($filtro === 'Control') ? 'active' : ''; ?>">
                    <i class="fa-solid fa-gamepad"></i> Controles TV/Proyector
                </a>
            </div>
        </div>
        <!-- LISTADO AGRUPADO EN TABLAS INDIVIDUALES POR CURSO / UBICACIÓN -->
        <?php if (!empty($equipos_agrupados)): ?>
            <?php foreach ($equipos_agrupados as $curso_nombre => $equipos): ?>
                <div class="group-card">
                    <div class="group-header">
                        <h3><i class="fa-solid fa-chalkboard-user" style="color: #4f46e5;"></i> Curso / Ubicación: <strong><?php echo htmlspecialchars($curso_nombre); ?></strong></h3>
                        <span class="badge-count"><?php echo count($equipos); ?> equipo(s)</span>
                    </div>
                    <div class="table-responsive">
                        <table>
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Código</th>
                                    <th>Tipo</th>
                                    <th>Detalles / Asignación</th>
                                    <th>Estado</th>
                                    <th style="text-align: center;">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($equipos as $row): ?>
                                    <tr>
                                        <td><strong>#<?php echo $row['ID_Recurso']; ?></strong></td>
                                        <td><strong><?php echo htmlspecialchars($row['Codigo']); ?></strong></td>
                                        <td>
                                            <?php 
                                            $tipoClass = 'badge-laptop';
                                            if ($row['Tipo'] === 'Proyector') $tipoClass = 'badge-proyector';
                                            if ($row['Tipo'] === 'Control') $tipoClass = 'badge-control';
                                            ?>
                                            <span class="badge-tipo <?php echo $tipoClass; ?>"><?php echo htmlspecialchars($row['Tipo']); ?></span>
                                        </td>
                                        <td>
                                            <?php if ($row['Tipo'] === 'Laptop'): ?>
                                                <?php if ($row['es_predeterminado'] === 'Si'): ?>
                                                    <i class="fa-solid fa-user-check" style="color: #4f46e5;"></i> <?php echo htmlspecialchars($row['profesor_predeterminado']); ?>
                                                <?php else: ?>
                                                    <span style="color: #64748b;">Uso común</span>
                                                <?php endif; ?>
                                                <?php if (!empty($row['accesorios'])): ?>
                                                    <br><small style="color: #94a3b8;"><i class="fa-solid fa-plug"></i> <?php echo htmlspecialchars($row['accesorios']); ?></small>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <?php echo htmlspecialchars($row['Caracteristicas']); ?>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php 
                                            $estClass = 'estado-disponible';
                                            if ($row['Estado'] === 'Mantenimiento') $estClass = 'estado-mantenimiento';
                                            if ($row['Estado'] === 'Prestado') $estClass = 'estado-prestado';
                                            ?>
                                            <span class="badge-estado <?php echo $estClass; ?>"><?php echo htmlspecialchars($row['Estado']); ?></span>
                                        </td>
                                        <td style="text-align: center;">
                                            <a href="editarequipos.php?id=<?php echo $row['ID_Recurso']; ?>" class="btn-action btn-edit" title="Editar"><i class="fa-solid fa-pen"></i></a>
                                            <a href="eliminarequipos.php?id=<?php echo $row['ID_Recurso']; ?>" class="btn-action btn-delete" title="Eliminar" onclick="abrirModalEliminar(this.href); return false;"><i class="fa-solid fa-trash"></i></a>                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="empty-box">
                <i class="fa-solid fa-folder-open" style="font-size: 40px; margin-bottom: 10px; opacity: 0.5;"></i>
                <p>No se encontraron recursos registrados en esta sección.</p>
            </div>
        <?php endif; ?>
    </div>
<!-- Panel chiquito de confirmación por defecto con estilos incluidos xq si-->
<div id="modalEliminar" style="display:none; position:fixed; inset:0; background:rgba(15,23,42,0.5); z-index:9999; align-items:center; justify-content:center;">
    <div style="background:#ffffff; border-radius:12px; width:280px; padding:18px 20px; text-align:center; box-shadow:0 10px 25px rgba(0,0,0,0.2);">
        <p style="font-size:14px; font-weight:600; color:#1e293b; margin:0 0 14px;">¿Eliminar este equipo?</p>
        <div style="display:flex; gap:8px;">
            <button type="button" onclick="cerrarModalEliminar()" style="flex:1; padding:8px; border:1px solid #cbd5e1; background:#f8fafc; color:#475569; border-radius:8px; font-size:13px; font-weight:600; cursor:pointer;">No</button>
            <a id="btnConfirmarEliminar" href="#" style="flex:1; padding:8px; background:#ef4444; color:#ffffff; border-radius:8px; font-size:13px; font-weight:600; text-decoration:none;">Sí, eliminar</a>
        </div>
    </div>
</div>
<script>
function abrirModalEliminar(url) {
    document.getElementById('btnConfirmarEliminar').href = url;
    document.getElementById('modalEliminar').style.display = 'flex';
}
function cerrarModalEliminar() {
    document.getElementById('modalEliminar').style.display = 'none';
}
</script>
</body>
</html>