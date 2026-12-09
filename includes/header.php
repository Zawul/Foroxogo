<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$usuarioSesion = $_SESSION['usuario_activo'] ?? null;
$sesionActiva = is_array($usuarioSesion) && !empty($usuarioSesion['id']);

$headerNombre = '';
$headerCorreo = '';
$headerAvatar = '';
$headerIniciales = '';
$headerNivel = 1;
$headerRango = 'Novato';
$headerRol = 'usuario';
$headerEsAdmin = false;

if ($sesionActiva) {
    $uidHeader = (int)$usuarioSesion['id'];
    $headerNombre = (string)($usuarioSesion['usuario'] ?? 'Usuario');
    $headerCorreo = (string)($usuarioSesion['correo'] ?? '');
    $headerAvatar = (string)($usuarioSesion['avatar'] ?? '');
    $headerRol = strtolower((string)($usuarioSesion['rol'] ?? 'usuario'));

    if (isset($pdo) && $pdo instanceof PDO) {
        try {
            $tieneColRolHdr = (bool)$pdo->query("SHOW COLUMNS FROM usuarios LIKE 'rol'")->fetch();
            $selRolHdr = $tieneColRolHdr ? ', rol' : '';

            $stmtHdrUser = $pdo->prepare("SELECT usuario, correo, avatar{$selRolHdr} FROM usuarios WHERE id = :uid LIMIT 1");
            $stmtHdrUser->execute(['uid' => $uidHeader]);
            $filaHdrUser = $stmtHdrUser->fetch();

            if ($filaHdrUser) {
                $headerNombre = (string)($filaHdrUser['usuario'] ?? $headerNombre);
                $headerCorreo = (string)($filaHdrUser['correo'] ?? $headerCorreo);
                $headerAvatar = (string)($filaHdrUser['avatar'] ?? '');
                if ($tieneColRolHdr && isset($filaHdrUser['rol'])) {
                    $headerRol = strtolower((string)$filaHdrUser['rol']);
                    $_SESSION['usuario_activo']['rol'] = $headerRol;
                }
                $_SESSION['usuario_activo']['usuario'] = $headerNombre;
                $_SESSION['usuario_activo']['avatar'] = $headerAvatar;
                if ($headerCorreo !== '') {
                    $_SESSION['usuario_activo']['correo'] = $headerCorreo;
                }
            }

            $stmtHdrPubs = $pdo->prepare("SELECT COUNT(*) FROM publicaciones WHERE usuario_id = :uid");
            $stmtHdrPubs->execute(['uid' => $uidHeader]);
            $pubsHdr = (int)$stmtHdrPubs->fetchColumn();

            $stmtHdrComms = $pdo->prepare("SELECT COUNT(*) FROM comentarios WHERE usuario_id = :uid");
            $stmtHdrComms->execute(['uid' => $uidHeader]);
            $commsHdr = (int)$stmtHdrComms->fetchColumn();

            $stmtHdrVotos = $pdo->prepare("
                SELECT COALESCE(SUM(v.tipo), 0)
                FROM votos v
                INNER JOIN publicaciones p ON p.id = v.publicacion_id
                WHERE p.usuario_id = :uid
            ");
            $stmtHdrVotos->execute(['uid' => $uidHeader]);
            $votosHdr = (int)$stmtHdrVotos->fetchColumn();

            $xpHdr = ($pubsHdr * 20) + ($commsHdr * 5) + max(0, $votosHdr * 2);
            $headerNivel = (int)floor($xpHdr / 100) + 1;

            $rangosHdr = [
                1 => 'Novato',
                2 => 'Explorador',
                3 => 'Aventurero',
                4 => 'Estratega',
                5 => 'Veterano',
                7 => 'Leyenda',
            ];
            foreach ($rangosHdr as $lvl => $nombreRango) {
                if ($headerNivel >= $lvl) {
                    $headerRango = $nombreRango;
                }
            }
        } catch (Throwable $e) {
            // Mantiene los valores de sesión si alguna consulta falla
        }
    }

    $headerEsAdmin = ($headerRol === 'admin');
    $headerIniciales = mb_strtoupper(mb_substr($headerNombre, 0, 2, 'UTF-8'), 'UTF-8');
    if ($headerIniciales === '') {
        $headerIniciales = 'U';
    }
}

$paginaActual = basename($_SERVER['PHP_SELF'] ?? 'index.php');
$terminoBusqueda = trim($_GET['q'] ?? '');
?>
<link rel="stylesheet" href="css/header.css">

<header class="fx-header">
    <div class="fx-header-inner">
        <div class="fx-header-izq">
            <a href="index.php" class="fx-logo">ForoXogo</a>

            <nav class="fx-nav" aria-label="Navegación principal">
                <a href="index.php" class="fx-nav-link <?= $paginaActual === 'index.php' ? 'active' : '' ?>">Inicio</a>
                <a href="juegos.php" class="fx-nav-link <?= $paginaActual === 'juegos.php' ? 'active' : '' ?>">Juegos</a>
                <a href="foros.php" class="fx-nav-link <?= in_array($paginaActual, ['foros.php', 'foro.php', 'moderacion.php', 'crear-comunidad.php'], true) ? 'active' : '' ?>">Foros</a>
                <a href="publicaciones.php" class="fx-nav-link <?= $paginaActual === 'publicaciones.php' ? 'active' : '' ?>">Publicaciones</a>
            </nav>
        </div>

        <div class="fx-header-der">
            <form action="buscar.php" method="GET" class="fx-search-form" role="search">
                <input
                    type="search"
                    name="q"
                    value="<?= htmlspecialchars($terminoBusqueda) ?>"
                    placeholder="Buscar..."
                    aria-label="Buscar en ForoXogo"
                    class="fx-search-input"
                >
            </form>

            <?php if ($sesionActiva): ?>
                <a href="crear-publicacion.php" class="fx-btn-publicar">+ Publicar</a>

                <div class="fx-user-menu-wrap" id="fxUserMenuWrap">
                    <button
                        type="button"
                        id="fxUserPillBtn"
                        class="fx-user-pill"
                        aria-haspopup="menu"
                        aria-expanded="false"
                        aria-controls="fxUserDropdown"
                    >
                        <?php if ($headerAvatar !== ''): ?>
                            <img src="<?= htmlspecialchars($headerAvatar) ?>" alt="Avatar de <?= htmlspecialchars($headerNombre) ?>" class="fx-pill-avatar-img">
                        <?php else: ?>
                            <span class="fx-pill-avatar-inicial"><?= htmlspecialchars($headerIniciales) ?></span>
                        <?php endif; ?>

                        <span class="fx-pill-nombre"><?= htmlspecialchars($headerNombre) ?></span>

                        <svg class="fx-pill-flecha" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                            <path d="M5 7.5L10 12.5L15 7.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </button>

                    <div id="fxUserDropdown" class="fx-dropdown" role="menu" aria-labelledby="fxUserPillBtn" hidden>
                        <div class="fx-dropdown-header">
                            <?php if ($headerAvatar !== ''): ?>
                                <img src="<?= htmlspecialchars($headerAvatar) ?>" alt="Avatar de <?= htmlspecialchars($headerNombre) ?>" class="fx-dd-avatar-img">
                            <?php else: ?>
                                <div class="fx-dd-avatar-inicial"><?= htmlspecialchars($headerIniciales) ?></div>
                            <?php endif; ?>

                            <div class="fx-dd-identidad">
                                <div class="fx-dd-nombre"><?= htmlspecialchars($headerNombre) ?></div>
                                <?php if ($headerCorreo !== ''): ?>
                                    <div class="fx-dd-correo"><?= htmlspecialchars($headerCorreo) ?></div>
                                <?php endif; ?>
                                <span class="fx-dd-nivel">Nivel <?= (int)$headerNivel ?> &middot; <?= htmlspecialchars($headerRango) ?></span>
                            </div>
                        </div>

                        <hr class="fx-dd-separador">

                        <div class="fx-dd-lista">
                            <?php if ($headerEsAdmin): ?>
                                <a href="admin.php" class="fx-dd-item" role="menuitem">
                                    <svg class="fx-dd-icono" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                                        <path d="M10 2.5L16 5V9.8C16 13.5 13.5 16.5 10 17.5C6.5 16.5 4 13.5 4 9.8V5L10 2.5Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/>
                                        <path d="M7.5 10L9.2 11.7L12.8 8.2" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                                    </svg>
                                    <span>Panel de administración</span>
                                </a>
                            <?php endif; ?>

                            <a href="perfil.php" class="fx-dd-item" role="menuitem">
                                <svg class="fx-dd-icono" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                                    <path d="M10 10.5C12.2091 10.5 14 8.70914 14 6.5C14 4.29086 12.2091 2.5 10 2.5C7.79086 2.5 6 4.29086 6 6.5C6 8.70914 7.79086 10.5 10 10.5Z" stroke="currentColor" stroke-width="1.6"/>
                                    <path d="M3.5 17.25C3.5 14.3505 6.41015 12 10 12C13.5899 12 16.5 14.3505 16.5 17.25" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>
                                </svg>
                                <span>Mi perfil</span>
                            </a>

                            <a href="perfil.php#tab-publicaciones" class="fx-dd-item" role="menuitem">
                                <svg class="fx-dd-icono" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                                    <path d="M5.5 3.5H12.5L15.5 6.5V16.5H5.5V3.5Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/>
                                    <path d="M8 9.5H13M8 12.5H13" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>
                                </svg>
                                <span>Mis publicaciones</span>
                            </a>

                            <a href="editar-perfil.php" class="fx-dd-item" role="menuitem">
                                <svg class="fx-dd-icono" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                                    <path d="M12.8 3.7L16.3 7.2L7.5 16H4V12.5L12.8 3.7Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/>
                                </svg>
                                <span>Editar perfil</span>
                            </a>

                            <a href="crear-publicacion.php" class="fx-dd-item" role="menuitem">
                                <svg class="fx-dd-icono" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                                    <path d="M10 4.5V15.5M4.5 10H15.5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>
                                </svg>
                                <span>Crear publicación</span>
                            </a>
                        </div>

                        <hr class="fx-dd-separador">

                        <a href="api/auth/logout.php" class="fx-dd-item fx-dd-salir" role="menuitem">
                            <svg class="fx-dd-icono" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                                <path d="M8 4.5H5C4.17157 4.5 3.5 5.17157 3.5 6V14C3.5 14.8284 4.17157 15.5 5 15.5H8" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>
                                <path d="M12.5 13L16 10L12.5 7M15.5 10H8" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                            <span>Cerrar sesión</span>
                        </a>
                    </div>
                </div>
            <?php else: ?>
                <div class="fx-auth-acciones">
                    <a href="login.php" class="fx-btn-login">Iniciar sesión</a>
                    <a href="registro.php" class="fx-btn-registro">Registrarse</a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</header>

<script src="js/header.js"></script>