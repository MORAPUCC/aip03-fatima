<?php
session_start();
include('conexion.php');

// --- CREACIÓN AUTOMÁTICA DE USUARIOS INICIALES (Si no existen aún) ---
$usuarios_iniciales = [
    ['river', '02621681', 'Administrador'],
    ['fiorella', '02766931', 'Administrador'],
    ['practicante', 'fatima2026', 'Administrador']
];

foreach ($usuarios_iniciales as $u) {
    $check = mysqli_prepare($conexion, "SELECT ID_Usuario FROM usuarios WHERE Usuario = ?");
    mysqli_stmt_bind_param($check, "s", $u[0]);
    mysqli_stmt_execute($check);
    mysqli_stmt_store_result($check);

    if (mysqli_stmt_num_rows($check) == 0) {
        $ins = mysqli_prepare($conexion, "INSERT INTO usuarios (Usuario, Contrasena, Rol) VALUES (?, ?, ?)");
        mysqli_stmt_bind_param($ins, "sss", $u[0], $u[1], $u[2]);
        mysqli_stmt_execute($ins);
        mysqli_stmt_close($ins);
    }
    mysqli_stmt_close($check);
}
// ----------------------------------------------------------------------

$error = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $usuario = trim($_POST['usuario']);
    $password = trim($_POST['password']);

    if (!empty($usuario) && !empty($password)) {
        // Consulta preparada segura manteniendo tu estructura de tabla
        $stmt = mysqli_prepare($conexion, "SELECT ID_Usuario, Usuario, Contrasena, Rol FROM usuarios WHERE Usuario = ?");
        mysqli_stmt_bind_param($stmt, "s", $usuario);
        mysqli_stmt_execute($stmt);
        $resultado = mysqli_stmt_get_result($stmt);

        if ($resultado && mysqli_num_rows($resultado) > 0) {
            $fila = mysqli_fetch_assoc($resultado);

            // Verificación de la contraseña en texto plano
            if ($password === $fila['Contrasena']) {
                $_SESSION['usuario_id'] = $fila['ID_Usuario'];
                $_SESSION['usuario_nombre'] = $fila['Usuario'];
                $_SESSION['usuario_rol'] = $fila['Rol'];

                header("Location: panel.php");
                exit();
            } else {
                $error = "Contraseña incorrecta.";
            }
        } else {
            $error = "El usuario no existe.";
        }
        mysqli_stmt_close($stmt);
    } else {
        $error = "Por favor, completa todos los campos.";
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Acceso — AIP Fátima</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: 'Poppins', sans-serif;
        }

        body {
            background: radial-gradient(circle at top right, #1e293b 0%, #0f172a 55%, #090d16 100%);
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            padding: 24px;
            position: relative;
            overflow: hidden;
        }

        /* Destellos sutiles de fondo */
        body::before,
        body::after {
            content: "";
            position: absolute;
            width: 420px;
            height: 420px;
            border-radius: 50%;
            filter: blur(100px);
            opacity: 0.24;
            z-index: 0;
            pointer-events: none;
        }

        body::before {
            background: #4f46e5;
            top: -100px;
            left: -100px;
        }

        body::after {
            background: #0ea5e9;
            bottom: -110px;
            right: -90px;
        }

        /* PANEL MÁS GRANDE Y PROTAGONISTA */
        .login-card {
            position: relative;
            z-index: 1;
            background-color: #ffffff;
            padding: 52px 46px 42px;
            border-radius: 24px;
            box-shadow: 0 28px 60px -12px rgba(0, 0, 0, 0.6);
            width: 100%;
            max-width: 500px;
            text-align: center;
            border-top: 6px solid #4f46e5;
        }

        .logo-wrapper {
            width: 124px;
            height: 124px;
            margin: 0 auto 20px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 14px;
            box-shadow: 0 6px 16px rgba(15, 23, 42, 0.08);
        }

        .school-logo {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }

        .badge-aip {
            display: inline-block;
            background-color: #eef2ff;
            color: #4f46e5;
            font-size: 12.5px;
            font-weight: 600;
            letter-spacing: 0.7px;
            text-transform: uppercase;
            padding: 6px 16px;
            border-radius: 999px;
            margin-bottom: 12px;
        }

        .login-card h2 {
            font-size: 28px;
            color: #0f172a;
            font-weight: 700;
            margin-bottom: 6px;
        }

        .login-card .subtitle {
            font-size: 15px;
            color: #64748b;
            margin-bottom: 32px;
        }

        .alert-error {
            background-color: #fef2f2;
            color: #dc2626;
            border: 1px solid #fecaca;
            padding: 13px 16px;
            border-radius: 12px;
            font-size: 14px;
            margin-bottom: 22px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .form-group {
            margin-bottom: 22px;
            text-align: left;
        }

        .form-group label {
            display: block;
            font-size: 14.5px;
            font-weight: 600;
            color: #334155;
            margin-bottom: 8px;
        }

        .input-box {
            position: relative;
            display: flex;
            align-items: center;
        }

        .input-box i.icon-left {
            position: absolute;
            left: 16px;
            color: #94a3b8;
            font-size: 17px;
            transition: color 0.2s;
        }

        .input-box input {
            width: 100%;
            padding: 16px 48px 16px 48px;
            background-color: #f8fafc;
            border: 1.5px solid #e2e8f0;
            border-radius: 12px;
            font-size: 16px;
            color: #0f172a;
            outline: none;
            transition: all 0.2s ease;
        }

        .input-box input:focus {
            background-color: #ffffff;
            border-color: #4f46e5;
            box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.14);
        }

        .input-box:focus-within i.icon-left {
            color: #4f46e5;
        }

        .toggle-pass {
            position: absolute;
            right: 14px;
            background: none;
            border: none;
            color: #94a3b8;
            cursor: pointer;
            font-size: 17px;
            padding: 6px;
            transition: color 0.2s;
        }
        .toggle-pass:hover {
            color: #475569;
        }

        .btn-submit {
            width: 100%;
            padding: 16px;
            margin-top: 10px;
            background: linear-gradient(135deg, #4f46e5 0%, #3b82f6 100%);
            color: white;
            border: none;
            border-radius: 12px;
            font-size: 16.5px;
            font-weight: 600;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            box-shadow: 0 10px 22px -4px rgba(79, 70, 229, 0.48);
            transition: transform 0.15s ease, box-shadow 0.2s ease;
        }

        .btn-submit:hover {
            transform: translateY(-1px);
            box-shadow: 0 14px 26px -4px rgba(79, 70, 229, 0.58);
        }

        .btn-submit:active {
            transform: translateY(0);
        }

        .footer-note {
            margin-top: 28px;
            padding-top: 18px;
            border-top: 1px solid #f1f5f9;
            font-size: 13px;
            color: #94a3b8;
        }
    </style>
</head>
<body>
    <div class="login-card">
        <div class="logo-wrapper">
            <img src="logocolegio.png" alt="Logo Colegio" class="school-logo" onerror="this.style.display='none'">
        </div>
        <span class="badge-aip">Aula de Innovación Pedagógica</span>
        <h2>AIP Fátima</h2>
        <p class="subtitle">Sistema de Gestión de Recursos y Préstamos</p>
        <?php if (!empty($error)): ?>
            <div class="alert-error">
                <i class="fa-solid fa-circle-exclamation"></i>
                <span><?php echo htmlspecialchars($error); ?></span>
            </div>
        <?php endif; ?>
        <form action="login.php" method="POST">
            <div class="form-group">
                <label for="usuario">Usuario</label>
                <div class="input-box">
                    <i class="fa-solid fa-user icon-left"></i>
                    <input type="text" id="usuario" name="usuario" placeholder="Ingresa tu usuario" autocomplete="username" required>
                </div>
            </div>
            <div class="form-group">
                <label for="password">Contraseña</label>
                <div class="input-box">
                    <i class="fa-solid fa-lock icon-left"></i>
                    <input type="password" id="password" name="password" placeholder="••••••••" autocomplete="current-password" required>
                    <button type="button" class="toggle-pass" onclick="togglePassword()" aria-label="Mostrar contraseña">
                        <i class="fa-solid fa-eye" id="eye-icon"></i>
                    </button>
                </div>
            </div>

            <button type="submit" class="btn-submit">
                <span>Ingresar</span>
                <i class="fa-solid fa-arrow-right-to-bracket"></i>
            </button>
        </form>
        <div class="footer-note">
            I.E. Nuestra Señora de Fátima • Control Interno
        </div>
    </div>
    <script>
        function togglePassword() {
            const passInput = document.getElementById('password');
            const eyeIcon = document.getElementById('eye-icon');
            if (passInput.type === 'password') {
                passInput.type = 'text';
                eyeIcon.classList.remove('fa-eye');
                eyeIcon.classList.add('fa-eye-slash');
            } else {
                passInput.type = 'password';
                eyeIcon.classList.remove('fa-eye-slash');
                eyeIcon.classList.add('fa-eye');
            }
        }
    </script>
</body>
</html>
