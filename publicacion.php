<?php
session_start();
require_once 'api/config/db.php';

$postId = (int)($_GET['id'] ?? 0);
$usuarioActivo = $_SESSION['usuario_activo'] ?? null;
$usuarioIdActivo = $usuarioActivo['id'] ?? null;

$stmtPost = $pdo->prepare("
    SELECT p.id, p.titulo, p.contenido, p.fecha, u.usuario AS autor, j.titulo AS juego_nombre,
           COALESCE((SELECT SUM(v.tipo) FROM votos v WHERE v.publicacion_id = p.id), 0) AS total_votos,
           (SELECT v2.tipo FROM votos v2 WHERE v2.publicacion_id = p.id AND v2.usuario_id = :uid LIMIT 1) AS voto_usuario
    FROM publicaciones p
    INNER JOIN usuarios u ON p.usuario_id = u.id
    INNER JOIN juegos j ON p.juego_id = j.id
    WHERE p.id = :pid
    LIMIT 1
");
$stmtPost->execute(['uid' => $usuarioIdActivo, 'pid' => $postId]);
$post = $stmtPost->fetch();

if (!$post) {
    header('Location: publicaciones.php');
    exit;
}

$stmtComentarios = $pdo->prepare("
    SELECT c.id, c.publicacion_id, c.parent_comment_id, c.contenido, c.fecha, u.usuario AS autor
    FROM comentarios c
    INNER JOIN usuarios u ON c.usuario_id = u.id
    WHERE c.publicacion_id = :pid
    ORDER BY c.fecha ASC, c.id ASC
");
$stmtComentarios->execute(['pid' => $postId]);
$todosComentarios = $stmtComentarios->fetchAll();

function renderizarComentariosRecursivos(array $comentarios, ?int $parentId, string $autorPost, ?array $usuarioActivo, int $postId): void {
    foreach ($comentarios as $c) {
        $cParent = $c['parent_comment_id'] !== null ? (int)$c['parent_comment_id'] : null;
        if ($cParent !== $parentId) continue;

        $esAutorPost = ($c['autor'] === $autorPost);
        $esPropietario = ($usuarioActivo && $usuarioActivo['usuario'] === $c['autor']);
        ?>
        <div class="comment-wrapper" style="display: flex; flex-direction: column; gap: 10px;">
            <div style="background-color: #0F111A; border: 1px solid #2D3348; border-radius: 8px; padding: 15px; display: flex; flex-direction: column; gap: 8px;">
                <div style="display: flex; justify-content: space-between; align-items: center; font-size: 0.85rem; color: #94A3B8;">
                    <div>
                        <a href="ver-perfil.php?usuario=<?= urlencode($c['autor']) ?>" style="color: #E2E8F0; font-weight: 600; text-decoration: none;"><?= htmlspecialchars($c['autor']) ?></a>
                        <?php if ($esAutorPost): ?>
                            <span style="background-color: rgba(6, 182, 212, 0.2); color: #06B6D4; border: 1px solid #06B6D4; font-size: 0.7rem; font-weight: 700; padding: 2px 6px; border-radius: 4px; margin-left: 6px;">Autor</span>
                        <?php endif; ?>
                    </div>
                    <span><?= tiempoRelativo($c['fecha']) ?></span>
                </div>

                <p style="color: #E2E8F0; font-size: 0.95rem; line-height: 1.4; margin: 0;"><?= nl2br(htmlspecialchars($c['contenido'])) ?></p>

                <div style="display: flex; justify-content: flex-end; align-items: center; gap: 12px;">
                    <?php if ($esPropietario): ?>
                        <a href="api/comentarios/eliminar.php?id=<?= (int)$c['id'] ?>&post_id=<?= $postId ?>" style="color: #ef4444; font-size: 0.8rem; font-weight: 600; text-decoration: none; margin-right: auto;">🗑️ Eliminar</a>
                    <?php endif; ?>

                    <?php if ($usuarioActivo): ?>
                        <button type="button" class="btn-toggle-reply" data-target="reply-form-<?= (int)$c['id'] ?>" style="background: transparent; border: none; color: #8B5CF6; font-size: 0.8rem; font-weight: 600; cursor: pointer;">↩ Responder</button>
                    <?php else: ?>
                        <a href="login.php" style="color: #8B5CF6; font-size: 0.8rem; font-weight: 600; text-decoration: none;">↩ Responder</a>
                    <?php endif; ?>
                </div>

                <?php if ($usuarioActivo): ?>
                    <div id="reply-form-<?= (int)$c['id'] ?>" style="display: none; margin-top: 10px;">
                        <form action="api/comentarios/crear.php" method="POST" style="display: flex; gap: 8px;">
                            <input type="hidden" name="publicacion_id" value="<?= $postId ?>">
                            <input type="hidden" name="parent_comment_id" value="<?= (int)$c['id'] ?>">
                            <input type="text" name="contenido" placeholder="Escribe tu respuesta..." required style="flex: 1; background-color: #1A1D2B; border: 1px solid #2D3348; border-radius: 6px; padding: 8px 12px; color: #E2E8F0; font-size: 0.85rem;">
                            <button type="submit" style="background-color: #8B5CF6; color: white; border: none; padding: 8px 14px; border-radius: 6px; font-weight: 600; font-size: 0.85rem; cursor: pointer;">Responder</button>
                        </form>
                    </div>
                <?php endif; ?>
            </div>

            <div style="margin-left: 25px; border-left: 2px solid #2D3348; padding-left: 15px; display: flex; flex-direction: column; gap: 10px;">
                <?php renderizarComentariosRecursivos($comentarios, (int)$c['id'], $autorPost, $usuarioActivo, $postId); ?>
            </div>
        </div>
        <?php
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($post['titulo']) ?> - ForoXogo</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main class="container" style="max-width: 900px; margin: 0 auto; padding: 30px 20px;">
        <?php
            $votoUsuario = isset($post['voto_usuario']) ? (int)$post['voto_usuario'] : 0;
            $styleUp = $votoUsuario === 1 ? 'background-color: #8B5CF6; color: white; border-color: #8B5CF6;' : 'background-color: #0F111A; color: #E2E8F0; border-color: #2D3348;';
            $styleDown = $votoUsuario === -1 ? 'background-color: #ef4444; color: white; border-color: #ef4444;' : 'background-color: #0F111A; color: #E2E8F0; border-color: #2D3348;';
        ?>
        <article class="post" style="background-color: #1A1D2B; border: 1px solid #2D3348; border-radius: 10px; padding: 22px; display: flex; gap: 18px; margin-bottom: 30px;">
            <div class="post-votes" style="display: flex; flex-direction: column; align-items: center; justify-content: flex-start; gap: 6px; min-width: 44px;">
                <button class="btn-upvote" data-id="<?= (int)$post['id'] ?>" data-tipo="1" style="border: 1px solid; border-radius: 6px; padding: 4px 8px; cursor: pointer; <?= $styleUp ?>">▲</button>
                <span class="vote-count" style="font-weight: 700;"><?= (int)$post['total_votos'] ?></span>
                <button class="btn-downvote" data-id="<?= (int)$post['id'] ?>" data-tipo="-1" style="border: 1px solid; border-radius: 6px; padding: 4px 8px; cursor: pointer; <?= $styleDown ?>">▼</button>
            </div>
            <div class="post-content" style="flex: 1;">
                <div class="post-meta" style="display: flex; align-items: center; gap: 8px; font-size: 0.85rem; color: #94A3B8; margin-bottom: 10px;">
                    <span style="background-color: rgba(139, 92, 246, 0.15); color: #8B5CF6; border: 1px solid rgba(139, 92, 246, 0.4); padding: 2px 8px; border-radius: 6px; font-weight: 600;"><?= htmlspecialchars($post['juego_nombre']) ?></span>
                    <span>Publicado por <a href="ver-perfil.php?usuario=<?= urlencode($post['autor']) ?>" style="color: #06B6D4; text-decoration: none; font-weight: 600;"><?= htmlspecialchars($post['autor']) ?></a></span>
                    <span>• <?= tiempoRelativo($post['fecha']) ?></span>
                    <?php if ($usuarioActivo && $usuarioActivo['usuario'] === $post['autor']): ?>
                        <a href="api/publicaciones/eliminar.php?id=<?= (int)$post['id'] ?>" style="color: #ef4444; text-decoration: none; margin-left: auto; font-weight: 600;">🗑️ Eliminar</a>
                    <?php endif; ?>
                </div>
                <h1 style="margin: 0 0 12px 0; font-size: 1.5rem;"><?= htmlspecialchars($post['titulo']) ?></h1>
                <p style="color: #CBD5E1; line-height: 1.6; margin: 0;"><?= nl2br(htmlspecialchars($post['contenido'])) ?></p>
            </div>
        </article>

        <section style="background-color: #1A1D2B; border: 1px solid #2D3348; border-radius: 10px; padding: 22px;">
            <h2 style="margin: 0 0 18px 0; font-size: 1.25rem;">Comentarios (<?= count($todosComentarios) ?>)</h2>

            <?php if ($usuarioActivo): ?>
                <form action="api/comentarios/crear.php" method="POST" style="margin-bottom: 25px; display: flex; flex-direction: column; gap: 10px;">
                    <input type="hidden" name="publicacion_id" value="<?= $postId ?>">
                    <textarea name="contenido" rows="3" placeholder="Escribe un comentario..." required style="width: 100%; background-color: #0F111A; border: 1px solid #2D3348; border-radius: 8px; padding: 12px; color: #E2E8F0; font-family: inherit;"></textarea>
                    <button type="submit" style="align-self: flex-end; background-color: #8B5CF6; color: white; border: none; padding: 10px 18px; border-radius: 8px; font-weight: 600; cursor: pointer;">Comentar</button>
                </form>
            <?php else: ?>
                <p style="color: #94A3B8; margin-bottom: 20px;">
                    <a href="login.php" style="color: #06B6D4; text-decoration: none; font-weight: 600;">Inicia sesión</a> para participar en la conversación.
                </p>
            <?php endif; ?>

            <div style="display: flex; flex-direction: column; gap: 14px;">
                <?php if (empty($todosComentarios)): ?>
                    <p style="color: #94A3B8;">No hay comentarios todavía. ¡Sé el primero en opinar!</p>
                <?php else: ?>
                    <?php renderizarComentariosRecursivos($todosComentarios, null, $post['autor'], $usuarioActivo, $postId); ?>
                <?php endif; ?>
            </div>
        </section>
    </main>

    <?php include 'includes/footer.php'; ?>
    <script src="js/main.js"></script>
</body>
</html>