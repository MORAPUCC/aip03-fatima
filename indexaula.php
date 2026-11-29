<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
include('../conexion.php');
$mensaje = "";
$error = "";
// ==========================================
// 1. ELIMINAR AULA
// ==========================================
if (isset($_POST['confirmar_eliminar'])) {
    $id_eliminar = intval($_POST['id_eliminar']);

    // 1. Limpiar historial de préstamos de las laptops pertenecientes a esa aula
    mysqli_query($conexion, "DELETE FROM detalle_prestamo WHERE ID_Recurso IN (SELECT ID_Recurso FROM recurso_tecnologico WHERE ID_Aula = $id_eliminar)");

    // 2. Limpiar detalles técnicos de las laptops pertenecientes a esa aula
    mysqli_query($conexion, "DELETE FROM laptop_detalle WHERE ID_Recurso IN (SELECT ID_Recurso FROM recurso_tecnologico WHERE ID_Aula = $id_eliminar)");

    // 3. Eliminar de raíz las laptops/carpetas vinculadas a esa aula (para que no queden en Sin Asignar)
    mysqli_query($conexion, "DELETE FROM recurso_tecnologico WHERE ID_Aula = $id_eliminar");

    // 4. Eliminar las reservas históricas del aula (desbloquea el error de llave foránea)
    mysqli_query($conexion, "DELETE FROM reserva_aula WHERE ID_Aula = $id_eliminar");

    // 5. Finalmente eliminar el aula
    if (mysqli_query($conexion, "DELETE FROM aula WHERE ID_Aula = $id_eliminar")) {
        $mensaje = "Aula y sus carpetas eliminadas correctamente.";
    } else {
        $error = "Error al eliminar el aula: " . mysqli_error($conexion);
    }
}
// ==========================================
// 2. CREAR O EDITAR AULA (POST)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_registro_aula'])) {
    $id_aula_edit  = isset($_POST['id_aula_edit']) ? intval($_POST['id_aula_edit']) : 0;
    $numero_aula   = trim($_POST['nombre_aula']);
    $capacidad     = intval($_POST['capacidad']);
    $laptops_input = isset($_POST['laptop_codigo']) ? $_POST['laptop_codigo'] : [];

    if (!empty($numero_aula) && $capacidad > 0) {
        
        if ($id_aula_edit > 0) {
            $sql_aula = "UPDATE aula SET Numero_aula = '$numero_aula', Numero_laptops = '$capacidad' WHERE ID_Aula = '$id_aula_edit'";
            $res_aula = mysqli_query($conexion, $sql_aula);
            $id_aula_target = $id_aula_edit;
            $txt_exito = "¡Aula '$numero_aula' y la clasificación exacta de sus laptops fueron actualizadas correctamente!";
        } else {
            $q_exist = mysqli_query($conexion, "SELECT ID_Aula FROM aula WHERE TRIM(Numero_aula) = '$numero_aula'");
            if ($r_exist = mysqli_fetch_assoc($q_exist)) {
                $id_aula_target = $r_exist['ID_Aula'];
                mysqli_query($conexion, "UPDATE aula SET Numero_laptops = '$capacidad' WHERE ID_Aula = '$id_aula_target'");
                $res_aula = true;
            } else {
                $sql_aula = "INSERT INTO aula (Numero_aula, Numero_laptops) VALUES ('$numero_aula', '$capacidad')";
                $res_aula = mysqli_query($conexion, $sql_aula);
                $id_aula_target = mysqli_insert_id($conexion);
            }
            $txt_exito = "¡Aula '$numero_aula' y la clasificación exacta de sus laptops fueron registradas correctamente!";
        }

        if ($res_aula) {
            // Desvincular asignaciones previas de esta aula
             mysqli_query($conexion, "UPDATE recurso_tecnologico SET ID_Aula = NULL, Fila = NULL, Columna = NULL, Estado = 'Sin Asignar' WHERE ID_Aula = '$id_aula_target'");
            // Guardar únicamente las laptops escritas
            foreach ($laptops_input as $pos_key => $cod_laptop) {
                $cod_clean = trim($cod_laptop);
                if ($cod_clean !== "") {
                    list($f, $c) = explode('_', $pos_key);
                    
                    $has_num_aula = false;
                    $check_col = mysqli_query($conexion, "SHOW COLUMNS FROM recurso_tecnologico LIKE 'Numero_aula'");
                    if ($check_col && mysqli_num_rows($check_col) > 0) {
                        $has_num_aula = true;
                    }
                    $q_chk = mysqli_query($conexion, "SELECT ID_Recurso FROM recurso_tecnologico WHERE Codigo = '$cod_clean'");
                    if ($r_chk = mysqli_fetch_assoc($q_chk)) {
                    $id_rec = $r_chk['ID_Recurso'];
        $sql_upd = "UPDATE recurso_tecnologico SET ID_Aula = '$id_aula_target', Fila = '$f', Columna = '$c', Tipo = 'Laptop', Estado = 'Disponible'";
        if ($has_num_aula) { $sql_upd .= ", Numero_aula = '$numero_aula'"; }
        $sql_upd .= " WHERE ID_Recurso = '$id_rec'";
        mysqli_query($conexion, $sql_upd);
    } else {
        if ($has_num_aula) {
            mysqli_query($conexion, "INSERT INTO recurso_tecnologico (Codigo, Tipo, Estado, ID_Aula, Numero_aula, Fila, Columna) VALUES ('$cod_clean', 'Laptop', 'Disponible', '$id_aula_target', '$numero_aula', '$f', '$c')");
        } else {
            mysqli_query($conexion, "INSERT INTO recurso_tecnologico (Codigo, Tipo, Estado, ID_Aula, Fila, Columna) VALUES ('$cod_clean', 'Laptop', 'Disponible', '$id_aula_target', '$f', '$c')");
        }
    }
                }
            }
            header("Location: indexaula.php?exito=" . urlencode($txt_exito));
            exit();
        } else {
            $error = "Error al guardar en la base de datos: " . mysqli_error($conexion);
        }
    } else {
        $error = "Por favor completa el nombre de aula y su capacidad.";
    }
}
if (isset($_GET['exito'])) {
    $mensaje = $_GET['exito'];
}
// ==========================================
// 3. RECUPERAR CLASIFICACIÓN REAL PARA EDITAR
// ==========================================
$edit_data = null;
$edit_laptops_map = [];

if (isset($_GET['editar'])) {
    $id_edit = intval($_GET['editar']);
    $q_e = mysqli_query($conexion, "SELECT * FROM aula WHERE ID_Aula = '$id_edit'");
    if ($q_e && mysqli_num_rows($q_e) > 0) {
        $edit_data = mysqli_fetch_assoc($q_e);
        $num_aula_clean = trim($edit_data['Numero_aula']);

        $sql_laps = "SELECT * FROM recurso_tecnologico 
                     WHERE ID_Aula = '$id_edit'";
        
        $check_col = mysqli_query($conexion, "SHOW COLUMNS FROM recurso_tecnologico LIKE 'Numero_aula'");
        if ($check_col && mysqli_num_rows($check_col) > 0) {
            $sql_laps .= " OR TRIM(Numero_aula) = '$num_aula_clean'";
        }

        $q_laps = mysqli_query($conexion, $sql_laps);
        if ($q_laps) {
            while ($l = mysqli_fetch_assoc($q_laps)) {
                if (!empty($l['Fila']) && !empty($l['Columna'])) {
                    $pos_key = $l['Fila'] . '_' . $l['Columna'];
                    $edit_laptops_map[$pos_key] = $l['Codigo'];
                }
            }
        }
    }
}

$res_lista_aulas = mysqli_query($conexion, "SELECT * FROM aula ORDER BY Numero_aula ASC");
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestión de Aulas - AIP Fátima</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Poppins', sans-serif; }
        body { background-color: #0f172a; color: white; min-height: 100vh; padding: 25px 20px; display: flex; flex-direction: column; align-items: center; }
        .main-card { background: #1e293b; border-radius: 16px; width: 100%; max-width: 1100px; padding: 30px; box-shadow: 0 10px 30px rgba(0,0,0,0.5); border: 1px solid #334155; margin-bottom: 30px; }
        
        .header-title { display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; border-bottom: 1px solid #334155; padding-bottom: 15px; }
        .header-title h1 { font-size: 18px; font-weight: 700; color: white; text-transform: uppercase; letter-spacing: 1px; }

        .btn-panel-top { background: #6366f1; color: white; padding: 8px 14px; border-radius: 8px; text-decoration: none; font-size: 13px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px; }

        .form-top { display: flex; justify-content: center; align-items: center; gap: 15px; margin-bottom: 25px; flex-wrap: wrap; }
        .input-pill { display: flex; align-items: center; gap: 8px; }
        .input-pill label { background: white; color: #0f172a; padding: 8px 14px; border-radius: 8px; font-weight: 600; font-size: 13px; }
        .input-pill input { background: white; color: #0f172a; border: none; padding: 8px 12px; border-radius: 8px; font-size: 13px; font-weight: 600; outline: none; width: 140px; text-align: center; }
        .btn-generar { background: #38bdf8; color: #0f172a; border: none; padding: 8px 16px; border-radius: 8px; font-weight: 700; font-size: 13px; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; }

        .canvas-area { background: white; color: #334155; border-radius: 12px; padding: 25px; min-height: 300px; margin-bottom: 25px; box-shadow: inset 0 2px 10px rgba(0,0,0,0.1); }
        .pizarra-top { background: #0f172a; color: white; text-align: center; padding: 8px; border-radius: 6px; font-size: 12px; font-weight: 700; margin-bottom: 20px; letter-spacing: 1px; }

        .columnas-container { display: flex; gap: 15px; justify-content: center; overflow-x: auto; padding-bottom: 15px; }
        .columna-vert { display: flex; flex-direction: column; gap: 10px; align-items: center; background: #f8fafc; padding: 12px; border-radius: 10px; border: 1px solid #e2e8f0; min-width: 125px; }
        .columna-vert h4 { font-size: 11px; font-weight: 700; color: #64748b; margin-bottom: 5px; text-transform: uppercase; }

        .carpeta-card { background: white; border: 2px solid #cbd5e1; border-radius: 8px; width: 105px; padding: 8px; display: flex; flex-direction: column; align-items: center; gap: 4px; transition: 0.2s; }
        .carpeta-card.asignada { border-color: #2563eb; background: #eff6ff; }
        .carpeta-card i { font-size: 15px; color: #64748b; }
        .carpeta-card.asignada i { color: #2563eb; }
        .carpeta-card input { width: 100%; border: 1px solid #cbd5e1; border-radius: 4px; font-size: 11px; text-align: center; font-weight: 700; padding: 3px; outline: none; }
        .carpeta-card.asignada input { border-color: #2563eb; color: #1d4ed8; background: #ffffff; }

        .footer-bar { display: flex; justify-content: space-between; align-items: center; }
        .btn-cancelar { background: #64748b; color: white; padding: 10px 20px; border-radius: 8px; text-decoration: none; font-weight: 600; font-size: 14px; }
        .btn-guardar { background: white; color: #0f172a; border: none; padding: 10px 30px; border-radius: 8px; font-weight: 700; font-size: 15px; cursor: pointer; }

        .tabla-box { background: #1e293b; border-radius: 16px; width: 100%; max-width: 1100px; padding: 25px; border: 1px solid #334155; }
        .tabla-box h3 { font-size: 16px; color: white; margin-bottom: 15px; display: flex; align-items: center; gap: 8px; }
        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        th { background: #0f172a; color: #94a3b8; padding: 12px; text-align: left; font-weight: 600; }
        td { padding: 12px; border-bottom: 1px solid #334155; color: #e2e8f0; }
        
        .btn-action { padding: 6px 12px; border-radius: 6px; text-decoration: none; font-size: 12px; font-weight: 600; display: inline-flex; align-items: center; gap: 4px; border: none; cursor: pointer; }
        .btn-edit { background: #f59e0b; color: white; }
        .btn-edit:hover { background: #d97706; }
        .btn-delete { background: #ef4444; color: white; margin-left: 5px; }
        .btn-delete:hover { background: #dc2626; }

        .alert { padding: 14px; border-radius: 10px; font-size: 13.5px; margin-bottom: 20px; text-align: center; width: 100%; max-width: 1100px; font-weight: 600; box-shadow: 0 4px 12px rgba(0,0,0,0.2); }
        .alert-success { background: #10b981; color: white; }
        .alert-danger { background: #ef4444; color: white; }

        .modal-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(15, 23, 42, 0.85); display: none; justify-content: center; align-items: center; z-index: 9999; backdrop-filter: blur(4px); }
        .modal-card { background: #1e293b; border: 1px solid #475569; padding: 25px; border-radius: 16px; width: 90%; max-width: 400px; text-align: center; box-shadow: 0 20px 40px rgba(0,0,0,0.6); }
        .modal-card i { font-size: 40px; color: #ef4444; margin-bottom: 15px; }
        .modal-card h3 { font-size: 16px; margin-bottom: 10px; color: white; }
        .modal-card p { font-size: 13px; color: #94a3b8; margin-bottom: 20px; }
        .modal-btns { display: flex; justify-content: center; gap: 10px; }
        .btn-modal-cancel { background: #475569; color: white; border: none; padding: 8px 18px; border-radius: 8px; font-weight: 600; cursor: pointer; }
        .btn-modal-confirm { background: #ef4444; color: white; border: none; padding: 8px 18px; border-radius: 8px; font-weight: 600; cursor: pointer; }
    </style>
</head>
<body>

    <?php if (!empty($mensaje)): ?><div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> <?php echo $mensaje; ?></div><?php endif; ?>
    <?php if (!empty($error)): ?><div class="alert alert-danger"><i class="fa-solid fa-triangle-exclamation"></i> <?php echo $error; ?></div><?php endif; ?>

    <div class="main-card">
        <div class="header-title">
            <h1><?php echo $edit_data ? '<i class="fa-solid fa-pen-to-square"></i> EDITAR AULA N° ' . htmlspecialchars($edit_data['Numero_aula']) : '<i class="fa-solid fa-plus"></i> REGISTRO DE AULA'; ?></h1>
            <a href="reservar.php" class="btn-panel-top"><i class="fa-solid fa-calendar-plus"></i> Ir a Reservas</a>
        </div>

        <form method="POST" action="indexaula.php">
            <input type="hidden" name="guardar_registro_aula" value="1">
            <input type="hidden" name="id_aula_edit" value="<?php echo $edit_data ? $edit_data['ID_Aula'] : '0'; ?>">

            <div class="form-top">
                <div class="input-pill">
                    <label>Nombre/Número</label>
                    <input type="text" name="nombre_aula" id="input_nombre" value="<?php echo $edit_data ? htmlspecialchars($edit_data['Numero_aula']) : ''; ?>" placeholder="Ej: AIP 03" required>
                </div>
                <div class="input-pill">
                    <label>Capacidad</label>
                    <input type="number" id="input_capacidad" name="capacidad" value="<?php echo $edit_data ? $edit_data['Numero_laptops'] : ''; ?>" placeholder="Ej: 40" min="1" max="60" required>
                </div>
                <button type="button" class="btn-generar" onclick="generarCarpetasVerticales()">
                    <i class="fa-solid fa-table-cells"></i> Generar Carpetas
                </button>
            </div>

            <div class="canvas-area">
                <div class="pizarra-top"><i class="fa-solid fa-chalkboard"></i> PIZARRA / FRENTE DEL AULA</div>
                <div id="contenedor_columnas" class="columnas-container">
                    <div style="color: #94a3b8; font-size: 14px; text-align: center; margin-top: 50px;">
                        Ingresa el nombre del aula, la capacidad y presiona <strong>"Generar Carpetas"</strong>.
                    </div>
                </div>
            </div>

            <div class="footer-bar">
                <?php if ($edit_data): ?>
                    <a href="../aulas/indexaula.php" class="btn-cancelar"><i class="fa-solid fa-xmark"></i> Cancelar Edición</a>
                <?php else: ?>
                    <a href="../reportes/panel.php" class="btn-cancelar"><i class="fa-solid fa-arrow-left"></i> Volver al Panel</a>
                <?php endif; ?>
                
                <button type="submit" class="btn-guardar">
                    <?php echo $edit_data ? 'Actualizar Clasificación' : 'Guardar Clasificación'; ?>
                </button>
            </div>
        </form>
    </div>

    <!-- PANEL INFERIOR CON AULAS REGISTRADAS -->
    <div class="tabla-box">
        <h3><i class="fa-solid fa-list-check" style="color:#38bdf8;"></i> Panel de Aulas Registradas</h3>
        <table>
            <thead>
                <tr>
                    <th># ID</th>
                    <th>Nombre / N° Aula</th>
                    <th>Capacidad (Laptops)</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($res_lista_aulas && mysqli_num_rows($res_lista_aulas) > 0): ?>
                    <?php while($row = mysqli_fetch_assoc($res_lista_aulas)): ?>
                        <tr>
                            <td><b>#<?php echo $row['ID_Aula']; ?></b></td>
                            <td><strong style="color:#38bdf8;">Aula <?php echo htmlspecialchars($row['Numero_aula']); ?></strong></td>
                            <td><?php echo $row['Numero_laptops']; ?> carpetas</td>
                            <td>
                                <a href="indexaula.php?editar=<?php echo $row['ID_Aula']; ?>" class="btn-action btn-edit">
                                    <i class="fa-solid fa-pen"></i> Editar
                                </a>
                                <button type="button" class="btn-action btn-delete" onclick="abrirModalEliminar('<?php echo $row['ID_Aula']; ?>', '<?php echo htmlspecialchars($row['Numero_aula']); ?>')">
                                    <i class="fa-solid fa-trash"></i> Eliminar
                                </button>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="4" style="text-align:center; color:#94a3b8; padding:20px;">No hay aulas registradas en el sistema.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- MODAL CONFIRMACIÓN ELIMINAR -->
    <div id="modal_eliminar" class="modal-overlay">
        <div class="modal-card">
            <i class="fa-solid fa-trash-can"></i>
            <h3>¿Eliminar el Aula?</h3>
            <p id="modal_texto_confirmacion">¿Estás seguro de eliminar esta aula?</p>
            <form method="POST" action="indexaula.php">
                <input type="hidden" name="confirmar_eliminar" value="1">
                <input type="hidden" name="id_eliminar" id="modal_input_id" value="0">
                <div class="modal-btns">
                    <button type="button" class="btn-modal-cancel" onclick="cerrarModalEliminar()">Cancelar</button>
                    <button type="submit" class="btn-modal-confirm">Sí, Eliminar</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const editLaptopsMap = <?php echo json_encode($edit_laptops_map); ?>;

        function generarCarpetasVerticales() {
            let capacidad = parseInt(document.getElementById('input_capacidad').value);
            let contenedor = document.getElementById('contenedor_columnas');
            contenedor.innerHTML = "";

            if (isNaN(capacidad) || capacidad <= 0) {
                alert("Por favor ingresa una capacidad válida.");
                return;
            }

            let carpetasPorFila = 7;
            let totalFilas = Math.ceil(capacidad / carpetasPorFila);
            let contadorCarpeta = 1;

            for (let f = 1; f <= totalFilas; f++) {
                let divCol = document.createElement('div');
                divCol.className = 'columna-vert';
                let h4 = document.createElement('h4');
                h4.innerText = f + "° Fila";
                divCol.appendChild(h4);

                for (let c = 1; c <= carpetasPorFila; c++) {
                    if (contadorCarpeta > capacidad) break;

                    let posKey = f + '_' + c;
                    
                    let valExistente = (editLaptopsMap && editLaptopsMap[posKey] !== undefined) ? editLaptopsMap[posKey] : '';
                    let claseAsignada = (valExistente !== null && valExistente !== '') ? 'asignada' : '';

                    let card = document.createElement('div');
                    card.className = `carpeta-card ${claseAsignada}`;
                    card.innerHTML = `
                        <i class="fa-solid fa-laptop"></i>
                        <span style="font-size:9px; color:#64748b; font-weight:600;">Carpeta ${contadorCarpeta}</span>
                        <input type="text" name="laptop_codigo[${posKey}]" value="${valExistente !== null ? valExistente : ''}" placeholder="N° Laptop" oninput="marcarAsignada(this)">
                    `;
                    divCol.appendChild(card);
                    contadorCarpeta++;
                }
                contenedor.appendChild(divCol);
            }
        }

        function marcarAsignada(input) {
            let card = input.closest('.carpeta-card');
            if (input.value.trim() !== "") {
                card.classList.add('asignada');
            } else {
                card.classList.remove('asignada');
            }
        }

        function abrirModalEliminar(id, numeroAula) {
            document.getElementById('modal_input_id').value = id;
            document.getElementById('modal_texto_confirmacion').innerText = "¿Estás seguro de eliminar el Aula " + numeroAula + "? Las laptops se desvincularán sin borrarse del sistema.";
            document.getElementById('modal_eliminar').style.display = 'flex';
        }

        function cerrarModalEliminar() {
            document.getElementById('modal_eliminar').style.display = 'none';
        }

        window.onload = function() {
            let capVal = document.getElementById('input_capacidad').value;
            if (capVal && parseInt(capVal) > 0) {
                generarCarpetasVerticales();
            }
        };
    </script>
</body>
</html>