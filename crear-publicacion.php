<?php
session_start();
require_once 'api/config/db.php';

if (!isset($_SESSION['usuario_activo'])) {
    header('Location: login.php');
    exit;
}

$juegos = $pdo->query("SELECT id, titulo FROM juegos ORDER BY titulo ASC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nueva Publicación - ForoXogo</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main class="container" style="max-width: 700px; margin: 0 auto; padding: 30px 20px;">
        <div style="background-color: #1A1D2B; border: 1px solid #2D3348; border-radius: 12px; padding: 28px;">
            <h1 style="margin: 0 0 20px 0; font-size: 1.6rem;">✍️ Crear nueva publicación</h1>

            <form action="api/publicaciones/crear.php" method="POST" style="display: flex; flex-direction: column; gap: 16px;">
                <div>
                    <label style="display: block; margin-bottom: 6px; color: #94A3B8; font-size: 0.9rem;">Videojuego</label>
                    <select name="juego_id" required style="width: 100%; background-color: #0F111A; border: 1px solid #2D3348; border-radius: 8px; padding: 10px; color: #E2E8F0;">
                        <option value="" disabled selected>Elige un juego...</option>
                        <?php foreach ($juegos as $j): ?>
                            <option value="<?= (int)$j['id'] ?>"><?= htmlspecialchars($j['titulo']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label style="display: block; margin-bottom: 6px; color: #94A3B8; font-size: 0.9rem;">Título</label>
                    <input type="text" name="titulo" required placeholder="Título de tu publicación" style="width: 100%; background-color: #0F111A; border: 1px solid #2D3348; border-radius: 8px; padding: 10px; color: #E2E8F0;">
                </div>

                <div>
                    <label style="display: block; margin-bottom: 6px; color: #94A3B8; font-size: 0.9rem;">Contenido</label>
                    <textarea name="contenido" rows="6" required placeholder="Comparte tu opinión, guía o pregunta..." style="width: 100%; background-color: #0F111A; border: 1px solid #2D3348; border-radius: 8px; padding: 10px; color: #E2E8F0; font-family: inherit;"></textarea>
                </div>

                <button type="submit" style="background-color: #8B5CF6; color: white; border: none; padding: 12px; border-radius: 8px; font-weight: 700; cursor: pointer; font-size: 1rem;">Publicar</button>
            </form>
        </div>
    </main>

    <?php include 'includes/footer.php'; ?>
</body>
</html>