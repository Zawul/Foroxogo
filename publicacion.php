<?php
session_start();
require_once 'api/config/db.php';
require_once 'includes/media_upload.php';

$pid = (int)($_GET['id'] ?? 0);
if ($pid <= 0) {
    header('Location: publicaciones.php');
    exit;
}

$uidActual = isset($_SESSION['usuario_activo']['id']) ? (int)$_SESSION['usuario_activo']['id'] : 0;

function urlPerfilUsuario(int $usuarioId, int $uidSesion): string {
    if ($uidSesion > 0 && $uidSesion === $usuarioId) {
        return 'perfil.php';
    }
    return 'ver-perfil.php?id=' . $usuarioId;
}

$stmt = $pdo->prepare("
    SELECT p.*, u.usuario AS autor_nombre, u.avatar AS autor_avatar,
           j.titulo AS juego_nombre,
           c.slug AS foro_slug, c.nombre AS foro_nombre, c.icono AS foro_icono, c.icono_color AS foro_color,
           COALESCE((SELECT SUM(v.tipo) FROM votos v WHERE v.publicacion_id = p.id), 0) AS total_votos
    FROM publicaciones p
    INNER JOIN usuarios u ON p.usuario_id = u.id
    LEFT JOIN juegos j ON p.juego_id = j.id
    LEFT JOIN comunidades c ON p.comunidad_id = c.id
    WHERE p.id = :pid AND COALESCE(p.estado_moderacion, 'aprobada') != 'eliminada'
    LIMIT 1
");
$stmt->execute(['pid' => $pid]);
$post = $stmt->fetch();

if (!$post) {
    header('Location: publicaciones.php');
    exit;
}

$esAutorPost = ($uidActual > 0 && $uidActual === (int)$post['usuario_id']);

// Eliminar publicación (solo su creador)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'eliminar_publicacion') {
    if ($esAutorPost) {
        $stmtDelPost = $pdo->prepare("
            UPDATE publicaciones
            SET estado_moderacion = 'eliminada'
            WHERE id = :pid AND usuario_id = :uid
            LIMIT 1
        ");
        $stmtDelPost->execute(['pid' => $pid, 'uid' => $uidActual]);

        if (!empty($post['foro_slug'])) {
            header('Location: foro.php?f=' . urlencode($post['foro_slug']));
        } elseif (!empty($post['juego_id'])) {
            header('Location: juego.php?id=' . (int)$post['juego_id']);
        } else {
            header('Location: publicaciones.php');
        }
        exit;
    }
}

// Eliminar comentario (solo su creador)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'eliminar_comentario') {
    if ($uidActual > 0) {
        $cidEliminar = (int)($_POST['comentario_id'] ?? 0);
        if ($cidEliminar > 0) {
            $stmtCheckCom = $pdo->prepare("
                SELECT id FROM comentarios
                WHERE id = :cid AND publicacion_id = :pid AND usuario_id = :uid
                LIMIT 1
            ");
            $stmtCheckCom->execute([
                'cid' => $cidEliminar,
                'pid' => $pid,
                'uid' => $uidActual,
            ]);

            if ($stmtCheckCom->fetch()) {
                $pdo->beginTransaction();
                try {
                    $stmtDelMed = $pdo->prepare("DELETE FROM comentario_media WHERE comentario_id = :cid");
                    $stmtDelMed->execute(['cid' => $cidEliminar]);

                    $stmtDelCom = $pdo->prepare("DELETE FROM comentarios WHERE id = :cid AND usuario_id = :uid LIMIT 1");
                    $stmtDelCom->execute(['cid' => $cidEliminar, 'uid' => $uidActual]);

                    $pdo->commit();
                } catch (Throwable $e) {
                    $pdo->rollBack();
                }
            }
        }
        header('Location: publicacion.php?id=' . $pid . '#seccionComentarios');
        exit;
    }
}

// Voto actual del usuario en esta publicación (1, -1 o 0)
$miVoto = 0;
if ($uidActual > 0) {
    $stmtMiVoto = $pdo->prepare("
        SELECT tipo FROM votos
        WHERE publicacion_id = :pid AND usuario_id = :uid
        LIMIT 1
    ");
    $stmtMiVoto->execute(['pid' => $pid, 'uid' => $uidActual]);
    $miVoto = (int)$stmtMiVoto->fetchColumn();
}

$errorComentario = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'comentar') {
    if ($uidActual <= 0) {
        header('Location: login.php');
        exit;
    }
    if (!empty($post['comentarios_bloqueados'])) {
        $errorComentario = 'Los comentarios están desactivados en esta publicación.';
    } else {
        $textoCom = trim($_POST['comentario'] ?? '');
        $padreId = isset($_POST['padre_id']) ? (int)$_POST['padre_id'] : 0;
        $padreIdSql = null;

        if ($padreId > 0) {
            $stmtPadre = $pdo->prepare("SELECT id FROM comentarios WHERE id = :cid AND publicacion_id = :pid LIMIT 1");
            $stmtPadre->execute(['cid' => $padreId, 'pid' => $pid]);
            if ($stmtPadre->fetch()) {
                $padreIdSql = $padreId;
            }
        }

        if ($textoCom === '') {
            $errorComentario = 'Escribe un comentario antes de enviarlo.';
        } else {
            $adjuntoCom = ['ok' => true, 'archivos' => []];
            if (isset($_FILES['adjunto_comentario'])) {
                $adjuntoCom = procesarSubidaMultimedia($_FILES['adjunto_comentario'], 'comentarios', 1);
                if (!$adjuntoCom['ok']) {
                    $errorComentario = $adjuntoCom['error'];
                }
            }

            if ($errorComentario === '') {
                $pdo->beginTransaction();
                try {
                    $stmtInsC = $pdo->prepare("
                        INSERT INTO comentarios (publicacion_id, usuario_id, padre_id, contenido, fecha)
                        VALUES (:pid, :uid, :padre_id, :txt, NOW())
                    ");
                    $stmtInsC->execute([
                        'pid'      => $pid,
                        'uid'      => $uidActual,
                        'padre_id' => $padreIdSql,
                        'txt'      => $textoCom,
                    ]);
                    $comId = (int)$pdo->lastInsertId();

                    if (!empty($adjuntoCom['archivos'])) {
                        $m = $adjuntoCom['archivos'][0];
                        $stmtInsM = $pdo->prepare("
                            INSERT INTO comentario_media (comentario_id, ruta, tipo)
                            VALUES (:cid, :ruta, :tipo)
                        ");
                        $stmtInsM->execute([
                            'cid'  => $comId,
                            'ruta' => $m['ruta'],
                            'tipo' => $m['tipo'],
                        ]);
                    }

                    $pdo->commit();
                    header('Location: publicacion.php?id=' . $pid . '#comentario-' . $comId);
                    exit;
                } catch (Throwable $e) {
                    $pdo->rollBack();
                    $errorComentario = 'No se pudo publicar el comentario.';
                }
            }
        }
    }
}

$stmtMed = $pdo->prepare("SELECT * FROM publicacion_media WHERE publicacion_id = :pid ORDER BY orden ASC, id ASC");
$stmtMed->execute(['pid' => $pid]);
$medias = $stmtMed->fetchAll();
$fotos = array_values(array_filter($medias, fn($x) => $x['tipo'] === 'imagen'));
$videos = array_values(array_filter($medias, fn($x) => $x['tipo'] === 'video'));
$duracionSeg = !empty($videos) ? max(1, (int)($videos[0]['duracion_seg'] ?? 42)) : 42;
$duracionFmt = sprintf('%d:%02d', floor($duracionSeg / 60), $duracionSeg % 60);

$stmtComs = $pdo->prepare("
    SELECT c.id, c.usuario_id, c.padre_id, c.contenido, c.fecha,
           u.usuario AS autor_nombre, u.avatar AS autor_avatar,
           cm.ruta AS media_ruta, cm.tipo AS media_tipo
    FROM comentarios c
    INNER JOIN usuarios u ON c.usuario_id = u.id
    LEFT JOIN comentario_media cm ON cm.comentario_id = c.id
    WHERE c.publicacion_id = :pid
    ORDER BY c.fecha ASC, c.id ASC
");
$stmtComs->execute(['pid' => $pid]);
$comentarios = $stmtComs->fetchAll();

// Agrupar comentarios principales y respuestas por padre_id
$comentariosPrincipales = [];
$respuestasPorPadre = [];
foreach ($comentarios as $c) {
    $pId = !empty($c['padre_id']) ? (int)$c['padre_id'] : 0;
    if ($pId > 0) {
        $respuestasPorPadre[$pId][] = $c;
    } else {
        $comentariosPrincipales[] = $c;
    }
}

function renderizarHiloComentario(
    array $com,
    array $respuestasPorPadre,
    array $post,
    int $uidActual,
    int $nivel = 0
): void {
    $cid = (int)$com['id'];
    $iniCom = mb_strtoupper(mb_substr($com['autor_nombre'], 0, 2, 'UTF-8'), 'UTF-8');
    $avatarCom = trim((string)($com['autor_avatar'] ?? ''));
    $urlAutorCom = urlPerfilUsuario((int)$com['usuario_id'], $uidActual);
    $esCreadorPost = ((int)$com['usuario_id'] === (int)$post['usuario_id']);
    $esAutorCom = ($uidActual > 0 && $uidActual === (int)$com['usuario_id']);
    $puedeResponder = (empty($post['comentarios_bloqueados']) && $uidActual > 0);
    $hijos = $respuestasPorPadre[$cid] ?? [];
    ?>
    <div class="pd-comentario-bloque" id="comentario-<?= $cid ?>">
        <div class="pd-comentario-item <?= $nivel > 0 ? 'pd-respuesta-item' : '' ?> <?= $esCreadorPost ? 'es-autor-post' : '' ?>">
            <a href="<?= htmlspecialchars($urlAutorCom) ?>" class="pd-com-avatar-link">
                <?php if ($avatarCom !== ''): ?>
                    <img
                        src="<?= htmlspecialchars($avatarCom) ?>"
                        alt="Avatar de <?= htmlspecialchars($com['autor_nombre']) ?>"
                        class="pd-com-avatar pd-com-avatar-img"
                        onerror="this.style.display='none'; this.nextElementSibling.style.display='inline-flex';"
                    >
                    <span class="pd-com-avatar" style="display:none;"><?= htmlspecialchars($iniCom) ?></span>
                <?php else: ?>
                    <span class="pd-com-avatar"><?= htmlspecialchars($iniCom) ?></span>
                <?php endif; ?>
            </a>

            <div class="pd-com-cuerpo">
                <div class="pd-com-cab">
                    <strong>
                        <a href="<?= htmlspecialchars($urlAutorCom) ?>" class="fx-autor-link">
                            <?= htmlspecialchars($com['autor_nombre']) ?>
                        </a>
                    </strong>
                    <?php if ($esCreadorPost): ?>
                        <span class="pd-badge-autor">Autor</span>
                    <?php endif; ?>
                    <span><?= htmlspecialchars($com['fecha']) ?></span>
                </div>

                <p class="pd-com-texto"><?= nl2br(htmlspecialchars($com['contenido'])) ?></p>

                <?php if (!empty($com['media_ruta'])): ?>
                    <?php if ($com['media_tipo'] === 'imagen'): ?>
                        <div class="pd-com-media-box">
                            <img src="<?= htmlspecialchars($com['media_ruta']) ?>" alt="Imagen adjunta en comentario" class="pd-com-img">
                        </div>
                    <?php else: ?>
                        <div class="pd-com-adjunto-tag">
                            &#9654; Vídeo adjunto: <?= htmlspecialchars(basename($com['media_ruta'])) ?>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>

                <?php if ($puedeResponder || $esAutorCom): ?>
                    <div class="pd-com-acciones">
                        <?php if ($puedeResponder): ?>
                            <button type="button" class="pd-btn-responder" data-responder-id="<?= $cid ?>">
                                Responder
                            </button>
                        <?php endif; ?>

                        <?php if ($esAutorCom): ?>
                            <form method="POST" class="pd-form-eliminar-inline js-confirm-form" data-confirm-msg="¿Seguro que quieres eliminar este comentario?">
                                <input type="hidden" name="accion" value="eliminar_comentario">
                                <input type="hidden" name="comentario_id" value="<?= $cid ?>">
                                <button type="submit" class="pd-btn-eliminar-com">Eliminar</button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <?php if ($puedeResponder): ?>
                    <form method="POST" class="pd-form-respuesta" id="formRespuesta-<?= $cid ?>" hidden>
                        <input type="hidden" name="accion" value="comentar">
                        <input type="hidden" name="padre_id" value="<?= $cid ?>">
                        <textarea
                            name="comentario"
                            rows="2"
                            placeholder="Responde a <?= htmlspecialchars($com['autor_nombre']) ?>..."
                            required
                        ></textarea>
                        <div class="pd-respuesta-controles">
                            <button type="button" class="pd-btn-cancelar-resp" data-cancelar-resp="<?= $cid ?>">Cancelar</button>
                            <button type="submit" class="pd-btn-enviar-resp">Responder</button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!empty($hijos)): ?>
            <div class="pd-respuestas-lista <?= $nivel >= 3 ? 'pd-respuestas-sin-margen' : '' ?>">
                <?php foreach ($hijos as $hijo): ?>
                    <?php renderizarHiloComentario($hijo, $respuestasPorPadre, $post, $uidActual, $nivel + 1); ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php
}

$esForo = !empty($post['foro_slug']);
$siglasForo = $esForo ? mb_strtoupper(mb_substr($post['foro_icono'] ?: $post['foro_nombre'], 0, 2, 'UTF-8'), 'UTF-8') : '';
$iniAutor = mb_strtoupper(mb_substr($post['autor_nombre'], 0, 2, 'UTF-8'), 'UTF-8');
$urlAutorPost = urlPerfilUsuario((int)$post['usuario_id'], $uidActual);

$vStyle = @filemtime('css/style.css') ?: 1;
$vPub   = @filemtime('css/publicacion.css') ?: 1;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($post['titulo']) ?> - ForoXogo</title>
    <link rel="stylesheet" href="css/style.css?v=<?= $vStyle ?>">
    <link rel="stylesheet" href="css/publicacion.css?v=<?= $vPub ?>">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main
    class="pd-main"
    id="pdMain"
    data-publicacion-id="<?= (int)$pid ?>"
    data-comunidad-id="<?= (int)($post['comunidad_id'] ?? 0) ?>"
    data-mi-voto="<?= (int)$miVoto ?>"
    >
        <div id="pdAviso" class="pd-alerta" style="display:none;"></div>

        <a href="<?= $esForo ? 'foro.php?f=' . urlencode($post['foro_slug']) : 'publicaciones.php' ?>" class="pd-volver">
            &larr; <?= $esForo ? 'Volver a f/' . htmlspecialchars($post['foro_slug']) : 'Volver a publicaciones' ?>
        </a>

        <article class="pd-card">
            <div class="pd-meta">
                <?php if ($esForo): ?>
                    <span class="pd-foro-ico" style="background-color: <?= htmlspecialchars($post['foro_color'] ?: '#8B5CF6') ?>;">
                        <?= htmlspecialchars($siglasForo) ?>
                    </span>
                    <a href="foro.php?f=<?= urlencode($post['foro_slug']) ?>" class="pd-foro-link">
                        f/<?= htmlspecialchars($post['foro_slug']) ?>
                    </a>
                    <span class="pd-tag-foro">Foro</span>
                    <?php if (!empty($post['etiqueta_foro'])): ?>
                        <span class="pd-tag-etiqueta"><?= htmlspecialchars($post['etiqueta_foro']) ?></span>
                    <?php endif; ?>
                <?php else: ?>
                    <span class="pd-tag-juego"><?= htmlspecialchars($post['juego_nombre'] ?? 'Juego') ?></span>
                <?php endif; ?>
                <span class="pd-autor-meta">
                    <a href="<?= htmlspecialchars($urlAutorPost) ?>" class="fx-autor-link">
                        <?= htmlspecialchars($post['autor_nombre']) ?>
                    </a>
                    &middot; <?= htmlspecialchars($post['fecha']) ?>
                </span>
            </div>

            <h1 class="pd-titulo"><?= htmlspecialchars($post['titulo']) ?></h1>
            <p class="pd-contenido"><?= nl2br(htmlspecialchars($post['contenido'])) ?></p>

            <!-- Reproductor de vídeo real con barra de progreso y botón ampliar -->
            <?php if (!empty($videos)): ?>
                <?php $srcVideo = htmlspecialchars((string)$videos[0]['ruta']); ?>
                <div class="pd-video-player" id="pdVideoPlayer" data-duracion-respaldo="<?= $duracionSeg ?>">
                    <video
                        id="pdVideoElemento"
                        class="pd-video-elemento"
                        src="<?= $srcVideo ?>"
                        preload="metadata"
                        playsinline
                    ></video>

                    <button type="button" id="btnPlayVideo" class="pd-video-play-central" aria-label="Reproducir o pausar">&#9654;</button>

                    <div class="pd-video-barra-wrap">
                        <input type="range" id="barraProgresoVideo" min="0" max="<?= $duracionSeg ?>" step="0.1" value="0" class="pd-video-range" aria-label="Progreso del vídeo">
                        <div class="pd-video-tiempos">
                            <span id="tiempoActualVideo">0:00</span>
                            <span>/</span>
                            <span id="duracionTotalVideo"><?= htmlspecialchars($duracionFmt) ?></span>
                        </div>
                        <button type="button" id="btnAmpliarVideo" class="pd-video-ampliar" aria-label="Ampliar vídeo" title="Ampliar vídeo">&#9974;</button>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Visor y tira de miniaturas de fotos -->
            <?php if (!empty($fotos)): ?>
                <?php $fotoInicial = htmlspecialchars($fotos[0]['ruta']); ?>
                <div class="pd-foto-visor">
                    <img id="fotoVisorPrincipal" src="<?= $fotoInicial ?>" alt="Imagen 1 de la publicación" class="pd-foto-img-principal">
                </div>

                <div class="pd-fotos-tira-wrap">
                    <div class="pd-fotos-tira">
                        <?php foreach ($fotos as $idxF => $foto): ?>
                            <button
                                type="button"
                                class="pd-foto-thumb <?= $idxF === 0 ? 'active' : '' ?>"
                                data-foto-idx="<?= $idxF ?>"
                                data-foto-src="<?= htmlspecialchars($foto['ruta']) ?>"
                            >
                                <img src="<?= htmlspecialchars($foto['ruta']) ?>" alt="Miniatura <?= $idxF + 1 ?>" class="pd-foto-thumb-img">
                                <small><?= $idxF + 1 ?></small>
                            </button>
                        <?php endforeach; ?>
                    </div>
                    <span class="pd-media-resumen">
                        <?= !empty($videos) ? '1 video &middot; ' : '' ?><?= count($fotos) ?> fotos
                    </span>
                </div>
            <?php endif; ?>

            <!-- Acciones: voto, comentarios, compartir, eliminar o reportar -->
            <div class="pd-acciones-barra">
                <div class="pd-acciones-izq">
                    <button type="button" class="pd-btn-accion pd-btn-voto-up <?= $miVoto === 1 ? 'activo-up' : '' ?>" data-voto="1" aria-pressed="<?= $miVoto === 1 ? 'true' : 'false' ?>">
                        <span class="pd-flecha-up">&#9650;</span>
                        <span id="contadorVotos"><?= (int)$post['total_votos'] ?></span>
                    </button>
                    <button type="button" class="pd-btn-accion pd-btn-voto-down <?= $miVoto === -1 ? 'activo-down' : '' ?>" data-voto="-1" aria-pressed="<?= $miVoto === -1 ? 'true' : 'false' ?>">
                        <span class="pd-flecha-down">&#9660;</span>
                    </button>
                    <a href="#seccionComentarios" class="pd-btn-accion"><?= count($comentarios) ?> comentarios</a>
                    <button type="button" id="btnCompartirPost" class="pd-btn-accion">Compartir</button>
                </div>

                <div class="pd-acciones-der">
                    <?php if ($esAutorPost): ?>
                        <form method="POST" class="pd-form-eliminar-inline js-confirm-form" data-confirm-msg="¿Seguro que quieres eliminar esta publicación?">
                            <input type="hidden" name="accion" value="eliminar_publicacion">
                            <button type="submit" class="pd-btn-eliminar-post">Eliminar publicación</button>
                        </form>
                    <?php else: ?>
                        <button type="button" id="btnReportarPost" class="pd-btn-reportar">Reportar</button>
                    <?php endif; ?>
                </div>
            </div>
        </article>

        <!-- Comentarios -->
        <section id="seccionComentarios" class="pd-comentarios-card">
            <h2 class="pd-comentarios-titulo">Comentarios (<?= count($comentarios) ?>)</h2>

            <?php if ($errorComentario !== ''): ?>
                <div class="pd-alerta error"><?= htmlspecialchars($errorComentario) ?></div>
            <?php endif; ?>

            <?php if (empty($post['comentarios_bloqueados']) && $uidActual > 0): ?>
                <form method="POST" enctype="multipart/form-data" class="pd-form-comentario">
                    <input type="hidden" name="accion" value="comentar">
                    <textarea
                        name="comentario"
                        rows="3"
                        placeholder="Escribe un comentario..."
                        required
                    ></textarea>

                    <div id="nombreAdjuntoCom" class="pd-adjunto-preview" style="display:none;"></div>

                    <div class="pd-comentario-controles">
                        <label class="pd-btn-adjuntar">
                            Adjuntar foto o vídeo
                            <input type="file" name="adjunto_comentario[]" id="inputAdjuntoCom" accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm" hidden>
                        </label>

                        <button type="submit" class="pd-btn-comentar">Publicar comentario</button>
                    </div>
                </form>
            <?php elseif (!empty($post['comentarios_bloqueados'])): ?>
                <p class="pd-comentarios-bloqueados">Los comentarios están cerrados en esta publicación.</p>
            <?php endif; ?>

            <div class="pd-lista-comentarios">
                <?php if (empty($comentariosPrincipales)): ?>
                    <p class="pd-sin-comentarios">Aún no hay comentarios. Sé el primero en participar.</p>
                <?php else: ?>
                    <?php foreach ($comentariosPrincipales as $com): ?>
                        <?php renderizarHiloComentario($com, $respuestasPorPadre, $post, $uidActual, 0); ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </section>
    </main>

    <!-- Visor modal a pantalla completa para fotos -->
    <div id="pdLightbox" class="pd-lightbox" style="display:none;" role="dialog" aria-modal="true" aria-label="Vista ampliada de la imagen">
        <button type="button" id="pdLightboxCerrar" class="pd-lightbox-cerrar" aria-label="Cerrar imagen">&times;</button>
        <img id="pdLightboxImg" src="" alt="Imagen ampliada" class="pd-lightbox-img">
    </div>

    <!-- Modal propio de confirmación (sin alert/confirm del navegador) -->
    <div id="pdConfirmModal" class="pd-modal-overlay" hidden role="dialog" aria-modal="true" aria-labelledby="pdConfirmTitulo">
        <div class="pd-modal-box">
            <h3 id="pdConfirmTitulo" class="pd-modal-titulo">Confirmar eliminación</h3>
            <p id="pdConfirmTexto" class="pd-modal-texto"></p>
            <div class="pd-modal-acciones">
                <button type="button" id="pdConfirmCancelar" class="pd-btn-cancelar-resp">Cancelar</button>
                <button type="button" id="pdConfirmAceptar" class="pd-btn-eliminar-post">Eliminar</button>
            </div>
        </div>
    </div>

    <?php include 'includes/footer.php'; ?>

    <script src="js/publicacion.js?v=<?= @filemtime('js/publicacion.js') ?: 1 ?>"></script>
</body>
</html>