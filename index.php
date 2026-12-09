<?php
session_start();
require_once 'api/config/db.php';

$uidActual = isset($_SESSION['usuario_activo']['id']) ? (int)$_SESSION['usuario_activo']['id'] : 0;

function iniUrlPerfil(int $usuarioId, int $uidSesion): string {
    return ($uidSesion > 0 && $uidSesion === $usuarioId) ? 'perfil.php' : ('ver-perfil.php?id=' . $usuarioId);
}

function iniSiglas(string $texto): string {
    $palabras = preg_split('/\s+/u', trim($texto)) ?: [];
    if (count($palabras) >= 2) {
        return mb_strtoupper(mb_substr($palabras[0], 0, 1, 'UTF-8') . mb_substr($palabras[1], 0, 1, 'UTF-8'), 'UTF-8');
    }
    return mb_strtoupper(mb_substr($texto ?: 'FX', 0, 2, 'UTF-8'), 'UTF-8');
}

function iniFormatoCorto(int $num): string {
    if ($num >= 1000000) {
        return rtrim(rtrim(number_format($num / 1000000, 1, '.', ''), '0'), '.') . 'M';
    }
    if ($num >= 1000) {
        return rtrim(rtrim(number_format($num / 1000, 1, '.', ''), '0'), '.') . 'K';
    }
    return (string)$num;
}

function iniTiempoRelativo(?string $fecha): string {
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

// Detectar columnas de estado/bloqueo en comunidades
$colsCom = [];
try {
    foreach ($pdo->query("SHOW COLUMNS FROM comunidades")->fetchAll() as $col) {
        $colsCom[$col['Field']] = true;
    }
} catch (Throwable $e) {
    $colsCom = [];
}

$condicionesForoActivo = [];
$condicionesForoActivoSinAlias = [];

if (isset($colsCom['estado'])) {
    $condicionesForoActivo[] = "LOWER(COALESCE(c.estado, 'activo')) NOT IN ('suspendido', 'cerrado', 'bloqueado')";
    $condicionesForoActivoSinAlias[] = "LOWER(COALESCE(estado, 'activo')) NOT IN ('suspendido', 'cerrado', 'bloqueado')";
}
if (isset($colsCom['bloqueado'])) {
    $condicionesForoActivo[] = "COALESCE(c.bloqueado, 0) = 0";
    $condicionesForoActivoSinAlias[] = "COALESCE(bloqueado, 0) = 0";
}

$sqlForoActivoC = !empty($condicionesForoActivo) ? implode(' AND ', $condicionesForoActivo) : '1=1';
$sqlForoActivo = !empty($condicionesForoActivoSinAlias) ? implode(' AND ', $condicionesForoActivoSinAlias) : '1=1';

// Acción POST rápida para Unirse / Dejar en Foros destacados
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $uidActual > 0 && ($_POST['accion'] ?? '') === 'toggle_foro_destacado') {
    $cidObj = (int)($_POST['comunidad_id'] ?? 0);
    if ($cidObj > 0) {
        $stmtForoCheck = $pdo->prepare("
            SELECT id, slug, COALESCE(privacidad, 'publico') AS privacidad
            FROM comunidades
            WHERE id = :cid AND {$sqlForoActivo}
            LIMIT 1
        ");
        $stmtForoCheck->execute(['cid' => $cidObj]);
        $fObj = $stmtForoCheck->fetch();

        if ($fObj && strtolower((string)$fObj['privacidad']) !== 'privado') {
            $stmtMemCheck = $pdo->prepare("SELECT rol, expulsado FROM comunidad_miembros WHERE comunidad_id = :cid AND usuario_id = :uid LIMIT 1");
            $stmtMemCheck->execute(['cid' => $cidObj, 'uid' => $uidActual]);
            $mObj = $stmtMemCheck->fetch();

            if ($mObj) {
                if ((int)$mObj['expulsado'] === 0 && strtolower((string)$mObj['rol']) !== 'creador') {
                    $pdo->prepare("DELETE FROM comunidad_miembros WHERE comunidad_id = :cid AND usuario_id = :uid")
                        ->execute(['cid' => $cidObj, 'uid' => $uidActual]);
                }
            } else {
                $pdo->prepare("INSERT INTO comunidad_miembros (comunidad_id, usuario_id, rol, expulsado) VALUES (:cid, :uid, 'miembro', 0)")
                    ->execute(['cid' => $cidObj, 'uid' => $uidActual]);
            }
        }
    }
    header('Location: index.php');
    exit;
}

// Cifras globales para las 4 tarjetas superiores
$totalMiembros = 0;
$totalForos = 0;
$totalPostsGlobal = 0;
$totalJuegos = 0;

try {
    $totalMiembros = (int)$pdo->query("SELECT COUNT(*) FROM usuarios")->fetchColumn();
} catch (Throwable $e) {}
try {
    $totalForos = (int)$pdo->query("SELECT COUNT(*) FROM comunidades WHERE {$sqlForoActivo}")->fetchColumn();
} catch (Throwable $e) {}
try {
    $totalPostsGlobal = (int)$pdo->query("
        SELECT COUNT(*)
        FROM publicaciones p
        LEFT JOIN comunidades c ON p.comunidad_id = c.id
        WHERE COALESCE(p.estado_moderacion, 'aprobada') = 'aprobada'
          AND (p.comunidad_id IS NULL OR ({$sqlForoActivoC}))
    ")->fetchColumn();
} catch (Throwable $e) {}
try {
    $totalJuegos = (int)$pdo->query("SELECT COUNT(*) FROM juegos")->fetchColumn();
} catch (Throwable $e) {}

// 4 Juegos populares (adaptado a las columnas reales de la tabla juegos)
$juegosPopulares = [];
try {
    $colsJuegos = [];
    foreach ($pdo->query("SHOW COLUMNS FROM juegos")->fetchAll() as $col) {
        $colsJuegos[$col['Field']] = true;
    }

    $colTitJ = isset($colsJuegos['titulo']) ? 'j.titulo' : (isset($colsJuegos['nombre']) ? 'j.nombre' : 'NULL');
    $colGenJ = isset($colsJuegos['genero']) ? 'j.genero' : (isset($colsJuegos['generos']) ? 'j.generos' : (isset($colsJuegos['categoria']) ? 'j.categoria' : 'NULL'));
    $colColJ = isset($colsJuegos['color']) ? 'j.color' : 'NULL';
    $colPorJ = isset($colsJuegos['portada']) ? 'j.portada' : (isset($colsJuegos['imagen']) ? 'j.imagen' : 'NULL');

    $stmtJ = $pdo->query("
        SELECT j.id,
               {$colTitJ} AS titulo,
               {$colGenJ} AS genero,
               {$colColJ} AS color,
               {$colPorJ} AS portada,
               (SELECT COUNT(*) FROM publicaciones p WHERE p.juego_id = j.id AND COALESCE(p.estado_moderacion, 'aprobada') = 'aprobada') AS num_posts,
               (SELECT COUNT(*) FROM comunidades c WHERE c.juego_id = j.id AND {$sqlForoActivoC}) AS num_foros
        FROM juegos j
        ORDER BY num_posts DESC, num_foros DESC, j.id ASC
        LIMIT 4
    ");
    $juegosPopulares = $stmtJ->fetchAll();
} catch (Throwable $e) {
    $juegosPopulares = [];
}

// Últimas publicaciones (excluyendo foros privados o bloqueados)
$ultimasPosts = [];
$mediaPorPost = [];
try {
    $ultimasPosts = $pdo->query("
        SELECT p.id, p.usuario_id, p.juego_id, p.comunidad_id, p.titulo, p.contenido, p.fecha, p.etiqueta_foro,
               u.usuario AS autor_nombre,
               j.titulo AS juego_nombre,
               c.slug AS foro_slug, c.nombre AS foro_nombre, c.icono AS foro_icono, c.icono_color AS foro_color,
               COALESCE((SELECT SUM(v.tipo) FROM votos v WHERE v.publicacion_id = p.id), 0) AS total_votos,
               (SELECT COUNT(*) FROM comentarios cm WHERE cm.publicacion_id = p.id) AS total_comentarios
        FROM publicaciones p
        INNER JOIN usuarios u ON p.usuario_id = u.id
        LEFT JOIN juegos j ON p.juego_id = j.id
        LEFT JOIN comunidades c ON p.comunidad_id = c.id
        WHERE COALESCE(p.estado_moderacion, 'aprobada') = 'aprobada'
          AND (
              p.comunidad_id IS NULL
              OR (COALESCE(c.privacidad, 'publico') != 'privado' AND {$sqlForoActivoC})
          )
        ORDER BY p.fecha DESC, p.id DESC
        LIMIT 3
    ")->fetchAll();

    if (!empty($ultimasPosts)) {
        $idsP = array_map(fn($x) => (int)$x['id'], $ultimasPosts);
        $ph = implode(',', array_fill(0, count($idsP), '?'));
        $stmtM = $pdo->prepare("SELECT * FROM publicacion_media WHERE publicacion_id IN ($ph) ORDER BY orden ASC, id ASC");
        $stmtM->execute($idsP);
        foreach ($stmtM->fetchAll() as $m) {
            $mediaPorPost[(int)$m['publicacion_id']][] = $m;
        }
    }
} catch (Throwable $e) {
    $ultimasPosts = [];
}

// Foros destacados en barra lateral (solo foros activos / no bloqueados)
$forosDestacados = [];
$misComunidadesIds = [];
try {
    $forosDestacados = $pdo->query("
        SELECT c.id, c.nombre, c.slug, c.icono, c.icono_color, c.icono_img,
               COALESCE(c.privacidad, 'publico') AS privacidad,
               (SELECT COUNT(*) FROM comunidad_miembros cm WHERE cm.comunidad_id = c.id AND cm.expulsado = 0) AS total_miembros
        FROM comunidades c
        WHERE {$sqlForoActivoC}
        ORDER BY total_miembros DESC, c.id ASC
        LIMIT 4
    ")->fetchAll();

    if ($uidActual > 0) {
        $stmtMisC = $pdo->prepare("SELECT comunidad_id FROM comunidad_miembros WHERE usuario_id = :uid AND expulsado = 0");
        $stmtMisC->execute(['uid' => $uidActual]);
        foreach ($stmtMisC->fetchAll(PDO::FETCH_COLUMN) as $cidM) {
            $misComunidadesIds[(int)$cidM] = true;
        }
    }
} catch (Throwable $e) {
    $forosDestacados = [];
}

$coloresJuegos = ['#167938', '#C8103E', '#0A7A8F', '#334155', '#7C3AED', '#B85400'];

$vStyle = @filemtime('css/style.css') ?: 1;
$vIni   = @filemtime('css/index.css') ?: 1;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inicio - ForoXogo</title>
    <link rel="stylesheet" href="css/style.css?v=<?= $vStyle ?>">
    <link rel="stylesheet" href="css/index.css?v=<?= $vIni ?>">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main class="ini-main">
        <!-- Presentación y 4 cifras -->
        <section class="ini-hero">
            <div>
                <h1 class="ini-hero-titulo">La comunidad definitiva para hablar de videojuegos</h1>
                <p class="ini-hero-subtitulo">
                    Debate, comparte capturas y vídeos, y crea tu propio foro con tus normas y tus moderadores.
                </p>
                <div class="ini-hero-acciones">
                    <a href="juegos.php" class="ini-btn-primario">Explorar juegos</a>
                    <a href="<?= $uidActual > 0 ? 'crear-comunidad.php' : 'login.php' ?>" class="ini-btn-secundario">Crear una comunidad</a>
                </div>
            </div>

            <div class="ini-stats-grid">
                <div class="ini-stat-card">
                    <span class="ini-stat-num"><?= htmlspecialchars(iniFormatoCorto($totalMiembros)) ?></span>
                    <span class="ini-stat-lbl">Miembros</span>
                </div>
                <div class="ini-stat-card">
                    <span class="ini-stat-num"><?= htmlspecialchars(iniFormatoCorto($totalForos)) ?></span>
                    <span class="ini-stat-lbl">Foros</span>
                </div>
                <div class="ini-stat-card">
                    <span class="ini-stat-num"><?= htmlspecialchars(iniFormatoCorto($totalPostsGlobal)) ?></span>
                    <span class="ini-stat-lbl">Publicaciones</span>
                </div>
                <div class="ini-stat-card">
                    <span class="ini-stat-num"><?= htmlspecialchars(iniFormatoCorto($totalJuegos)) ?></span>
                    <span class="ini-stat-lbl">Juegos</span>
                </div>
            </div>
        </section>

        <!-- Juegos populares -->
        <section class="ini-juegos-sec">
            <div class="ini-sec-cab">
                <h2 class="ini-sec-titulo">Juegos populares</h2>
                <a href="juegos.php" class="ini-ver-todos">Ver todos &rarr;</a>
            </div>

            <div class="ini-juegos-grid">
                <?php foreach ($juegosPopulares as $idxJ => $j): ?>
                    <?php
                    $tituloJ = (string)($j['titulo'] ?? 'Juego');
                    $siglasJ = iniSiglas($tituloJ);
                    $colorJ = $j['color'] ?: $coloresJuegos[$idxJ % count($coloresJuegos)];
                    $portadaJ = trim((string)($j['portada'] ?? ''));
                    ?>
                    <a href="juego.php?id=<?= (int)$j['id'] ?>" class="ini-juego-card">
                        <div
                            class="ini-juego-banner"
                            style="<?= $portadaJ !== '' ? "background-image:url('" . htmlspecialchars($portadaJ, ENT_QUOTES) . "');" : "background:" . htmlspecialchars($colorJ) . ";" ?>"
                        >
                            <?php if ($portadaJ === ''): ?>
                                <span class="ini-juego-siglas"><?= htmlspecialchars($siglasJ) ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="ini-juego-body">
                            <h3 class="ini-juego-nombre"><?= htmlspecialchars($tituloJ) ?></h3>
                            <?php if (!empty($j['genero'])): ?>
                                <span class="ini-juego-gen"><?= htmlspecialchars((string)$j['genero']) ?></span>
                            <?php endif; ?>
                            <div class="ini-juego-meta">
                                <strong><?= (int)$j['num_posts'] ?></strong> publicaciones &middot;
                                <strong><?= (int)$j['num_foros'] ?></strong> foros
                            </div>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- Últimas publicaciones + Barra lateral -->
        <div class="ini-cuerpo-layout">
            <section>
                <div class="ini-sec-cab">
                    <h2 class="ini-sec-titulo">Últimas publicaciones</h2>
                    <a href="publicaciones.php" class="ini-ver-todos">Ver todas &rarr;</a>
                </div>

                <div class="ini-posts-lista">
                    <?php if (empty($ultimasPosts)): ?>
                        <div class="ini-side-card" style="text-align:center;color:#94A3B8;">
                            Aún no hay publicaciones recientes.
                        </div>
                    <?php else: ?>
                        <?php foreach ($ultimasPosts as $p): ?>
                            <?php
                            $pid = (int)$p['id'];
                            $esForo = !empty($p['foro_slug']);
                            $siglasF = $esForo ? iniSiglas((string)($p['foro_icono'] ?: $p['foro_nombre'])) : '';
                            $colorF = $p['foro_color'] ?: '#8B5CF6';
                            $etqF = trim((string)($p['etiqueta_foro'] ?? ''));
                            $urlDet = 'publicacion.php?id=' . $pid;
                            $extracto = mb_strimwidth(preg_replace('/\s+/', ' ', trim(strip_tags((string)$p['contenido']))), 0, 130, '...', 'UTF-8');

                            $medias = $mediaPorPost[$pid] ?? [];
                            $videoSrc = '';
                            $fotoSrc = '';
                            foreach ($medias as $m) {
                                $tM = strtolower((string)($m['tipo'] ?? ''));
                                $rM = trim((string)($m['ruta'] ?? ''));
                                if ($rM === '') continue;
                                if (str_contains($tM, 'video') || preg_match('/\.(mp4|webm)(\?.*)?$/i', $rM)) {
                                    if ($videoSrc === '') $videoSrc = $rM;
                                } elseif ($fotoSrc === '') {
                                    $fotoSrc = $rM;
                                }
                            }
                            ?>
                            <article class="ini-post-card">
                                <div class="ini-post-votos">
                                    <span class="ini-post-votos-num"><?= (int)$p['total_votos'] ?></span>
                                    <span class="ini-post-votos-lbl">votos</span>
                                </div>

                                <div class="ini-post-centro">
                                    <div class="ini-post-meta">
                                        <?php if ($esForo): ?>
                                            <span class="ini-foro-ico" style="background: <?= htmlspecialchars($colorF) ?>;"><?= htmlspecialchars($siglasF) ?></span>
                                            <a href="foro.php?f=<?= urlencode($p['foro_slug']) ?>" class="ini-foro-link">f/<?= htmlspecialchars($p['foro_slug']) ?></a>
                                            <span class="ini-tag-foro">Foro</span>
                                            <?php if ($etqF !== ''): ?>
                                                <span class="ini-tag-etq"><?= htmlspecialchars($etqF) ?></span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="ini-tag-juego"><?= htmlspecialchars($p['juego_nombre'] ?? 'Juego') ?></span>
                                        <?php endif; ?>

                                        <span>
                                            <a href="<?= htmlspecialchars(iniUrlPerfil((int)$p['usuario_id'], $uidActual)) ?>" class="fx-autor-link">
                                                <?= htmlspecialchars($p['autor_nombre']) ?>
                                            </a>
                                            &middot; <?= htmlspecialchars(iniTiempoRelativo($p['fecha'])) ?>
                                        </span>
                                    </div>

                                    <h3 class="ini-post-titulo">
                                        <a href="<?= htmlspecialchars($urlDet) ?>"><?= htmlspecialchars($p['titulo']) ?></a>
                                    </h3>
                                    <p class="ini-post-extracto"><?= htmlspecialchars($extracto) ?></p>

                                    <div class="ini-post-pie">
                                        <a href="<?= htmlspecialchars($urlDet) ?>#seccionComentarios">
                                            <?= (int)$p['total_comentarios'] ?> <?= (int)$p['total_comentarios'] === 1 ? 'comentario' : 'comentarios' ?>
                                        </a>
                                    </div>
                                </div>

                                <?php if ($videoSrc !== ''): ?>
                                    <a href="<?= htmlspecialchars($urlDet) ?>" class="ini-post-thumb" aria-label="Ver vídeo">
                                        <video src="<?= htmlspecialchars($videoSrc) ?>#t=0.5" preload="metadata" muted playsinline style="position:absolute;inset:0;"></video>
                                        <span class="ini-thumb-play">&#9654;</span>
                                    </a>
                                <?php elseif ($fotoSrc !== ''): ?>
                                    <a href="<?= htmlspecialchars($urlDet) ?>" class="ini-post-thumb" aria-label="Ver foto">
                                        <img src="<?= htmlspecialchars($fotoSrc) ?>" alt="Miniatura" loading="lazy">
                                    </a>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>

            <!-- Barra lateral: Foros destacados + Tarjeta violeta -->
            <aside class="ini-sidebar">
                <div class="ini-side-card">
                    <h2 class="ini-side-titulo">Foros destacados</h2>

                    <?php foreach ($forosDestacados as $fd): ?>
                        <?php
                        $cidF = (int)$fd['id'];
                        $sigF = iniSiglas((string)($fd['icono'] ?: $fd['nombre']));
                        $colF = $fd['icono_color'] ?: '#8B5CF6';
                        $icoF = trim((string)($fd['icono_img'] ?? ''));
                        $unido = isset($misComunidadesIds[$cidF]);
                        $esPriv = (strtolower((string)$fd['privacidad']) === 'privado');
                        ?>
                        <div class="ini-foro-item">
                            <div class="ini-foro-item-izq">
                                <span class="ini-foro-avatar" style="background: <?= htmlspecialchars($colF) ?>;">
                                    <?php if ($icoF !== ''): ?>
                                        <img src="<?= htmlspecialchars($icoF) ?>" alt="<?= htmlspecialchars($fd['nombre']) ?>">
                                    <?php else: ?>
                                        <?= htmlspecialchars($sigF) ?>
                                    <?php endif; ?>
                                </span>
                                <div style="min-width:0;">
                                    <a href="foro.php?f=<?= urlencode($fd['slug']) ?>" class="ini-foro-nombre-link">
                                        <?= htmlspecialchars($fd['nombre']) ?>
                                    </a>
                                    <span class="ini-foro-sub">
                                        f/<?= htmlspecialchars($fd['slug']) ?> &middot; <?= number_format((int)$fd['total_miembros'], 0, ',', '.') ?> miembros
                                    </span>
                                </div>
                            </div>

                            <?php if ($uidActual <= 0): ?>
                                <a href="login.php" class="ini-btn-unirse">Unirse</a>
                            <?php elseif ($esPriv && !$unido): ?>
                                <a href="foro.php?f=<?= urlencode($fd['slug']) ?>" class="ini-btn-unirse">Solicitar</a>
                            <?php else: ?>
                                <form method="POST" style="margin:0;">
                                    <input type="hidden" name="accion" value="toggle_foro_destacado">
                                    <input type="hidden" name="comunidad_id" value="<?= $cidF ?>">
                                    <button type="submit" class="ini-btn-unirse <?= $unido ? 'unido' : '' ?>">
                                        <?= $unido ? 'Unido' : 'Unirse' ?>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>

                    <a href="foros.php" class="ini-ver-todos-side">Ver todos los foros</a>
                </div>

                <div class="ini-cta-violeta">
                    <h2 class="ini-cta-titulo">&iquest;Tienes un tema propio?</h2>
                    <p class="ini-cta-texto">Crea tu foro, define las normas y nombra moderadores.</p>
                    <a href="<?= $uidActual > 0 ? 'crear-comunidad.php' : 'login.php' ?>" class="ini-cta-btn">
                        + Crear comunidad
                    </a>
                </div>
            </aside>
        </div>
    </main>

    <?php include 'includes/footer.php'; ?>
</body>
</html>