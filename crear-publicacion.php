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

// Detectar columnas disponibles en usuarios, comunidades y comunidad_normas
$colsUsers = [];
try {
    foreach ($pdo->query("SHOW COLUMNS FROM usuarios")->fetchAll() as $col) {
        $colsUsers[$col['Field']] = true;
    }
} catch (Throwable $e) {
    $colsUsers = [];
}

$colsCom = [];
foreach ($pdo->query("SHOW COLUMNS FROM comunidades")->fetchAll() as $col) {
    $colsCom[$col['Field']] = true;
}

$colsNormas = [];
try {
    foreach ($pdo->query("SHOW COLUMNS FROM comunidad_normas")->fetchAll() as $col) {
        $colsNormas[$col['Field']] = true;
    }
} catch (Throwable $e) {
    $colsNormas = [];
}

// Comprobar estado actual del usuario en base de datos (suspendido / silenciado)
$estadoUsuario = 'activo';
$silenciadoHasta = null;
try {
    $camposU = ['id'];
    if (isset($colsUsers['estado'])) $camposU[] = 'estado';
    if (isset($colsUsers['silenciado_hasta'])) $camposU[] = 'silenciado_hasta';

    $stmtEstadoU = $pdo->prepare("SELECT " . implode(', ', $camposU) . " FROM usuarios WHERE id = :uid LIMIT 1");
    $stmtEstadoU->execute(['uid' => $uid]);
    $rowEstadoU = $stmtEstadoU->fetch();

    if ($rowEstadoU) {
        $estadoUsuario = strtolower((string)($rowEstadoU['estado'] ?? 'activo'));
        $silenciadoHasta = $rowEstadoU['silenciado_hasta'] ?? null;

        if ($estadoUsuario === 'silenciado' && !empty($silenciadoHasta) && strtotime((string)$silenciadoHasta) <= time()) {
            $estadoUsuario = 'activo';
            $silenciadoHasta = null;
            $pdo->prepare("UPDATE usuarios SET estado = 'activo', silenciado_hasta = NULL WHERE id = :uid LIMIT 1")
                ->execute(['uid' => $uid]);
        }
        $_SESSION['usuario_activo']['estado'] = $estadoUsuario;
    }
} catch (Throwable $e) {}

$cuentaSuspendida = ($estadoUsuario === 'suspendido');
$cuentaSilenciada = ($estadoUsuario === 'silenciado');
$cuentaBloqueada = ($cuentaSuspendida || $cuentaSilenciada);

$colTextoNormas = null;
foreach (['texto', 'norma', 'descripcion', 'titulo', 'contenido'] as $cand) {
    if (isset($colsNormas[$cand])) {
        $colTextoNormas = $cand;
        break;
    }
}
if ($colTextoNormas === null) {
    foreach (array_keys($colsNormas) as $campo) {
        if (!in_array($campo, ['id', 'comunidad_id', 'orden', 'orden_num', 'creado_en', 'fecha'], true)) {
            $colTextoNormas = $campo;
            break;
        }
    }
}

$colOrdenNormas = isset($colsNormas['orden']) ? 'orden' : (isset($colsNormas['orden_num']) ? 'orden_num' : null);
$selAprobacion = isset($colsCom['requiere_aprobacion_inicial'])
    ? 'COALESCE(c.requiere_aprobacion_inicial, 0)'
    : (isset($colsCom['revisar_primeros_posts']) ? 'COALESCE(c.revisar_primeros_posts, 0)' : '0');
$selEtiquetasJson = isset($colsCom['etiquetas_json']) ? 'c.etiquetas_json' : 'NULL';
$selEstadoForo = isset($colsCom['estado']) ? "COALESCE(c.estado, 'activo')" : "'activo'";

// Condición para que no aparezcan foros suspendidos (ni cerrados)
$whereForosActivos = isset($colsCom['estado'])
    ? " AND LOWER(COALESCE(c.estado, 'activo')) NOT IN ('suspendido', 'cerrado')"
    : "";

$juegoIdInicial = (int)($_POST['juego_id'] ?? ($_GET['juego_id'] ?? 0));
$juegoLabelInicial = 'Selecciona un juego';
if ($juegoIdInicial > 0) {
    $stmtJuegoSel = $pdo->prepare("SELECT titulo FROM juegos WHERE id = :jid LIMIT 1");
    $stmtJuegoSel->execute(['jid' => $juegoIdInicial]);
    $tituloSel = $stmtJuegoSel->fetchColumn();
    if ($tituloSel !== false) {
        $juegoLabelInicial = (string)$tituloSel;
    } else {
        $juegoIdInicial = 0;
    }
}

$stmtForos = $pdo->prepare("
    SELECT c.id, c.slug, c.nombre, c.icono, c.icono_color,
           {$selEstadoForo} AS estado_foro,
           {$selAprobacion} AS requiere_aprobacion_inicial,
           {$selEtiquetasJson} AS etiquetas_json,
           (SELECT COUNT(*) FROM comunidad_miembros cm2 WHERE cm2.comunidad_id = c.id AND cm2.expulsado = 0) AS total_miembros
    FROM comunidad_miembros cm
    INNER JOIN comunidades c ON cm.comunidad_id = c.id
    WHERE cm.usuario_id = :uid AND cm.expulsado = 0{$whereForosActivos}
    ORDER BY c.nombre ASC
");
$stmtForos->execute(['uid' => $uid]);
$misForos = $stmtForos->fetchAll();

$normasPorForo = [];
if (!empty($misForos) && $colTextoNormas !== null) {
    $idsForos = array_column($misForos, 'id');
    $placeholders = implode(',', array_fill(0, count($idsForos), '?'));
    $orderSql = $colOrdenNormas !== null
        ? "ORDER BY comunidad_id ASC, `{$colOrdenNormas}` ASC, id ASC"
        : "ORDER BY comunidad_id ASC, id ASC";
    $stmtNormas = $pdo->prepare("
        SELECT comunidad_id, `{$colTextoNormas}` AS texto
        FROM comunidad_normas
        WHERE comunidad_id IN ($placeholders)
        {$orderSql}
    ");
    $stmtNormas->execute($idsForos);
    foreach ($stmtNormas->fetchAll() as $n) {
        $txtN = trim((string)($n['texto'] ?? ''));
        if ($txtN !== '') {
            $normasPorForo[(int)$n['comunidad_id']][] = $txtN;
        }
    }
}

$etiquetasPorForo = [];
foreach ($misForos as $f) {
    $cidItem = (int)$f['id'];
    $listaEtq = [];
    if (!empty($f['etiquetas_json'])) {
        $dec = json_decode((string)$f['etiquetas_json'], true);
        if (is_array($dec)) {
            $listaEtq = array_values(array_filter(
                array_map(fn($x) => trim((string)$x), $dec),
                fn($x) => $x !== ''
            ));
        }
    }
    $etiquetasPorForo[$cidItem] = $listaEtq;
}

$normasBasicasJuego = [
    'Respeta al resto de jugadores y mantén un tono constructivo.',
    'Indica con claridad el juego y el tema de tu publicación.',
    'Evita spam, enlaces engañosos o autopromoción no solicitada.',
    'Marca como spoiler cualquier trama o final importante.',
];

$tiposJuegoDisponibles = ['Discusión', 'Pregunta', 'Guía', 'Captura'];

$comunidadPreselect = (int)($_POST['comunidad_id'] ?? ($_GET['comunidad_id'] ?? 0));
$modoInicial = ((($_POST['modo'] ?? ($_GET['modo'] ?? '')) === 'foro' || $comunidadPreselect > 0) && !empty($misForos))
    ? 'foro'
    : 'juego';

$foroActivoId = $comunidadPreselect > 0 ? $comunidadPreselect : (!empty($misForos) ? (int)$misForos[0]['id'] : 0);
$etiquetasForoActual = $etiquetasPorForo[$foroActivoId] ?? [];
$etiquetaForoInicial = trim((string)($_POST['etiqueta_foro'] ?? ''));
if ($etiquetaForoInicial === '' && !empty($etiquetasForoActual)) {
    $etiquetaForoInicial = $etiquetasForoActual[0];
}

$errorMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($cuentaSuspendida) {
        $errorMsg = 'Tu cuenta está suspendida y no puede publicar en ningún sitio.';
    } elseif ($cuentaSilenciada) {
        $errorMsg = 'Tu cuenta está silenciada y no puede publicar temporalmente.';
    } else {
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
                $foroActivoId = $comunidadId;
                $etiquetasForoActual = $etiquetasPorForo[$comunidadId] ?? [];
                $etiquetaForo = trim($_POST['etiqueta_foro'] ?? '');
                $etiquetaForoInicial = $etiquetaForo;

                $foroElegido = null;
                foreach ($misForos as $f) {
                    if ((int)$f['id'] === $comunidadId) {
                        $foroElegido = $f;
                        break;
                    }
                }

                // Verificar en tiempo real si el foro está suspendido o no existe entre los activos
                $foroSuspendidoReal = false;
                if ($comunidadId > 0 && isset($colsCom['estado'])) {
                    $stmtEstForo = $pdo->prepare("SELECT LOWER(COALESCE(estado, 'activo')) FROM comunidades WHERE id = :cid LIMIT 1");
                    $stmtEstForo->execute(['cid' => $comunidadId]);
                    $estFReal = (string)$stmtEstForo->fetchColumn();
                    if (in_array($estFReal, ['suspendido', 'cerrado'], true)) {
                        $foroSuspendidoReal = true;
                    }
                }

                if ($foroSuspendidoReal) {
                    $errorMsg = 'Este foro está suspendido y no admite publicaciones.';
                } elseif (!$foroElegido) {
                    $errorMsg = 'Solo puedes publicar en foros activos de los que eres miembro.';
                } elseif (!empty($etiquetasForoActual) && !in_array($etiquetaForo, $etiquetasForoActual, true)) {
                    $errorMsg = 'Debes elegir una etiqueta válida de este foro.';
                } else {
                    if ($etiquetaForo === '') {
                        $etiquetaForo = null;
                    }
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
}

$forosJs = array_map(function ($f) use ($normasPorForo, $etiquetasPorForo) {
    $cid = (int)$f['id'];
    return [
        'id'            => $cid,
        'slug'          => $f['slug'],
        'nombre'        => $f['nombre'],
        'siglas'        => mb_strtoupper(mb_substr($f['icono'] ?: $f['nombre'], 0, 2, 'UTF-8'), 'UTF-8'),
        'icono_color'   => $f['icono_color'] ?: '#8B5CF6',
        'miembros_fmt'  => number_format((int)$f['total_miembros'], 0, ',', '.'),
        'aprobacion'    => !empty($f['requiere_aprobacion_inicial']),
        'etiquetas'     => $etiquetasPorForo[$cid] ?? [],
        'normas'        => $normasPorForo[$cid] ?? [],
    ];
}, $misForos);

$forosAttrJson = htmlspecialchars(
    json_encode($forosJs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]',
    ENT_QUOTES | ENT_HTML5,
    'UTF-8'
);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Crear publicación - ForoXogo</title>
    <link rel="stylesheet" href="css/style.css?v=<?= @filemtime('css/style.css') ?: 1 ?>">
    <link rel="stylesheet" href="css/crear-publicacion.css?v=<?= @filemtime('css/crear-publicacion.css') ?: 1 ?>">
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

        <?php if ($cuentaBloqueada): ?>
            <div class="cp-alerta-error">
                <?= $cuentaSuspendida
                    ? 'Tu cuenta está suspendida y no puede publicar en ningún sitio.'
                    : 'Tu cuenta está silenciada y no puede publicar en este momento.' ?>
            </div>
            <div class="cp-pie-acciones" style="justify-content:flex-start;">
                <a href="publicaciones.php" class="cp-btn-cancelar">Volver a publicaciones</a>
            </div>
        <?php else: ?>
            <div class="cp-modo-switch" role="tablist">
                <button type="button" class="cp-modo-btn <?= $modoInicial === 'juego' ? 'active' : '' ?>" data-modo="juego">
                    Publicación de un juego
                </button>
                <button type="button" class="cp-modo-btn <?= $modoInicial === 'foro' ? 'active' : '' ?>" data-modo="foro" <?= empty($misForos) ? 'disabled' : '' ?>>
                    Publicación en un foro
                </button>
            </div>

            <form method="POST" enctype="multipart/form-data" id="formCrearPublicacion" class="cp-layout" data-foros="<?= $forosAttrJson ?>">
                <input type="hidden" name="modo" id="campoModo" value="<?= htmlspecialchars($modoInicial) ?>">

                <div class="cp-form-card">
                    <div id="bloqueJuego" style="<?= $modoInicial === 'juego' ? '' : 'display:none;' ?>">
                        <div class="cp-campo">
                            <label for="fxGsSearch">Juego</label>
                            <div class="fx-game-select" id="fxGameSelect">
                                <input type="hidden" name="juego_id" id="juegoIdLocal" value="<?= $juegoIdInicial > 0 ? $juegoIdInicial : '' ?>">

                                <input
                                    type="text"
                                    id="fxGsSearch"
                                    class="fx-gs-search"
                                    value="<?= $juegoIdInicial > 0 ? htmlspecialchars($juegoLabelInicial) : '' ?>"
                                    placeholder="Escribe para buscar un juego..."
                                    autocomplete="off"
                                >

                                <div class="fx-gs-dropdown" id="fxGsDropdown" hidden>
                                    <ul class="fx-gs-list" id="fxGsList" role="listbox"></ul>
                                </div>
                            </div>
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

                    <div id="bloqueForo" style="<?= $modoInicial === 'foro' ? '' : 'display:none;' ?>">
                        <div class="cp-campo">
                            <label for="comunidad_id">Foro</label>
                            <div class="cp-foro-select-wrap">
                                <span id="foroIconoPreview" class="cp-foro-mini-icono">FO</span>
                                <select name="comunidad_id" id="comunidad_id" class="cp-select">
                                    <?php foreach ($misForos as $f): ?>
                                        <option value="<?= (int)$f['id'] ?>" <?= ($foroActivoId === (int)$f['id']) ? 'selected' : '' ?>>
                                            f/<?= htmlspecialchars($f['slug']) ?> · <?= htmlspecialchars($f['nombre']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <small class="cp-ayuda">Solo aparecen los foros activos de los que eres miembro.</small>
                        </div>

                        <div class="cp-campo" id="bloqueEtiquetaForo" style="<?= empty($etiquetasForoActual) ? 'display:none;' : '' ?>">
                            <label>Etiqueta del foro</label>
                            <div class="cp-pills-fila" id="pillsEtiquetaForo">
                                <?php foreach ($etiquetasForoActual as $etqF): ?>
                                    <?php $selE = ($etiquetaForoInicial === $etqF); ?>
                                    <button type="button" class="cp-pill <?= $selE ? 'active' : '' ?>" data-etiqueta-foro="<?= htmlspecialchars($etqF) ?>">
                                        <?= htmlspecialchars($etqF) ?>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                            <input type="hidden" name="etiqueta_foro" id="campoEtiquetaForo" value="<?= htmlspecialchars($etiquetaForoInicial) ?>">
                        </div>

                        <div id="avisoModeracionForo" class="cp-aviso-moderacion" style="display:none;">
                            Este foro revisa las primeras publicaciones: un moderador la aprobará antes de que sea visible.
                        </div>
                    </div>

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

                <aside class="cp-sidebar">
                    <div id="sideConsejosJuego" class="cp-side-card" style="<?= $modoInicial === 'juego' ? '' : 'display:none;' ?>">
                        <h2 class="cp-side-titulo">Normas básicas de juegos</h2>
                        <ul class="cp-consejos-lista" id="listaNormasJuego">
                            <?php foreach ($normasBasicasJuego as $nJuego): ?>
                                <li><?= htmlspecialchars($nJuego) ?></li>
                            <?php endforeach; ?>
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
        <?php endif; ?>
    </main>

    <?php include 'includes/footer.php'; ?>

    <script src="js/crear-publicacion.js?v=<?= @filemtime('js/crear-publicacion.js') ?: 1 ?>"></script>
    <script src="js/rawg-juegos.js?v=<?= @filemtime('js/rawg-juegos.js') ?: 1 ?>"></script>
</body>
</html>