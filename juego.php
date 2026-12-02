<?php
session_start();
require_once 'api/config/db.php';

$juegoId = (int)($_GET['id'] ?? 0);
$usuarioActivo = $_SESSION['usuario_activo'] ?? null;
$usuarioIdActivo = $usuarioActivo['id'] ?? null;

$stmtJuego = $pdo->prepare("SELECT * FROM juegos WHERE id = :id LIMIT 1");
$stmtJuego->execute(['id' => $juegoId]);
$juego = $stmtJuego->fetch();

if (!$juego) {
    header('Location: juegos.php');
    exit;
}

$stmtPosts = $pdo->prepare("
    SELECT p.id, p.titulo, p.contenido, p.fecha, u.usuario AS autor,
           COALESCE((SELECT SUM(v.tipo) FROM votos v WHERE v.publicacion_id = p.id), 0) AS total_votos,
           (SELECT COUNT(*) FROM comentarios c WHERE c.publicacion_id = p.id) AS total_comentarios,
           (SELECT v2.tipo FROM votos v2 WHERE v2.publicacion_id = p.id AND v2.usuario_id = :uid LIMIT 1) AS voto_usuario
    FROM publicaciones p
    INNER JOIN usuarios u ON p.usuario_id = u.id
    WHERE p.juego_id = :jid
    ORDER BY p.fecha DESC, p.id DESC
");
$stmtPosts->execute(['uid' => $usuarioIdActivo, 'jid' => $juegoId]);
$publicaciones = $stmtPosts->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($juego['titulo']) ?> - ForoXogo</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main class="container" style="max-width: 1100px; margin: 0 auto; padding: 30px 20px;">
        <section style="background-color: #1A1D2B; border: 1px solid #2D3348; border-radius: 12px; padding: 25px; display: flex; gap: 24px; align-items: center; margin-bottom: 30px; flex-wrap: wrap;">
            <img src="<?= htmlspecialchars($juego['imagen']) ?>" alt="<?= htmlspecialchars($juego['titulo']) ?>" style="width: 130px; height: 170px; object-fit: cover; border-radius: 8px;">
            <div style="flex: 1; min-width: 240px;">
                <span style="color: #06B6D4; font-size: 0.85rem; font-weight: 700;"><?= htmlspecialchars($juego['categoria']) ?></span>
                <h1 style="margin: 6px 0 10px 0; font-size: 1.9rem;"><?= htmlspecialchars($juego['titulo']) ?></h1>
                <p style="color: #94A3B8; margin: 0 0 12px 0; line-height: 1.5;"><?= htmlspecialchars($juego['descripcion']) ?></p>
                <span style="color: #8B5CF6; font-weight: 600; font-size: 0.9rem;"><?= count($publicaciones) ?> publicaciones en esta comunidad</span>
            </div>
        </section>

        <div class="posts-list" style="display: flex; flex-direction: column; gap: 16px;">
            <?php if (empty($publicaciones)): ?>
                <p style="color: #94A3B8;">Aún no hay publicaciones para este juego.</p>
            <?php else: ?>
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
                            <div class="post-meta" style="display: flex; align-items: center; gap: 8px; font-size: 0.85rem; color: #94A3B8; margin-bottom: 8px;">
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
            <?php endif; ?>
        </div>
    </main>

    <?php include 'includes/footer.php'; ?>
    <script src="js/main.js"></script>
</body>
</html>