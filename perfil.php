<?php
session_start();
require_once 'api/config/db.php';

$uidSesion = isset($_SESSION['usuario_activo']['id']) ? (int)$_SESSION['usuario_activo']['id'] : 0;

// Soporta perfil.php, perfil.php?id=5 o perfil.php?u=NombreUsuario
$uidPerfil = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$nombreParam = trim((string)($_GET['u'] ?? ($_GET['usuario'] ?? '')));

if ($uidPerfil <= 0 && $nombreParam !== '') {
    $stmtBuscarU = $pdo->prepare("SELECT id FROM usuarios WHERE usuario = :u LIMIT 1");
    $stmtBuscarU->execute(['u' => $nombreParam]);
    $uidPerfil = (int)$stmtBuscarU->fetchColumn();
}

if ($uidPerfil <= 0) {
    $uidPerfil = $uidSesion;
}

if ($uidPerfil <= 0) {
    header('Location: login.php');
    exit;
}

$esPropioPerfil = ($uidSesion > 0 && $uidSesion === $uidPerfil);

// Eliminar publicación propia (sin alert/confirm del navegador)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'eliminar_publicacion') {
    if ($esPropioPerfil) {
        $pidEliminar = (int)($_POST['publicacion_id'] ?? 0);
        if ($pidEliminar > 0) {
            $stmtDel = $pdo->prepare("
                UPDATE publicaciones
                SET estado_moderacion = 'eliminada'
                WHERE id = :pid AND usuario_id = :uid
                LIMIT 1
            ");
            $stmtDel->execute(['pid' => $pidEliminar, 'uid' => $uidSesion]);
        }
    }
    header('Location: perfil.php');
    exit;
}

// Detectar columnas opcionales en usuarios
$colsUsuarios = [];
try {
    foreach ($pdo->query("SHOW COLUMNS FROM usuarios")->fetchAll() as $col) {
        $colsUsuarios[$col['Field']] = true;
    }
} catch (Throwable $e) {
    $colsUsuarios = [];
}

$colBio = isset($colsUsuarios['biografia']) ? 'u.biografia' : (isset($colsUsuarios['bio']) ? 'u.bio' : 'NULL');
$colFechaAlta = isset($colsUsuarios['creado_en']) ? 'u.creado_en' : (isset($colsUsuarios['fecha_registro']) ? 'u.fecha_registro' : 'NULL');
$colEmail = isset($colsUsuarios['email']) ? 'u.email' : 'NULL';
$colAvatar = isset($colsUsuarios['avatar']) ? 'u.avatar' : 'NULL';

$stmtUser = $pdo->prepare("
    SELECT u.id, u.usuario,
           {$colEmail} AS email,
           {$colAvatar} AS avatar,
           {$colBio} AS biografia,
           {$colFechaAlta} AS fecha_alta
    FROM usuarios u
    WHERE u.id = :uid
    LIMIT 1
");
$stmtUser->execute(['uid' => $uidPerfil]);
$usuario = $stmtUser->fetch();

if (!$usuario) {
    header('Location: index.php');
    exit;
}

// Estadísticas del usuario
$stmtStats = $pdo->prepare("
    SELECT
        (SELECT COUNT(*) FROM publicaciones p WHERE p.usuario_id = :u1 AND COALESCE(p.estado_moderacion, 'aprobada') != 'eliminada') AS total_posts,
        (SELECT COUNT(*) FROM comentarios c WHERE c.usuario_id = :u2) AS total_comentarios,
        (SELECT COALESCE(SUM(v.tipo), 0)
         FROM votos v
         INNER JOIN publicaciones p2 ON v.publicacion_id = p2.id
         WHERE p2.usuario_id = :u3) AS votos_recibidos,
        (SELECT COUNT(*) FROM juegos_seguidos js WHERE js.usuario_id = :u4) AS total_juegos_seguidos
");
$stmtStats->execute([
    'u1' => $uidPerfil,
    'u2' => $uidPerfil,
    'u3' => $uidPerfil,
    'u4' => $uidPerfil,
]);
$stats = $stmtStats->fetch() ?: [
    'total_posts' => 0,
    'total_comentarios' => 0,
    'votos_recibidos' => 0,
    'total_juegos_seguidos' => 0,
];

$totalPosts = (int)$stats['total_posts'];
$totalComentarios = (int)$stats['total_comentarios'];
$votosRecibidos = max(0, (int)$stats['votos_recibidos']);
$totalJuegosSeguidos = (int)$stats['total_juegos_seguidos'];

// Nivel y XP
$xpActual = ($totalPosts * 45) + ($totalComentarios * 10) + ($votosRecibidos * 5);
$xpPorNivel = 500;
$nivelActual = max(1, (int)floor($xpActual / $xpPorNivel) + 1);
$xpEnNivel = $xpActual % $xpPorNivel;
$porcentajeXp = min(100, (int)round(($xpEnNivel / $xpPorNivel) * 100));

$rangoNivel = match (true) {
    $nivelActual >= 10 => 'Leyenda',
    $nivelActual >= 5  => 'Veterano',
    $nivelActual >= 2  => 'Explorador',
    default            => 'Novato',
};

// Publicaciones del usuario
$stmtPosts = $pdo->prepare("
    SELECT p.id, p.usuario_id, p.juego_id, p.comunidad_id, p.tipo_contenido, p.etiqueta_foro,
           p.titulo, p.contenido, p.fecha,
           j.titulo AS juego_titulo,
           c.slug AS foro_slug, c.nombre AS foro_nombre, c.icono AS foro_icono, c.icono_color AS foro_color,
           COALESCE((SELECT SUM(v.tipo) FROM votos v WHERE v.publicacion_id = p.id), 0) AS total_votos,
           (SELECT COUNT(*) FROM comentarios cm WHERE cm.publicacion_id = p.id) AS total_comentarios
    FROM publicaciones p
    LEFT JOIN juegos j ON p.juego_id = j.id
    LEFT JOIN comunidades c ON p.comunidad_id = c.id
    WHERE p.usuario_id = :uid
      AND COALESCE(p.estado_moderacion, 'aprobada') != 'eliminada'
    ORDER BY p.fecha DESC, p.id DESC
");
$stmtPosts->execute(['uid' => $uidPerfil]);
$publicaciones = $stmtPosts->fetchAll();

// Comentarios recientes
$stmtComsUser = $pdo->prepare("
    SELECT c.id, c.publicacion_id, c.contenido, c.fecha, p.titulo AS post_titulo
    FROM comentarios c
    INNER JOIN publicaciones p ON c.publicacion_id = p.id
    WHERE c.usuario_id = :uid
    ORDER BY c.fecha DESC, c.id DESC
    LIMIT 20
");
$stmtComsUser->execute(['uid' => $uidPerfil]);
$comentariosUsuario = $stmtComsUser->fetchAll();

// Guardados (solo para el propio perfil si existe la tabla)
$publicacionesGuardadas = [];
if ($esPropioPerfil) {
    try {
        $tblGuardadas = $pdo->query("SHOW TABLES LIKE 'publicaciones_guardadas'")->fetch();
        if ($tblGuardadas) {
            $stmtGuard = $pdo->prepare("
                SELECT p.id, p.usuario_id, p.juego_id, p.comunidad_id, p.tipo_contenido, p.etiqueta_foro,
                       p.titulo, p.contenido, p.fecha,
                       j.titulo AS juego_titulo,
                       c.slug AS foro_slug, c.nombre AS foro_nombre, c.icono AS foro_icono, c.icono_color AS foro_color,
                       COALESCE((SELECT SUM(v.tipo) FROM votos v WHERE v.publicacion_id = p.id), 0) AS total_votos,
                       (SELECT COUNT(*) FROM comentarios cm WHERE cm.publicacion_id = p.id) AS total_comentarios
                FROM publicaciones_guardadas pg
                INNER JOIN publicaciones p ON pg.publicacion_id = p.id
                LEFT JOIN juegos j ON p.juego_id = j.id
                LEFT JOIN comunidades c ON p.comunidad_id = c.id
                WHERE pg.usuario_id = :uid
                ORDER BY pg.id DESC
            ");
            $stmtGuard->execute(['uid' => $uidPerfil]);
            $publicacionesGuardadas = $stmtGuard->fetchAll();
        }
    } catch (Throwable $e) {
        $publicacionesGuardadas = [];
    }
}

// Juegos seguidos
$stmtJuegosSeg = $pdo->prepare("
    SELECT j.id, j.titulo
    FROM juegos_seguidos js
    INNER JOIN juegos j ON js.juego_id = j.id
    WHERE js.usuario_id = :uid
    ORDER BY js.creado_en DESC, j.titulo ASC
");
$stmtJuegosSeg->execute(['uid' => $uidPerfil]);
$juegosSeguidos = $stmtJuegosSeg->fetchAll();

// Comunidades del usuario
$colPrivada = false;
try {
    $colPrivada = (bool)$pdo->query("SHOW COLUMNS FROM comunidades LIKE 'privada'")->fetch();
} catch (Throwable $e) {
    $colPrivada = false;
}
$selectPriv = $colPrivada ? 'COALESCE(c.privada, 0) AS es_privada' : '0 AS es_privada';
$filtroPriv = (!$esPropioPerfil && $colPrivada) ? ' AND COALESCE(c.privada, 0) = 0' : '';

$stmtComs = $pdo->prepare("
    SELECT c.id, c.slug, c.nombre, c.icono, c.icono_color, {$selectPriv}, cm.rol,
           (SELECT COUNT(*) FROM comunidad_miembros cm2 WHERE cm2.comunidad_id = c.id AND cm2.expulsado = 0) AS total_miembros
    FROM comunidad_miembros cm
    INNER JOIN comunidades c ON cm.comunidad_id = c.id
    WHERE cm.usuario_id = :uid AND cm.expulsado = 0{$filtroPriv}
    ORDER BY FIELD(cm.rol, 'creador', 'moderador', 'miembro'), total_miembros DESC, c.nombre ASC
");
$stmtComs->execute(['uid' => $uidPerfil]);
$comunidadesUsuario = $stmtComs->fetchAll();

// Helpers
function pfSiglas(string $texto): string {
    $palabras = preg_split('/\s+/u', trim($texto)) ?: [];
    if (count($palabras) >= 2) {
        return mb_strtoupper(mb_substr($palabras[0], 0, 1, 'UTF-8') . mb_substr($palabras[1], 0, 1, 'UTF-8'), 'UTF-8');
    }
    return mb_strtoupper(mb_substr($texto, 0, 2, 'UTF-8'), 'UTF-8');
}

function pfTiempoRelativo(?string $fecha): string {
    if (!$fecha) return '';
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

function pfMesAlta(?string $fecha): string {
    if (!$fecha) return 'marzo de 2026';
    $ts = strtotime($fecha);
    if (!$ts) return 'marzo de 2026';
    $meses = [
        1 => 'enero', 2 => 'febrero', 3 => 'marzo', 4 => 'abril',
        5 => 'mayo', 6 => 'junio', 7 => 'julio', 8 => 'agosto',
        9 => 'septiembre', 10 => 'octubre', 11 => 'noviembre', 12 => 'diciembre',
    ];
    return ($meses[(int)date('n', $ts)] ?? '') . ' de ' . date('Y', $ts);
}

$avatarUrl = trim((string)($usuario['avatar'] ?? ''));
$siglasUsuario = pfSiglas((string)$usuario['usuario']);
$mesAltaTexto = pfMesAlta($usuario['fecha_alta'] ?? null);
$biografiaTexto = trim((string)($usuario['biografia'] ?? ''));
if ($biografiaTexto === '') {
    $biografiaTexto = 'Jugador en ForoXogo. Compartiendo guías, capturas, debates y partidas con la comunidad.';
}

$vStyle  = @filemtime('css/style.css') ?: 1;
$vPerfil = @filemtime('css/perfil.css') ?: 1;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($usuario['usuario']) ?> - ForoXogo</title>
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
                                    alt="<?= htmlspecialchars($usuario['usuario']) ?>"
                                    onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                                >
                                <span class="pf-avatar-ini" style="display:none;"><?= htmlspecialchars($siglasUsuario) ?></span>
                            <?php else: ?>
                                <span class="pf-avatar-ini"><?= htmlspecialchars($siglasUsuario) ?></span>
                            <?php endif; ?>
                        </div>

                        <div class="pf-hero-datos">
                            <div class="pf-nombre-fila">
                                <h1 class="pf-nombre"><?= htmlspecialchars($usuario['usuario']) ?></h1>
                                <span class="pf-badge-nivel">Nivel <?= $nivelActual ?> &middot; <?= htmlspecialchars($rangoNivel) ?></span>
                            </div>
                            <div class="pf-meta-linea">
                                <?php if ($esPropioPerfil && !empty($usuario['email'])): ?>
                                    <?= htmlspecialchars($usuario['email']) ?> &middot;
                                <?php endif; ?>
                                Miembro desde <?= htmlspecialchars($mesAltaTexto) ?>
                            </div>
                        </div>
                    </div>

                    <div class="pf-hero-acciones">
                        <?php if ($esPropioPerfil): ?>
                            <a href="editar-perfil.php" class="pf-btn-editar">Editar perfil</a>
                        <?php endif; ?>
                        <button type="button" id="btnCompartirPerfil" class="pf-btn-compartir">Compartir</button>
                    </div>
                </div>

                <p class="pf-bio"><?= htmlspecialchars($biografiaTexto) ?></p>

                <div class="pf-stats-fila">
                    <span><strong><?= $totalPosts ?></strong> publicaciones</span>
                    <span><strong><?= $totalComentarios ?></strong> comentarios</span>
                    <span><strong><?= (int)$stats['votos_recibidos'] ?></strong> votos recibidos</span>
                    <span><strong><?= $totalJuegosSeguidos ?></strong> juegos seguidos</span>
                </div>
            </div>
        </section>

        <!-- Cuerpo en 2 columnas -->
        <div class="pf-layout">
            <section class="pf-panel">
                <div class="pf-tabs-cab">
                    <nav class="pf-tabs-nav" role="tablist">
                        <button type="button" class="pf-tab-btn active" data-tab="publicaciones">Publicaciones</button>
                        <button type="button" class="pf-tab-btn" data-tab="comentarios">Comentarios</button>
                        <?php if ($esPropioPerfil): ?>
                            <button type="button" class="pf-tab-btn" data-tab="guardados">Guardados</button>
                        <?php endif; ?>
                    </nav>

                    <select id="selectOrdenPerfil" class="pf-orden-select" aria-label="Ordenar publicaciones">
                        <option value="recientes">Más recientes</option>
                        <option value="votos">Más votadas</option>
                        <option value="comentarios">Más comentadas</option>
                    </select>
                </div>

                <!-- Pestaña Publicaciones -->
                <div class="pf-tab-panel" id="tab-publicaciones">
                    <?php if (empty($publicaciones)): ?>
                        <div class="pf-vacio">Aún no hay publicaciones realizadas.</div>
                    <?php else: ?>
                        <div id="listaPostsPerfil">
                            <?php foreach ($publicaciones as $idx => $p): ?>
                                <?php
                                $pid = (int)$p['id'];
                                $esDeForo = !empty($p['comunidad_id']);
                                $extracto = preg_replace('/\s+/', ' ', trim((string)$p['contenido']));
                                $tsFecha = strtotime((string)$p['fecha']) ?: 0;
                                $sigForo = $esDeForo ? pfSiglas((string)($p['foro_icono'] ?: $p['foro_nombre'] ?: 'FO')) : '';
                                $colForo = $p['foro_color'] ?: '#8B5CF6';
                                ?>
                                <article
                                    class="pf-post-row"
                                    data-fecha="<?= $tsFecha ?>"
                                    data-votos="<?= (int)$p['total_votos'] ?>"
                                    data-comentarios="<?= (int)$p['total_comentarios'] ?>"
                                    <?= $idx >= 3 ? 'hidden' : '' ?>
                                >
                                    <div class="pf-post-votos">
                                        <span class="pf-post-votos-num"><?= (int)$p['total_votos'] ?></span>
                                        <span class="pf-post-votos-lbl">votos</span>
                                    </div>

                                    <div class="pf-post-cuerpo">
                                        <div class="pf-post-meta">
                                            <?php if ($esDeForo): ?>
                                                <a href="foro.php?f=<?= urlencode($p['foro_slug']) ?>" class="pf-chip-foro-ico" style="background: <?= htmlspecialchars($colForo) ?>;"><?= htmlspecialchars($sigForo) ?></a>
                                                <a href="foro.php?f=<?= urlencode($p['foro_slug']) ?>" class="pf-chip-foro-slug">f/<?= htmlspecialchars($p['foro_slug']) ?></a>
                                                <span class="pf-chip-foro-tag">Foro</span>
                                                <?php if (!empty($p['etiqueta_foro'])): ?>
                                                    <span class="pf-chip-etiqueta"><?= htmlspecialchars($p['etiqueta_foro']) ?></span>
                                                <?php endif; ?>
                                            <?php elseif (!empty($p['juego_titulo'])): ?>
                                                <a href="juego.php?id=<?= (int)$p['juego_id'] ?>" class="pf-chip-juego"><?= htmlspecialchars($p['juego_titulo']) ?></a>
                                            <?php endif; ?>
                                            <span><?= htmlspecialchars(pfTiempoRelativo($p['fecha'])) ?></span>
                                        </div>

                                        <a href="publicacion.php?id=<?= $pid ?>" class="pf-post-titulo-link">
                                            <h2 class="pf-post-titulo"><?= htmlspecialchars($p['titulo']) ?></h2>
                                        </a>
                                        <p class="pf-post-extracto"><?= htmlspecialchars($extracto) ?></p>

                                        <div class="pf-post-pie">
                                            <a href="publicacion.php?id=<?= $pid ?>#comentarios"><?= (int)$p['total_comentarios'] ?> comentarios</a>
                                            <?php if ($esPropioPerfil): ?>
                                                <form method="POST" class="pf-form-eliminar-inline js-confirm-form" data-confirm-msg="¿Seguro que quieres eliminar esta publicación?">
                                                    <input type="hidden" name="accion" value="eliminar_publicacion">
                                                    <input type="hidden" name="publicacion_id" value="<?= $pid ?>">
                                                    <button type="submit" class="pf-btn-eliminar-post">Eliminar</button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>

                        <?php if (count($publicaciones) > 3): ?>
                            <div class="pf-cargar-wrap" id="wrapCargarPostsPerfil">
                                <button type="button" id="btnCargarMasPostsPerfil" class="pf-btn-cargar">Cargar más publicaciones</button>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>

                <!-- Pestaña Comentarios -->
                <div class="pf-tab-panel" id="tab-comentarios" hidden>
                    <?php if (empty($comentariosUsuario)): ?>
                        <div class="pf-vacio">Todavía no hay comentarios publicados.</div>
                    <?php else: ?>
                        <?php foreach ($comentariosUsuario as $c): ?>
                            <div class="pf-comentario-item">
                                <div class="pf-comentario-meta">
                                    En <a href="publicacion.php?id=<?= (int)$c['publicacion_id'] ?>"><?= htmlspecialchars($c['post_titulo']) ?></a>
                                    &middot; <?= htmlspecialchars(pfTiempoRelativo($c['fecha'])) ?>
                                </div>
                                <p class="pf-comentario-texto"><?= htmlspecialchars($c['contenido']) ?></p>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- Pestaña Guardados -->
                <?php if ($esPropioPerfil): ?>
                    <div class="pf-tab-panel" id="tab-guardados" hidden>
                        <?php if (empty($publicacionesGuardadas)): ?>
                            <div class="pf-vacio">No hay publicaciones guardadas todavía.</div>
                        <?php else: ?>
                            <?php foreach ($publicacionesGuardadas as $pg): ?>
                                <div class="pf-post-row">
                                    <div class="pf-post-votos">
                                        <span class="pf-post-votos-num"><?= (int)$pg['total_votos'] ?></span>
                                        <span class="pf-post-votos-lbl">votos</span>
                                    </div>
                                    <div class="pf-post-cuerpo">
                                        <a href="publicacion.php?id=<?= (int)$pg['id'] ?>" class="pf-post-titulo-link">
                                            <h2 class="pf-post-titulo"><?= htmlspecialchars($pg['titulo']) ?></h2>
                                        </a>
                                        <p class="pf-post-extracto"><?= htmlspecialchars(preg_replace('/\s+/', ' ', trim((string)$pg['contenido']))) ?></p>
                                        <div class="pf-post-pie">
                                            <span><?= (int)$pg['total_comentarios'] ?> comentarios</span>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </section>

            <!-- Barra lateral derecha -->
            <aside class="pf-sidebar">
                <div class="pf-side-card">
                    <div class="pf-side-cab">
                        <h2 class="pf-side-titulo">Progreso al nivel <?= $nivelActual + 1 ?></h2>
                    </div>
                    <div class="pf-barra-xp">
                        <div class="pf-barra-xp-relleno" style="width: <?= $porcentajeXp ?>%;"></div>
                    </div>
                    <p class="pf-xp-texto"><?= $xpEnNivel ?> / <?= $xpPorNivel ?> XP &middot; publica y comenta para subir</p>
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
                            <?php foreach (array_slice($juegosSeguidos, 0, 4) as $js): ?>
                                <a href="juego.php?id=<?= (int)$js['id'] ?>" class="pf-juego-chip">
                                    <?= htmlspecialchars($js['titulo']) ?>
                                </a>
                            <?php endforeach; ?>
                            <?php if (count($juegosSeguidos) > 4): ?>
                                <a href="juegos.php" class="pf-juego-chip pf-juego-chip-mas">
                                    +<?= count($juegosSeguidos) - 4 ?>
                                </a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="pf-side-card">
                    <div class="pf-side-cab">
                        <h2 class="pf-side-titulo">Comunidades</h2>
                        <span class="pf-side-sub"><?= count($comunidadesUsuario) ?> <?= count($comunidadesUsuario) === 1 ? 'foro' : 'foros' ?></span>
                    </div>

                    <?php if (empty($comunidadesUsuario)): ?>
                        <p class="pf-xp-texto">No pertenece a ningún foro todavía.</p>
                    <?php else: ?>
                        <?php foreach ($comunidadesUsuario as $idx => $com): ?>
                            <?php
                            $esPriv = !empty($com['es_privada']);
                            $sigC = pfSiglas((string)($com['icono'] ?: $com['nombre']));
                            $colC = $com['icono_color'] ?: '#8B5CF6';
                            $rolC = strtolower((string)($com['rol'] ?? 'miembro'));
                            $labelRol = match ($rolC) {
                                'creador'   => '★ Creador',
                                'moderador' => 'Moderador',
                                default     => 'Miembro',
                            };
                            ?>
                            <a href="foro.php?f=<?= urlencode($com['slug']) ?>" class="pf-com-item <?= $idx === 0 ? 'destacada' : '' ?>">
                                <?php if ($esPriv): ?>
                                    <span class="pf-com-ico privada">&#128274;</span>
                                <?php else: ?>
                                    <span class="pf-com-ico" style="background: <?= htmlspecialchars($colC) ?>;"><?= htmlspecialchars($sigC) ?></span>
                                <?php endif; ?>

                                <div class="pf-com-info">
                                    <div class="pf-com-nombre"><?= htmlspecialchars($com['nombre']) ?></div>
                                    <div class="pf-com-meta">
                                        <?php if ($esPriv): ?>
                                            Oculta &middot; solo tú la ves
                                        <?php else: ?>
                                            f/<?= htmlspecialchars($com['slug']) ?> &middot; <?= number_format((int)$com['total_miembros'], 0, ',', '.') ?> miembros
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <span class="pf-rol-badge <?= htmlspecialchars($rolC) ?>"><?= htmlspecialchars($labelRol) ?></span>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>

                    <a href="foros.php" class="pf-btn-ver-coms"><?= $esPropioPerfil ? 'Ver todas mis comunidades' : 'Explorar comunidades' ?></a>
                </div>

                <div class="pf-side-card">
                    <div class="pf-side-cab">
                        <h2 class="pf-side-titulo">Insignias</h2>
                    </div>

                    <?php
                    $insignias = [
                        [
                            'titulo'  => 'Primera publicación',
                            'desc'    => 'Estrenaste el foro',
                            'icono'   => '&#9733;',
                            'estilo'  => 'morada',
                            'desbloq' => $totalPosts >= 1,
                        ],
                        [
                            'titulo'  => 'Conversador',
                            'desc'    => $totalComentarios >= 100 ? '100+ comentarios escritos' : $totalComentarios . ' / 100 comentarios escritos',
                            'icono'   => '&#128172;',
                            'estilo'  => 'turquesa',
                            'desbloq' => $totalComentarios >= 100,
                        ],
                        [
                            'titulo'  => 'Popular',
                            'desc'    => $votosRecibidos >= 500 ? '500+ likes conseguidos' : 'Consigue 500 likes · bloqueada',
                            'icono'   => '+',
                            'estilo'  => 'bloqueada',
                            'desbloq' => $votosRecibidos >= 500,
                        ],
                    ];
                    ?>

                    <?php foreach ($insignias as $ins): ?>
                        <?php $claseEstado = $ins['desbloq'] ? $ins['estilo'] : 'bloqueada'; ?>
                        <div class="pf-insignia-item <?= $ins['desbloq'] ? '' : 'bloqueada' ?>">
                            <span class="pf-insignia-ico <?= htmlspecialchars($claseEstado) ?>"><?= $ins['icono'] ?></span>
                            <div>
                                <div class="pf-insignia-titulo"><?= htmlspecialchars($ins['titulo']) ?></div>
                                <div class="pf-insignia-desc"><?= htmlspecialchars($ins['desc']) ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </aside>
        </div>
    </main>

    <div id="pfToast" class="pf-toast" hidden>Enlace del perfil copiado</div>

    <!-- Modal propio de confirmación -->
    <div id="pfConfirmModal" class="pf-modal-overlay" hidden role="dialog" aria-modal="true" aria-labelledby="pfConfirmTitulo">
        <div class="pf-modal-box">
            <h3 id="pfConfirmTitulo" class="pf-modal-titulo">Confirmar eliminación</h3>
            <p id="pfConfirmTexto" class="pf-modal-texto"></p>
            <div class="pf-modal-acciones">
                <button type="button" id="pfConfirmCancelar" class="pf-btn-modal-cancelar">Cancelar</button>
                <button type="button" id="pfConfirmAceptar" class="pf-btn-modal-eliminar">Eliminar</button>
            </div>
        </div>
    </div>

    <?php include 'includes/footer.php'; ?>

    <script src="js/perfil.js"></script>
</body>
</html>