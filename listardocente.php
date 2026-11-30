<?php
session_start();
include('conexion.php');
// 1. OBTENER EL FILTRO DE ÁREA SELECCIONADO (Por defecto 'Todos')
$area_filtro = isset($_GET['area']) ? trim($_GET['area']) : 'Todos';
// 2. OBTENER TODAS LAS ÁREAS / CURSOS ÚNICOS PARA LAS PESTAÑAS
$sql_areas = "SELECT DISTINCT `Area/curso` FROM docentes WHERE `Area/curso` != '' AND `Area/curso` IS NOT NULL ORDER BY `Area/curso` ASC";
$res_areas = mysqli_query($conexion, $sql_areas);
$lista_areas = [];
while ($row_area = mysqli_fetch_assoc($res_areas)) {
    $lista_areas[] = $row_area['Area/curso'];
}
// 3. CONSULTAR DOCENTES SEGÚN EL FILTRO SELECCIONADO
$where = "";
if ($area_filtro != 'Todos') {
    $area_escapada = mysqli_real_escape_string($conexion, $area_filtro);
    $where = "WHERE `Area/curso` = '$area_escapada'";
}
$sql = "SELECT * FROM docentes $where ORDER BY Nombres_apellidos ASC";
$resultado = mysqli_query($conexion, $sql);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Listado de Docentes - AIP Fátima</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Poppins', sans-serif; }
        body { background-color: #f0f4f8; color: #334155; min-height: 100vh; padding: 25px 20px; }
        .container { max-width: 1350px; margin: 0 auto; }
        /* Encabezado y Acciones */
        .card-box { background: white; border-radius: 12px; padding: 20px 24px; box-shadow: 0 4px 15px rgba(0,0,0,0.03); margin-bottom: 25px; }
        .header-actions { display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; flex-wrap: wrap; gap: 12px; }
        .header-title { font-size: 18px; font-weight: 700; color: #1e293b; display: flex; align-items: center; gap: 10px; }
        .btn-group { display: flex; gap: 10px; }
        .btn { padding: 9px 16px; border-radius: 8px; text-decoration: none; font-weight: 600; font-size: 13px; display: inline-flex; align-items: center; gap: 8px; border: none; cursor: pointer; transition: 0.2s; }
        .btn-primary { background: #4f46e5; color: white; }
        .btn-secondary { background: #3b82f6; color: white; }
        .btn:hover { opacity: 0.9; }
        /* Pestañas de Áreas / Cursos */
        .tabs-container { display: flex; gap: 10px; overflow-x: auto; border-bottom: 2px solid #e2e8f0; padding-bottom: 8px; white-space: nowrap; }
        .tab-btn { text-decoration: none; color: #64748b; font-weight: 600; font-size: 13px; padding: 6px 14px; border-radius: 6px; display: inline-flex; align-items: center; gap: 6px; background: #f8fafc; border: 1px solid #e2e8f0; transition: 0.2s; }
        .tab-btn.active { color: white; background: #4f46e5; border-color: #4f46e5; }
        /* Cuadrícula de Fichas (Tarjetas) de Docentes */
        .docentes-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 20px; }
        .docente-card { background: white; border-radius: 14px; box-shadow: 0 4px 15px rgba(0,0,0,0.04); padding: 22px; border: 1px solid #e2e8f0; display: flex; flex-direction: column; align-items: center; text-align: center; position: relative; transition: transform 0.2s; }
        .docente-card:hover { transform: translateY(-3px); box-shadow: 0 6px 20px rgba(0,0,0,0.08); }
        /* Avatar / Foto hombre azul y si es mujer rosita no confundir*/
        .avatar-container { width: 75px; height: 75px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 32px; margin-bottom: 14px; border: 3px solid #e2e8f0; }
        .avatar-masculino { background: #e0e7ff; color: #4338ca; border-color: #c7d2fe; }
        .avatar-femenino { background: #fce7f3; color: #db2777; border-color: #fbcfe8; }
        /* Datos que se muestran en el listado por area o cargo */
        .docente-dni { font-size: 11px; font-weight: 700; color: #64748b; text-transform: uppercase; background: #f1f5f9; padding: 2px 10px; border-radius: 10px; margin-bottom: 6px; }
        .docente-nombre { font-size: 15px; font-weight: 700; color: #1e293b; margin-bottom: 8px; line-height: 1.3; }
        .docente-info { width: 100%; text-align: left; background: #f8fafc; padding: 10px 14px; border-radius: 8px; margin-bottom: 12px; font-size: 12px; display: flex; flex-direction: column; gap: 5px; }
        .docente-info div { display: flex; align-items: center; gap: 8px; color: #475569; }
        .docente-info div i { width: 16px; color: #4f46e5; text-align: center; }
        /* Botón morado intermedio para Ver / Asignar Horarios */
        .btn-horario-pill { 
            width: 100%; 
            padding: 6px 12px; 
            border-radius: 20px; 
            font-size: 11px; 
            font-weight: 700; 
            text-decoration: none; 
            display: inline-flex; 
            align-items: center; 
            justify-content: center; 
            gap: 6px; 
            margin-bottom: 14px; 
            transition: all 0.2s ease;
        }
        .btn-horario-nuevo { background: #e0e7ff; color: #4338ca; border: 1px solid #c7d2fe; }
        .btn-horario-nuevo:hover { background: #4338ca; color: white; }
        .btn-horario-existe { background: #ede9fe; color: #6d28d9; border: 1px solid #ddd6fe; }
        .btn-horario-existe:hover { background: #6d28d9; color: white; }
        /* Botones de Acción inferiores */
        .card-actions { display: flex; gap: 8px; width: 100%; margin-top: auto; }
        .btn-action { flex: 1; padding: 8px; border-radius: 6px; font-size: 12px; font-weight: 600; text-decoration: none; display: flex; align-items: center; justify-content: center; gap: 6px; color: white; transition: 0.2s; }
        .btn-edit { background-color: #f59e0b; }
        .btn-edit:hover { background-color: #d97706; }
        .btn-delete { background-color: #ef4444; }
        .btn-delete:hover { background-color: #dc2626; }
    </style>
</head>
<body>
    <div class="container">
        <!-- ENCABEZADO Y BOTONES -->
        <div class="card-box">
            <div class="header-actions">
                <div class="header-title">
                    <i class="fa-solid fa-chalkboard-user" style="color: #4f46e5;"></i> Listado y Clasificación de Docentes
                </div>
                <div class="btn-group">
                    <a href="agregardocente.php" class="btn btn-primary"><i class="fa-solid fa-user-plus"></i> + Nuevo Docente</a>
                    <a href="panel.php" class="btn btn-secondary"><i class="fa-solid fa-house"></i> Panel Principal</a>
                </div>
            </div>

            <!-- PESTAÑAS DE CLASIFICACIÓN POR ÁREA / CURSO -->
            <div class="tabs-container">
                <a href="listardocente.php?area=Todos" class="tab-btn <?php echo ($area_filtro == 'Todos') ? 'active' : ''; ?>">
                    <i class="fa-solid fa-layer-group"></i> Todas las Áreas (<?php echo count($lista_areas); ?>)
                </a>
                <?php foreach ($lista_areas as $area): ?>
                    <a href="listardocente.php?area=<?php echo urlencode($area); ?>" class="tab-btn <?php echo ($area_filtro == $area) ? 'active' : ''; ?>">
                        <i class="fa-solid fa-book-open"></i> <?php echo htmlspecialchars($area); ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
        <!-- CUADRÍCULA DE FICHAS DE DOCENTES -->
        <?php if ($resultado && mysqli_num_rows($resultado) > 0): ?>
            <div class="docentes-grid">
                <?php while ($d = mysqli_fetch_assoc($resultado)): ?>
                    <?php 
                        $es_femenino = (strcasecmp(trim($d['Sexo'] ?? ''), 'Femenino') === 0 || strcasecmp(trim($d['Sexo'] ?? ''), 'F') === 0);
                        $clase_avatar = $es_femenino ? 'avatar-femenino' : 'avatar-masculino';
                        $id_docente = $d['ID_Docente'];
                        // VERIFICAR SI ESTE DOCENTE TIENE HORARIO GUARDADO EN LA BASE DE DATOS
                        $q_check = mysqli_query($conexion, "SELECT COUNT(*) AS total FROM horario_docente WHERE ID_Docente = '$id_docente'");
                        $row_check = mysqli_fetch_assoc($q_check);
                        $tiene_horario = ($row_check && $row_check['total'] > 0);
                    ?>
                    <div class="docente-card">
                        <!-- AVATAR -->
                        <div class="avatar-container <?php echo $clase_avatar; ?>">
                            <i class="fa-solid fa-user"></i>
                        </div>
                        <!-- ID / DNI -->
                        <span class="docente-dni">ID: <?php echo htmlspecialchars($d['ID_Docente'] ?? ''); ?></span>
                        <!-- Nombres y Apellidos -->
                        <h3 class="docente-nombre"><?php echo htmlspecialchars($d['Nombres_apellidos'] ?? ''); ?></h3>
                        <!-- Información detallada -->
                        <div class="docente-info">
                            <div><i class="fa-solid fa-venus-mars"></i> <span>Sexo: <strong><?php echo htmlspecialchars($d['Sexo'] ?? ''); ?></strong></span></div>
                            <div><i class="fa-solid fa-phone"></i> <span>Celular: <strong><?php echo htmlspecialchars($d['Celular'] ?: 'No registrado'); ?></strong></span></div>
                            <div><i class="fa-solid fa-book"></i> <span>Área/Curso: <strong><?php echo htmlspecialchars($d['Area/curso'] ?: 'General'); ?></strong></span></div>
                        </div>

                        <!-- BOTÓN PARA ABRIR EL HORARIO DEL DOCENTE -->
                        <?php if ($tiene_horario): ?>
                            <a href="horarios.php?id_docente=<?php echo $id_docente; ?>" class="btn-horario-pill btn-horario-existe">
                                <i class="fa-solid fa-calendar-check"></i> Ver / Editar Horario
                            </a>
                        <?php else: ?>
                            <a href="horarios.php?id_docente=<?php echo $id_docente; ?>" class="btn-horario-pill btn-horario-nuevo">
                                <i class="fa-solid fa-calendar-plus"></i> + Asignar Horario
                            </a>
                        <?php endif; ?>

                        <!-- Botones para editar y eliminar -->
                        <div class="card-actions">
                            <a href="editardocente.php?id=<?php echo $d['ID_Docente']; ?>" class="btn-action btn-edit">
                                <i class="fa-solid fa-pen"></i> Editar
                            </a>
                            <a href="eliminardocente.php?id=<?php echo $d['ID_Docente']; ?>" 
                               class="btn-action btn-delete" 
                               onclick="confirmarEliminarDocente(event, this.href, '<?php echo htmlspecialchars($d['Nombres_apellidos'] ?? '', ENT_QUOTES); ?>')">
                                <i class="fa-solid fa-trash"></i> Eliminar
                            </a>
                        </div>

                    </div>
                <?php endwhile; ?>
            </div>
        <?php else: ?>
            <div class="card-box" style="text-align: center; color: #94a3b8; padding: 50px;">
                <i class="fa-solid fa-users-slash" style="font-size: 42px; margin-bottom: 12px; display:block;"></i>
                <p>No se encontraron docentes registrados bajo esta área o curso.</p>
            </div>
        <?php endif; ?>
    </div>

    <script>
        function confirmarEliminarDocente(e, url, nombre) {
            e.preventDefault();
            Swal.fire({
                title: '¿Eliminar docente?',
                html: 'Vas a eliminar a:<br><b>' + nombre + '</b><br><small style="color:#64748b;">Esta acción no se puede deshacer.</small>',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#ef4444',
                cancelButtonColor: '#64748b',
                confirmButtonText: 'Sí, eliminar',
                cancelButtonText: 'Cancelar',
                reverseButtons: true
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = url + '&confirmar=1';
                }
            });
        }

        const params = new URLSearchParams(window.location.search);
        if (params.get('msg') === 'deleted') {
            Swal.fire({
                title: '¡Eliminado!',
                text: 'El docente ha sido eliminado correctamente.',
                icon: 'success',
                timer: 2000,
                showConfirmButton: false
            });
            window.history.replaceState({}, document.title, window.location.pathname);
        } else if (params.get('actualizado') === 'ok') {
            Swal.fire({
                title: '¡Actualizado!',
                text: 'Los datos del docente se guardaron correctamente.',
                icon: 'success',
                timer: 2000,
                showConfirmButton: false
            });
            window.history.replaceState({}, document.title, window.location.pathname);
        }
    </script>
</body>
</html>
