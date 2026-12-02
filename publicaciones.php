<?php
session_start();
require_once 'api/config/db.php';

$usuarioActivo = $_SESSION['usuario_activo'] ?? null;
$usuarioIdActivo = $usuarioActivo['id'] ?? null;

$stmtPosts = $pdo->prepare("
    SELECT p.id, p.titulo, p.contenido, p.fecha, u.usuario AS autor, j.titulo AS juego_nombre,
           COALESCE((SELECT SUM(v.tipo) FROM votos v WHERE v.publicacion_id = p.id), 0) AS total_votos,
           (SELECT COUNT(*) FROM comentarios c WHERE c.publicacion_id = p.id) AS total_comentarios,
           (SELECT v2.tipo FROM votos v2 WHERE v2.publicacion_id = p.id AND v2.usuario_id = :uid LIMIT 1) AS voto_usuario
    FROM publicaciones p
    INNER JOIN usuarios u ON p.usuario_id = u.id
    INNER JOIN juegos j ON p.juego_id = j.id
    ORDER BY p.fecha DESC, p.id DESC
");
$stmtPosts->execute(['uid' => $usuarioIdActivo]);
$publicaciones = $stmtPosts->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Publicaciones - ForoXogo</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main class="container" style="max-width: 1100px; margin: 0 auto; padding: 30px 20px;">
        <h1 style="font-size: 1.8rem; margin: 0 0 24px 0;">💬 Todas las Publicaciones</h1>

        <div class="posts-list" id="publicaciones-container" style="display: flex; flex-direction: column; gap: 16px;">
            <?php foreach ($publicaciones as $post): ?>
                <?php
                    $votoUsuario = isset($post['voto_usuario']) ? (int)$post['voto_usuario'] : 0;
                    $styleUp = $votoUsuario === 1 ? 'background-color: #8B5CF6; color: white; border-color: #8B5CF6;' : 'background-color: #0F111A; color: #E2E8F0; border-color: #2D3348;';
                    $styleDown = $votoUsuario === -1 ? 'background-color: #ef4444; color: white; border-color: #ef4444;' : 'background-color: #0F111A; color: #E2E8F0; border-color: #2D3348;';
                ?>
                <article class="post" style="background-color: #1A1D2B; border: 1px solid #2D3348; border-radius: 10px; padding: 18px; display: flex; gap: 16px;">
                    <div class="post-votes" style="display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 6px; min-width: 44px;">
                        <button class="btn-upvote" data-id="<?= (int)$post['id'] ?>" data-tipo="1" style="border: 1px solid; border-radius: 6px; padding: 4px 8px; cursor: pointer; <?= $styleUp ?>">▲</button>
                        <span class="vote-count" style="font-weight: 700;"><?= (int)$post['total_votos'] ?></span>
                        <button class="btn-downvote" data-id="<?= (int)$post['id'] ?>" data-tipo="-1" style="border: 1px solid; border-radius: 6px; padding: 4px 8px; cursor: pointer; <?= $styleDown ?>">▼</button>
                    </div>
                    <div class="post-content" style="flex: 1;">
                        <div class="post-meta" style="display: flex; align-items: center; gap: 8px; font-size: 0.85rem; color: #94A3B8; margin-bottom: 8px; flex-wrap: wrap;">
                            <span style="background-color: rgba(139, 92, 246, 0.15); color: #8B5CF6; border: 1px solid rgba(139, 92, 246, 0.4); padding: 2px 8px; border-radius: 6px; font-weight: 600;"><?= htmlspecialchars($post['juego_nombre']) ?></span>
                            <span>Publicado por <a href="ver-perfil.php?usuario=<?= urlencode($post['autor']) ?>" style="color: #06B6D4; text-decoration: none; font-weight: 600;"><?= htmlspecialchars($post['autor']) ?></a></span>
                            <span>• <?= tiempoRelativo($post['fecha']) ?></span>
                            <?php if ($usuarioActivo && $usuarioActivo['usuario'] === $post['autor']): ?>
                                <a href="api/publicaciones/eliminar.php?id=<?= (int)$post['id'] ?>" style="color: #ef4444; text-decoration: none; margin-left: auto; font-weight: 600;">🗑️ Eliminar</a>
                            <?php endif; ?>
                        </div>
                        <h3 style="margin: 0 0 8px 0;"><a href="publicacion.php?id=<?= (int)$post['id'] ?>" style="color: #E2E8F0; text-decoration: none;"><?= htmlspecialchars($post['titulo']) ?></a></h3>
                        <p style="color: #CBD5E1; margin: 0 0 12px 0;"><?= nl2br(htmlspecialchars($post['contenido'])) ?></p>
                        <a href="publicacion.php?id=<?= (int)$post['id'] ?>" style="color: #94A3B8; text-decoration: none; font-size: 0.85rem;">💬 Comentarios (<?= (int)$post['total_comentarios'] ?>)</a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <p id="no-posts-msg" style="display: none; color: #94A3B8; text-align: center; padding: 30px;">
            No se encontraron publicaciones que coincidan con tu búsqueda.
        </p>
    </main>

    <?php include 'includes/footer.php'; ?>
    <script src="js/main.js"></script>
</body>
</html>