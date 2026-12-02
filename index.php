<?php
session_start();
require_once 'api/config/db.php';

$usuarioActivo = $_SESSION['usuario_activo'] ?? null;
$usuarioIdActivo = $usuarioActivo['id'] ?? null;

$stmtJuegos = $pdo->query("
    SELECT j.id, j.titulo, j.categoria, j.descripcion, j.imagen, COUNT(p.id) AS total_publicaciones
    FROM juegos j
    LEFT JOIN publicaciones p ON p.juego_id = j.id
    GROUP BY j.id
    ORDER BY total_publicaciones DESC, j.titulo ASC
    LIMIT 4
");
$juegosPopulares = $stmtJuegos->fetchAll();

$stmtPosts = $pdo->prepare("
    SELECT p.id, p.titulo, p.contenido, p.fecha, u.usuario AS autor, j.titulo AS juego_nombre,
           COALESCE((SELECT SUM(v.tipo) FROM votos v WHERE v.publicacion_id = p.id), 0) AS total_votos,
           (SELECT COUNT(*) FROM comentarios c WHERE c.publicacion_id = p.id) AS total_comentarios,
           (SELECT v2.tipo FROM votos v2 WHERE v2.publicacion_id = p.id AND v2.usuario_id = :uid LIMIT 1) AS voto_usuario
    FROM publicaciones p
    INNER JOIN usuarios u ON p.usuario_id = u.id
    INNER JOIN juegos j ON p.juego_id = j.id
    ORDER BY p.fecha DESC, p.id DESC
    LIMIT 3
");
$stmtPosts->execute(['uid' => $usuarioIdActivo]);
$ultimasPublicaciones = $stmtPosts->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ForoXogo - Comunidad de Videojuegos</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main class="container" style="max-width: 1100px; margin: 0 auto; padding: 30px 20px;">
        <section class="hero" style="background: linear-gradient(135deg, #1A1D2B 0%, #23283B 100%); border: 1px solid #2D3348; border-radius: 12px; padding: 40px 30px; text-align: center; margin-bottom: 40px;">
            <h1 style="font-size: 2.2rem; margin: 0 0 12px 0;">Bienvenido a <span style="color: #06B6D4;">ForoXogo</span></h1>
            <p style="color: #94A3B8; font-size: 1.05rem; max-width: 650px; margin: 0 auto 24px auto;">
                Tu punto de encuentro para debatir sobre videojuegos, compartir guías, descubrir comunidades y opinar sin ruido.
            </p>
            <div style="display: flex; justify-content: center; gap: 12px; flex-wrap: wrap;">
                <a href="juegos.php" style="background-color: #06B6D4; color: #0F111A; padding: 10px 20px; border-radius: 8px; text-decoration: none; font-weight: 700;">Explorar Juegos</a>
                <a href="publicaciones.php" style="background-color: #1A1D2B; border: 1px solid #8B5CF6; color: #E2E8F0; padding: 10px 20px; border-radius: 8px; text-decoration: none; font-weight: 600;">Ver Publicaciones</a>
            </div>
        </section>

        <section style="margin-bottom: 45px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h2 style="font-size: 1.4rem; margin: 0;">🔥 Juegos Populares</h2>
                <a href="juegos.php" style="color: #06B6D4; text-decoration: none; font-size: 0.9rem; font-weight: 600;">Ver todos →</a>
            </div>

            <div class="games-grid" id="popular-games-container" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 20px;">
                <?php foreach ($juegosPopulares as $juego): ?>
                    <article class="game-card" onclick="window.location.href='juego.php?id=<?= (int)$juego['id'] ?>'" style="background-color: #1A1D2B; border: 1px solid #2D3348; border-radius: 10px; overflow: hidden; cursor: pointer; transition: transform 0.15s ease;">
                        <div class="game-image" style="height: 160px; background-color: #141722;">
                            <img src="<?= htmlspecialchars($juego['imagen']) ?>" alt="<?= htmlspecialchars($juego['titulo']) ?>" style="width: 100%; height: 100%; object-fit: cover;">
                        </div>
                        <div class="game-info" style="padding: 15px;">
                            <span style="font-size: 0.8rem; color: #06B6D4; font-weight: 600;"><?= htmlspecialchars($juego['categoria']) ?></span>
                            <h3 style="margin: 6px 0; font-size: 1.1rem;"><?= htmlspecialchars($juego['titulo']) ?></h3>
                            <p style="font-size: 0.85rem; color: #94A3B8; margin-bottom: 10px; line-height: 1.4;"><?= htmlspecialchars($juego['descripcion']) ?></p>
                            <span style="font-size: 0.8rem; color: #8B5CF6; font-weight: 600;"><?= (int)$juego['total_publicaciones'] ?> publicaciones</span>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>

        <section>
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h2 style="font-size: 1.4rem; margin: 0;">💬 Últimas Publicaciones</h2>
                <a href="publicaciones.php" style="color: #06B6D4; text-decoration: none; font-size: 0.9rem; font-weight: 600;">Ver todas →</a>
            </div>

            <div class="posts-list" style="display: flex; flex-direction: column; gap: 16px;">
                <?php foreach ($ultimasPublicaciones as $post): ?>
                    <?php
                        $votoUsuario = isset($post['voto_usuario']) ? (int)$post['voto_usuario'] : 0;
                        $styleUp = $votoUsuario === 1 ? 'background-color: #8B5CF6; color: white; border-color: #8B5CF6;' : 'background-color: #0F111A; color: #E2E8F0; border-color: #2D3348;';
                        $styleDown = $votoUsuario === -1 ? 'background-color: #ef4444; color: white; border-color: #ef4444;' : 'background-color: #0F111A; color: #E2E8F0; border-color: #2D3348;';
                    ?>
                    <article class="post" style="background-color: #1A1D2B; border: 1px solid #2D3348; border-radius: 10px; padding: 18px; display: flex; gap: 16px;">
                        <div class="post-votes" style="display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 6px; min-width: 44px;">
                            <button class="btn-upvote" data-id="<?= (int)$post['id'] ?>" data-tipo="1" style="border: 1px solid; border-radius: 6px; padding: 4px 8px; cursor: pointer; <?= $styleUp ?>">▲</button>
                            <span class="vote-count" style="font-weight: 700; font-size: 0.95rem;"><?= (int)$post['total_votos'] ?></span>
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
                            <h3 style="margin: 0 0 8px 0; font-size: 1.15rem;">
                                <a href="publicacion.php?id=<?= (int)$post['id'] ?>" style="color: #E2E8F0; text-decoration: none;"><?= htmlspecialchars($post['titulo']) ?></a>
                            </h3>
                            <p style="color: #CBD5E1; font-size: 0.95rem; line-height: 1.5; margin: 0 0 12px 0;"><?= nl2br(htmlspecialchars($post['contenido'])) ?></p>
                            <div class="post-actions">
                                <a href="publicacion.php?id=<?= (int)$post['id'] ?>" style="color: #94A3B8; text-decoration: none; font-size: 0.85rem;">💬 Comentarios (<?= (int)$post['total_comentarios'] ?>)</a>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    </main>

    <?php include 'includes/footer.php'; ?>
    <script src="js/main.js"></script>
</body>
</html>