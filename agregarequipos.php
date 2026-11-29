<?php
session_start();
include('../conexion.php');

$error = "";

// Cargar la lista de profesores para el desplegable de laptops
$sql_profesores = "SELECT id_docente, CONCAT(nombres, ' ', apellidos) AS nombre_completo FROM docentes ORDER BY apellidos ASC";
$res_profesores = mysqli_query($conexion, $sql_profesores);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $codigo          = mysqli_real_escape_string($conexion, trim($_POST['codigo']));
    $tipo            = mysqli_real_escape_string($conexion, trim($_POST['tipo']));
    $caracteristicas = mysqli_real_escape_string($conexion, trim($_POST['caracteristicas']));
    $estado          = mysqli_real_escape_string($conexion, trim($_POST['estado']));

    // Determinar la ubicación / área / curso según el tipo de recurso
    if ($tipo === 'Proyector') {
        $area = mysqli_real_escape_string($conexion, trim($_POST['curso_proyector'] ?? ''));
    } elseif ($tipo === 'Laptop') {
        $area = mysqli_real_escape_string($conexion, trim($_POST['area_referencia'] ?? ''));
    } else {
        $area = 'General';
    }

    // 1. Insertar en la tabla principal
    $sql_recurso = "INSERT INTO recurso_tecnologico (Codigo, Tipo, Caracteristicas, Area_referencia, Estado) 
                    VALUES ('$codigo', '$tipo', '$caracteristicas', '$area', '$estado')";

    if (mysqli_query($conexion, $sql_recurso)) {
        $id_recurso = mysqli_insert_id($conexion);

        // 2. Si es Laptop, guardar detalles específicos
        if ($tipo === 'Laptop') {
            $es_predeterminado = mysqli_real_escape_string($conexion, $_POST['es_predeterminado'] ?? 'No');
            $profesor          = mysqli_real_escape_string($conexion, trim($_POST['profesor_predeterminado'] ?? ''));
            $accesorios        = mysqli_real_escape_string($conexion, trim($_POST['accesorios'] ?? ''));

            $sql_laptop = "INSERT INTO laptop_detalle (ID_Recurso, es_predeterminado, profesor_predeterminado, accesorios) 
                           VALUES ($id_recurso, '$es_predeterminado', " . ($profesor ? "'$profesor'" : "NULL") . ", " . ($accesorios ? "'$accesorios'" : "NULL") . ")";
            mysqli_query($conexion, $sql_laptop);
        }
        header("Location: listarequipos.php?tipo=" . $tipo);
        exit();
    } else {
        $error = "Error al guardar el recurso: " . mysqli_error($conexion);
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrar Recurso - AIP Fátima</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Poppins', sans-serif; }
        body { background-color: #f1f5f9; color: #334155; min-height: 100vh; padding: 30px 20px; }
        .container { max-width: 700px; margin: 0 auto; background: white; padding: 25px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); }
        .header-actions { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; border-bottom: 2px solid #f1f5f9; padding-bottom: 15px; }
        .header-actions h2 { font-size: 20px; color: #1e293b; display: flex; align-items: center; gap: 10px; }
        .btn-panel { background-color: #64748b; color: white; padding: 8px 14px; border-radius: 6px; text-decoration: none; font-size: 13px; font-weight: 500; display: inline-flex; align-items: center; gap: 6px; }
        .btn-panel:hover { background-color: #475569; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 5px; color: #475569; }
        .form-control { width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 14px; outline: none; }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .box-laptop { background: #f8fafc; border: 1px dashed #6366f1; padding: 15px; border-radius: 8px; margin-top: 15px; display: none; }
        .btn-save { background-color: #4f46e5; color: white; border: none; padding: 12px 20px; border-radius: 6px; font-size: 14px; cursor: pointer; width: 100%; font-weight: 600; margin-top: 15px; }
        .btn-save:hover { background-color: #4338ca; }
        .alert { padding: 12px; border-radius: 8px; font-size: 13px; margin-bottom: 18px; background: #fee2e2; color: #991b1b; }
    </style>
</head>
<body>

    <div class="container">
        <div class="header-actions">
            <h2><i class="fa-solid fa-plus-circle" style="color: #4f46e5;"></i> Registrar Nuevo Recurso</h2>
            <a href="../reportes/panel.php" class="btn-panel"><i class="fa-solid fa-house"></i> Panel</a>
        </div>

        <?php if (!empty($error)): ?>
            <div class="alert"><i class="fa-solid fa-triangle-exclamation"></i> <?php echo $error; ?></div>
        <?php endif; ?>

        <form method="POST" action="">
            <div class="grid-2">
                <div class="form-group">
                    <label>Tipo de Recurso *</label>
                    <select name="tipo" id="tipo_equipo" class="form-control" required onchange="cambiarFormulario()">
                        <option value="">-- Seleccionar --</option>
                        <option value="Laptop">Laptop</option>
                        <option value="Proyector">Proyector</option>
                        <option value="Control">Control de TV / Proyector</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Número / Código del Equipo *</label>
                    <input type="text" name="codigo" class="form-control" placeholder="Ej: 01, LAP-12, PROY-03" required>
                </div>
            </div>

            <!-- Campo dinámico según tipo de equipo -->
            <div class="grid-2">
                <!-- Para Laptops -->
                <div class="form-group" id="grupo_laptop_area">
                    <label>Ubicación / Área de Referencia</label>
                    <input type="text" name="area_referencia" class="form-control" placeholder="Ej: AIP PRESTACIÓN, Biblioteca">
                </div>

                <!-- Para Proyectores: Desplegable de Cursos -->
                <div class="form-group" id="grupo_proyector_curso" style="display: none;">
                    <label>Curso / Asignatura Destinado *</label>
                    <select name="curso_proyector" class="form-control">
                        <option value="">-- Seleccionar Curso --</option>
                        <option value="Religión">Religión</option>
                        <option value="Arte">Arte</option>
                        <option value="Educación Física">Educación Física</option>
                        <option value="Ciencia y Tecnología">Ciencia y Tecnología</option>
                        <option value="Matemática">Matemática</option>
                        <option value="Comunicación">Comunicación</option>
                        <option value="DPCC">DPCC Y CCSS</option>
                        <option value="Educación para el Trabajo">Educación para el Trabajo</option>
                        <option value="Otros">Otros</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Estado Inicial</label>
                    <select name="estado" class="form-control">
                        <option value="Disponible">Disponible</option>
                        <option value="Mantenimiento">Mantenimiento</option>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label>Marca y Características</label>
                <input type="text" name="caracteristicas" class="form-control" placeholder="Ej: Marca Lenovo, Epson, LG / Con cable HDMI y cargador">
            </div>

            <!-- Campos exclusivos para Laptop -->
            <div id="seccion_laptop" class="box-laptop">
                <h4 style="font-size: 14px; color: #4338ca; margin-bottom: 10px;"><i class="fa-solid fa-laptop"></i> Configuración Asignación Laptop</h4>
                
                <div class="grid-2">
                    <div class="form-group">
                        <label>¿Asignada a un docente fijo?</label>
                        <select name="es_predeterminado" id="es_predeterminado" class="form-control" onchange="toggleProfesorField()">
                            <option value="No">No (Uso común / Rotativa)</option>
                            <option value="Si">Sí (Asignada a docente)</option>
                        </select>
                    </div>

                    <div class="form-group" id="grupo_profesor" style="display: none;">
                        <label>Docente Asignado</label>
                        <select name="profesor_predeterminado" class="form-control">
                            <option value="">-- Seleccionar Docente --</option>
                            <?php if ($res_profesores): ?>
                                <?php while ($p = mysqli_fetch_assoc($res_profesores)): ?>
                                    <option value="<?php echo htmlspecialchars($p['nombre_completo']); ?>">
                                        <?php echo htmlspecialchars($p['nombre_completo']); ?>
                                    </option>
                                <?php endwhile; ?>
                            <?php endif; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label>Accesorios Asignados (Opcional)</label>
                    <input type="text" name="accesorios" class="form-control" placeholder="Ej: Cargador original, Mouse, Funda">
                </div>
            </div>

            <button type="submit" class="btn-save"><i class="fa-solid fa-floppy-disk"></i> Guardar Recurso</button>
        </form>
    </div>

    <script>
        function cambiarFormulario() {
            var tipo = document.getElementById('tipo_equipo').value;
            var boxLaptop = document.getElementById('seccion_laptop');
            var areaLaptop = document.getElementById('grupo_laptop_area');
            var cursoProyector = document.getElementById('grupo_proyector_curso');

            // Laptop
            boxLaptop.style.display = (tipo === 'Laptop') ? 'block' : 'none';
            areaLaptop.style.display = (tipo === 'Laptop') ? 'block' : 'none';

            // Proyector
            cursoProyector.style.display = (tipo === 'Proyector') ? 'block' : 'none';
        }

        function toggleProfesorField() {
            var predet = document.getElementById('es_predeterminado').value;
            var profBox = document.getElementById('grupo_profesor');
            profBox.style.display = (predet === 'Si') ? 'block' : 'none';
        }
    </script>
</body>
</html>