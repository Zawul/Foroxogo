<?php
session_start();
require_once 'api/config/db.php';

if (!isset($_SESSION['usuario_activo'])) {
    header('Location: login.php');
    exit;
}

$uid = (int)$_SESSION['usuario_activo']['id'];

$stmtUser = $pdo->prepare("SELECT id, usuario, correo, avatar FROM usuarios WHERE id = :uid LIMIT 1");
$stmtUser->execute(['uid' => $uid]);
$datosUsuario = $stmtUser->fetch();

if (!$datosUsuario) {
    header('Location: api/auth/logout.php');
    exit;
}

$_SESSION['usuario_activo']['usuario'] = $datosUsuario['usuario'];
$_SESSION['usuario_activo']['avatar'] = $datosUsuario['avatar'];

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
$error = $_GET['error'] ?? null;
$ok = isset($_GET['ok']);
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
        <?php if ($ok): ?>
            <div style="background-color: rgba(16, 185, 129, 0.15); border: 1px solid #10b981; color: #6ee7b7; padding: 12px 16px; border-radius: 8px; margin-bottom: 20px; font-size: 0.9rem;">
                Perfil actualizado correctamente.
            </div>
        <?php elseif ($error): ?>
            <div style="background-color: rgba(239, 68, 68, 0.15); border: 1px solid #ef4444; color: #fca5a5; padding: 12px 16px; border-radius: 8px; margin-bottom: 20px; font-size: 0.9rem;">
                <?php
                    if ($error === 'usuario_ocupado') echo 'Ese nombre de usuario ya está en uso.';
                    elseif ($error === 'formato_imagen') echo 'Formato de imagen no válido (usa JPG, PNG, WEBP o GIF).';
                    else echo 'El nombre de usuario debe tener al menos 3 caracteres.';
                ?>
            </div>
        <?php endif; ?>

        <section style="background-color: #1A1D2B; border: 1px solid #2D3348; border-radius: 12px; padding: 25px; margin-bottom: 30px;">
            <div style="display: flex; align-items: center; justify-content: space-between; gap: 20px; flex-wrap: wrap;">
                <div style="display: flex; align-items: center; gap: 20px;">
                    <?php if (!empty($datosUsuario['avatar'])): ?>
                        <img src="<?= htmlspecialchars($datosUsuario['avatar']) ?>" alt="Avatar" style="width: 72px; height: 72px; border-radius: 50%; object-fit: cover; border: 2px solid #8B5CF6;">
                    <?php else: ?>
                        <div style="width: 72px; height: 72px; border-radius: 50%; background-color: #8B5CF6; display: flex; align-items: center; justify-content: center; font-size: 1.9rem; font-weight: 700;">
                            <?= strtoupper(substr($datosUsuario['usuario'], 0, 1)) ?>
                        </div>
                    <?php endif; ?>

                    <div>
                        <h1 style="margin: 0 0 10px 0; font-size: 1.6rem;"><?= htmlspecialchars($datosUsuario['usuario']) ?></h1>
                        <div style="display: flex; gap: 18px; font-size: 0.9rem; color: #06B6D4; font-weight: 600; flex-wrap: wrap;">
                            <span><?= count($misPublicaciones) ?> publicaciones</span>
                            <span><?= $totalComentarios ?> comentarios</span>
                            <span><?= $totalLikes ?> puntos</span>
                        </div>
                    </div>
                </div>

                <button type="button" id="btn-toggle-editar-perfil" style="background-color: #0F111A; border: 1px solid #8B5CF6; color: #E2E8F0; padding: 9px 16px; border-radius: 8px; font-weight: 600; cursor: pointer; font-size: 0.9rem;">
                    ✏️ Editar perfil
                </button>
            </div>

            <!-- Menú desplegable de edición de perfil -->
            <div id="menu-editar-perfil" style="display: <?= $error ? 'block' : 'none' ?>; margin-top: 24px; padding-top: 22px; border-top: 1px solid #2D3348;">
                <h2 style="margin: 0 0 16px 0; font-size: 1.15rem; color: #E2E8F0;">Opciones de perfil</h2>

                <form action="api/usuarios/editar-perfil.php" method="POST" enctype="multipart/form-data" style="display: flex; flex-direction: column; gap: 16px;">
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 16px;">
                        <div>
                            <label style="display: block; margin-bottom: 6px; color: #94A3B8; font-size: 0.9rem;">Nombre de usuario</label>
                            <input type="text" name="usuario" value="<?= htmlspecialchars($datosUsuario['usuario']) ?>" required minlength="3" style="width: 100%; background-color: #0F111A; border: 1px solid #2D3348; border-radius: 8px; padding: 10px; color: #E2E8F0;">
                        </div>

                        <div>
                            <label style="display: block; margin-bottom: 6px; color: #94A3B8; font-size: 0.9rem;">Nueva contraseña (opcional)</label>
                            <input type="password" name="nueva_password" placeholder="Dejar en blanco para no cambiar" style="width: 100%; background-color: #0F111A; border: 1px solid #2D3348; border-radius: 8px; padding: 10px; color: #E2E8F0;">
                        </div>
                    </div>

                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 16px;">
                        <div>
                            <label style="display: block; margin-bottom: 6px; color: #94A3B8; font-size: 0.9rem;">Subir foto de perfil</label>
                            <input type="file" name="avatar_file" accept="image/jpeg,image/png,image/webp,image/gif" style="width: 100%; background-color: #0F111A; border: 1px solid #2D3348; border-radius: 8px; padding: 8px; color: #94A3B8; font-size: 0.85rem;">
                        </div>

                        <div>
                            <label style="display: block; margin-bottom: 6px; color: #94A3B8; font-size: 0.9rem;">O enlace (URL) de imagen</label>
                            <input type="url" name="avatar_url" placeholder="https://..." style="width: 100%; background-color: #0F111A; border: 1px solid #2D3348; border-radius: 8px; padding: 10px; color: #E2E8F0;">
                        </div>
                    </div>

                    <?php if (!empty($datosUsuario['avatar'])): ?>
                        <label style="display: inline-flex; align-items: center; gap: 8px; color: #94A3B8; font-size: 0.85rem; cursor: pointer;">
                            <input type="checkbox" name="eliminar_avatar" value="1">
                            Restaurar avatar inicial (quitar foto actual)
                        </label>
                    <?php endif; ?>

                    <div style="display: flex; gap: 10px; justify-content: flex-end;">
                        <button type="button" id="btn-cancelar-editar-perfil" style="background-color: transparent; border: 1px solid #2D3348; color: #94A3B8; padding: 10px 16px; border-radius: 8px; cursor: pointer; font-weight: 600;">Cancelar</button>
                        <button type="submit" style="background-color: #8B5CF6; color: white; border: none; padding: 10px 18px; border-radius: 8px; font-weight: 700; cursor: pointer;">Guardar cambios</button>
                    </div>
                </form>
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
    <script src="js/main.js"></script>
    <script>
        document.addEventListener("DOMContentLoaded", () => {
            const btnToggle = document.getElementById("btn-toggle-editar-perfil");
            const btnCancelar = document.getElementById("btn-cancelar-editar-perfil");
            const menu = document.getElementById("menu-editar-perfil");

            if (btnToggle && menu) {
                btnToggle.addEventListener("click", () => {
                    menu.style.display = menu.style.display === "none" ? "block" : "none";
                });
            }

            if (btnCancelar && menu) {
                btnCancelar.addEventListener("click", () => {
                    menu.style.display = "none";
                });
            }
        });
    </script>
</body>
</html>