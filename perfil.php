<?php
session_start();
require_once 'api/config/db.php';

if (!isset($_SESSION['usuario_activo'])) {
    header('Location: login.php');
    exit;
}

$uid = (int)$_SESSION['usuario_activo']['id'];

$stmtUser = $pdo->prepare("SELECT id, usuario, avatar, bio, fecha_registro FROM usuarios WHERE id = :uid LIMIT 1");
$stmtUser->execute(['uid' => $uid]);
$datosUsuario = $stmtUser->fetch();

if (!$datosUsuario) {
    header('Location: api/auth/logout.php');
    exit;
}

$_SESSION['usuario_activo']['usuario'] = $datosUsuario['usuario'];
$_SESSION['usuario_activo']['avatar'] = $datosUsuario['avatar'];

// Publicaciones del usuario con votos y comentarios
$stmtPosts = $pdo->prepare("
    SELECT p.id, p.titulo, p.contenido, p.fecha, j.id AS juego_id, j.titulo AS juego_nombre,
           COALESCE((SELECT SUM(v.tipo) FROM votos v WHERE v.publicacion_id = p.id), 0) AS total_votos,
           (SELECT COUNT(*) FROM comentarios c WHERE c.publicacion_id = p.id) AS total_comentarios
    FROM publicaciones p
    INNER JOIN juegos j ON p.juego_id = j.id
    WHERE p.usuario_id = :uid
    ORDER BY p.fecha DESC, p.id DESC
");
$stmtPosts->execute(['uid' => $uid]);
$misPublicaciones = $stmtPosts->fetchAll();

// Comentarios del usuario
$stmtComments = $pdo->prepare("
    SELECT c.id, c.publicacion_id, c.contenido, c.fecha, p.titulo AS post_titulo, j.titulo AS juego_nombre
    FROM comentarios c
    INNER JOIN publicaciones p ON c.publicacion_id = p.id
    INNER JOIN juegos j ON p.juego_id = j.id
    WHERE c.usuario_id = :uid
    ORDER BY c.fecha DESC, c.id DESC
");
$stmtComments->execute(['uid' => $uid]);
$misComentarios = $stmtComments->fetchAll();

// Comunidades del usuario (creador siempre primero)
$comunidadesPerfilTodas = [];
$comunidadesSidebar = [];
try {
    $stmtComPerfil = $pdo->prepare("
        SELECT c.id, c.slug, c.nombre, c.icono, c.icono_color, cm.rol, cm.visible_en_perfil,
               (SELECT COUNT(*) FROM comunidad_miembros cm2 WHERE cm2.comunidad_id = c.id AND cm2.expulsado = 0) AS total_miembros
        FROM comunidad_miembros cm
        INNER JOIN comunidades c ON cm.comunidad_id = c.id
        WHERE cm.usuario_id = :uid AND cm.expulsado = 0
        ORDER BY (cm.rol = 'creador') DESC, total_miembros DESC, c.nombre ASC
    ");
    $stmtComPerfil->execute(['uid' => $uid]);
    $comunidadesPerfilTodas = $stmtComPerfil->fetchAll();
    $comunidadesSidebar = array_slice($comunidadesPerfilTodas, 0, 4);
} catch (Throwable $e) {
    $comunidadesPerfilTodas = [];
    $comunidadesSidebar = [];
}

$totalPublicaciones = count($misPublicaciones);
$totalComentarios = count($misComentarios);
$totalLikes = array_sum(array_column($misPublicaciones, 'total_votos'));

// Juegos activos (donde ha publicado o comentado)
$stmtJuegosActivos = $pdo->prepare("
    SELECT j.id, j.titulo,
           (
               (SELECT COUNT(*) FROM publicaciones p WHERE p.juego_id = j.id AND p.usuario_id = :uid1) +
               (SELECT COUNT(*) FROM comentarios c INNER JOIN publicaciones p2 ON c.publicacion_id = p2.id WHERE p2.juego_id = j.id AND c.usuario_id = :uid2)
           ) AS actividad
    FROM juegos j
    HAVING actividad > 0
    ORDER BY actividad DESC, j.titulo ASC
");
$stmtJuegosActivos->execute(['uid1' => $uid, 'uid2' => $uid]);
$juegosFavoritos = $stmtJuegosActivos->fetchAll();
$totalJuegosActivos = count($juegosFavoritos);

// Cálculo de XP (20 por publicación, 5 por comentario, 2 por voto recibido) y nivel (cada 100 XP)
$xpTotal = ($totalPublicaciones * 20) + ($totalComentarios * 5) + max(0, $totalLikes * 2);
$nivelActual = (int)floor($xpTotal / 100) + 1;
$xpEnNivel = $xpTotal % 100;
$xpParaSiguiente = 100;
$porcentajeXp = min(100, max(0, $xpEnNivel));

$rangos = [
    1 => 'Novato',
    2 => 'Explorador',
    3 => 'Aventurero',
    4 => 'Estratega',
    5 => ' Veterano',
    7 => 'Leyenda',
];
$rangoNombre = 'Novato';
foreach ($rangos as $lvl => $nombreRango) {
    if ($nivelActual >= $lvl) {
        $rangoNombre = trim($nombreRango);
    }
}

// Insignias configurables
$insignias = [
    [
        'titulo'      => 'Primera publicación',
        'descripcion' => 'Crea al menos 1 publicación',
        'desbloqueada' => $totalPublicaciones >= 1,
        'icono'       => '★'
    ],
    [
        'titulo'      => 'Conversador',
        'descripcion' => 'Escribe 10 o más comentarios',
        'desbloqueada' => $totalComentarios >= 10,
        'icono'       => '💬'
    ],
    [
        'titulo'      => 'Popular',
        'descripcion' => 'Consigue 50 o más puntos en posts',
        'desbloqueada' => $totalLikes >= 50,
        'icono'       => '🔥'
    ],
];

// Fecha de alta formateada en español
$meses = [
    1 => 'enero', 2 => 'febrero', 3 => 'marzo', 4 => 'abril',
    5 => 'mayo', 6 => 'junio', 7 => 'julio', 8 => 'agosto',
    9 => 'septiembre', 10 => 'octubre', 11 => 'noviembre', 12 => 'diciembre'
];
$tsRegistro = !empty($datosUsuario['fecha_registro']) ? strtotime($datosUsuario['fecha_registro']) : time();
$miembroDesde = $meses[(int)date('n', $tsRegistro)] . ' de ' . date('Y', $tsRegistro);

$error = $_GET['error'] ?? null;
$ok = isset($_GET['ok']);
$urlPerfilPublico = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http')
    . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')
    . rtrim(dirname($_SERVER['PHP_SELF'] ?? '/'), '/\\')
    . '/ver-perfil.php?usuario=' . urlencode($datosUsuario['usuario']);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mi Perfil - ForoXogo</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/perfil.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main class="perfil-main">
        <?php if ($ok): ?>
            <div class="perfil-alerta perfil-alerta-ok">
                Perfil actualizado correctamente.
            </div>
        <?php elseif ($error): ?>
            <div class="perfil-alerta perfil-alerta-error">
                <?php
                    if ($error === 'usuario_ocupado') echo 'Ese nombre de usuario ya está en uso.';
                    elseif ($error === 'formato_imagen') echo 'Formato de imagen no válido (usa JPG, PNG, WEBP o GIF).';
                    else echo 'El nombre de usuario debe tener al menos 3 caracteres.';
                ?>
            </div>
        <?php endif; ?>

        <div id="copiado-aviso" class="perfil-alerta perfil-alerta-ok" style="display: none;">
            Enlace a tu perfil público copiado al portapapeles.
        </div>

        <!-- Cabecera del perfil -->
        <section class="perfil-cabecera">
            <div class="perfil-banner"></div>

            <div class="perfil-cabecera-cuerpo">
                <div class="perfil-identidad-fila">
                    <div class="perfil-avatar-bloque">
                        <?php if (!empty($datosUsuario['avatar'])): ?>
                            <img src="<?= htmlspecialchars($datosUsuario['avatar']) ?>" alt="Avatar de <?= htmlspecialchars($datosUsuario['usuario']) ?>" class="perfil-avatar-img">
                        <?php else: ?>
                            <div class="perfil-avatar-inicial">
                                <?= strtoupper(substr($datosUsuario['usuario'], 0, 2)) ?>
                            </div>
                        <?php endif; ?>

                        <div class="perfil-titulo-grupo">
                            <div class="perfil-nombre-linea">
                                <h1 class="perfil-nombre"><?= htmlspecialchars($datosUsuario['usuario']) ?></h1>
                                <span class="perfil-badge-nivel">Nivel <?= $nivelActual ?> · <?= htmlspecialchars($rangoNombre) ?></span>
                            </div>
                            <p class="perfil-meta-sub">Miembro desde <?= htmlspecialchars($miembroDesde) ?></p>
                        </div>
                    </div>

                    <div class="perfil-acciones-cabecera">
                        <button type="button" id="btn-ir-editar-perfil" class="perfil-btn-primario">
                            Editar perfil
                        </button>
                        <button type="button" id="btn-compartir-perfil" data-url="<?= htmlspecialchars($urlPerfilPublico) ?>" class="perfil-btn-secundario">
                            Compartir
                        </button>
                    </div>
                </div>

                <?php if (!empty($datosUsuario['bio'])): ?>
                    <p class="perfil-bio"><?= nl2br(htmlspecialchars($datosUsuario['bio'])) ?></p>
                <?php else: ?>
                    <p class="perfil-bio perfil-bio-vacia">Aún no has añadido una biografía. Pulsa en "Editar perfil" para presentarte.</p>
                <?php endif; ?>

                <!-- Estadísticas -->
                <div class="perfil-stats-grid">
                    <div class="perfil-stat-card">
                        <span class="perfil-stat-valor"><?= $totalPublicaciones ?></span>
                        <span class="perfil-stat-etiqueta">Publicaciones</span>
                    </div>
                    <div class="perfil-stat-card">
                        <span class="perfil-stat-valor"><?= $totalComentarios ?></span>
                        <span class="perfil-stat-etiqueta">Comentarios</span>
                    </div>
                    <div class="perfil-stat-card">
                        <span class="perfil-stat-valor"><?= $totalLikes ?></span>
                        <span class="perfil-stat-etiqueta">Votos recibidos</span>
                    </div>
                    <div class="perfil-stat-card">
                        <span class="perfil-stat-valor"><?= $totalJuegosActivos ?></span>
                        <span class="perfil-stat-etiqueta">Juegos activos</span>
                    </div>
                </div>
            </div>
        </section>

        <!-- Contenido principal + barra lateral -->
        <div class="perfil-layout-grid">
            <section class="perfil-actividad-panel">
                <div class="perfil-tabs-bar">
                    <div class="perfil-tabs">
                        <button type="button" class="perfil-tab active" data-tab="tab-publicaciones">
                            Publicaciones (<?= $totalPublicaciones ?>)
                        </button>
                        <button type="button" class="perfil-tab" data-tab="tab-comentarios">
                            Comentarios (<?= $totalComentarios ?>)
                        </button>
                    </div>
                    <span class="perfil-orden-etiqueta">Más recientes</span>
                </div>

                <!-- Pestaña Publicaciones -->
                <div id="tab-publicaciones" class="perfil-tab-contenido active">
                    <?php if (empty($misPublicaciones)): ?>
                        <p class="perfil-vacio">Aún no has creado ninguna publicación.</p>
                    <?php else: ?>
                        <div class="perfil-lista-items">
                            <?php foreach ($misPublicaciones as $post): ?>
                                <article class="perfil-item-fila">
                                    <div class="perfil-item-votos">
                                        <span class="perfil-votos-num"><?= (int)$post['total_votos'] ?></span>
                                        <span class="perfil-votos-lbl">votos</span>
                                    </div>

                                    <div class="perfil-item-cuerpo">
                                        <div class="perfil-item-meta">
                                            <a href="juego.php?id=<?= (int)$post['juego_id'] ?>" class="perfil-juego-tag">
                                                <?= htmlspecialchars($post['juego_nombre']) ?>
                                            </a>
                                            <span><?= tiempoRelativo($post['fecha']) ?></span>
                                        </div>

                                        <h3 class="perfil-item-titulo">
                                            <a href="publicacion.php?id=<?= (int)$post['id'] ?>"><?= htmlspecialchars($post['titulo']) ?></a>
                                        </h3>

                                        <p class="perfil-item-extracto"><?= htmlspecialchars(mb_strimwidth(strip_tags($post['contenido']), 0, 160, '...')) ?></p>

                                        <div class="perfil-item-acciones">
                                            <a href="publicacion.php?id=<?= (int)$post['id'] ?>"><?= (int)$post['total_comentarios'] ?> comentarios</a>
                                            <a href="api/publicaciones/eliminar.php?id=<?= (int)$post['id'] ?>" class="perfil-link-eliminar">Eliminar</a>
                                        </div>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Pestaña Comentarios -->
                <div id="tab-comentarios" class="perfil-tab-contenido">
                    <?php if (empty($misComentarios)): ?>
                        <p class="perfil-vacio">Aún no has escrito ningún comentario.</p>
                    <?php else: ?>
                        <div class="perfil-lista-items">
                            <?php foreach ($misComentarios as $com): ?>
                                <article class="perfil-item-fila">
                                    <div class="perfil-item-cuerpo">
                                        <div class="perfil-item-meta">
                                            <span class="perfil-juego-tag"><?= htmlspecialchars($com['juego_nombre']) ?></span>
                                            <span>en <a href="publicacion.php?id=<?= (int)$com['publicacion_id'] ?>"><?= htmlspecialchars($com['post_titulo']) ?></a></span>
                                            <span>• <?= tiempoRelativo($com['fecha']) ?></span>
                                        </div>

                                        <p class="perfil-item-extracto"><?= nl2br(htmlspecialchars($com['contenido'])) ?></p>

                                        <div class="perfil-item-acciones">
                                            <a href="publicacion.php?id=<?= (int)$com['publicacion_id'] ?>">Ver hilo</a>
                                            <a href="api/comentarios/eliminar.php?id=<?= (int)$com['id'] ?>&post_id=<?= (int)$com['publicacion_id'] ?>" class="perfil-link-eliminar">Eliminar</a>
                                        </div>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>

            <!-- Barra lateral -->
            <aside class="perfil-sidebar">
                <div class="perfil-side-card">
                    <h2 class="perfil-side-titulo">Progreso al nivel <?= $nivelActual + 1 ?></h2>
                    <div class="perfil-xp-barra-bg">
                        <div class="perfil-xp-barra-fill" style="width: <?= $porcentajeXp ?>%;"></div>
                    </div>
                    <p class="perfil-xp-texto"><?= $xpEnNivel ?> / <?= $xpParaSiguiente ?> XP · publica y comenta para subir</p>
                </div>

                <div class="perfil-side-card">
                    <h2 class="perfil-side-titulo">Juegos activos</h2>
                    <?php if (empty($juegosFavoritos)): ?>
                        <p class="perfil-side-vacio">Participa en algún hilo para ver tus juegos más activos.</p>
                    <?php else: ?>
                        <div class="perfil-chips">
                            <?php
                                $visibles = array_slice($juegosFavoritos, 0, 4);
                                $extra = count($juegosFavoritos) - count($visibles);
                            ?>
                            <?php foreach ($visibles as $jf): ?>
                                <a href="juego.php?id=<?= (int)$jf['id'] ?>" class="perfil-chip">
                                    <?= htmlspecialchars($jf['titulo']) ?>
                                </a>
                            <?php endforeach; ?>
                            <?php if ($extra > 0): ?>
                                <span class="perfil-chip perfil-chip-extra">+<?= $extra ?></span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Comunidades -->
                <div class="perfil-side-card">
                    <div class="perfil-side-cabecera-flex">
                        <h2 class="perfil-side-titulo">Comunidades</h2>
                        <span class="perfil-side-contador"><?= count($comunidadesPerfilTodas) ?> foros</span>
                    </div>

                    <?php if (empty($comunidadesSidebar)): ?>
                        <p class="perfil-side-vacio">Aún no te has unido a ninguna comunidad.</p>
                    <?php else: ?>
                        <div class="perfil-comunidades-lista">
                            <?php foreach ($comunidadesSidebar as $com): ?>
                                <?php
                                    $esCreadorForo = ($com['rol'] === 'creador');
                                    $estaOculta = isset($com['visible_en_perfil']) && (int)$com['visible_en_perfil'] === 0;
                                    $siglasForo = mb_strtoupper(mb_substr($com['icono'] ?: $com['nombre'], 0, 2, 'UTF-8'), 'UTF-8');
                                    $colorForo = $com['icono_color'] ?: '#8B5CF6';
                                ?>
                                <a href="foro.php?f=<?= urlencode($com['slug']) ?>" class="perfil-com-fila <?= $esCreadorForo ? 'es-creador' : '' ?> <?= $estaOculta ? 'es-oculta' : '' ?>">
                                    <div class="perfil-com-icono <?= $estaOculta ? 'oculta' : '' ?>" style="<?= $estaOculta ? '' : 'background-color:' . htmlspecialchars($colorForo) . ';' ?>">
                                        <?php if ($estaOculta): ?>
                                            &#128274;
                                        <?php else: ?>
                                            <?= htmlspecialchars($siglasForo) ?>
                                        <?php endif; ?>
                                    </div>

                                    <div class="perfil-com-info">
                                        <div class="perfil-com-nombre"><?= htmlspecialchars($com['nombre']) ?></div>
                                        <?php if ($estaOculta): ?>
                                            <div class="perfil-com-sub">Oculta &middot; solo tú la ves</div>
                                        <?php else: ?>
                                            <div class="perfil-com-sub">
                                                f/<?= htmlspecialchars($com['slug']) ?> &middot; <?= number_format((int)$com['total_miembros'], 0, ',', '.') ?> miembros
                                            </div>
                                        <?php endif; ?>
                                    </div>

                                    <?php if ($esCreadorForo): ?>
                                        <span class="perfil-com-rol creador">&#9733; Creador</span>
                                    <?php elseif ($com['rol'] === 'moderador'): ?>
                                        <span class="perfil-com-rol moderador">Moderador</span>
                                    <?php else: ?>
                                        <span class="perfil-com-rol miembro">Miembro</span>
                                    <?php endif; ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <a href="foros.php?filtro=Mis+comunidades" class="perfil-btn-comunidades-all">Ver todas mis comunidades</a>
                </div>

                <div class="perfil-side-card">
                    <h2 class="perfil-side-titulo">Insignias</h2>
                    <div class="perfil-insignias-lista">
                        <?php foreach ($insignias as $ins): ?>
                            <div class="perfil-insignia <?= $ins['desbloqueada'] ? 'desbloqueada' : 'bloqueada' ?>">
                                <div class="perfil-insignia-icono"><?= $ins['desbloqueada'] ? htmlspecialchars($ins['icono']) : '+' ?></div>
                                <div>
                                    <div class="perfil-insignia-nombre"><?= htmlspecialchars($ins['titulo']) ?></div>
                                    <div class="perfil-insignia-desc">
                                        <?= htmlspecialchars($ins['descripcion']) ?><?= $ins['desbloqueada'] ? '' : ' · bloqueada' ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </aside>
        </div>
    </main>

    <?php include 'includes/footer.php'; ?>
    <script src="js/main.js"></script>
    <script>
        document.addEventListener("DOMContentLoaded", () => {
            // Pestañas Publicaciones / Comentarios
            const tabs = document.querySelectorAll(".perfil-tab");
            const paneles = document.querySelectorAll(".perfil-tab-contenido");

            tabs.forEach(tab => {
                tab.addEventListener("click", () => {
                    const targetId = tab.dataset.tab;
                    tabs.forEach(t => t.classList.remove("active"));
                    paneles.forEach(p => p.classList.remove("active"));

                    tab.classList.add("active");
                    const panelActivo = document.getElementById(targetId);
                    if (panelActivo) {
                        panelActivo.classList.add("active");
                    }
                });
            });

            // Copiar enlace del perfil público sin alert()
            const btnCompartir = document.getElementById("btn-compartir-perfil");
            const avisoCopiado = document.getElementById("copiado-aviso");

            if (btnCompartir && navigator.clipboard) {
                btnCompartir.addEventListener("click", async () => {
                    try {
                        await navigator.clipboard.writeText(btnCompartir.dataset.url);
                        if (avisoCopiado) {
                            avisoCopiado.style.display = "block";
                        }
                    } catch (e) {
                        console.error("No se pudo copiar el enlace:", e);
                    }
                });
            }
        });
        const btnEditarPerfil = document.getElementById("btn-ir-editar-perfil");
        if (btnEditarPerfil) {
            btnEditarPerfil.addEventListener("click", () => {
            window.location.href = "editar-perfil.php";
        });
}
    </script>
</body>
</html>