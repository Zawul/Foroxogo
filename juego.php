<?php
session_start();
require_once 'api/config/db.php';

$uidActual = isset($_SESSION['usuario_activo']['id']) ? (int)$_SESSION['usuario_activo']['id'] : 0;

function urlPerfilUsuario(int $usuarioId): string {
    $uidSesion = isset($_SESSION['usuario_activo']['id']) ? (int)$_SESSION['usuario_activo']['id'] : 0;
    if ($uidSesion > 0 && $uidSesion === $usuarioId) {
        return 'perfil.php';
    }
    return 'ver-perfil.php?id=' . $usuarioId;
}

// Acción AJAX para unirse / salir de un foro desde la barra lateral o la pestaña Foros
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion_foro'] ?? '') === 'toggle_miembro') {
    header('Content-Type: application/json; charset=utf-8');
    if ($uidActual <= 0) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'Debes iniciar sesión.']);
        exit;
    }

    $cid = (int)($_POST['comunidad_id'] ?? 0);
    if ($cid <= 0) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Foro no válido.']);
        exit;
    }

    $stmtMem = $pdo->prepare("
        SELECT id, rol, expulsado
        FROM comunidad_miembros
        WHERE comunidad_id = :cid AND usuario_id = :uid
        LIMIT 1
    ");
    $stmtMem->execute(['cid' => $cid, 'uid' => $uidActual]);
    $mem = $stmtMem->fetch();

    if ($mem && (int)$mem['expulsado'] === 1) {
        echo json_encode(['ok' => false, 'error' => 'No puedes unirte a este foro.']);
        exit;
    }

    if ($mem) {
        if ($mem['rol'] === 'creador') {
            echo json_encode(['ok' => false, 'error' => 'El creador no puede abandonar su propio foro.']);
            exit;
        }
        $stmtDel = $pdo->prepare("DELETE FROM comunidad_miembros WHERE id = :id");
        $stmtDel->execute(['id' => (int)$mem['id']]);
        $unido = false;
    } else {
        $stmtIns = $pdo->prepare("
            INSERT INTO comunidad_miembros (comunidad_id, usuario_id, rol, expulsado)
            VALUES (:cid, :uid, 'miembro', 0)
        ");
        $stmtIns->execute(['cid' => $cid, 'uid' => $uidActual]);
        $unido = true;
    }

    $stmtCnt = $pdo->prepare("SELECT COUNT(*) FROM comunidad_miembros WHERE comunidad_id = :cid AND expulsado = 0");
    $stmtCnt->execute(['cid' => $cid]);
    $totalMiembros = (int)$stmtCnt->fetchColumn();

    echo json_encode(['ok' => true, 'unido' => $unido, 'total_miembros' => $totalMiembros]);
    exit;
}

$jid = (int)($_GET['id'] ?? 0);
if ($jid <= 0) {
    header('Location: juegos.php');
    exit;
}

// Datos del juego
$stmtJuego = $pdo->prepare("
    SELECT id, titulo, categoria, descripcion, imagen, fecha_lanzamiento
    FROM juegos
    WHERE id = :id
    LIMIT 1
");
$stmtJuego->execute(['id' => $jid]);
$juego = $stmtJuego->fetch();

if (!$juego) {
    header('Location: juegos.php');
    exit;
}

// Seguidores y si el usuario actual lo sigue
$stmtSeg = $pdo->prepare("SELECT COUNT(*) FROM juegos_seguidos WHERE juego_id = :jid");
$stmtSeg->execute(['jid' => $jid]);
$totalSeguidores = (int)$stmtSeg->fetchColumn();

$loSigue = false;
if ($uidActual > 0) {
    $stmtLoSigue = $pdo->prepare("SELECT 1 FROM juegos_seguidos WHERE juego_id = :jid AND usuario_id = :uid LIMIT 1");
    $stmtLoSigue->execute(['jid' => $jid, 'uid' => $uidActual]);
    $loSigue = (bool)$stmtLoSigue->fetchColumn();
}

// Comprobar si comunidades tiene columna juego_id
$tieneComJuegoId = false;
try {
    $colCheck = $pdo->query("SHOW COLUMNS FROM comunidades LIKE 'juego_id'");
    $tieneComJuegoId = (bool)$colCheck->fetch();
} catch (Throwable $e) {
    $tieneComJuegoId = false;
}

if ($tieneComJuegoId) {
    $sqlForos = "
        SELECT c.id, c.slug, c.nombre, c.icono, c.icono_color,
               (SELECT COUNT(*) FROM comunidad_miembros cm WHERE cm.comunidad_id = c.id AND cm.expulsado = 0) AS total_miembros,
               CASE WHEN :uid_f > 0 AND EXISTS (
                   SELECT 1 FROM comunidad_miembros cm2
                   WHERE cm2.comunidad_id = c.id AND cm2.usuario_id = :uid_f2 AND cm2.expulsado = 0
               ) THEN 1 ELSE 0 END AS es_miembro
        FROM comunidades c
        WHERE c.juego_id = :jid
           OR c.id IN (
               SELECT DISTINCT p.comunidad_id
               FROM publicaciones p
               WHERE p.juego_id = :jid2 AND p.comunidad_id IS NOT NULL
           )
        ORDER BY total_miembros DESC, c.nombre ASC
    ";
    $stmtForos = $pdo->prepare($sqlForos);
    $stmtForos->execute([
        'uid_f'  => $uidActual,
        'uid_f2' => $uidActual,
        'jid'    => $jid,
        'jid2'   => $jid,
    ]);
} else {
    $sqlForos = "
        SELECT c.id, c.slug, c.nombre, c.icono, c.icono_color,
               (SELECT COUNT(*) FROM comunidad_miembros cm WHERE cm.comunidad_id = c.id AND cm.expulsado = 0) AS total_miembros,
               CASE WHEN :uid_f > 0 AND EXISTS (
                   SELECT 1 FROM comunidad_miembros cm2
                   WHERE cm2.comunidad_id = c.id AND cm2.usuario_id = :uid_f2 AND cm2.expulsado = 0
               ) THEN 1 ELSE 0 END AS es_miembro
        FROM comunidades c
        WHERE c.id IN (
            SELECT DISTINCT p.comunidad_id
            FROM publicaciones p
            WHERE p.juego_id = :jid AND p.comunidad_id IS NOT NULL
        )
        OR LOWER(c.nombre) LIKE LOWER(:nom_like)
        ORDER BY total_miembros DESC, c.nombre ASC
    ";
    $stmtForos = $pdo->prepare($sqlForos);
    $stmtForos->execute([
        'uid_f'    => $uidActual,
        'uid_f2'   => $uidActual,
        'jid'      => $jid,
        'nom_like' => '%' . $juego['titulo'] . '%',
    ]);
}
$forosJuego = $stmtForos->fetchAll();
$idsForosJuego = array_map(fn($f) => (int)$f['id'], $forosJuego);

// Publicaciones del juego
$condPosts = "p.juego_id = :jid";
$paramsPosts = ['jid' => $jid];
if (!empty($idsForosJuego)) {
    $inPlaceholders = [];
    foreach ($idsForosJuego as $k => $fid) {
        $key = 'fid_' . $k;
        $inPlaceholders[] = ':' . $key;
        $paramsPosts[$key] = $fid;
    }
    $condPosts = "(p.juego_id = :jid OR p.comunidad_id IN (" . implode(',', $inPlaceholders) . "))";
}

$sqlPosts = "
    SELECT p.id, p.usuario_id, p.juego_id, p.comunidad_id, p.tipo_contenido, p.etiqueta_foro,
           p.titulo, p.contenido, p.fecha,
           u.usuario AS autor_nombre,
           c.slug AS foro_slug, c.nombre AS foro_nombre, c.icono AS foro_icono, c.icono_color AS foro_color,
           COALESCE((SELECT SUM(v.tipo) FROM votos v WHERE v.publicacion_id = p.id), 0) AS total_votos,
           (SELECT COUNT(*) FROM comentarios cm WHERE cm.publicacion_id = p.id) AS total_comentarios
    FROM publicaciones p
    INNER JOIN usuarios u ON p.usuario_id = u.id
    LEFT JOIN comunidades c ON p.comunidad_id = c.id
    WHERE {$condPosts}
      AND COALESCE(p.estado_moderacion, 'aprobada') = 'aprobada'
    ORDER BY p.fijada DESC, p.fecha DESC
";
$stmtPosts = $pdo->prepare($sqlPosts);
$stmtPosts->execute($paramsPosts);
$publicaciones = $stmtPosts->fetchAll();

// Multimedia asociada
$mediaPorPost = [];
if (!empty($publicaciones)) {
    $postIds = array_map(fn($p) => (int)$p['id'], $publicaciones);
    $ph = implode(',', array_fill(0, count($postIds), '?'));
    $stmtMed = $pdo->prepare("
        SELECT publicacion_id, ruta, tipo
        FROM publicacion_media
        WHERE publicacion_id IN ($ph)
        ORDER BY orden ASC, id ASC
    ");
    $stmtMed->execute($postIds);
    foreach ($stmtMed->fetchAll() as $m) {
        $pid = (int)$m['publicacion_id'];
        $mediaPorPost[$pid][] = $m;
    }
}

// Colaboradores destacados
$stmtColab = $pdo->prepare("
    SELECT u.id, u.usuario, u.avatar, COUNT(p.id) AS total_posts
    FROM publicaciones p
    INNER JOIN usuarios u ON p.usuario_id = u.id
    WHERE {$condPosts}
      AND COALESCE(p.estado_moderacion, 'aprobada') = 'aprobada'
    GROUP BY u.id, u.usuario, u.avatar
    ORDER BY total_posts DESC, u.usuario ASC
    LIMIT 3
");
$stmtColab->execute($paramsPosts);
$colaboradores = $stmtColab->fetchAll();

// Helpers
function jpSiglas(string $texto): string {
    $palabras = preg_split('/\s+/u', trim($texto)) ?: [];
    if (count($palabras) >= 2) {
        return mb_strtoupper(mb_substr($palabras[0], 0, 1, 'UTF-8') . mb_substr($palabras[1], 0, 1, 'UTF-8'), 'UTF-8');
    }
    return mb_strtoupper(mb_substr($texto, 0, 2, 'UTF-8'), 'UTF-8');
}

function jpFormatoCifra(int $n): string {
    if ($n >= 1000000) return round($n / 1000000, 1) . 'M';
    if ($n >= 1000) return round($n / 1000, 1) . 'K';
    return (string)$n;
}

function jpTiempoRelativo(?string $fecha): string {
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

$paletaHero = ['#167938', '#C8103E', '#0A7A8F', '#526273', '#B85400', '#5E8C08', '#7C2AE8'];
$colorHero = $paletaHero[$jid % count($paletaHero)];
$tieneImagen = !empty($juego['imagen']) && $juego['imagen'] !== 'img/default-game.jpg';
$siglasJuego = jpSiglas((string)$juego['titulo']);
$anioLanzamiento = !empty($juego['fecha_lanzamiento']) ? substr((string)$juego['fecha_lanzamiento'], 0, 4) : 'Sin fecha';
$descCorta = $juego['descripcion']
    ? mb_strimwidth(preg_replace('/\s+/', ' ', trim((string)$juego['descripcion'])), 0, 145, '...', 'UTF-8')
    : 'Comparte guías, capturas, builds y dudas con la comunidad.';

$coloresColab = ['#8B5CF6', '#0E7490', '#475569'];

$vStyle = @filemtime('css/style.css') ?: 1;
$vJuego = @filemtime('css/juego.css') ?: 1;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($juego['titulo']) ?> - ForoXogo</title>
    <link rel="stylesheet" href="css/style.css?v=<?= $vStyle ?>">
    <link rel="stylesheet" href="css/juego.css?v=<?= $vJuego ?>">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main class="jp-main">
        <a href="juegos.php" class="jp-volver">&larr; Todos los juegos</a>

        <section class="jp-hero-card">
            <div class="jp-hero-banner" style="background: <?= htmlspecialchars($colorHero) ?>;">
                <?php if ($tieneImagen): ?>
                    <img src="<?= htmlspecialchars($juego['imagen']) ?>" alt="<?= htmlspecialchars($juego['titulo']) ?>" class="jp-hero-banner-img">
                <?php endif; ?>
            </div>

            <div class="jp-hero-body">
                <div class="jp-hero-top">
                    <div class="jp-hero-identidad">
                        <div class="jp-hero-avatar" style="background: <?= htmlspecialchars($colorHero) ?>;">
                            <?php if ($tieneImagen): ?>
                                <img src="<?= htmlspecialchars($juego['imagen']) ?>" alt="<?= htmlspecialchars($juego['titulo']) ?>">
                            <?php else: ?>
                                <?= htmlspecialchars($siglasJuego) ?>
                            <?php endif; ?>
                        </div>

                        <div class="jp-hero-info">
                            <div class="jp-hero-titulo-fila">
                                <h1 class="jp-hero-titulo"><?= htmlspecialchars($juego['titulo']) ?></h1>
                                <span class="jp-badge-cat"><?= htmlspecialchars($juego['categoria'] ?: 'General') ?></span>
                            </div>
                            <p class="jp-hero-desc"><?= htmlspecialchars($descCorta) ?></p>
                        </div>
                    </div>

                    <div class="jp-hero-acciones">
                        <button
                            type="button"
                            id="btnSeguirJuego"
                            class="jp-btn-seguir <?= $loSigue ? 'siguiendo' : '' ?>"
                            data-juego-id="<?= $jid ?>"
                            aria-pressed="<?= $loSigue ? 'true' : 'false' ?>"
                        >
                            <?= $loSigue ? 'Siguiendo' : 'Seguir' ?>
                        </button>
                        <a href="crear-publicacion.php?juego_id=<?= $jid ?>" class="jp-btn-crear">
                            + Crear publicación
                        </a>
                    </div>
                </div>

                <div class="jp-hero-stats">
                    <span><strong><?= count($publicaciones) ?></strong> publicaciones</span>
                    <span><strong><?= count($forosJuego) ?></strong> foros</span>
                    <span><strong id="contadorSeguidores"><?= htmlspecialchars(jpFormatoCifra($totalSeguidores)) ?></strong> seguidores</span>
                </div>
            </div>
        </section>

        <div class="jp-layout">
            <section class="jp-panel">
                <nav class="jp-tabs-nav" role="tablist">
                    <button type="button" class="jp-tab-btn active" data-tab="publicaciones">Publicaciones</button>
                    <button type="button" class="jp-tab-btn" data-tab="foros">
                        Foros <span class="jp-tab-count"><?= count($forosJuego) ?></span>
                    </button>
                    <button type="button" class="jp-tab-btn" data-tab="acerca">Acerca de</button>
                </nav>

                <!-- Pestaña 1: Publicaciones -->
                <div class="jp-tab-panel" id="tab-publicaciones">
                    <div class="jp-filtros-fila">
                        <div class="jp-pills-grupo" id="filtrosTipoPost">
                            <button type="button" class="jp-pill active" data-filtro="todas">Todas</button>
                            <button type="button" class="jp-pill" data-filtro="juego">De juego</button>
                            <button type="button" class="jp-pill" data-filtro="foros">De foros</button>
                            <button type="button" class="jp-pill" data-filtro="video">Con vídeo</button>
                            <button type="button" class="jp-pill" data-filtro="fotos">Con fotos</button>
                        </div>

                        <select id="selectOrdenPosts" class="jp-orden-select" aria-label="Ordenar publicaciones">
                            <option value="recientes">Más recientes</option>
                            <option value="votos">Más votadas</option>
                            <option value="comentarios">Más comentadas</option>
                        </select>
                    </div>

                    <?php if (empty($publicaciones)): ?>
                        <div class="jp-vacio">Todavía no hay publicaciones sobre <?= htmlspecialchars($juego['titulo']) ?>.</div>
                    <?php else: ?>
                        <div class="jp-posts-lista" id="listaPostsJuego">
                            <?php foreach ($publicaciones as $idx => $p): ?>
                                <?php
                                $pid = (int)$p['id'];
                                $esDeForo = !empty($p['comunidad_id']);
                                $medios = $mediaPorPost[$pid] ?? [];
                                $numFotos = 0;
                                $numVideos = 0;
                                $primerFoto = null;

                                foreach ($medios as $m) {
                                    $tipoM = strtolower((string)($m['tipo'] ?? ''));
                                    $rutaM = (string)($m['ruta'] ?? '');
                                    $esVid = str_contains($tipoM, 'video') || preg_match('/\.(mp4|webm)$/i', $rutaM);
                                    if ($esVid) {
                                        $numVideos++;
                                    } else {
                                        $numFotos++;
                                        if ($primerFoto === null && $rutaM !== '') {
                                            $primerFoto = $rutaM;
                                        }
                                    }
                                }

                                $extracto = preg_replace('/\s+/', ' ', trim((string)$p['contenido']));
                                $tsFecha = strtotime((string)$p['fecha']) ?: 0;
                                $sigForo = $esDeForo ? jpSiglas((string)($p['foro_icono'] ?: $p['foro_nombre'] ?: 'FO')) : '';
                                $colForo = $p['foro_color'] ?: '#8B5CF6';
                                ?>
                                <article
                                    class="jp-post-row"
                                    data-href="publicacion.php?id=<?= $pid ?>"
                                    data-origen="<?= $esDeForo ? 'foros' : 'juego' ?>"
                                    data-video="<?= $numVideos > 0 ? '1' : '0' ?>"
                                    data-fotos="<?= $numFotos > 0 ? '1' : '0' ?>"
                                    data-fecha="<?= $tsFecha ?>"
                                    data-votos="<?= (int)$p['total_votos'] ?>"
                                    data-comentarios="<?= (int)$p['total_comentarios'] ?>"
                                    <?= $idx >= 6 ? 'hidden' : '' ?>
                                >
                                    <div class="jp-post-votos">
                                        <span class="jp-post-votos-num"><?= (int)$p['total_votos'] ?></span>
                                        <span class="jp-post-votos-lbl">votos</span>
                                    </div>

                                    <div class="jp-post-contenido">
                                        <div class="jp-post-meta">
                                            <?php if ($esDeForo): ?>
                                                <a href="foro.php?f=<?= urlencode($p['foro_slug']) ?>" class="jp-chip-foro-ico" style="background: <?= htmlspecialchars($colForo) ?>;"><?= htmlspecialchars($sigForo) ?></a>
                                                <a href="foro.php?f=<?= urlencode($p['foro_slug']) ?>" class="jp-chip-foro-slug" style="text-decoration:none;">f/<?= htmlspecialchars($p['foro_slug']) ?></a>
                                                <span class="jp-chip-foro-tag">Foro</span>
                                                <?php if (!empty($p['etiqueta_foro'])): ?>
                                                    <span class="jp-chip-etiqueta"><?= htmlspecialchars($p['etiqueta_foro']) ?></span>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="jp-chip-juego"><?= htmlspecialchars($juego['titulo']) ?></span>
                                            <?php endif; ?>
                                            <span>
                                                <a href="<?= htmlspecialchars(urlPerfilUsuario((int)$p['usuario_id'])) ?>" class="fx-autor-link">
                                                    <?= htmlspecialchars($p['autor_nombre']) ?>
                                                </a>
                                                &middot; <?= htmlspecialchars(jpTiempoRelativo($p['fecha'])) ?>
                                            </span>
                                        </div>

                                        <a href="publicacion.php?id=<?= $pid ?>" style="text-decoration:none;color:inherit;">
                                            <h3 class="jp-post-titulo"><?= htmlspecialchars($p['titulo']) ?></h3>
                                        </a>
                                        <p class="jp-post-extracto"><?= htmlspecialchars($extracto) ?></p>

                                        <div class="jp-post-pie">
                                            <?= (int)$p['total_comentarios'] ?> comentarios
                                            <?php if ($numVideos > 0): ?>
                                                &middot; Vídeo
                                            <?php elseif ($numFotos > 0): ?>
                                                &middot; <?= $numFotos ?> <?= $numFotos === 1 ? 'foto' : 'fotos' ?>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <?php if ($numVideos > 0 || $numFotos > 0): ?>
                                        <a href="publicacion.php?id=<?= $pid ?>" class="jp-post-media" style="text-decoration:none;">
                                            <?php if ($numVideos > 0): ?>
                                                <span class="jp-media-play">&#9654;</span>
                                            <?php elseif ($primerFoto): ?>
                                                <img src="<?= htmlspecialchars($primerFoto) ?>" alt="Miniatura" loading="lazy">
                                            <?php else: ?>
                                                <span class="jp-media-foto-ico">&#128247;</span>
                                            <?php endif; ?>
                                        </a>
                                    <?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        </div>

                        <div id="vacioFiltroPosts" class="jp-vacio" style="display:none;">
                            No hay publicaciones que coincidan con este filtro.
                        </div>

                        <div class="jp-cargar-wrap" id="wrapCargarPosts" <?= count($publicaciones) <= 6 ? 'style="display:none;"' : '' ?>>
                            <button type="button" id="btnCargarMasPosts" class="jp-btn-cargar">Cargar más publicaciones</button>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Pestaña 2: Foros -->
                <div class="jp-tab-panel" id="tab-foros" hidden>
                    <?php if (empty($forosJuego)): ?>
                        <div class="jp-vacio">Aún no hay foros vinculados a <?= htmlspecialchars($juego['titulo']) ?>.</div>
                    <?php else: ?>
                        <?php foreach ($forosJuego as $f): ?>
                            <?php
                            $fid = (int)$f['id'];
                            $sigF = jpSiglas((string)($f['icono'] ?: $f['nombre']));
                            $colF = $f['icono_color'] ?: '#8B5CF6';
                            $esM = !empty($f['es_miembro']);
                            ?>
                            <div class="jp-foro-item">
                                <a href="foro.php?f=<?= urlencode($f['slug']) ?>" class="jp-foro-ico" style="background: <?= htmlspecialchars($colF) ?>;">
                                    <?= htmlspecialchars($sigF) ?>
                                </a>
                                <div class="jp-foro-info">
                                    <a href="foro.php?f=<?= urlencode($f['slug']) ?>" class="jp-foro-nombre"><?= htmlspecialchars($f['nombre']) ?></a>
                                    <div class="jp-foro-sub">
                                        f/<?= htmlspecialchars($f['slug']) ?> &middot;
                                        <span data-foro-miembros="<?= $fid ?>"><?= number_format((int)$f['total_miembros'], 0, ',', '.') ?></span> miembros
                                    </div>
                                </div>
                                <button type="button" class="jp-btn-unirse <?= $esM ? 'unido' : '' ?>" data-foro-id="<?= $fid ?>">
                                    <?= $esM ? 'Unido' : 'Unirse' ?>
                                </button>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- Pestaña 3: Acerca de -->
                <div class="jp-tab-panel" id="tab-acerca" hidden>
                    <p class="jp-acerca-texto"><?= htmlspecialchars($juego['descripcion'] ?: 'Sin descripción disponible.') ?></p>
                    <div class="jp-datos-lista">
                        <div class="jp-dato-fila">
                            <span class="jp-dato-lbl">Categoría</span>
                            <span class="jp-dato-val"><?= htmlspecialchars($juego['categoria'] ?: 'General') ?></span>
                        </div>
                        <div class="jp-dato-fila">
                            <span class="jp-dato-lbl">Lanzamiento</span>
                            <span class="jp-dato-val"><?= htmlspecialchars($juego['fecha_lanzamiento'] ?: 'Sin fecha') ?></span>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Barra lateral derecha -->
            <aside class="jp-sidebar">
                <div class="jp-side-card">
                    <h2 class="jp-side-titulo">Foros de <?= htmlspecialchars($juego['titulo']) ?></h2>

                    <?php if (empty($forosJuego)): ?>
                        <p class="jp-foro-sub" style="margin-bottom:14px;">Todavía no hay foros para este juego.</p>
                    <?php else: ?>
                        <?php foreach (array_slice($forosJuego, 0, 3) as $f): ?>
                            <?php
                            $fid = (int)$f['id'];
                            $sigF = jpSiglas((string)($f['icono'] ?: $f['nombre']));
                            $colF = $f['icono_color'] ?: '#8B5CF6';
                            $esM = !empty($f['es_miembro']);
                            ?>
                            <div class="jp-foro-item">
                                <a href="foro.php?f=<?= urlencode($f['slug']) ?>" class="jp-foro-ico" style="background: <?= htmlspecialchars($colF) ?>;">
                                    <?= htmlspecialchars($sigF) ?>
                                </a>
                                <div class="jp-foro-info">
                                    <a href="foro.php?f=<?= urlencode($f['slug']) ?>" class="jp-foro-nombre"><?= htmlspecialchars($f['nombre']) ?></a>
                                    <div class="jp-foro-sub">
                                        f/<?= htmlspecialchars($f['slug']) ?> &middot;
                                        <span data-foro-miembros="<?= $fid ?>"><?= number_format((int)$f['total_miembros'], 0, ',', '.') ?></span> miembros
                                    </div>
                                </div>
                                <button type="button" class="jp-btn-unirse <?= $esM ? 'unido' : '' ?>" data-foro-id="<?= $fid ?>">
                                    <?= $esM ? 'Unido' : 'Unirse' ?>
                                </button>
                            </div>
                        <?php endforeach; ?>

                        <?php if (count($forosJuego) > 3): ?>
                            <button type="button" class="jp-link-todos-foros" id="btnVerTodosForos">
                                Ver los <?= count($forosJuego) ?> foros
                            </button>
                        <?php endif; ?>
                    <?php endif; ?>

                    <a href="crear-comunidad.php?juego_id=<?= $jid ?>" class="jp-btn-crear-foro">+ Crear foro de este juego</a>
                </div>

                <div class="jp-side-card">
                    <h2 class="jp-side-titulo">Acerca del juego</h2>
                    <div class="jp-datos-lista">
                        <div class="jp-dato-fila">
                            <span class="jp-dato-lbl">Lanzamiento</span>
                            <span class="jp-dato-val"><?= htmlspecialchars($anioLanzamiento) ?></span>
                        </div>
                        <div class="jp-dato-fila">
                            <span class="jp-dato-lbl">Género</span>
                            <span class="jp-dato-val"><?= htmlspecialchars($juego['categoria'] ?: 'General') ?></span>
                        </div>
                        <div class="jp-dato-fila">
                            <span class="jp-dato-lbl">Actividad</span>
                            <span class="jp-dato-val"><?= count($publicaciones) ?> publicaciones</span>
                        </div>
                    </div>
                    <div class="jp-tags-wrap">
                        <span class="jp-tag-plat"><?= htmlspecialchars($juego['categoria'] ?: 'General') ?></span>
                        <?php if ($anioLanzamiento !== 'Sin fecha'): ?>
                            <span class="jp-tag-plat"><?= htmlspecialchars($anioLanzamiento) ?></span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="jp-side-card">
                    <h2 class="jp-side-titulo">Colaboradores destacados</h2>
                    <?php if (empty($colaboradores)): ?>
                        <p class="jp-foro-sub" style="margin:0;">Aún no hay colaboradores en este juego.</p>
                    <?php else: ?>
                        <?php foreach ($colaboradores as $idx => $col): ?>
                            <?php
                            $colColor = $coloresColab[$idx % count($coloresColab)];
                            $colIni = jpSiglas((string)$col['usuario']);
                            $nColPosts = (int)$col['total_posts'];
                            ?>
                            <a href="<?= htmlspecialchars(urlPerfilUsuario((int)$col['id'])) ?>" class="jp-colab-item">
                                <span class="jp-colab-avatar" style="background: <?= htmlspecialchars($colColor) ?>;">
                                    <?php if (!empty($col['avatar'])): ?>
                                        <img src="<?= htmlspecialchars($col['avatar']) ?>" alt="<?= htmlspecialchars($col['usuario']) ?>" onerror="this.style.display='none'; this.nextElementSibling.style.display='';">
                                        <span style="display:none;"><?= htmlspecialchars($colIni) ?></span>
                                    <?php else: ?>
                                        <?= htmlspecialchars($colIni) ?>
                                    <?php endif; ?>
                                </span>
                                <div>
                                    <div class="jp-colab-nombre"><?= htmlspecialchars($col['usuario']) ?></div>
                                    <div class="jp-colab-posts"><?= $nColPosts ?> <?= $nColPosts === 1 ? 'publicación' : 'publicaciones' ?></div>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </aside>
        </div>
    </main>

    <?php include 'includes/footer.php'; ?>

    <script src="js/juego.js"></script>
</body>
</html>