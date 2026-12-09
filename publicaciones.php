<?php
session_start();
require_once 'api/config/db.php';

$uidActual = isset($_SESSION['usuario_activo']['id']) ? (int)$_SESSION['usuario_activo']['id'] : 0;
$filtro = $_GET['filtro'] ?? 'Todas';
$filtrosValidos = ['Todas', 'Juegos', 'Foros', 'Con vídeo', 'Con fotos'];
if (!in_array($filtro, $filtrosValidos, true)) {
    $filtro = 'Todas';
}

$where = ["p.estado_moderacion = 'aprobada'"];
if ($filtro === 'Juegos') {
    $where[] = "p.comunidad_id IS NULL";
} elseif ($filtro === 'Foros') {
    $where[] = "p.comunidad_id IS NOT NULL";
} elseif ($filtro === 'Con vídeo') {
    $where[] = "EXISTS (SELECT 1 FROM publicacion_media pmv WHERE pmv.publicacion_id = p.id AND pmv.tipo = 'video')";
} elseif ($filtro === 'Con fotos') {
    $where[] = "EXISTS (SELECT 1 FROM publicacion_media pmf WHERE pmf.publicacion_id = p.id AND pmf.tipo = 'imagen')";
}

$sql = "
    SELECT p.id, p.titulo, p.contenido, p.fecha, p.tipo_contenido, p.etiqueta_foro, p.spoiler, p.fijada,
           u.usuario AS autor_nombre,
           j.titulo AS juego_nombre,
           c.slug AS foro_slug, c.nombre AS foro_nombre, c.icono AS foro_icono, c.icono_color AS foro_color,
           COALESCE((SELECT SUM(v.tipo) FROM votos v WHERE v.publicacion_id = p.id), 0) AS total_votos,
           (SELECT COUNT(*) FROM comentarios com WHERE com.publicacion_id = p.id) AS total_comentarios
    FROM publicaciones p
    INNER JOIN usuarios u ON p.usuario_id = u.id
    LEFT JOIN juegos j ON p.juego_id = j.id
    LEFT JOIN comunidades c ON p.comunidad_id = c.id
    WHERE " . implode(" AND ", $where) . "
    ORDER BY p.fijada DESC, p.fecha DESC, p.id DESC
";
$stmt = $pdo->query($sql);
$posts = $stmt->fetchAll();

// Agrupar media por publicación
$mediaPorPost = [];
if (!empty($posts)) {
    $idsPosts = array_column($posts, 'id');
    $ph = implode(',', array_fill(0, count($idsPosts), '?'));
    $stmtM = $pdo->prepare("SELECT * FROM publicacion_media WHERE publicacion_id IN ($ph) ORDER BY orden ASC, id ASC");
    $stmtM->execute($idsPosts);
    foreach ($stmtM->fetchAll() as $m) {
        $mediaPorPost[(int)$m['publicacion_id']][] = $m;
    }
}

function formatearDuracion(?int $seg): string {
    $s = max(1, (int)($seg ?? 42));
    return sprintf('%d:%02d', floor($s / 60), $s % 60);
}

function tiempoRelativoFeed(string $fechaSql): string {
    $ts = strtotime($fechaSql);
    if (!$ts) return '';
    $diff = max(0, time() - $ts);
    if ($diff < 60) return 'hace unos segundos';
    if ($diff < 3600) return 'hace ' . floor($diff / 60) . ' min';
    if ($diff < 86400) return 'hace ' . floor($diff / 3600) . ' h';
    return 'hace ' . floor($diff / 86400) . ' días';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Publicaciones - ForoXogo</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/publicaciones.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main class="pub-feed-main">
        <div class="pub-feed-top">
            <div>
                <h1 class="pub-feed-titulo">Publicaciones</h1>
                <p class="pub-feed-subtitulo">Lo último de los juegos y de los foros.</p>
            </div>
            <a href="<?= $uidActual > 0 ? 'crear-publicacion.php' : 'login.php' ?>" class="pub-btn-crear">+ Crear publicación</a>
        </div>

        <div class="pub-filtros-fila">
            <?php foreach ($filtrosValidos as $fItem): ?>
                <a href="publicaciones.php?filtro=<?= urlencode($fItem) ?>" class="pub-filtro-pill <?= $filtro === $fItem ? 'active' : '' ?>">
                    <?= htmlspecialchars($fItem) ?>
                </a>
            <?php endforeach; ?>
        </div>

        <div class="pub-feed-lista">
            <?php if (empty($posts)): ?>
                <p class="pub-feed-vacio">No hay publicaciones con este filtro.</p>
            <?php else: ?>
                <?php foreach ($posts as $p): ?>
                    <?php
                        $pid = (int)$p['id'];
                        $esForo = !empty($p['foro_slug']);
                        $fijada = !empty($p['fijada']);
                        $medias = $mediaPorPost[$pid] ?? [];
                        $fotos = array_values(array_filter($medias, fn($x) => $x['tipo'] === 'imagen'));
                        $videos = array_values(array_filter($medias, fn($x) => $x['tipo'] === 'video'));
                        $siglasForo = $esForo ? mb_strtoupper(mb_substr($p['foro_icono'] ?: $p['foro_nombre'], 0, 2, 'UTF-8'), 'UTF-8') : '';
                    ?>
                    <article class="pub-card <?= ($esForo && $fijada) ? 'es-fijada' : '' ?>">
                        <div class="pub-card-votos">
                            <span class="pub-votos-num"><?= (int)$p['total_votos'] ?></span>
                            <span class="pub-votos-lbl">votos</span>
                        </div>

                        <div class="pub-card-cuerpo">
                            <div class="pub-card-meta">
                                <?php if ($esForo): ?>
                                    <span class="pub-foro-badge-ico" style="background-color: <?= htmlspecialchars($p['foro_color'] ?: '#8B5CF6') ?>;">
                                        <?= htmlspecialchars($siglasForo) ?>
                                    </span>
                                    <a href="foro.php?f=<?= urlencode($p['foro_slug']) ?>" class="pub-foro-slug">
                                        f/<?= htmlspecialchars($p['foro_slug']) ?>
                                    </a>
                                    <span class="pub-tag-foro">Foro</span>
                                    <?php if (!empty($p['etiqueta_foro'])): ?>
                                        <span class="pub-tag-etiqueta-foro"><?= htmlspecialchars($p['etiqueta_foro']) ?></span>
                                    <?php endif; ?>
                                    <?php if ($fijada): ?>
                                        <span class="pub-tag-fijada">Fijada</span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="pub-tag-juego"><?= htmlspecialchars($p['juego_nombre'] ?? 'Juego') ?></span>
                                    <?php if (!empty($p['tipo_contenido'])): ?>
                                        <span class="pub-tipo-sub"><?= htmlspecialchars($p['tipo_contenido']) ?></span>
                                    <?php endif; ?>
                                <?php endif; ?>

                                <span class="pub-autor-fecha">
                                    <a href="ver-perfil.php?usuario=<?= urlencode($p['autor_nombre']) ?>"><?= htmlspecialchars($p['autor_nombre']) ?></a>
                                    &middot; <?= htmlspecialchars(tiempoRelativoFeed($p['fecha'])) ?>
                                </span>
                            </div>

                            <h2 class="pub-card-titulo">
                                <a href="publicacion.php?id=<?= $pid ?>"><?= htmlspecialchars($p['titulo']) ?></a>
                            </h2>

                            <p class="pub-card-extracto">
                                <?= htmlspecialchars(mb_strimwidth(strip_tags($p['contenido']), 0, 180, '...')) ?>
                            </p>

                            <!-- Multimedia: mosaico de fotos o vídeo con miniatura -->
                            <?php if (!empty($videos)): ?>
                                <?php
                                    $vidPrincipal = $videos[0];
                                    $rutaVid = trim((string)($vidPrincipal['ruta'] ?? ''));
                                    $srcVidThumb = $rutaVid !== '' ? (str_contains($rutaVid, '#') ? $rutaVid : ($rutaVid . '#t=0.5')) : '';
                                    $posterVid = trim((string)($vidPrincipal['miniatura'] ?? ($vidPrincipal['poster'] ?? '')));
                                ?>
                                <a href="publicacion.php?id=<?= $pid ?>" class="pub-media-video-box">
                                    <?php if ($posterVid !== ''): ?>
                                        <img src="<?= htmlspecialchars($posterVid) ?>" alt="Miniatura de <?= htmlspecialchars($p['titulo']) ?>" loading="lazy">
                                    <?php elseif ($srcVidThumb !== ''): ?>
                                        <video src="<?= htmlspecialchars($srcVidThumb) ?>" preload="metadata" muted playsinline></video>
                                    <?php endif; ?>
                                    <span class="pub-video-play-btn">&#9654;</span>
                                    <span class="pub-video-duracion"><?= htmlspecialchars(formatearDuracion($vidPrincipal['duracion_seg'] ?? null)) ?></span>
                                </a>
                            <?php elseif (!empty($fotos)): ?>
                                <?php $totalFotos = count($fotos); ?>
                                <a href="publicacion.php?id=<?= $pid ?>" class="pub-mosaico-fotos">
                                    <div class="pub-mosaico-principal">
                                        <img src="<?= htmlspecialchars($fotos[0]['ruta']) ?>" alt="Imagen 1" class="pub-mosaico-img">
                                    </div>
                                    <div class="pub-mosaico-lateral">
                                        <?php if ($totalFotos >= 2): ?>
                                            <div class="pub-mosaico-secundaria">
                                                <img src="<?= htmlspecialchars($fotos[1]['ruta']) ?>" alt="Imagen 2" class="pub-mosaico-img">
                                            </div>
                                        <?php endif; ?>
                                        <?php if ($totalFotos >= 3): ?>
                                            <div class="pub-mosaico-extra">
                                                +<?= $totalFotos - 2 ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </a>
                            <?php endif; ?>

                            <div class="pub-card-pie">
                                <a href="publicacion.php?id=<?= $pid ?>"><?= (int)$p['total_comentarios'] ?> comentarios</a>
                                <?php if (!empty($videos)): ?>
                                    <span>&middot; Video</span>
                                <?php elseif (!empty($fotos)): ?>
                                    <span>&middot; <?= count($fotos) ?> fotos</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </main>

    <?php include 'includes/footer.php'; ?>

    <script src="js/publicaciones.js"></script>
</body>
</html>