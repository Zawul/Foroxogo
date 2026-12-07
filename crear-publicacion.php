<?php
session_start();
require_once 'api/config/db.php';
require_once 'includes/media_upload.php';

if (!isset($_SESSION['usuario_activo']['id'])) {
    header('Location: login.php');
    exit;
}

$uid = (int)$_SESSION['usuario_activo']['id'];
$nombreUsuario = $_SESSION['usuario_activo']['usuario'] ?? 'Usuario';
$avatarUsuario = $_SESSION['usuario_activo']['avatar'] ?? '';
$inicialUsuario = mb_strtoupper(mb_substr($nombreUsuario, 0, 2, 'UTF-8'), 'UTF-8');

$stmtJuegos = $pdo->query("SELECT id, titulo FROM juegos ORDER BY titulo ASC");
$juegos = $stmtJuegos->fetchAll();

$stmtForos = $pdo->prepare("
    SELECT c.id, c.slug, c.nombre, c.icono, c.icono_color, c.requiere_aprobacion_inicial,
           (SELECT COUNT(*) FROM comunidad_miembros cm2 WHERE cm2.comunidad_id = c.id AND cm2.expulsado = 0) AS total_miembros
    FROM comunidad_miembros cm
    INNER JOIN comunidades c ON cm.comunidad_id = c.id
    WHERE cm.usuario_id = :uid AND cm.expulsado = 0
    ORDER BY c.nombre ASC
");
$stmtForos->execute(['uid' => $uid]);
$misForos = $stmtForos->fetchAll();

// Normas por foro
$normasPorForo = [];
if (!empty($misForos)) {
    $idsForos = array_column($misForos, 'id');
    $placeholders = implode(',', array_fill(0, count($idsForos), '?'));
    $stmtNormas = $pdo->prepare("
        SELECT comunidad_id, texto
        FROM comunidad_normas
        WHERE comunidad_id IN ($placeholders)
        ORDER BY orden_num ASC, id ASC
    ");
    $stmtNormas->execute($idsForos);
    foreach ($stmtNormas->fetchAll() as $n) {
        $normasPorForo[(int)$n['comunidad_id']][] = $n['texto'];
    }
}

$etiquetasForoDisponibles = ['Build', 'Tutorial', 'Duda', 'Meme'];
$tiposJuegoDisponibles = ['Discusión', 'Pregunta', 'Guía', 'Captura'];

$modoInicial = (($_POST['modo'] ?? ($_GET['modo'] ?? 'juego')) === 'foro' && !empty($misForos)) ? 'foro' : 'juego';
$errorMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $modo = ($_POST['modo'] ?? 'juego') === 'foro' ? 'foro' : 'juego';
    $modoInicial = $modo;
    $titulo = trim($_POST['titulo'] ?? '');
    $contenido = trim($_POST['contenido'] ?? '');
    $spoiler = isset($_POST['spoiler']) ? 1 : 0;
    $permitirComentarios = isset($_POST['permitir_comentarios']) ? 1 : 0;

    $juegoId = null;
    $comunidadId = null;
    $tipoContenido = null;
    $etiquetaForo = null;
    $estadoModeracion = 'aprobada';

    if ($titulo === '' || mb_strlen($titulo, 'UTF-8') < 3) {
        $errorMsg = 'El título debe tener al menos 3 caracteres.';
    } elseif ($contenido === '' || mb_strlen($contenido, 'UTF-8') > 5000) {
        $errorMsg = 'El contenido es obligatorio y no puede superar los 5000 caracteres.';
    }

    if ($errorMsg === '') {
        if ($modo === 'juego') {
            $juegoId = (int)($_POST['juego_id'] ?? 0);
            $tipoContenido = trim($_POST['tipo_contenido'] ?? 'Discusión');
            if (!in_array($tipoContenido, $tiposJuegoDisponibles, true)) {
                $tipoContenido = 'Discusión';
            }

            $stmtValJuego = $pdo->prepare("SELECT id FROM juegos WHERE id = :jid LIMIT 1");
            $stmtValJuego->execute(['jid' => $juegoId]);
            if (!$stmtValJuego->fetch()) {
                $errorMsg = 'Selecciona un juego válido.';
            }
        } else {
            $comunidadId = (int)($_POST['comunidad_id'] ?? 0);
            $etiquetaForo = trim($_POST['etiqueta_foro'] ?? '');

            $foroElegido = null;
            foreach ($misForos as $f) {
                if ((int)$f['id'] === $comunidadId) {
                    $foroElegido = $f;
                    break;
                }
            }

            if (!$foroElegido) {
                $errorMsg = 'Solo puedes publicar en foros de los que eres miembro.';
            } elseif (!in_array($etiquetaForo, $etiquetasForoDisponibles, true)) {
                $errorMsg = 'Debes elegir una etiqueta del foro.';
            } else {
                if (!empty($foroElegido['requiere_aprobacion_inicial'])) {
                    $stmtPrevPosts = $pdo->prepare("SELECT COUNT(*) FROM publicaciones WHERE comunidad_id = :cid AND usuario_id = :uid AND estado_moderacion != 'eliminada'");
                    $stmtPrevPosts->execute(['cid' => $comunidadId, 'uid' => $uid]);
                    if ((int)$stmtPrevPosts->fetchColumn() === 0) {
                        $estadoModeracion = 'pendiente';
                    }
                }
            }
        }
    }

    $subidaMedia = ['ok' => true, 'archivos' => []];
    if ($errorMsg === '' && isset($_FILES['archivos'])) {
        $subidaMedia = procesarSubidaMultimedia($_FILES['archivos'], 'publicaciones', 6);
        if (!$subidaMedia['ok']) {
            $errorMsg = $subidaMedia['error'];
        }
    }

    if ($errorMsg === '') {
        $pdo->beginTransaction();
        try {
            $stmtIns = $pdo->prepare("
                INSERT INTO publicaciones (
                    usuario_id, juego_id, comunidad_id, tipo_contenido, etiqueta_foro,
                    titulo, contenido, spoiler, comentarios_bloqueados, fijada, estado_moderacion, fecha
                ) VALUES (
                    :uid, :jid, :cid, :tipo_c, :etq_f,
                    :titulo, :contenido, :spoiler, :com_bloq, 0, :estado_mod, NOW()
                )
            ");
            $stmtIns->execute([
                'uid'        => $uid,
                'jid'        => $juegoId,
                'cid'        => $comunidadId,
                'tipo_c'     => $tipoContenido,
                'etq_f'      => $etiquetaForo,
                'titulo'     => $titulo,
                'contenido'  => $contenido,
                'spoiler'    => $spoiler,
                'com_bloq'   => $permitirComentarios ? 0 : 1,
                'estado_mod' => $estadoModeracion,
            ]);
            $nuevoPostId = (int)$pdo->lastInsertId();

            if (!empty($subidaMedia['archivos'])) {
                $stmtMedia = $pdo->prepare("
                    INSERT INTO publicacion_media (publicacion_id, ruta, nombre_original, tipo, duracion_seg, orden)
                    VALUES (:pid, :ruta, :nom, :tipo, :dur, :orden)
                ");
                foreach ($subidaMedia['archivos'] as $m) {
                    $stmtMedia->execute([
                        'pid'   => $nuevoPostId,
                        'ruta'  => $m['ruta'],
                        'nom'   => $m['nombre_original'],
                        'tipo'  => $m['tipo'],
                        'dur'   => $m['duracion_seg'],
                        'orden' => $m['orden'],
                    ]);
                }
            }

            $pdo->commit();
            header('Location: publicacion.php?id=' . $nuevoPostId);
            exit;
        } catch (Throwable $e) {
            $pdo->rollBack();
            $errorMsg = 'No se pudo guardar la publicación.';
        }
    }
}

$forosJs = array_map(function ($f) use ($normasPorForo) {
    $cid = (int)$f['id'];
    return [
        'id'            => $cid,
        'slug'          => $f['slug'],
        'nombre'        => $f['nombre'],
        'siglas'        => mb_strtoupper(mb_substr($f['icono'] ?: $f['nombre'], 0, 2, 'UTF-8'), 'UTF-8'),
        'icono_color'   => $f['icono_color'] ?: '#8B5CF6',
        'miembros_fmt'  => number_format((int)$f['total_miembros'], 0, ',', '.'),
        'aprobacion'    => !empty($f['requiere_aprobacion_inicial']),
        'normas'        => $normasPorForo[$cid] ?? [
            'Respeta a los demás miembros.',
            'Usa un título claro y la etiqueta correcta.',
            'Sin spam ni publicidad.',
            'Marca los spoilers.'
        ],
    ];
}, $misForos);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Crear publicación - ForoXogo</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/crear-publicacion.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main class="cp-main">
        <div class="cp-cabecera">
            <h1 class="cp-titulo">Crear publicación</h1>
            <p class="cp-subtitulo">Elige dónde quieres publicar.</p>
        </div>

        <?php if ($errorMsg !== ''): ?>
            <div class="cp-alerta-error"><?= htmlspecialchars($errorMsg) ?></div>
        <?php endif; ?>

        <!-- Selector interactivo de destino -->
        <div class="cp-modo-switch" role="tablist">
            <button type="button" class="cp-modo-btn <?= $modoInicial === 'juego' ? 'active' : '' ?>" data-modo="juego">
                Publicación de un juego
            </button>
            <button type="button" class="cp-modo-btn <?= $modoInicial === 'foro' ? 'active' : '' ?>" data-modo="foro" <?= empty($misForos) ? 'disabled' : '' ?>>
                Publicación en un foro
            </button>
        </div>

        <form method="POST" enctype="multipart/form-data" id="formCrearPublicacion" class="cp-layout">
            <input type="hidden" name="modo" id="campoModo" value="<?= htmlspecialchars($modoInicial) ?>">

            <div class="cp-form-card">
                <!-- Bloque Juego -->
                <div id="bloqueJuego" style="<?= $modoInicial === 'juego' ? '' : 'display:none;' ?>">
                    <div class="cp-campo">
                        <label for="juego_id">Juego</label>
                        <select name="juego_id" id="juego_id" class="cp-select">
                            <option value="">Selecciona un juego</option>
                            <?php foreach ($juegos as $j): ?>
                                <option value="<?= (int)$j['id'] ?>" <?= ((int)($_POST['juego_id'] ?? 0) === (int)$j['id']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($j['titulo']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="cp-campo">
                        <label>Tipo de contenido</label>
                        <div class="cp-pills-fila" id="pillsTipoJuego">
                            <?php foreach ($tiposJuegoDisponibles as $tJuego): ?>
                                <?php $selT = (($_POST['tipo_contenido'] ?? 'Discusión') === $tJuego); ?>
                                <button type="button" class="cp-pill <?= $selT ? 'active' : '' ?>" data-tipo-juego="<?= htmlspecialchars($tJuego) ?>">
                                    <?= htmlspecialchars($tJuego) ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                        <input type="hidden" name="tipo_contenido" id="campoTipoJuego" value="<?= htmlspecialchars($_POST['tipo_contenido'] ?? 'Discusión') ?>">
                    </div>
                </div>

                <!-- Bloque Foro -->
                <div id="bloqueForo" style="<?= $modoInicial === 'foro' ? '' : 'display:none;' ?>">
                    <div class="cp-campo">
                        <label for="comunidad_id">Foro</label>
                        <div class="cp-foro-select-wrap">
                            <span id="foroIconoPreview" class="cp-foro-mini-icono">FO</span>
                            <select name="comunidad_id" id="comunidad_id" class="cp-select">
                                <?php foreach ($misForos as $f): ?>
                                    <option value="<?= (int)$f['id'] ?>" <?= ((int)($_POST['comunidad_id'] ?? 0) === (int)$f['id']) ? 'selected' : '' ?>>
                                        f/<?= htmlspecialchars($f['slug']) ?> · <?= htmlspecialchars($f['nombre']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <small class="cp-ayuda">Solo aparecen los foros de los que eres miembro.</small>
                    </div>

                    <div class="cp-campo">
                        <label>Etiqueta del foro (obligatoria)</label>
                        <div class="cp-pills-fila" id="pillsEtiquetaForo">
                            <?php foreach ($etiquetasForoDisponibles as $etqF): ?>
                                <?php $selE = (($_POST['etiqueta_foro'] ?? '') === $etqF); ?>
                                <button type="button" class="cp-pill <?= $selE ? 'active' : '' ?>" data-etiqueta-foro="<?= htmlspecialchars($etqF) ?>">
                                    <?= htmlspecialchars($etqF) ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                        <input type="hidden" name="etiqueta_foro" id="campoEtiquetaForo" value="<?= htmlspecialchars($_POST['etiqueta_foro'] ?? '') ?>">
                    </div>

                    <div id="avisoModeracionForo" class="cp-aviso-moderacion" style="display:none;">
                        Este foro revisa las primeras publicaciones: un moderador la aprobará antes de que sea visible.
                    </div>
                </div>

                <!-- Título -->
                <div class="cp-campo">
                    <label for="titulo">Título</label>
                    <input
                        type="text"
                        name="titulo"
                        id="titulo"
                        maxlength="160"
                        value="<?= htmlspecialchars($_POST['titulo'] ?? '') ?>"
                        placeholder="Escribe un título claro..."
                        required
                    >
                </div>

                <!-- Contenido -->
                <div class="cp-campo">
                    <label for="contenido">Contenido</label>
                    <textarea
                        name="contenido"
                        id="contenido"
                        rows="6"
                        maxlength="5000"
                        placeholder="Comparte tus detalles, capturas, guía o pregunta..."
                        required
                    ><?= htmlspecialchars($_POST['contenido'] ?? '') ?></textarea>
                    <div class="cp-contador-fila">
                        <span id="contadorContenido"><?= mb_strlen($_POST['contenido'] ?? '', 'UTF-8') ?> / 5000</span>
                    </div>
                </div>

                <!-- Fotos y vídeos -->
                <div class="cp-campo">
                    <label>Fotos y vídeos</label>
                    <p class="cp-ayuda">Hasta 6 archivos. Imágenes JPG, PNG, WEBP o GIF (máx. 5 MB) y vídeos MP4 o WEBM (máx. 50 MB).</p>

                    <div id="zonaDropArchivos" class="cp-dropzone">
                        <span class="cp-dropzone-icon">&#8679;</span>
                        <div class="cp-dropzone-info">
                            <strong>Arrastra archivos aquí o elígelos</strong>
                            <span>Puedes mezclar fotos y vídeos</span>
                        </div>
                        <button type="button" id="btnElegirArchivos" class="cp-btn-browse">Browse...</button>
                        <span id="textoArchivosCount" class="cp-files-status">No files selected.</span>
                        <input type="file" name="archivos[]" id="inputArchivos" accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm" multiple hidden>
                    </div>

                    <div id="listaMiniaturas" class="cp-miniaturas-grid"></div>
                </div>

                <!-- Opciones extra en foro (o ambos) -->
                <div id="bloqueOpcionesForo" class="cp-checks-grupo" style="<?= $modoInicial === 'foro' ? '' : 'display:none;' ?>">
                    <label class="cp-check-item">
                        <input type="checkbox" name="spoiler" value="1" <?= isset($_POST['spoiler']) ? 'checked' : '' ?>>
                        <span>Marcar como spoiler</span>
                    </label>
                    <label class="cp-check-item">
                        <input type="checkbox" name="permitir_comentarios" value="1" <?= (!isset($_POST['permitir_comentarios']) || isset($_POST['permitir_comentarios'])) ? 'checked' : '' ?>>
                        <span>Permitir comentarios</span>
                    </label>
                </div>

                <div class="cp-pie-acciones">
                    <a href="publicaciones.php" class="cp-btn-cancelar">Cancelar</a>
                    <button type="submit" id="btnEnviarPublicacion" class="cp-btn-submit">
                        <?= $modoInicial === 'foro' ? 'Publicar en el foro' : 'Publicar' ?>
                    </button>
                </div>
            </div>

            <!-- Barra lateral -->
            <aside class="cp-sidebar">
                <div id="sideConsejosJuego" class="cp-side-card" style="<?= $modoInicial === 'juego' ? '' : 'display:none;' ?>">
                    <h2 class="cp-side-titulo">Consejos para publicar</h2>
                    <ul class="cp-consejos-lista">
                        <li>Usa un título descriptivo que resuma el tema.</li>
                        <li>Elige el tipo de contenido adecuado (Guía, Pregunta, Captura...).</li>
                        <li>Acompaña capturas o clips cortos si ayudan a entenderlo.</li>
                        <li>Evita spoilers sin avisar en el título.</li>
                    </ul>
                </div>

                <div id="sideNormasForo" class="cp-side-card" style="<?= $modoInicial === 'foro' ? '' : 'display:none;' ?>">
                    <div class="cp-side-foro-cab">
                        <span id="sideForoIcono" class="cp-side-foro-icono">FO</span>
                        <div>
                            <div id="sideForoNombre" class="cp-side-foro-nombre">Foro</div>
                            <div id="sideForoMiembros" class="cp-side-foro-miembros">0 miembros</div>
                        </div>
                    </div>
                    <h2 class="cp-side-titulo">Normas del foro</h2>
                    <ol id="listaNormasForo" class="cp-normas-lista"></ol>
                </div>

                <div class="cp-side-card">
                    <div class="cp-side-sub-etiqueta">Se publicará como</div>
                    <div class="cp-autor-preview">
                        <?php if ($avatarUsuario !== ''): ?>
                            <img src="<?= htmlspecialchars($avatarUsuario) ?>" alt="<?= htmlspecialchars($nombreUsuario) ?>" class="cp-autor-avatar-img">
                        <?php else: ?>
                            <span class="cp-autor-avatar-ini"><?= htmlspecialchars($inicialUsuario) ?></span>
                        <?php endif; ?>
                        <strong class="cp-autor-nombre"><?= htmlspecialchars($nombreUsuario) ?></strong>
                    </div>
                </div>
            </aside>
        </form>
    </main>

<?php include 'includes/footer.php'; ?>

    <script>
    document.addEventListener('DOMContentLoaded', () => {
        const MAX_IMG_BYTES = 5 * 1024 * 1024;   // 5 MB
        const MAX_VID_BYTES = 50 * 1024 * 1024;  // 50 MB
        const MAX_ARCHIVOS  = 6;

        const forosData = <?= json_encode($forosJs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

        const formEl = document.getElementById('formCrearPublicacion');
        const campoModo = document.getElementById('campoModo');
        const modoBtns = document.querySelectorAll('.cp-modo-btn');

        const bloqueJuego = document.getElementById('bloqueJuego');
        const bloqueForo = document.getElementById('bloqueForo');
        const bloqueOpcionesForo = document.getElementById('bloqueOpcionesForo');
        const sideConsejosJuego = document.getElementById('sideConsejosJuego');
        const sideNormasForo = document.getElementById('sideNormasForo');

        const juegoSelect = document.getElementById('juego_id');
        const campoTipoJuego = document.getElementById('campoTipoJuego');
        const pillsTipoJuego = document.querySelectorAll('#pillsTipoJuego .cp-pill');

        const foroSelect = document.getElementById('comunidad_id');
        const campoEtiquetaForo = document.getElementById('campoEtiquetaForo');
        const pillsEtiquetaForo = document.querySelectorAll('#pillsEtiquetaForo .cp-pill');

        const foroIconoPreview = document.getElementById('foroIconoPreview');
        const avisoModeracionForo = document.getElementById('avisoModeracionForo');
        const sideForoIcono = document.getElementById('sideForoIcono');
        const sideForoNombre = document.getElementById('sideForoNombre');
        const sideForoMiembros = document.getElementById('sideForoMiembros');
        const listaNormasForo = document.getElementById('listaNormasForo');
        const btnEnviar = document.getElementById('btnEnviarPublicacion');

        const contenidoTa = document.getElementById('contenido');
        const contadorContenido = document.getElementById('contadorContenido');

        const zonaDrop = document.getElementById('zonaDropArchivos');
        const btnElegir = document.getElementById('btnElegirArchivos');
        const inputArchivos = document.getElementById('inputArchivos');
        const textoCount = document.getElementById('textoArchivosCount');
        const listaMiniaturas = document.getElementById('listaMiniaturas');

        let archivosSeleccionados = [];

        function mostrarErrorPeso(mensaje) {
            if (!formEl) return;
            let alerta = document.getElementById('cpErrorPesoJs');
            if (!alerta) {
                alerta = document.createElement('div');
                alerta.id = 'cpErrorPesoJs';
                alerta.className = 'cp-alerta-error';
                formEl.parentNode.insertBefore(alerta, formEl);
            }
            alerta.textContent = mensaje;
            alerta.style.display = 'block';
            alerta.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }

        function ocultarErrorPeso() {
            const alerta = document.getElementById('cpErrorPesoJs');
            if (alerta) {
                alerta.textContent = '';
                alerta.style.display = 'none';
            }
        }

        function validarPesoArchivo(file) {
            const esVideo = (file.type && file.type.startsWith('video/')) || /\.(mp4|webm)$/i.test(file.name);
            const maxBytes = esVideo ? MAX_VID_BYTES : MAX_IMG_BYTES;
            const maxLabel = esVideo ? '50 MB' : '5 MB';

            if (file.size > maxBytes) {
                const mb = (file.size / (1024 * 1024)).toFixed(2);
                return `El archivo "${file.name}" pesa ${mb} MB y supera el límite máximo de ${maxLabel}.`;
            }
            return null;
        }

        function syncInputFiles() {
            if (!inputArchivos || typeof DataTransfer === 'undefined') return;
            const dt = new DataTransfer();
            archivosSeleccionados.forEach(f => dt.items.add(f));
            inputArchivos.files = dt.files;
        }

        function renderMiniaturas() {
            if (!listaMiniaturas || !textoCount) return;
            listaMiniaturas.innerHTML = '';

            if (archivosSeleccionados.length === 0) {
                textoCount.textContent = 'No files selected.';
                return;
            }

            textoCount.textContent = `${archivosSeleccionados.length} archivo(s) seleccionado(s).`;

            archivosSeleccionados.forEach((file, idx) => {
                const card = document.createElement('div');
                card.className = 'cp-miniatura-item';

                const esVideo = (file.type && file.type.startsWith('video/')) || /\.(mp4|webm)$/i.test(file.name);
                const url = URL.createObjectURL(file);

                if (esVideo) {
                    const vid = document.createElement('video');
                    vid.src = url;
                    vid.muted = true;
                    vid.playsInline = true;
                    vid.className = 'cp-miniatura-media';
                    vid.addEventListener('loadedmetadata', () => URL.revokeObjectURL(url), { once: true });
                    card.appendChild(vid);
                } else {
                    const img = document.createElement('img');
                    img.src = url;
                    img.alt = file.name;
                    img.className = 'cp-miniatura-media';
                    img.addEventListener('load', () => URL.revokeObjectURL(url), { once: true });
                    card.appendChild(img);
                }

                const pie = document.createElement('div');
                pie.className = 'cp-miniatura-pie';

                const nombre = document.createElement('span');
                nombre.className = 'cp-miniatura-nombre';
                nombre.textContent = file.name;

                const btnQuitar = document.createElement('button');
                btnQuitar.type = 'button';
                btnQuitar.className = 'cp-miniatura-quitar';
                btnQuitar.textContent = '×';
                btnQuitar.title = 'Quitar archivo';
                btnQuitar.addEventListener('click', () => {
                    ocultarErrorPeso();
                    archivosSeleccionados.splice(idx, 1);
                    syncInputFiles();
                    renderMiniaturas();
                });

                pie.appendChild(nombre);
                pie.appendChild(btnQuitar);
                card.appendChild(pie);
                listaMiniaturas.appendChild(card);
            });
        }

        function agregarArchivos(nuevosFiles) {
            ocultarErrorPeso();
            const lista = Array.from(nuevosFiles || []);
            if (!lista.length) return;

            for (const f of lista) {
                const errorPeso = validarPesoArchivo(f);
                if (errorPeso) {
                    mostrarErrorPeso(errorPeso);
                    if (inputArchivos) inputArchivos.value = '';
                    syncInputFiles();
                    renderMiniaturas();
                    return;
                }
            }

            if (archivosSeleccionados.length + lista.length > MAX_ARCHIVOS) {
                mostrarErrorPeso(`Solo puedes adjuntar hasta ${MAX_ARCHIVOS} archivos por publicación.`);
                if (inputArchivos) inputArchivos.value = '';
                syncInputFiles();
                return;
            }

            archivosSeleccionados = archivosSeleccionados.concat(lista);
            syncInputFiles();
            renderMiniaturas();
        }

        function actualizarForoSeleccionado() {
            if (!foroSelect || !forosData.length) return;
            const cid = parseInt(foroSelect.value, 10);
            const foro = forosData.find(x => parseInt(x.id, 10) === cid) || forosData[0];
            if (!foro) return;

            if (foroIconoPreview) {
                foroIconoPreview.textContent = foro.siglas;
                foroIconoPreview.style.backgroundColor = foro.icono_color;
            }
            if (sideForoIcono) {
                sideForoIcono.textContent = foro.siglas;
                sideForoIcono.style.backgroundColor = foro.icono_color;
            }
            if (sideForoNombre) {
                sideForoNombre.textContent = `f/${foro.slug}`;
            }
            if (sideForoMiembros) {
                sideForoMiembros.textContent = `${foro.miembros_fmt} miembros`;
            }
            if (avisoModeracionForo) {
                avisoModeracionForo.style.display = foro.aprobacion ? 'block' : 'none';
            }
            if (listaNormasForo) {
                listaNormasForo.innerHTML = '';
                (foro.normas || []).forEach(norma => {
                    const li = document.createElement('li');
                    li.textContent = norma;
                    listaNormasForo.appendChild(li);
                });
            }
        }

        function setModo(nuevoModo) {
            if (nuevoModo === 'foro' && !forosData.length) return;
            if (campoModo) campoModo.value = nuevoModo;

            modoBtns.forEach(btn => {
                btn.classList.toggle('active', btn.dataset.modo === nuevoModo);
            });

            const esForo = nuevoModo === 'foro';
            if (bloqueJuego) bloqueJuego.style.display = esForo ? 'none' : '';
            if (bloqueForo) bloqueForo.style.display = esForo ? '' : 'none';
            if (bloqueOpcionesForo) bloqueOpcionesForo.style.display = esForo ? '' : 'none';
            if (sideConsejosJuego) sideConsejosJuego.style.display = esForo ? 'none' : '';
            if (sideNormasForo) sideNormasForo.style.display = esForo ? '' : 'none';
            if (btnEnviar) btnEnviar.textContent = esForo ? 'Publicar en el foro' : 'Publicar';

            if (juegoSelect) juegoSelect.required = !esForo;
            if (foroSelect) foroSelect.required = esForo;

            if (esForo) {
                actualizarForoSeleccionado();
            }
        }

        modoBtns.forEach(btn => {
            btn.addEventListener('click', () => {
                setModo(btn.dataset.modo || 'juego');
            });
        });

        pillsTipoJuego.forEach(pill => {
            pill.addEventListener('click', () => {
                pillsTipoJuego.forEach(p => p.classList.remove('active'));
                pill.classList.add('active');
                if (campoTipoJuego) campoTipoJuego.value = pill.dataset.tipoJuego || 'Discusión';
            });
        });

        pillsEtiquetaForo.forEach(pill => {
            pill.addEventListener('click', () => {
                pillsEtiquetaForo.forEach(p => p.classList.remove('active'));
                pill.classList.add('active');
                if (campoEtiquetaForo) campoEtiquetaForo.value = pill.dataset.etiquetaForo || '';
            });
        });

        if (foroSelect) {
            foroSelect.addEventListener('change', actualizarForoSeleccionado);
        }

        if (contenidoTa && contadorContenido) {
            const actContador = () => {
                contadorContenido.textContent = `${contenidoTa.value.length} / 5000`;
            };
            contenidoTa.addEventListener('input', actContador);
            actContador();
        }

        if (btnElegir && inputArchivos) {
            btnElegir.addEventListener('click', () => inputArchivos.click());
            inputArchivos.addEventListener('change', () => {
                agregarArchivos(inputArchivos.files);
            });
        }

        if (zonaDrop) {
            ['dragenter', 'dragover'].forEach(ev => {
                zonaDrop.addEventListener(ev, (e) => {
                    e.preventDefault();
                    zonaDrop.classList.add('dragover');
                });
            });
            ['dragleave', 'drop'].forEach(ev => {
                zonaDrop.addEventListener(ev, (e) => {
                    e.preventDefault();
                    zonaDrop.classList.remove('dragover');
                });
            });
            zonaDrop.addEventListener('drop', (e) => {
                const dt = e.dataTransfer;
                if (dt && dt.files && dt.files.length) {
                    agregarArchivos(dt.files);
                }
            });
        }

        if (formEl) {
            formEl.addEventListener('submit', (e) => {
                ocultarErrorPeso();
                for (const f of archivosSeleccionados) {
                    const errorPeso = validarPesoArchivo(f);
                    if (errorPeso) {
                        e.preventDefault();
                        mostrarErrorPeso(errorPeso);
                        return;
                    }
                }
            });
        }

        setModo(campoModo ? campoModo.value : 'juego');
    });
    </script>
</body>
</html>