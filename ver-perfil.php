<?php
session_start();
require_once 'api/config/db.php';

$nombreBuscado = trim($_GET['usuario'] ?? '');
$idBuscado = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($nombreBuscado !== '') {
    $stmtUser = $pdo->prepare("SELECT id, usuario, avatar, bio, fecha_registro FROM usuarios WHERE usuario = :usuario LIMIT 1");
    $stmtUser->execute(['usuario' => $nombreBuscado]);
} elseif ($idBuscado > 0) {
    $stmtUser = $pdo->prepare("SELECT id, usuario, avatar, bio, fecha_registro FROM usuarios WHERE id = :id LIMIT 1");
    $stmtUser->execute(['id' => $idBuscado]);
} else {
    header('Location: index.php');
    exit;
}

$datosUsuario = $stmtUser->fetch();

if (!$datosUsuario) {
    header('Location: index.php');
    exit;
}

$uid = (int)$datosUsuario['id'];
$esMiPerfil = isset($_SESSION['usuario_activo']) && (int)$_SESSION['usuario_activo']['id'] === $uid;

// Publicaciones del usuario (de juegos y de foros) con votos y comentarios
$stmtPosts = $pdo->prepare("
    SELECT p.id, p.titulo, p.contenido, p.fecha, p.juego_id, p.comunidad_id, p.etiqueta_foro,
           j.titulo AS juego_nombre,
           c.slug AS foro_slug, c.nombre AS foro_nombre, c.icono AS foro_icono, c.icono_color AS foro_color,
           COALESCE((SELECT SUM(v.tipo) FROM votos v WHERE v.publicacion_id = p.id), 0) AS total_votos,
           (SELECT COUNT(*) FROM comentarios cm WHERE cm.publicacion_id = p.id) AS total_comentarios
    FROM publicaciones p
    LEFT JOIN juegos j ON p.juego_id = j.id
    LEFT JOIN comunidades c ON p.comunidad_id = c.id
    WHERE p.usuario_id = :uid
      AND COALESCE(p.estado_moderacion, 'aprobada') = 'aprobada'
    ORDER BY p.fecha DESC, p.id DESC
");
$stmtPosts->execute(['uid' => $uid]);
$publicacionesUsuario = $stmtPosts->fetchAll();

// Comentarios del usuario
$stmtComments = $pdo->prepare("
    SELECT c.id, c.publicacion_id, c.contenido, c.fecha, p.titulo AS post_titulo,
           j.titulo AS juego_nombre, com.slug AS foro_slug
    FROM comentarios c
    INNER JOIN publicaciones p ON c.publicacion_id = p.id
    LEFT JOIN juegos j ON p.juego_id = j.id
    LEFT JOIN comunidades com ON p.comunidad_id = com.id
    WHERE c.usuario_id = :uid
      AND COALESCE(p.estado_moderacion, 'aprobada') = 'aprobada'
    ORDER BY c.fecha DESC, c.id DESC
");
$stmtComments->execute(['uid' => $uid]);
$comentariosUsuario = $stmtComments->fetchAll();

// Comunidades públicas visibles del usuario (creador siempre primero)
$comunidadesPerfilTodas = [];
$comunidadesSidebar = [];
try {
    $stmtComPerfil = $pdo->prepare("
        SELECT c.id, c.slug, c.nombre, c.icono, c.icono_color, cm.rol,
               (SELECT COUNT(*) FROM comunidad_miembros cm2 WHERE cm2.comunidad_id = c.id AND cm2.expulsado = 0) AS total_miembros
        FROM comunidad_miembros cm
        INNER JOIN comunidades c ON cm.comunidad_id = c.id
        WHERE cm.usuario_id = :uid AND cm.expulsado = 0 AND cm.visible_en_perfil = 1
        ORDER BY (cm.rol = 'creador') DESC, FIELD(cm.rol, 'creador', 'moderador', 'miembro'), total_miembros DESC, c.nombre ASC
    ");
    $stmtComPerfil->execute(['uid' => $uid]);
    $comunidadesPerfilTodas = $stmtComPerfil->fetchAll();
    $comunidadesSidebar = array_slice($comunidadesPerfilTodas, 0, 4);
} catch (Throwable $e) {
    $comunidadesPerfilTodas = [];
    $comunidadesSidebar = [];
}

// Juegos seguidos del usuario
$juegosSeguidos = [];
try {
    $stmtJuegosSeg = $pdo->prepare("
        SELECT j.id, j.titulo
        FROM juegos_seguidos js
        INNER JOIN juegos j ON js.juego_id = j.id
        WHERE js.usuario_id = :uid
        ORDER BY js.creado_en DESC, j.titulo ASC
    ");
    $stmtJuegosSeg->execute(['uid' => $uid]);
    $juegosSeguidos = $stmtJuegosSeg->fetchAll();
} catch (Throwable $e) {
    $juegosSeguidos = [];
}

$totalPublicaciones = count($publicacionesUsuario);
$totalComentarios = count($comentariosUsuario);
$totalLikes = array_sum(array_column($publicacionesUsuario, 'total_votos'));
$totalJuegosSeguidos = count($juegosSeguidos);

// Cálculo de XP y nivel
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
    5 => 'Veterano',
    7 => 'Leyenda',
];
$rangoNombre = 'Novato';
foreach ($rangos as $lvl => $nombreRango) {
    if ($nivelActual >= $lvl) {
        $rangoNombre = $nombreRango;
    }
}

$insignias = [
    [
        'titulo'       => 'Primera publicación',
        'descripcion'  => 'Estrenaste el foro',
        'desbloqueada' => $totalPublicaciones >= 1,
        'icono'        => '&#9733;',
        'estilo'       => 'morada',
    ],
    [
        'titulo'       => 'Conversador',
        'descripcion'  => $totalComentarios >= 10 ? '10+ comentarios escritos' : $totalComentarios . ' / 10 comentarios escritos',
        'desbloqueada' => $totalComentarios >= 10,
        'icono'        => '&#128172;',
        'estilo'       => 'turquesa',
    ],
    [
        'titulo'       => 'Popular',
        'descripcion'  => $totalLikes >= 50 ? '50+ votos conseguidos' : 'Consigue 50 likes · bloqueada',
        'desbloqueada' => $totalLikes >= 50,
        'icono'        => '+',
        'estilo'       => 'morada',
    ],
];

function vpSiglas(string $texto): string {
    $palabras = preg_split('/\s+/u', trim($texto)) ?: [];
    if (count($palabras) >= 2) {
        return mb_strtoupper(mb_substr($palabras[0], 0, 1, 'UTF-8') . mb_substr($palabras[1], 0, 1, 'UTF-8'), 'UTF-8');
    }
    return mb_strtoupper(mb_substr($texto, 0, 2, 'UTF-8'), 'UTF-8');
}

function vpTiempoRelativo(?string $fecha): string {
    if (!$fecha) return '';
    if (function_exists('tiempoRelativo')) {
        return tiempoRelativo($fecha);
    }
    $ts = strtotime($fecha);
    if (!$ts) return $fecha;
    $diff = max(0, time() - $ts);
    if ($diff < 60) return 'hace unos segundos';
    if ($diff < 3600) return 'hace ' . (int)floor($diff / 60) . ' min';
    if ($diff < 86400) return 'hace ' . (int)floor($diff / 3600) . ' h';
    if ($diff < 2592000) {
        $d = (int)floor($diff / 86400);
        return 'hace ' . $d . ($d === 1 ? ' día' : ' días');
    }
    return date('d/m/Y', $ts);
}

$meses = [
    1 => 'enero', 2 => 'febrero', 3 => 'marzo', 4 => 'abril',
    5 => 'mayo', 6 => 'junio', 7 => 'julio', 8 => 'agosto',
    9 => 'septiembre', 10 => 'octubre', 11 => 'noviembre', 12 => 'diciembre'
];
$tsRegistro = !empty($datosUsuario['fecha_registro']) ? strtotime($datosUsuario['fecha_registro']) : time();
$miembroDesde = $meses[(int)date('n', $tsRegistro)] . ' de ' . date('Y', $tsRegistro);

$avatarUrl = trim((string)($datosUsuario['avatar'] ?? ''));
$siglasUsuario = vpSiglas((string)$datosUsuario['usuario']);
$bioTexto = trim((string)($datosUsuario['bio'] ?? ''));

$urlPerfilActual = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http')
    . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')
    . rtrim(dirname($_SERVER['PHP_SELF'] ?? '/'), '/\\')
    . '/ver-perfil.php?usuario=' . urlencode($datosUsuario['usuario']);

$vStyle  = @filemtime('css/style.css') ?: 1;
$vPerfil = @filemtime('css/perfil.css') ?: 1;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($datosUsuario['usuario']) ?> - ForoXogo</title>
    <link rel="stylesheet" href="css/style.css?v=<?= $vStyle ?>">
    <link rel="stylesheet" href="css/perfil.css?v=<?= $vPerfil ?>">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main class="pf-main">
        <!-- Cabecera del perfil -->
        <section class="pf-hero-card">
            <div class="pf-hero-banner"></div>

            <div class="pf-hero-body">
                <div class="pf-hero-top">
                    <div class="pf-hero-identidad">
                        <div class="pf-avatar-box">
                            <?php if ($avatarUrl !== ''): ?>
                                <img
                                    src="<?= htmlspecialchars($avatarUrl) ?>"
                                    alt="Avatar de <?= htmlspecialchars($datosUsuario['usuario']) ?>"
                                    onerror="this.style.display='none'; this.nextElementSibling.style.display='';"
                                >
                                <span style="display:none;"><?= htmlspecialchars($siglasUsuario) ?></span>
                            <?php else: ?>
                                <span><?= htmlspecialchars($siglasUsuario) ?></span>
                            <?php endif; ?>
                        </div>

                        <div class="pf-hero-datos">
                            <div class="pf-nombre-fila">
                                <h1 class="pf-nombre"><?= htmlspecialchars($datosUsuario['usuario']) ?></h1>
                                <span class="pf-badge-nivel">Nivel <?= $nivelActual ?> &middot; <?= htmlspecialchars($rangoNombre) ?></span>
                            </div>
                            <div class="pf-meta-linea">Miembro desde <?= htmlspecialchars($miembroDesde) ?></div>
                        </div>
                    </div>

                    <div class="pf-hero-acciones">
                        <?php if ($esMiPerfil): ?>
                            <a href="perfil.php" class="pf-btn-editar">Ir a mi perfil</a>
                        <?php endif; ?>
                        <button type="button" id="btn-compartir-perfil" data-url="<?= htmlspecialchars($urlPerfilActual) ?>" class="pf-btn-compartir">
                            Compartir
                        </button>
                    </div>
                </div>

                <?php if ($bioTexto !== ''): ?>
                    <p class="pf-bio"><?= nl2br(htmlspecialchars($bioTexto)) ?></p>
                <?php else: ?>
                    <p class="pf-bio">Este usuario aún no ha añadido una biografía.</p>
                <?php endif; ?>

                <div class="pf-stats-fila">
                    <span><strong><?= $totalPublicaciones ?></strong> publicaciones</span>
                    <span><strong><?= $totalComentarios ?></strong> comentarios</span>
                    <span><strong><?= $totalLikes ?></strong> votos recibidos</span>
                    <span><strong><?= $totalJuegosSeguidos ?></strong> juegos seguidos</span>
                </div>
            </div>
        </section>

        <!-- Contenido principal + barra lateral -->
        <div class="pf-layout">
            <section class="pf-panel">
                <div class="pf-tabs-cab">
                    <nav class="pf-tabs-nav" role="tablist">
                        <button type="button" class="pf-tab-btn active" data-tab="publicaciones">
                            Publicaciones
                        </button>
                        <button type="button" class="pf-tab-btn" data-tab="comentarios">
                            Comentarios
                        </button>
                    </nav>

                    <select id="selectOrdenPerfil" class="pf-orden-select" aria-label="Ordenar publicaciones">
                        <option value="recientes">Más recientes</option>
                        <option value="votos">Más votadas</option>
                        <option value="comentarios">Más comentadas</option>
                    </select>
                </div>

                <!-- Pestaña Publicaciones -->
                <div id="tab-publicaciones" class="pf-tab-panel">
                    <?php if (empty($publicacionesUsuario)): ?>
                        <div class="pf-vacio">Este usuario aún no ha creado ninguna publicación.</div>
                    <?php else: ?>
                        <div id="listaPostsPerfil">
                            <?php foreach ($publicacionesUsuario as $idx => $post): ?>
                                <?php
                                $pid = (int)$post['id'];
                                $esDeForo = !empty($post['comunidad_id']);
                                $extracto = preg_replace('/\s+/', ' ', trim(strip_tags((string)$post['contenido'])));
                                $tsFecha = strtotime((string)$post['fecha']) ?: 0;
                                $sigForo = $esDeForo ? vpSiglas((string)($post['foro_icono'] ?: $post['foro_nombre'] ?: 'FO')) : '';
                                $colForo = $post['foro_color'] ?: '#8B5CF6';
                                ?>
                                <article
                                    class="pf-post-row"
                                    data-fecha="<?= $tsFecha ?>"
                                    data-votos="<?= (int)$post['total_votos'] ?>"
                                    data-comentarios="<?= (int)$post['total_comentarios'] ?>"
                                    <?= $idx >= 3 ? 'hidden' : '' ?>
                                >
                                    <div class="pf-post-votos">
                                        <span class="pf-post-votos-num"><?= (int)$post['total_votos'] ?></span>
                                        <span class="pf-post-votos-lbl">votos</span>
                                    </div>

                                    <div class="pf-post-cuerpo">
                                        <div class="pf-post-meta">
                                            <?php if ($esDeForo): ?>
                                                <a href="foro.php?f=<?= urlencode($post['foro_slug']) ?>" class="pf-chip-foro-ico" style="background: <?= htmlspecialchars($colForo) ?>;"><?= htmlspecialchars($sigForo) ?></a>
                                                <a href="foro.php?f=<?= urlencode($post['foro_slug']) ?>" class="pf-chip-foro-slug">f/<?= htmlspecialchars($post['foro_slug']) ?></a>
                                                <span class="pf-chip-foro-tag">Foro</span>
                                                <?php if (!empty($post['etiqueta_foro'])): ?>
                                                    <span class="pf-chip-etiqueta"><?= htmlspecialchars($post['etiqueta_foro']) ?></span>
                                                <?php endif; ?>
                                            <?php elseif (!empty($post['juego_nombre'])): ?>
                                                <a href="juego.php?id=<?= (int)$post['juego_id'] ?>" class="pf-chip-juego">
                                                    <?= htmlspecialchars($post['juego_nombre']) ?>
                                                </a>
                                            <?php endif; ?>
                                            <span><?= htmlspecialchars(vpTiempoRelativo($post['fecha'])) ?></span>
                                        </div>

                                        <a href="publicacion.php?id=<?= $pid ?>" class="pf-post-titulo-link">
                                            <h2 class="pf-post-titulo"><?= htmlspecialchars($post['titulo']) ?></h2>
                                        </a>

                                        <p class="pf-post-extracto"><?= htmlspecialchars($extracto) ?></p>

                                        <div class="pf-post-pie">
                                            <a href="publicacion.php?id=<?= $pid ?>#comentarios"><?= (int)$post['total_comentarios'] ?> comentarios</a>
                                        </div>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>

                        <?php if ($totalPublicaciones > 3): ?>
                            <div class="pf-cargar-wrap" id="wrapCargarPostsPerfil">
                                <button type="button" id="btnCargarMasPostsPerfil" class="pf-btn-cargar">Cargar más publicaciones</button>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>

                <!-- Pestaña Comentarios -->
                <div id="tab-comentarios" class="pf-tab-panel" hidden>
                    <?php if (empty($comentariosUsuario)): ?>
                        <div class="pf-vacio">Este usuario aún no ha escrito ningún comentario.</div>
                    <?php else: ?>
                        <?php foreach ($comentariosUsuario as $com): ?>
                            <div class="pf-comentario-item">
                                <div class="pf-comentario-meta">
                                    <?php if (!empty($com['juego_nombre'])): ?>
                                        <span class="pf-chip-juego"><?= htmlspecialchars($com['juego_nombre']) ?></span>
                                    <?php elseif (!empty($com['foro_slug'])): ?>
                                        <span class="pf-chip-foro-tag">f/<?= htmlspecialchars($com['foro_slug']) ?></span>
                                    <?php endif; ?>
                                    En <a href="publicacion.php?id=<?= (int)$com['publicacion_id'] ?>"><?= htmlspecialchars($com['post_titulo']) ?></a>
                                    &middot; <?= htmlspecialchars(vpTiempoRelativo($com['fecha'])) ?>
                                </div>
                                <p class="pf-comentario-texto"><?= nl2br(htmlspecialchars($com['contenido'])) ?></p>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>

            <!-- Barra lateral -->
            <aside class="pf-sidebar">
                <div class="pf-side-card">
                    <div class="pf-side-cab">
                        <h2 class="pf-side-titulo">Progreso al nivel <?= $nivelActual + 1 ?></h2>
                    </div>
                    <div class="pf-barra-xp">
                        <div class="pf-barra-xp-relleno" style="width: <?= $porcentajeXp ?>%;"></div>
                    </div>
                    <p class="pf-xp-texto"><?= $xpEnNivel ?> / <?= $xpParaSiguiente ?> XP &middot; publica y comenta para subir</p>
                </div>

                <div class="pf-side-card">
                    <div class="pf-side-cab">
                        <h2 class="pf-side-titulo">Juegos favoritos</h2>
                        <span class="pf-side-sub"><?= $totalJuegosSeguidos ?></span>
                    </div>
                    <?php if (empty($juegosSeguidos)): ?>
                        <p class="pf-xp-texto">Aún no sigue ningún juego.</p>
                    <?php else: ?>
                        <div class="pf-juegos-chips">
                            <?php
                            $visibles = array_slice($juegosSeguidos, 0, 4);
                            $extra = $totalJuegosSeguidos - count($visibles);
                            ?>
                            <?php foreach ($visibles as $jf): ?>
                                <a href="juego.php?id=<?= (int)$jf['id'] ?>" class="pf-juego-chip">
                                    <?= htmlspecialchars($jf['titulo']) ?>
                                </a>
                            <?php endforeach; ?>
                            <?php if ($extra > 0): ?>
                                <a href="juegos.php" class="pf-juego-chip pf-juego-chip-mas">+<?= $extra ?></a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Comunidades -->
                <div class="pf-side-card">
                    <div class="pf-side-cab">
                        <h2 class="pf-side-titulo">Comunidades</h2>
                        <span class="pf-side-sub"><?= count($comunidadesPerfilTodas) ?> <?= count($comunidadesPerfilTodas) === 1 ? 'foro' : 'foros' ?></span>
                    </div>

                    <?php if (empty($comunidadesSidebar)): ?>
                        <p class="pf-xp-texto">No hay comunidades públicas visibles.</p>
                    <?php else: ?>
                        <?php foreach ($comunidadesSidebar as $idx => $com): ?>
                            <?php
                            $rolC = strtolower((string)($com['rol'] ?? 'miembro'));
                            $esCreadorForo = ($rolC === 'creador');
                            $siglasForo = vpSiglas((string)($com['icono'] ?: $com['nombre']));
                            $colorForo = $com['icono_color'] ?: '#8B5CF6';
                            $labelRol = match ($rolC) {
                                'creador'   => '★ Creador',
                                'moderador' => 'Moderador',
                                default     => 'Miembro',
                            };
                            ?>
                            <a href="foro.php?f=<?= urlencode($com['slug']) ?>" class="pf-com-item <?= ($esCreadorForo || $idx === 0) ? 'destacada' : '' ?>">
                                <span class="pf-com-ico" style="background: <?= htmlspecialchars($colorForo) ?>;">
                                    <?= htmlspecialchars($siglasForo) ?>
                                </span>

                                <div class="pf-com-info">
                                    <div class="pf-com-nombre"><?= htmlspecialchars($com['nombre']) ?></div>
                                    <div class="pf-com-meta">
                                        f/<?= htmlspecialchars($com['slug']) ?> &middot; <?= number_format((int)$com['total_miembros'], 0, ',', '.') ?> miembros
                                    </div>
                                </div>

                                <span class="pf-rol-badge <?= htmlspecialchars($rolC) ?>"><?= htmlspecialchars($labelRol) ?></span>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>

                    <a href="foros.php" class="pf-btn-ver-coms">Explorar comunidades</a>
                </div>

                <!-- Insignias -->
                <div class="pf-side-card">
                    <div class="pf-side-cab">
                        <h2 class="pf-side-titulo">Insignias</h2>
                    </div>

                    <?php foreach ($insignias as $ins): ?>
                        <?php $claseEstado = $ins['desbloqueada'] ? $ins['estilo'] : 'bloqueada'; ?>
                        <div class="pf-insignia-item <?= $ins['desbloqueada'] ? '' : 'bloqueada' ?>">
                            <span class="pf-insignia-ico <?= htmlspecialchars($claseEstado) ?>">
                                <?= $ins['desbloqueada'] ? $ins['icono'] : '+' ?>
                            </span>
                            <div>
                                <div class="pf-insignia-titulo"><?= htmlspecialchars($ins['titulo']) ?></div>
                                <div class="pf-insignia-desc"><?= htmlspecialchars($ins['descripcion']) ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </aside>
        </div>
    </main>

    <div id="copiado-aviso" class="pf-toast" hidden>Enlace del perfil copiado al portapapeles</div>

    <?php include 'includes/footer.php'; ?>
    <script src="js/main.js"></script>
    <script src="js/ver-perfil.js"></script>
</body>
</html>