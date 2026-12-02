<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$paginaActual = basename($_SERVER['PHP_SELF']);
$esPaginaConBuscador = in_array($paginaActual, ['juegos.php', 'publicaciones.php']);
$usuarioActivo = $_SESSION['usuario_activo'] ?? null;
?>
<header class="navbar" style="background-color: #1A1D2B; border-bottom: 1px solid #2D3348; padding: 15px 30px; display: flex; justify-content: space-between; align-items: center;">
    <div class="nav-brand" style="display: flex; align-items: center; gap: 20px;">
        <a href="index.php" style="color: #06B6D4; font-size: 1.5rem; font-weight: 700; text-decoration: none;">ForoXogo</a>
        <nav style="display: flex; gap: 15px;">
            <a href="index.php" style="color: <?= $paginaActual === 'index.php' ? '#E2E8F0' : '#94A3B8' ?>; text-decoration: none;">Inicio</a>
            <a href="juegos.php" style="color: <?= $paginaActual === 'juegos.php' ? '#E2E8F0' : '#94A3B8' ?>; text-decoration: none;">Juegos</a>
            <a href="publicaciones.php" style="color: <?= $paginaActual === 'publicaciones.php' ? '#E2E8F0' : '#94A3B8' ?>; text-decoration: none;">Publicaciones</a>
        </nav>
    </div>

    <?php if ($esPaginaConBuscador): ?>
        <div class="nav-search" style="flex: 1; max-width: 400px; margin: 0 30px;">
            <input type="text" id="global-search" placeholder="Buscar..." style="width: 100%; background-color: #0F111A; border: 1px solid #2D3348; border-radius: 8px; padding: 8px 12px; color: #E2E8F0; font-size: 0.9rem;">
        </div>
    <?php else: ?>
        <div style="flex: 1;"></div>
    <?php endif; ?>

    <div class="nav-auth" style="display: flex; gap: 10px; align-items: center;" id="nav-auth-container">
        <?php if ($usuarioActivo): ?>
            <a href="crear-publicacion.php" style="background-color: #8B5CF6; color: white; padding: 8px 14px; border-radius: 6px; text-decoration: none; font-size: 0.9rem; font-weight: 600;">+ Publicar</a>
            <a href="perfil.php" style="color: #E2E8F0; text-decoration: none; font-weight: 600; margin-left: 5px;">👤 <?= htmlspecialchars($usuarioActivo['usuario']) ?></a>
            <a href="api/auth/logout.php" style="background-color: transparent; border: 1px solid #ef4444; color: #ef4444; padding: 6px 12px; border-radius: 6px; text-decoration: none; font-size: 0.85rem; font-weight: 600; margin-left: 8px;">Cerrar sesión</a>
        <?php else: ?>
            <a href="login.php" style="color: #E2E8F0; text-decoration: none; padding: 8px 14px;">Iniciar Sesión</a>
            <a href="registro.php" style="background-color: #8B5CF6; color: white; padding: 8px 14px; border-radius: 6px; text-decoration: none; font-weight: 600;">Registrarse</a>
        <?php endif; ?>
    </div>
</header>