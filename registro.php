<?php
session_start();
require_once 'includes/seguridad_password.php';

if (isset($_SESSION['usuario_activo'])) {
    header('Location: index.php');
    exit;
}
$error = $_GET['error'] ?? null;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registro - ForoXogo</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main class="container" style="max-width: 440px; margin: 40px auto; padding: 0 20px;">
        <div style="background-color: #1A1D2B; border: 1px solid #2D3348; border-radius: 12px; padding: 28px;">
            <h1 style="margin: 0 0 20px 0; font-size: 1.6rem; text-align: center;">Crear Cuenta</h1>

            <?php if ($error): ?>
                <div style="background-color: rgba(239, 68, 68, 0.15); border: 1px solid #ef4444; color: #fca5a5; padding: 10px; border-radius: 8px; margin-bottom: 16px; font-size: 0.9rem;">
                    <?= $error === 'existe' ? 'El nombre de usuario o correo ya está registrado.' : 'Revisa los datos introducidos y confirma la contraseña.' ?>
                </div>
            <?php endif; ?>

            <form action="api/auth/registro.php" method="POST" style="display: flex; flex-direction: column; gap: 15px;">
                <div>
                    <label style="display: block; margin-bottom: 6px; color: #94A3B8; font-size: 0.9rem;">Nombre de usuario</label>
                    <input type="text" name="usuario" required style="width: 100%; background-color: #0F111A; border: 1px solid #2D3348; border-radius: 8px; padding: 10px; color: #E2E8F0;">
                </div>

                <div>
                    <label style="display: block; margin-bottom: 6px; color: #94A3B8; font-size: 0.9rem;">Correo electrónico</label>
                    <input type="email" name="correo" required style="width: 100%; background-color: #0F111A; border: 1px solid #2D3348; border-radius: 8px; padding: 10px; color: #E2E8F0;">
                </div>

                <div>
                    <label style="display: block; margin-bottom: 6px; color: #94A3B8; font-size: 0.9rem;">Contraseña</label>
                    <input type="password" name="password" required style="width: 100%; background-color: #0F111A; border: 1px solid #2D3348; border-radius: 8px; padding: 10px; color: #E2E8F0;">
                </div>

                <div>
                    <label style="display: block; margin-bottom: 6px; color: #94A3B8; font-size: 0.9rem;">Confirmar contraseña</label>
                    <input type="password" name="confirmar_password" required style="width: 100%; background-color: #0F111A; border: 1px solid #2D3348; border-radius: 8px; padding: 10px; color: #E2E8F0;">
                </div>

                <button type="submit" style="background-color: #8B5CF6; color: white; border: none; padding: 12px; border-radius: 8px; font-weight: 700; cursor: pointer;">Registrarse</button>
            </form>

            <p style="text-align: center; color: #94A3B8; font-size: 0.9rem; margin-top: 18px;">
                ¿Ya tienes cuenta? <a href="login.php" style="color: #06B6D4; text-decoration: none;">Inicia sesión</a>
            </p>
        </div>
    </main>

    <?php include 'includes/footer.php'; ?>
</body>
</html>