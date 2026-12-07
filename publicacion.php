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
                        INSERT INTO comentarios (publicacion_id, usuario_id, contenido, fecha)
                        VALUES (:pid, :uid, :txt, NOW())
                    ");
                    $stmtInsC->execute([
                        'pid' => $pid,
                        'uid' => $uidActual,
                        'txt' => $textoCom,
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
                    header('Location: publicacion.php?id=' . $pid);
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
    SELECT c.id, c.contenido, c.fecha, u.usuario AS autor_nombre,
           cm.ruta AS media_ruta, cm.tipo AS media_tipo
    FROM comentarios c
    INNER JOIN usuarios u ON c.usuario_id = u.id
    LEFT JOIN comentario_media cm ON cm.comentario_id = c.id
    WHERE c.publicacion_id = :pid
    ORDER BY c.fecha ASC, c.id ASC
");
$stmtComs->execute(['pid' => $pid]);
$comentarios = $stmtComs->fetchAll();

$esForo = !empty($post['foro_slug']);
$siglasForo = $esForo ? mb_strtoupper(mb_substr($post['foro_icono'] ?: $post['foro_nombre'], 0, 2, 'UTF-8'), 'UTF-8') : '';
$iniAutor = mb_strtoupper(mb_substr($post['autor_nombre'], 0, 2, 'UTF-8'), 'UTF-8');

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

    <main class="pd-main">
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
                <span class="pd-autor-meta"><?= htmlspecialchars($post['autor_nombre']) ?> &middot; <?= htmlspecialchars($post['fecha']) ?></span>
            </div>

            <h1 class="pd-titulo"><?= htmlspecialchars($post['titulo']) ?></h1>
            <p class="pd-contenido"><?= nl2br(htmlspecialchars($post['contenido'])) ?></p>

            <!-- Reproductor de vídeo grande con barra de progreso -->
            <?php if (!empty($videos)): ?>
                <div class="pd-video-player" data-duracion="<?= $duracionSeg ?>">
                    <button type="button" id="btnPlayVideo" class="pd-video-play-central" aria-label="Reproducir o pausar">&#9654;</button>
                    <div class="pd-video-barra-wrap">
                        <input type="range" id="barraProgresoVideo" min="0" max="<?= $duracionSeg ?>" value="0" class="pd-video-range" aria-label="Progreso del vídeo">
                        <div class="pd-video-tiempos">
                            <span id="tiempoActualVideo">0:00</span>
                            <span>/</span>
                            <span><?= htmlspecialchars($duracionFmt) ?></span>
                        </div>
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

            <!-- Acciones: voto, comentarios, compartir y reportar -->
            <div class="pd-acciones-barra">
                <div class="pd-acciones-izq">
                    <button type="button" class="pd-btn-accion" data-voto="1">&#9650; <span id="contadorVotos"><?= (int)$post['total_votos'] ?></span></button>
                    <button type="button" class="pd-btn-accion" data-voto="-1">&#9660;</button>
                    <a href="#seccionComentarios" class="pd-btn-accion"><?= count($comentarios) ?> comentarios</a>
                    <button type="button" id="btnCompartirPost" class="pd-btn-accion">Compartir</button>
                </div>

                <button type="button" id="btnReportarPost" class="pd-btn-reportar">Reportar</button>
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
                <?php if (empty($comentarios)): ?>
                    <p class="pd-sin-comentarios">Aún no hay comentarios. Sé el primero en participar.</p>
                <?php else: ?>
                    <?php foreach ($comentarios as $com): ?>
                        <?php $iniCom = mb_strtoupper(mb_substr($com['autor_nombre'], 0, 2, 'UTF-8'), 'UTF-8'); ?>
                        <div class="pd-comentario-item">
                            <span class="pd-com-avatar"><?= htmlspecialchars($iniCom) ?></span>
                            <div class="pd-com-cuerpo">
                                <div class="pd-com-cab">
                                    <strong><?= htmlspecialchars($com['autor_nombre']) ?></strong>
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
                            </div>
                        </div>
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

    <?php include 'includes/footer.php'; ?>

    <script>
    document.addEventListener('DOMContentLoaded', () => {
        const aviso = document.getElementById('pdAviso');
        function mostrarAviso(texto) {
            aviso.textContent = texto;
            aviso.style.display = 'block';
        }

        // Reproductor de vídeo simulado con barra de progreso
        const player = document.querySelector('.pd-video-player');
        if (player) {
            const duracion = parseInt(player.dataset.duracion, 10) || 42;
            const btnPlay = document.getElementById('btnPlayVideo');
            const barra = document.getElementById('barraProgresoVideo');
            const tiempoActualEl = document.getElementById('tiempoActualVideo');
            let segActual = 0;
            let reproduciendo = false;
            let intervalo = null;

            function fmt(s) {
                const m = Math.floor(s / 60);
                const r = s % 60;
                return `${m}:${String(r).padStart(2, '0')}`;
            }

            function actualizarVista() {
                barra.value = segActual;
                tiempoActualEl.textContent = fmt(segActual);
            }

            btnPlay.addEventListener('click', () => {
                reproduciendo = !reproduciendo;
                btnPlay.innerHTML = reproduciendo ? '&#10074;&#10074;' : '&#9654;';
                clearInterval(intervalo);
                if (reproduciendo) {
                    intervalo = setInterval(() => {
                        segActual++;
                        if (segActual >= duracion) {
                            segActual = duracion;
                            reproduciendo = false;
                            btnPlay.innerHTML = '&#9654;';
                            clearInterval(intervalo);
                        }
                        actualizarVista();
                    }, 1000);
                }
            });

            barra.addEventListener('input', () => {
                segActual = parseInt(barra.value, 10) || 0;
                actualizarVista();
            });
        }

        // Miniaturas de fotos
        const visorFoto = document.getElementById('fotoVisorPrincipal');
        document.querySelectorAll('.pd-foto-thumb').forEach(thumb => {
            thumb.addEventListener('click', () => {
                document.querySelectorAll('.pd-foto-thumb').forEach(t => t.classList.remove('active'));
                thumb.classList.add('active');
                if (visorFoto && thumb.dataset.fotoSrc) {
                    visorFoto.src = thumb.dataset.fotoSrc;
                }
            });
        });

        // Abrir foto en grande (visor principal y fotos en comentarios)
        const lightbox = document.getElementById('pdLightbox');
        const lightboxImg = document.getElementById('pdLightboxImg');
        const btnCerrarLightbox = document.getElementById('pdLightboxCerrar');

        function abrirLightbox(src, altText) {
            if (!lightbox || !lightboxImg || !src) return;
            lightboxImg.src = src;
            lightboxImg.alt = altText || 'Imagen ampliada';
            lightbox.style.display = 'flex';
        }

        function cerrarLightbox() {
            if (!lightbox || !lightboxImg) return;
            lightbox.style.display = 'none';
            lightboxImg.src = '';
        }

        if (visorFoto) {
            visorFoto.addEventListener('click', () => {
                abrirLightbox(visorFoto.currentSrc || visorFoto.src, visorFoto.alt);
            });
        }

        document.querySelectorAll('.pd-com-img').forEach(imgCom => {
            imgCom.addEventListener('click', () => {
                abrirLightbox(imgCom.currentSrc || imgCom.src, imgCom.alt);
            });
        });

        if (btnCerrarLightbox) {
            btnCerrarLightbox.addEventListener('click', cerrarLightbox);
        }

        if (lightbox) {
            lightbox.addEventListener('click', (e) => {
                if (e.target === lightbox || e.target === lightboxImg) {
                    cerrarLightbox();
                }
            });
        }

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && lightbox && lightbox.style.display === 'flex') {
                cerrarLightbox();
            }
        });

        // Votos
        document.querySelectorAll('.pd-btn-accion[data-voto]').forEach(btn => {
            btn.addEventListener('click', async () => {
                const tipo = parseInt(btn.dataset.voto, 10);
                try {
                    const res = await fetch('api/votos/votar.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ publicacion_id: <?= $pid ?>, tipo })
                    });
                    const data = await res.json();
                    if (data.ok && typeof data.total !== 'undefined') {
                        document.getElementById('contadorVotos').textContent = data.total;
                    } else {
                        mostrarAviso(data.mensaje || 'No se pudo registrar el voto.');
                    }
                } catch (_) {
                    mostrarAviso('No se pudo contactar con el servidor al votar.');
                }
            });
        });

        // Compartir sin alert()
        const btnCompartir = document.getElementById('btnCompartirPost');
        if (btnCompartir) {
            btnCompartir.addEventListener('click', async () => {
                try {
                    await navigator.clipboard.writeText(window.location.href);
                    mostrarAviso('Enlace de la publicación copiado al portapapeles.');
                } catch (_) {
                    mostrarAviso(window.location.href);
                }
            });
        }

        // Reportar sin alert()
        const btnReportar = document.getElementById('btnReportarPost');
        if (btnReportar) {
            btnReportar.addEventListener('click', async () => {
                btnReportar.disabled = true;
                try {
                    const res = await fetch('api/comunidades/accion.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({
                            accion: 'reportar_publicacion',
                            publicacion_id: <?= $pid ?>,
                            comunidad_id: <?= (int)($post['comunidad_id'] ?? 0) ?>,
                            motivo: 'Contenido reportado desde el detalle de publicación'
                        })
                    });
                    const data = await res.json();
                    mostrarAviso(data.mensaje || data.error || (data.ok ? 'Publicación reportada.' : 'No se pudo enviar el reporte.'));
                } catch (_) {
                    mostrarAviso('No se pudo contactar con el servidor para enviar el reporte.');
                } finally {
                    btnReportar.disabled = false;
                }
            });
        }

        // Adjunto en comentario con validación de peso (5 MB imagen / 50 MB vídeo)
        const inputAdjCom = document.getElementById('inputAdjuntoCom');
        const nombreAdjCom = document.getElementById('nombreAdjuntoCom');
        const seccionComentarios = document.getElementById('seccionComentarios');

        function mostrarErrorComentario(msg) {
            if (!seccionComentarios) return;
            let box = document.getElementById('pdErrorAdjuntoJs');
            if (!box) {
                box = document.createElement('div');
                box.id = 'pdErrorAdjuntoJs';
                box.className = 'pd-alerta error';
                const formCom = seccionComentarios.querySelector('.pd-form-comentario');
                if (formCom) {
                    seccionComentarios.insertBefore(box, formCom);
                } else {
                    seccionComentarios.appendChild(box);
                }
            }
            box.textContent = msg;
            box.style.display = 'block';
        }

        function limpiarErrorComentario() {
            const box = document.getElementById('pdErrorAdjuntoJs');
            if (box) {
                box.textContent = '';
                box.style.display = 'none';
            }
        }

        if (inputAdjCom && nombreAdjCom) {
            inputAdjCom.addEventListener('change', () => {
                limpiarErrorComentario();
                const f = inputAdjCom.files && inputAdjCom.files[0];
                if (!f) {
                    nombreAdjCom.style.display = 'none';
                    nombreAdjCom.textContent = '';
                    return;
                }

                const esVideo = f.type.startsWith('video/') || /\.(mp4|webm)$/i.test(f.name);
                const maxBytes = esVideo ? (50 * 1024 * 1024) : (5 * 1024 * 1024);
                const maxLabel = esVideo ? '50 MB' : '5 MB';

                if (f.size > maxBytes) {
                    const mb = (f.size / (1024 * 1024)).toFixed(2);
                    inputAdjCom.value = '';
                    nombreAdjCom.style.display = 'none';
                    nombreAdjCom.textContent = '';
                    mostrarErrorComentario(`El archivo "${f.name}" pesa ${mb} MB y supera el límite máximo de ${maxLabel}.`);
                    return;
                }

                nombreAdjCom.textContent = `Adjunto: ${f.name}`;
                nombreAdjCom.style.display = 'block';
            });
        }
    });
    </script>
</body>
</html>