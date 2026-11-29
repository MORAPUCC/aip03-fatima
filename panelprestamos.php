<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
include('../conexion.php');
date_default_timezone_set('America/Lima');

// 1. PROCESAR DEVOLUCIÓN
if (isset($_GET['devolver'])) {
    $id_p = intval($_GET['devolver']);
    $obs_devolucion = " | Devuelto el: " . date('d/m/Y H:i');
    mysqli_query($conexion, "UPDATE prestamo SET Estado = 'Devuelto', Observaciones = CONCAT(Observaciones, '$obs_devolucion') WHERE ID_Prestamo = '$id_p'");
    $res_det = mysqli_query($conexion, "SELECT ID_Recurso FROM detalle_prestamo WHERE ID_Prestamo = '$id_p'");
    while ($row = mysqli_fetch_assoc($res_det)) {
        $id_rec = $row['ID_Recurso'];
        mysqli_query($conexion, "UPDATE recurso_tecnologico SET Estado = 'Disponible' WHERE ID_Recurso = '$id_rec'");
    }
    header("Location: panel.php?msj=devuelto");
    exit();
}

// 2. PROCESAR APARTADO
if (isset($_GET['apartar'])) {
    $id_p = intval($_GET['apartar']);
    mysqli_query($conexion, "UPDATE prestamo SET Estado = 'Apartado' WHERE ID_Prestamo = '$id_p'");
    header("Location: panel.php?msj=apartado");
    exit();
}

// 3. PROCESAR ELIMINACIÓN (LIBERANDO RECURSOS)
if (isset($_GET['eliminar'])) {
    $id_del = intval($_GET['eliminar']);
    // Liberar recursos asociados
    $res_det = mysqli_query($conexion, "SELECT ID_Recurso FROM detalle_prestamo WHERE ID_Prestamo = '$id_del'");
    if ($res_det) {
        while ($row = mysqli_fetch_assoc($res_det)) {
            $id_r = $row['ID_Recurso'];
            mysqli_query($conexion, "UPDATE recurso_tecnologico SET Estado = 'Disponible' WHERE ID_Recurso = '$id_r'");
        }
    }
    // Eliminar el detalle y el registro principal
    mysqli_query($conexion, "DELETE FROM detalle_prestamo WHERE ID_Prestamo = '$id_del'");
    mysqli_query($conexion, "DELETE FROM prestamo WHERE ID_Prestamo = '$id_del'");
    
    header("Location: panelprestamos.php?msj=eliminado");
    exit();
}

// CONSULTAS DIVIDIDAS (ACTIVOS VS HISTORIAL DEVUELTO)
$sql_pendientes = "SELECT p.*, d.Nombres_apellidos AS Docente 
                   FROM prestamo p 
                   LEFT JOIN docentes d ON p.ID_Docente = d.ID_Docente 
                   WHERE p.Estado = 'Pendiente' OR p.Estado = 'Apartado'
                   ORDER BY p.ID_Prestamo DESC";
$res_pendientes = mysqli_query($conexion, $sql_pendientes);

$sql_devueltos = "SELECT p.*, d.Nombres_apellidos AS Docente 
                  FROM prestamo p 
                  LEFT JOIN docentes d ON p.ID_Docente = d.ID_Docente 
                  WHERE p.Estado = 'Devuelto'
                  ORDER BY p.ID_Prestamo DESC LIMIT 25";
$res_devueltos = mysqli_query($conexion, $sql_devueltos);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Listado General de Préstamos - AIP Fátima</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Poppins', sans-serif; }
        body { background-color: #f1f5f9; color: #334155; padding: 25px 20px; min-height: 100vh; font-size: 15px; }
        .container { max-width: 1250px; margin: 0 auto; background: white; padding: 30px; border-radius: 14px; box-shadow: 0 4px 20px rgba(0,0,0,0.05); }
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; border-bottom: 2px solid #f1f5f9; padding-bottom: 15px; flex-wrap: wrap; gap: 10px; }
        .header h2 { font-size: 20px; color: #1e293b; display: flex; align-items: center; gap: 10px; }
        .acciones { display: flex; gap: 10px; align-items: center; }
        .btn { padding: 8px 14px; border-radius: 6px; text-decoration: none; font-size: 13px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px; transition: 0.2s; }
        .btn-nuevo { background: #10b981; color: white; }
        .btn-nuevo:hover { background: #059669; }
        .btn-home { background: #6366f1; color: white; }
        .btn-home:hover { background: #4f46e5; }
        
        .alert-msg { padding: 12px 16px; border-radius: 8px; font-size: 13px; font-weight: 500; margin-bottom: 20px; display: flex; align-items: center; gap: 8px; }
        .alert-success { background: #d1fae5; color: #065f46; border: 1px solid #a7f3d0; }
        .alert-warning { background: #fef3c7; color: #92400e; border: 1px solid #fde68a; }

        .seccion-titulo { font-size: 17px; font-weight: 600; color: #1e293b; margin: 25px 0 12px 0; display: flex; align-items: center; gap: 8px; }
        .table-responsive { width: 100%; overflow-x: auto; margin-bottom: 20px; }
        table { width: 100%; border-collapse: collapse; font-size: 14px; min-width: 950px; }
        th, td { padding: 12px 14px; text-align: left; border-bottom: 1px solid #e2e8f0; vertical-align: middle; }
        th { background: #f8fafc; font-weight: 600; color: #475569; }
        .badge { padding: 4px 10px; border-radius: 6px; font-size: 11px; font-weight: 700; display: inline-block; text-transform: uppercase; }
        .badge-pendiente { background: #fef3c7; color: #d97706; }
        .badge-devuelto { background: #d1fae5; color: #059669; }
        .badge-apartado { background: #ffedd5; color: #c2410c; }
        
        .btn-dev { background: #10b981; color: white; font-size: 12px; padding: 6px 12px; border-radius: 6px; border: none; cursor: pointer; display: inline-flex; align-items: center; gap: 4px; font-weight: 600; }
        .btn-dev:hover { background: #059669; }
        .btn-apartado { background: #f59e0b; color: white; font-size: 12px; padding: 6px 12px; border-radius: 6px; border: none; cursor: pointer; display: inline-flex; align-items: center; gap: 4px; font-weight: 600; }
        .btn-apartado:hover { background: #d97706; }
        .btn-eliminar { background: #ef4444; color: white; font-size: 12px; padding: 6px 12px; border-radius: 6px; border: none; cursor: pointer; display: inline-flex; align-items: center; gap: 4px; font-weight: 600; }
        .btn-eliminar:hover { background: #dc2626; }
        
        .recursos-tag { background: #e0e7ff; color: #3730a3; padding: 3px 8px; border-radius: 5px; font-size: 12px; font-weight: 500; display: inline-block; margin: 2px 0; }
        .empty-box { background: #f8fafc; text-align: center; padding: 20px; color: #94a3b8; font-size: 14px; border-radius: 8px; }

        /* MODAL PERSONALIZADO (Reemplaza "localhost dice") */
        .modal-overlay { display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.6); backdrop-filter: blur(2px); z-index: 9999; align-items: center; justify-content: center; padding: 20px; }
        .modal-card { background: white; width: 100%; max-width: 400px; border-radius: 14px; padding: 26px 24px; text-align: center; box-shadow: 0 20px 35px rgba(0,0,0,0.2); animation: popIn 0.18s ease-out; }
        @keyframes popIn { from { transform: scale(0.92); opacity: 0; } to { transform: scale(1); opacity: 1; } }
        .modal-icon { width: 54px; height: 54px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 14px auto; font-size: 22px; }
        .modal-icon.danger { background: #fee2e2; color: #ef4444; }
        .modal-icon.success { background: #d1fae5; color: #10b981; }
        .modal-icon.warning { background: #fef3c7; color: #f59e0b; }
        .modal-card h3 { font-size: 18px; color: #1e293b; margin-bottom: 8px; }
        .modal-card p { font-size: 13.5px; color: #64748b; line-height: 1.5; margin-bottom: 22px; }
        .modal-btns { display: flex; gap: 10px; justify-content: center; }
        .btn-modal-cancel { background: #e2e8f0; color: #475569; border: none; padding: 9px 18px; border-radius: 8px; font-size: 13px; font-weight: 600; cursor: pointer; }
        .btn-modal-cancel:hover { background: #cbd5e1; }
        .btn-modal-confirm { color: white; border: none; padding: 9px 18px; border-radius: 8px; font-size: 13px; font-weight: 600; text-decoration: none; display: inline-flex; align-items: center; justify-content: center; cursor: pointer; }
        .btn-modal-confirm.danger { background: #ef4444; }
        .btn-modal-confirm.danger:hover { background: #dc2626; }
        .btn-modal-confirm.success { background: #10b981; }
        .btn-modal-confirm.success:hover { background: #059669; }
        .btn-modal-confirm.warning { background: #f59e0b; }
        .btn-modal-confirm.warning:hover { background: #d97706; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h2><i class="fa-solid fa-list-check" style="color: #4f46e5;"></i> Listado General de Préstamos</h2>
            <div class="acciones">
                <a href="regristrarprestamos.php" class="btn btn-nuevo"><i class="fa-solid fa-plus"></i> Nuevo Préstamo</a>
                <a href="../reportes/panel.php" class="btn btn-home"><i class="fa-solid fa-house"></i> Panel Principal</a>
            </div>
        </div>

        <?php if (isset($_GET['msj'])): ?>
            <?php if ($_GET['msj'] === 'devuelto'): ?>
                <div class="alert-msg alert-success"><i class="fa-solid fa-circle-check"></i> Devolución registrada correctamente. Los equipos vuelven a estar disponibles.</div>
            <?php elseif ($_GET['msj'] === 'apartado'): ?>
                <div class="alert-msg alert-warning"><i class="fa-solid fa-bookmark"></i> El préstamo ha sido marcado como apartado.</div>
            <?php elseif ($_GET['msj'] === 'eliminado'): ?>
                <div class="alert-msg alert-success"><i class="fa-solid fa-trash-can"></i> Registro eliminado correctamente del sistema.</div>
            <?php endif; ?>
        <?php endif; ?>

        <!-- SECCIÓN 1: ACTIVOS / NO DEVUELTOS -->
        <div class="seccion-titulo" style="color: #d97706;"><i class="fa-solid fa-clock-rotate-left"></i> Préstamos Activos (No Devueltos / Apartados)</div>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th># ID</th>
                        <th>Docente / Solicitante</th>
                        <th>Detalles / Observaciones</th>
                        <th>Implementos</th>
                        <th>Fecha / Hora</th>
                        <th>Estado</th>
                        <th style="text-align: center;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (mysqli_num_rows($res_pendientes) > 0): ?>
                        <?php while($p = mysqli_fetch_assoc($res_pendientes)): 
                            $id_p = $p['ID_Prestamo'];
                            $res_det = mysqli_query($conexion, "SELECT r.Codigo, r.Tipo FROM detalle_prestamo dp INNER JOIN recurso_tecnologico r ON dp.ID_Recurso = r.ID_Recurso WHERE dp.ID_Prestamo = '$id_p'");
                        ?>
                            <tr>
                                <td><b>#<?php echo $id_p; ?></b></td>
                                <td>
                                    <b>
                                        <?php 
                                        if (!empty($p['Docente'])) {
                                            echo htmlspecialchars($p['Docente']);
                                        } else {
                                            echo '<span style="color: #6366f1;"><i class="fa-solid fa-user-gear"></i> TERCERO / VISITANTE</span>';
                                        }
                                        ?>
                                    </b>
                                </td>
                                <td>
                                    <?php echo htmlspecialchars($p['Observaciones']); ?><br>
                                    <?php while($rec = mysqli_fetch_assoc($res_det)): ?>
                                        <span class="recursos-tag">
                                            <i class="fa-solid fa-laptop"></i> <?php echo htmlspecialchars($rec['Tipo'] . ' N° ' . $rec['Codigo']); ?>
                                        </span>
                                    <?php endwhile; ?>
                                </td>
                                <td><small><?php echo htmlspecialchars($p['Implementos']); ?></small></td>
                                <td>
                                    <div style="font-weight: 500;"><?php echo $p['Fecha']; ?></div>
                                    <div style="font-size: 12px; color: #64748b;"><?php echo $p['Hora'] . ' (' . $p['Turno'] . ')'; ?></div>
                                </td>
                                <td>
                                    <span class="badge badge-<?php echo strtolower($p['Estado']); ?>">
                                        <?php echo $p['Estado']; ?>
                                    </span>
                                </td>
                                <td style="text-align: center; white-space: nowrap;">
                                    <button type="button" class="btn-dev" onclick="abrirModalAccion('panel.php?devolver=<?php echo $id_p; ?>', 'Confirmar Devolución', '¿Confirmar la devolución de los equipos del préstamo #<?php echo $id_p; ?>?', 'success', 'Sí, Devuelto')">
                                        <i class="fa-solid fa-check"></i> Devuelto
                                    </button>
                                    <?php if ($p['Estado'] !== 'Apartado'): ?>
                                        <button type="button" class="btn-apartado" onclick="abrirModalAccion('panel.php?apartar=<?php echo $id_p; ?>', 'Apartar Préstamo', '¿Dejar este equipo en estado Apartado?', 'warning', 'Sí, Apartar')">
                                            <i class="fa-solid fa-bookmark"></i> Apartar
                                        </button>
                                    <?php endif; ?>
                                    <button type="button" class="btn-eliminar" onclick="abrirModalAccion('panelprestamos.php?eliminar=<?php echo $id_p; ?>', 'Eliminar Préstamo', '¿Está seguro de eliminar el préstamo #<?php echo $id_p; ?>? Los equipos asignados volverán a estar disponibles.', 'danger', 'Sí, Eliminar')">
                                        <i class="fa-solid fa-trash"></i> Eliminar
                                    </button>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="7"><div class="empty-box">No hay préstamos pendientes ni equipos apartados en este momento.</div></td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- SECCIÓN 2: HISTORIAL DE DEVUELTOS -->
        <div class="seccion-titulo" style="color: #059669; margin-top: 35px;"><i class="fa-solid fa-circle-check"></i> Historial de Equipos Devueltos (Recientes)</div>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th># ID</th>
                        <th>Docente / Solicitante</th>
                        <th>Detalles y Registro de Devolución</th>
                        <th>Implementos</th>
                        <th>Fecha / Hora</th>
                        <th>Estado</th>
                        <th style="text-align: center;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (mysqli_num_rows($res_devueltos) > 0): ?>
                        <?php while($dev = mysqli_fetch_assoc($res_devueltos)): 
                            $id_d = $dev['ID_Prestamo'];
                            $res_det_d = mysqli_query($conexion, "SELECT r.Codigo, r.Tipo FROM detalle_prestamo dp INNER JOIN recurso_tecnologico r ON dp.ID_Recurso = r.ID_Recurso WHERE dp.ID_Prestamo = '$id_d'");
                        ?>
                            <tr>
                                <td><b>#<?php echo $id_d; ?></b></td>
                                <td>
                                    <?php 
                                    if (!empty($dev['Docente'])) {
                                        echo htmlspecialchars($dev['Docente']);
                                    } else {
                                        echo '<span style="color: #6366f1;"><i class="fa-solid fa-user-gear"></i> TERCERO / VISITANTE</span>';
                                    }
                                    ?>
                                </td>
                                <td>
                                    <?php echo htmlspecialchars($dev['Observaciones']); ?><br>
                                    <?php while($rec_d = mysqli_fetch_assoc($res_det_d)): ?>
                                        <span class="recursos-tag" style="background: #d1fae5; color: #065f46;">
                                            <i class="fa-solid fa-laptop"></i> <?php echo htmlspecialchars($rec_d['Tipo'] . ' N° ' . $rec_d['Codigo']); ?>
                                        </span>
                                    <?php endwhile; ?>
                                </td>
                                <td><small><?php echo htmlspecialchars($dev['Implementos']); ?></small></td>
                                <td>
                                    <div style="font-weight: 500;"><?php echo $dev['Fecha']; ?></div>
                                    <div style="font-size: 12px; color: #64748b;"><?php echo $dev['Hora'] . ' (' . $dev['Turno'] . ')'; ?></div>
                                </td>
                                <td>
                                    <span class="badge badge-devuelto">Devuelto</span>
                                </td>
                                <td style="text-align: center; white-space: nowrap;">
                                    <button type="button" class="btn-eliminar" onclick="abrirModalAccion('panelprestamos.php?eliminar=<?php echo $id_d; ?>', 'Eliminar del Historial', '¿Deseas eliminar el registro #<?php echo $id_d; ?> del historial?', 'danger', 'Sí, Eliminar')">
                                        <i class="fa-solid fa-trash"></i> Eliminar
                                    </button>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="7"><div class="empty-box">No se registran devoluciones recientes en el historial.</div></td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- MODAL DE CONFIRMACIÓN PERSONALIZADO -->
    <div id="modal_confirmacion" class="modal-overlay" onclick="if(event.target === this) cerrarModalAccion()">
        <div class="modal-card">
            <div id="modal_icono_box" class="modal-icon danger">
                <i id="modal_icono" class="fa-solid fa-trash-can"></i>
            </div>
            <h3 id="modal_titulo">Confirmar Acción</h3>
            <p id="modal_mensaje">¿Estás seguro de continuar?</p>
            <div class="modal-btns">
                <button type="button" class="btn-modal-cancel" onclick="cerrarModalAccion()">Cancelar</button>
                <a id="modal_btn_confirmar" href="#" class="btn-modal-confirm danger">Sí, Continuar</a>
            </div>
        </div>
    </div>

    <script>
        function abrirModalAccion(urlDestino, titulo, mensaje, tipo, textoBoton) {
            document.getElementById('modal_titulo').innerText = titulo;
            document.getElementById('modal_mensaje').innerText = mensaje;
            
            const btnConfirmar = document.getElementById('modal_btn_confirmar');
            btnConfirmar.href = urlDestino;
            btnConfirmar.innerText = textoBoton;
            btnConfirmar.className = 'btn-modal-confirm ' + tipo;

            const iconBox = document.getElementById('modal_icono_box');
            const icon = document.getElementById('modal_icono');
            iconBox.className = 'modal-icon ' + tipo;

            if (tipo === 'success') {
                icon.className = 'fa-solid fa-circle-check';
            } else if (tipo === 'warning') {
                icon.className = 'fa-solid fa-bookmark';
            } else {
                icon.className = 'fa-solid fa-trash-can';
            }

            document.getElementById('modal_confirmacion').style.display = 'flex';
        }

        function cerrarModalAccion() {
            document.getElementById('modal_confirmacion').style.display = 'none';
        }
    </script>
</body>
</html>