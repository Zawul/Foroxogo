<?php
session_start();
require_once 'api/config/db.php';

if (!isset($_SESSION['usuario_activo'])) {
    header('Location: login.php');
    exit;
}

$usuarioActivo = $_SESSION['usuario_activo'];
$uid = (int)$usuarioActivo['id'];

$stmtPosts = $pdo->prepare("
    SELECT p.id, p.titulo, p.contenido, p.fecha, j.titulo AS juego_nombre,
           COALESCE((SELECT SUM(v.tipo) FROM votos v WHERE v.publicacion_id = p.id), 0) AS total_votos,
           (SELECT COUNT(*) FROM comentarios c WHERE c.publicacion_id = p.id) AS total_comentarios
    FROM publicaciones p
    INNER JOIN juegos j ON p.juego_id = j.id
    WHERE p.usuario_id = :uid
    ORDER BY p.fecha DESC
");
$stmtPosts->execute(['uid' => $uid]);
$misPublicaciones = $stmtPosts->fetchAll();

$stmtCommentsCount = $pdo->prepare("SELECT COUNT(*) FROM comentarios WHERE usuario_id = :uid");
$stmtCommentsCount->execute(['uid' => $uid]);
$totalComentarios = (int)$stmtCommentsCount->fetchColumn();

$totalLikes = array_sum(array_column($misPublicaciones, 'total_votos'));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mi Perfil - ForoXogo</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main class="container" style="max-width: 900px; margin: 0 auto; padding: 30px 20px;">
        <section style="background-color: #1A1D2B; border: 1px solid #2D3348; border-radius: 12px; padding: 25px; display: flex; align-items: center; gap: 20px; margin-bottom: 30px;">
            <div style="width: 68px; height: 68px; border-radius: 50%; background-color: #8B5CF6; display: flex; align-items: center; justify-content: center; font-size: 1.8rem; font-weight: 700;">
                <?= strtoupper(substr($usuarioActivo['usuario'], 0, 1)) ?>
            </div>
            <div>
                <h1 style="margin: 0 0 4px 0; font-size: 1.5rem;"><?= htmlspecialchars($usuarioActivo['usuario']) ?></h1>
                <p style="margin: 0 0 10px 0; color: #94A3B8; font-size: 0.9rem;"><?= htmlspecialchars($usuarioActivo['correo']) ?></p>
                <div style="display: flex; gap: 18px; font-size: 0.9rem; color: #06B6D4; font-weight: 600;">
                    <span><?= count($misPublicaciones) ?> publicaciones</span>
                    <span><?= $totalComentarios ?> comentarios</span>
                    <span><?= $totalLikes ?> puntos</span>
                </div>
            </div>
        </section>

        <h2 style="font-size: 1.3rem; margin-bottom: 16px;">Mis Publicaciones</h2>
        <div style="display: flex; flex-direction: column; gap: 14px;">
            <?php if (empty($misPublicaciones)): ?>
                <p style="color: #94A3B8;">Aún no has creado ninguna publicación.</p>
            <?php else: ?>
                <?php foreach ($misPublicaciones as $post): ?>
                    <article style="background-color: #1A1D2B; border: 1px solid #2D3348; border-radius: 10px; padding: 18px;">
                        <div style="display: flex; align-items: center; gap: 8px; font-size: 0.85rem; color: #94A3B8; margin-bottom: 8px;">
                            <span style="color: #8B5CF6; font-weight: 600;"><?= htmlspecialchars($post['juego_nombre']) ?></span>
                            <span>• <?= tiempoRelativo($post['fecha']) ?></span>
                            <a href="api/publicaciones/eliminar.php?id=<?= (int)$post['id'] ?>" style="color: #ef4444; text-decoration: none; margin-left: auto; font-weight: 600;">🗑️ Eliminar</a>
                        </div>
                        <h3 style="margin: 0 0 8px 0;"><a href="publicacion.php?id=<?= (int)$post['id'] ?>" style="color: #E2E8F0; text-decoration: none;"><?= htmlspecialchars($post['titulo']) ?></a></h3>
                        <p style="color: #CBD5E1; margin: 0 0 10px 0;"><?= nl2br(htmlspecialchars($post['contenido'])) ?></p>
                        <span style="font-size: 0.85rem; color: #94A3B8;">▲ <?= (int)$post['total_votos'] ?> • 💬 <?= (int)$post['total_comentarios'] ?></span>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </main>

    <?php include 'includes/footer.php'; ?>
</body>
</html>