<?php
session_start();
require_once 'api/config/db.php';

$uidActual = isset($_SESSION['usuario_activo']['id']) ? (int)$_SESSION['usuario_activo']['id'] : 0;
if ($uidActual <= 0) {
    header('Location: login.php');
    exit;
}

$slug = trim((string)($_GET['f'] ?? ''));
$idParam = (int)($_GET['id'] ?? ($_GET['comunidad_id'] ?? 0));

function modUrlPerfil(int $usuarioId, int $uidSesion): string {
    return ($uidSesion > 0 && $uidSesion === $usuarioId) ? 'perfil.php' : ('ver-perfil.php?id=' . $usuarioId);
}

function modSiglas(string $texto): string {
    $palabras = preg_split('/\s+/u', trim($texto)) ?: [];
    if (count($palabras) >= 2) {
        return mb_strtoupper(mb_substr($palabras[0], 0, 1, 'UTF-8') . mb_substr($palabras[1], 0, 1, 'UTF-8'), 'UTF-8');
    }
    return mb_strtoupper(mb_substr($texto ?: 'FX', 0, 2, 'UTF-8'), 'UTF-8');
}

function modTiempoRelativo(?string $fecha): string {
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

function modMesAnio(?string $fecha): string {
    if (!$fecha) return 'abril de 2026';
    $ts = strtotime($fecha);
    if (!$ts) return 'abril de 2026';
    $meses = [
        1 => 'enero', 2 => 'febrero', 3 => 'marzo', 4 => 'abril',
        5 => 'mayo', 6 => 'junio', 7 => 'julio', 8 => 'agosto',
        9 => 'septiembre', 10 => 'octubre', 11 => 'noviembre', 12 => 'diciembre',
    ];
    return ($meses[(int)date('n', $ts)] ?? '') . ' de ' . date('Y', $ts);
}

function modSubirImagen(string $campo, string $prefijo): ?string {
    if (!isset($_FILES[$campo]) || ($_FILES[$campo]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return null;
    }
    $tmp = $_FILES[$campo]['tmp_name'];
    $size = (int)($_FILES[$campo]['size'] ?? 0);
    if ($size <= 0 || $size > 5 * 1024 * 1024) return null;

    $finfo = @finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? finfo_file($finfo, $tmp) : '';
    if ($finfo) finfo_close($finfo);

    $exts = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    if (!isset($exts[$mime])) return null;

    $dirAbs = __DIR__ . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'comunidades';
    if (!is_dir($dirAbs)) @mkdir($dirAbs, 0775, true);

    $nombreArchivo = $prefijo . '_' . uniqid() . '.' . $exts[$mime];
    if (move_uploaded_file($tmp, $dirAbs . DIRECTORY_SEPARATOR . $nombreArchivo)) {
        return 'img/comunidades/' . $nombreArchivo;
    }
    return null;
}

function modDetectarColumnaTextoNormas(PDO $pdo): array {
    $cols = [];
    foreach ($pdo->query("SHOW COLUMNS FROM comunidad_normas")->fetchAll() as $c) {
        $cols[$c['Field']] = true;
    }
    $candidatas = ['texto', 'norma', 'descripcion', 'titulo', 'contenido'];
    foreach ($candidatas as $cand) {
        if (isset($cols[$cand])) {
            return ['col' => $cand, 'tiene_orden' => isset($cols['orden'])];
        }
    }
    foreach (array_keys($cols) as $campo) {
        if (!in_array($campo, ['id', 'comunidad_id', 'orden', 'creado_en', 'fecha'], true)) {
            return ['col' => $campo, 'tiene_orden' => isset($cols['orden'])];
        }
    }
    return ['col' => 'texto', 'tiene_orden' => isset($cols['orden'])];
}

// Columnas disponibles
$colsCom = [];
foreach ($pdo->query("SHOW COLUMNS FROM comunidades")->fetchAll() as $col) {
    $colsCom[$col['Field']] = true;
}
$colsMem = [];
foreach ($pdo->query("SHOW COLUMNS FROM comunidad_miembros")->fetchAll() as $col) {
    $colsMem[$col['Field']] = true;
}

$selJuego = isset($colsCom['juego_id']) ? 'c.juego_id, j.titulo AS juego_titulo' : 'NULL AS juego_id, NULL AS juego_titulo';
$joinJuego = isset($colsCom['juego_id']) ? 'LEFT JOIN juegos j ON c.juego_id = j.id' : '';

if ($slug !== '') {
    $stmtForo = $pdo->prepare("SELECT c.*, {$selJuego} FROM comunidades c {$joinJuego} WHERE c.slug = :slug LIMIT 1");
    $stmtForo->execute(['slug' => $slug]);
} elseif ($idParam > 0) {
    $stmtForo = $pdo->prepare("SELECT c.*, {$selJuego} FROM comunidades c {$joinJuego} WHERE c.id = :id LIMIT 1");
    $stmtForo->execute(['id' => $idParam]);
} else {
    header('Location: foros.php');
    exit;
}

$foro = $stmtForo->fetch();
if (!$foro) {
    header('Location: foros.php');
    exit;
}

$cid = (int)$foro['id'];
$slugForo = (string)$foro['slug'];

// Verificar rol del usuario actual
$stmtMiRol = $pdo->prepare("SELECT rol, expulsado FROM comunidad_miembros WHERE comunidad_id = :cid AND usuario_id = :uid LIMIT 1");
$stmtMiRol->execute(['cid' => $cid, 'uid' => $uidActual]);
$rowRol = $stmtMiRol->fetch();

$miRol = ($rowRol && (int)$rowRol['expulsado'] === 0) ? strtolower((string)$rowRol['rol']) : '';
$esCreador = ($miRol === 'creador');
$esModerador = in_array($miRol, ['creador', 'moderador'], true);

if (!$esModerador) {
    header('Location: foro.php?f=' . urlencode($slugForo));
    exit;
}

$paletaColores = ['#8B5CF6', '#C8103E', '#0A7A8F', '#B85400', '#167938', '#1D4ED8', '#475569'];
$vistaActiva = (string)($_GET['sec'] ?? 'reportes');
if ($vistaActiva === 'normas') {
    $vistaActiva = 'ajustes';
}
$msgOk = '';
$msgErr = '';

$infoNormas = modDetectarColumnaTextoNormas($pdo);
$colTextoNormas = $infoNormas['col'];
$normasTieneOrden = $infoNormas['tiene_orden'];

// Procesar acciones POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = (string)($_POST['accion'] ?? '');

    if ($accion === 'aceptar_solicitud') {
        $solId = (int)($_POST['solicitud_id'] ?? 0);
        $uidSol = (int)($_POST['usuario_id'] ?? 0);
        if ($solId > 0 && $uidSol > 0) {
            $pdo->beginTransaction();
            try {
                $pdo->prepare("
                    UPDATE comunidad_solicitudes
                    SET estado = 'aceptada'
                    WHERE id = :sid AND comunidad_id = :cid AND usuario_id = :uid
                ")->execute(['sid' => $solId, 'cid' => $cid, 'uid' => $uidSol]);

                $pdo->prepare("
                    INSERT INTO comunidad_miembros (comunidad_id, usuario_id, rol, expulsado)
                    VALUES (:cid, :uid, 'miembro', 0)
                    ON DUPLICATE KEY UPDATE rol = IF(rol = 'creador', 'creador', VALUES(rol)), expulsado = 0
                ")->execute(['cid' => $cid, 'uid' => $uidSol]);

                $pdo->commit();
                $msgOk = 'Solicitud aceptada y usuario añadido a la comunidad.';
            } catch (Throwable $e) {
                $pdo->rollBack();
                $msgErr = 'No se pudo aceptar la solicitud.';
            }
        }
        $vistaActiva = 'miembros';
    } elseif ($accion === 'rechazar_solicitud') {
        $solId = (int)($_POST['solicitud_id'] ?? 0);
        if ($solId > 0) {
            $pdo->prepare("
                UPDATE comunidad_solicitudes
                SET estado = 'rechazada'
                WHERE id = :sid AND comunidad_id = :cid
            ")->execute(['sid' => $solId, 'cid' => $cid]);
            $msgOk = 'Solicitud rechazada.';
        }
        $vistaActiva = 'miembros';
    } elseif ($accion === 'aprobar_post') {
        $pid = (int)($_POST['publicacion_id'] ?? 0);
        if ($pid > 0) {
            $pdo->prepare("UPDATE publicaciones SET estado_moderacion = 'aprobada' WHERE id = :pid AND comunidad_id = :cid")
                ->execute(['pid' => $pid, 'cid' => $cid]);
            try {
                $pdo->prepare("DELETE FROM comunidad_reportes WHERE publicacion_id = :pid")->execute(['pid' => $pid]);
            } catch (Throwable $e) {}
            $msgOk = 'Publicación aprobada y reportes limpiados.';
        }
        $vistaActiva = 'reportes';
    } elseif ($accion === 'eliminar_post') {
        $pid = (int)($_POST['publicacion_id'] ?? 0);
        if ($pid > 0) {
            $pdo->prepare("UPDATE publicaciones SET estado_moderacion = 'eliminada' WHERE id = :pid AND comunidad_id = :cid")
                ->execute(['pid' => $pid, 'cid' => $cid]);
            $msgOk = 'Publicación eliminada.';
        }
        $vistaActiva = 'reportes';
    } elseif ($accion === 'cambiar_rol' && $esCreador) {
        $uidObj = (int)($_POST['usuario_id'] ?? 0);
        $nuevoRol = (string)($_POST['nuevo_rol'] ?? 'miembro');
        if ($uidObj > 0 && $uidObj !== $uidActual && in_array($nuevoRol, ['moderador', 'miembro'], true)) {
            $pdo->prepare("UPDATE comunidad_miembros SET rol = :rol WHERE comunidad_id = :cid AND usuario_id = :uid AND rol != 'creador'")
                ->execute(['rol' => $nuevoRol, 'cid' => $cid, 'uid' => $uidObj]);
            $msgOk = $nuevoRol === 'moderador' ? 'Usuario nombrado moderador.' : 'Rol de moderador retirado.';
        }
        $vistaActiva = 'miembros';
    } elseif ($accion === 'silenciar_miembro') {
        $uidObj = (int)($_POST['usuario_id'] ?? 0);
        if ($uidObj > 0 && $uidObj !== $uidActual) {
            if (isset($colsMem['silenciado'])) {
                $pdo->prepare("UPDATE comunidad_miembros SET silenciado = IF(COALESCE(silenciado, 0) = 1, 0, 1) WHERE comunidad_id = :cid AND usuario_id = :uid AND rol != 'creador'")
                    ->execute(['cid' => $cid, 'uid' => $uidObj]);
            }
            $msgOk = 'Estado de silencio del miembro actualizado.';
        }
        $vistaActiva = 'miembros';
    } elseif ($accion === 'expulsar_miembro') {
        $uidObj = (int)($_POST['usuario_id'] ?? 0);
        if ($uidObj > 0 && $uidObj !== $uidActual) {
            $pdo->prepare("UPDATE comunidad_miembros SET expulsado = 1, rol = 'miembro' WHERE comunidad_id = :cid AND usuario_id = :uid AND rol != 'creador'")
                ->execute(['cid' => $cid, 'uid' => $uidObj]);
            $msgOk = 'Usuario expulsado del foro.';
        }
        $vistaActiva = 'miembros';
    } elseif ($accion === 'readmitir_miembro') {
        $uidObj = (int)($_POST['usuario_id'] ?? 0);
        if ($uidObj > 0) {
            $pdo->prepare("UPDATE comunidad_miembros SET expulsado = 0 WHERE comunidad_id = :cid AND usuario_id = :uid")
                ->execute(['cid' => $cid, 'uid' => $uidObj]);
            $msgOk = 'Usuario readmitido.';
        }
        $vistaActiva = 'miembros';
    } elseif ($accion === 'guardar_config' || $accion === 'guardar_ajustes') {
        $nombreNuevo = trim((string)($_POST['nombre'] ?? ''));
        $descNueva = trim((string)($_POST['descripcion'] ?? ''));
        $colorNuevo = trim((string)($_POST['icono_color'] ?? '#8B5CF6'));
        $privNueva = (string)($_POST['privacidad'] ?? 'publico');
        $juegoNuevo = isset($_POST['juego_id']) && (int)$_POST['juego_id'] > 0 ? (int)$_POST['juego_id'] : null;
        $revPrimeros = isset($_POST['revisar_primeros_posts']) ? 1 : 0;
        $permMedia = isset($_POST['permitir_media']) ? 1 : 0;

        $normasPost = array_values(array_filter(array_map('trim', (array)($_POST['normas'] ?? [])), fn($x) => $x !== ''));
        $etiquetasPost = array_values(array_filter(array_map('trim', (array)($_POST['etiquetas'] ?? [])), fn($x) => $x !== ''));

        if ($nombreNuevo === '' || mb_strlen($nombreNuevo, 'UTF-8') < 3 || mb_strlen($nombreNuevo, 'UTF-8') > 40) {
            $msgErr = 'El nombre debe tener entre 3 y 40 caracteres.';
        } else {
            if (!in_array($colorNuevo, $paletaColores, true)) $colorNuevo = '#8B5CF6';
            if (!in_array($privNueva, ['publico', 'restringido', 'privado'], true)) $privNueva = 'publico';

            $camposUpd = [
                'nombre'      => $nombreNuevo,
                'descripcion' => mb_substr($descNueva, 0, 300, 'UTF-8'),
                'icono'       => modSiglas($nombreNuevo),
                'icono_color' => $colorNuevo,
            ];
            if (isset($colsCom['juego_id'])) $camposUpd['juego_id'] = $juegoNuevo;
            if (isset($colsCom['privacidad'])) $camposUpd['privacidad'] = $privNueva;
            if (isset($colsCom['privada'])) $camposUpd['privada'] = ($privNueva === 'privado') ? 1 : 0;
            if (isset($colsCom['revisar_primeros_posts'])) $camposUpd['revisar_primeros_posts'] = $revPrimeros;
            if (isset($colsCom['permitir_media'])) $camposUpd['permitir_media'] = $permMedia;
            if (isset($colsCom['etiquetas_json'])) {
                $camposUpd['etiquetas_json'] = json_encode(array_slice($etiquetasPost, 0, 12), JSON_UNESCAPED_UNICODE);
            }

            $nuevaIconoImg = modSubirImagen('icono_img', 'ico');
            if ($nuevaIconoImg !== null && isset($colsCom['icono_img'])) $camposUpd['icono_img'] = $nuevaIconoImg;
            $nuevaPortadaImg = modSubirImagen('portada_img', 'banner');
            if ($nuevaPortadaImg !== null && isset($colsCom['portada_img'])) $camposUpd['portada_img'] = $nuevaPortadaImg;

            $pdo->beginTransaction();
            try {
                $setSql = implode(', ', array_map(fn($k) => "{$k} = :{$k}", array_keys($camposUpd)));
                $camposUpd['cid'] = $cid;
                $pdo->prepare("UPDATE comunidades SET {$setSql} WHERE id = :cid LIMIT 1")->execute($camposUpd);

                $pdo->prepare("DELETE FROM comunidad_normas WHERE comunidad_id = :cid")->execute(['cid' => $cid]);

                foreach (array_slice($normasPost, 0, 8) as $i => $txtN) {
                    $valTexto = mb_substr($txtN, 0, 255, 'UTF-8');
                    if ($normasTieneOrden) {
                        $pdo->prepare("INSERT INTO comunidad_normas (comunidad_id, orden, `{$colTextoNormas}`) VALUES (:cid, :orden, :texto)")
                            ->execute(['cid' => $cid, 'orden' => $i + 1, 'texto' => $valTexto]);
                    } else {
                        $pdo->prepare("INSERT INTO comunidad_normas (comunidad_id, `{$colTextoNormas}`) VALUES (:cid, :texto)")
                            ->execute(['cid' => $cid, 'texto' => $valTexto]);
                    }
                }

                $pdo->commit();

                $stmtForo = $pdo->prepare("SELECT c.*, {$selJuego} FROM comunidades c {$joinJuego} WHERE c.id = :id LIMIT 1");
                $stmtForo->execute(['id' => $cid]);
                $foro = $stmtForo->fetch();
                $msgOk = 'Ajustes, normas y etiquetas del foro actualizados.';
            } catch (Throwable $e) {
                $pdo->rollBack();
                $msgErr = 'No se pudieron guardar los cambios: ' . $e->getMessage();
            }
        }
        $vistaActiva = 'ajustes';
    }
}

// Solicitudes de acceso pendientes
$solicitudesPendientes = [];
try {
    $stmtSol = $pdo->prepare("
        SELECT cs.id, cs.usuario_id, cs.creado_en, u.usuario, u.avatar
        FROM comunidad_solicitudes cs
        INNER JOIN usuarios u ON cs.usuario_id = u.id
        WHERE cs.comunidad_id = :cid AND cs.estado = 'pendiente'
        ORDER BY cs.creado_en ASC
    ");
    $stmtSol->execute(['cid' => $cid]);
    $solicitudesPendientes = $stmtSol->fetchAll();
} catch (Throwable $e) {
    $solicitudesPendientes = [];
}

// Datos para KPIs y cola de reportes (comunidad_reportes)
$tieneReportes = (bool)$pdo->query("SHOW TABLES LIKE 'comunidad_reportes'")->fetch();
$colsRep = [];
if ($tieneReportes) {
    foreach ($pdo->query("SHOW COLUMNS FROM comunidad_reportes")->fetchAll() as $cR) {
        $colsRep[$cR['Field']] = true;
    }
}
$colMotivoRep = isset($colsRep['motivo']) ? 'r2.motivo' : (isset($colsRep['razon']) ? 'r2.razon' : 'NULL');

$selRep = $tieneReportes
    ? "(SELECT COUNT(*) FROM comunidad_reportes r WHERE r.publicacion_id = p.id) AS total_reportes,
       (SELECT {$colMotivoRep} FROM comunidad_reportes r2 WHERE r2.publicacion_id = p.id ORDER BY r2.id DESC LIMIT 1) AS ultimo_motivo"
    : "0 AS total_reportes, NULL AS ultimo_motivo";

$condCola = $tieneReportes
    ? "(COALESCE(p.estado_moderacion, 'aprobada') IN ('pendiente', 'reportada') OR EXISTS (SELECT 1 FROM comunidad_reportes r3 WHERE r3.publicacion_id = p.id))"
    : "COALESCE(p.estado_moderacion, 'aprobada') IN ('pendiente', 'reportada')";

$stmtCola = $pdo->prepare("
    SELECT p.id, p.usuario_id, p.titulo, p.contenido, p.fecha, p.estado_moderacion,
           u.usuario AS autor_nombre,
           {$selRep}
    FROM publicaciones p
    INNER JOIN usuarios u ON p.usuario_id = u.id
    WHERE p.comunidad_id = :cid
      AND COALESCE(p.estado_moderacion, 'aprobada') != 'eliminada'
      AND {$condCola}
    ORDER BY p.fecha DESC
");
$stmtCola->execute(['cid' => $cid]);
$postsCola = $stmtCola->fetchAll();

$stmtPostsHoy = $pdo->prepare("
    SELECT COUNT(*) FROM publicaciones
    WHERE comunidad_id = :cid AND DATE(fecha) = CURDATE()
      AND COALESCE(estado_moderacion, 'aprobada') != 'eliminada'
");
$stmtPostsHoy->execute(['cid' => $cid]);
$kpiPostsHoy = (int)$stmtPostsHoy->fetchColumn();

$colFechaMem = isset($colsMem['unido_en']) ? 'cm.unido_en' : (isset($colsMem['creado_en']) ? 'cm.creado_en' : 'NULL');
$colSilenciado = isset($colsMem['silenciado']) ? 'COALESCE(cm.silenciado, 0) AS silenciado' : '0 AS silenciado';

$stmtMiembros = $pdo->prepare("
    SELECT u.id, u.usuario, u.avatar, cm.rol, cm.expulsado, {$colFechaMem} AS fecha_union, {$colSilenciado}
    FROM comunidad_miembros cm
    INNER JOIN usuarios u ON cm.usuario_id = u.id
    WHERE cm.comunidad_id = :cid
    ORDER BY cm.expulsado ASC, FIELD(cm.rol, 'creador', 'moderador', 'miembro'), u.usuario ASC
");
$stmtMiembros->execute(['cid' => $cid]);
$todosMiembros = $stmtMiembros->fetchAll();
$miembrosActivos = array_values(array_filter($todosMiembros, fn($m) => (int)$m['expulsado'] === 0));
$miembrosExpulsados = array_values(array_filter($todosMiembros, fn($m) => (int)$m['expulsado'] === 1));

$kpiReportesPend = count($postsCola);
$kpiMiembrosNuevos = count($miembrosActivos);
$kpiExpulsados = count($miembrosExpulsados);
$kpiSolicitudes = count($solicitudesPendientes);

// Normas y etiquetas actuales
$normasActuales = [];
try {
    $orderNormas = $normasTieneOrden ? "ORDER BY orden ASC, id ASC" : "ORDER BY id ASC";
    $stmtN = $pdo->prepare("SELECT `{$colTextoNormas}` FROM comunidad_normas WHERE comunidad_id = :cid {$orderNormas}");
    $stmtN->execute(['cid' => $cid]);
    $normasActuales = $stmtN->fetchAll(PDO::FETCH_COLUMN) ?: [];
} catch (Throwable $e) {}

$etiquetasActuales = [];
if (!empty($foro['etiquetas_json'])) {
    $dec = json_decode((string)$foro['etiquetas_json'], true);
    if (is_array($dec)) $etiquetasActuales = $dec;
}

$privActual = strtolower((string)($foro['privacidad'] ?? (!empty($foro['privada']) ? 'privado' : 'publico')));
$revPrimerosActual = array_key_exists('revisar_primeros_posts', $foro) ? ((int)$foro['revisar_primeros_posts'] === 1) : true;
$permMediaActual = array_key_exists('permitir_media', $foro) ? ((int)$foro['permitir_media'] === 1) : true;
$colorActual = $foro['icono_color'] ?: '#8B5CF6';

$siglasForo = modSiglas((string)($foro['icono'] ?: $foro['nombre']));
$iconoImgActual = trim((string)($foro['icono_img'] ?? ''));
$portadaImgActual = trim((string)($foro['portada_img'] ?? ''));
$labelPrivActual = match ($privActual) {
    'restringido' => 'Restringido',
    'privado'     => 'Privado',
    default       => 'Público',
};

$vStyle = @filemtime('css/style.css') ?: 1;
$vCc    = @filemtime('css/crear-comunidad.css') ?: 1;
$vMod   = @filemtime('css/moderacion.css') ?: 1;
$vRawg  = @filemtime('js/rawg-juegos.js') ?: 1;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel de moderación - <?= htmlspecialchars($foro['nombre']) ?> - ForoXogo</title>
    <link rel="stylesheet" href="css/style.css?v=<?= $vStyle ?>">
    <link rel="stylesheet" href="css/crear-comunidad.css?v=<?= $vCc ?>">
    <link rel="stylesheet" href="css/moderacion.css?v=<?= $vMod ?>">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main
    class="mod-main"
    id="modMain"
    data-icono-inicial="<?= htmlspecialchars($iconoImgActual, ENT_QUOTES) ?>"
    data-portada-inicial="<?= htmlspecialchars($portadaImgActual, ENT_QUOTES) ?>"
    >
        <a href="foro.php?f=<?= urlencode($slugForo) ?>" class="mod-volver">&larr; Volver a f/<?= htmlspecialchars($slugForo) ?></a>
        <h1 class="mod-page-titulo">Panel de moderación</h1>

        <?php if ($msgOk !== ''): ?>
            <div class="mod-alerta ok"><?= htmlspecialchars($msgOk) ?></div>
        <?php endif; ?>
        <?php if ($msgErr !== ''): ?>
            <div class="mod-alerta error"><?= htmlspecialchars($msgErr) ?></div>
        <?php endif; ?>

        <div class="mod-layout">
            <!-- Menú lateral izquierdo -->
            <aside class="mod-sidebar" role="tablist">
                <button type="button" class="mod-nav-btn <?= $vistaActiva === 'resumen' ? 'active' : '' ?>" data-sec="resumen">
                    <span>Resumen</span>
                </button>
                <button type="button" class="mod-nav-btn <?= $vistaActiva === 'reportes' ? 'active' : '' ?>" data-sec="reportes">
                    <span>Cola de reportes</span>
                    <?php if ($kpiReportesPend > 0): ?>
                        <span class="mod-nav-badge"><?= $kpiReportesPend ?></span>
                    <?php endif; ?>
                </button>
                <button type="button" class="mod-nav-btn <?= $vistaActiva === 'miembros' ? 'active' : '' ?>" data-sec="miembros">
                    <span>Miembros</span>
                    <?php if ($kpiSolicitudes > 0): ?>
                        <span class="mod-nav-badge"><?= $kpiSolicitudes ?></span>
                    <?php endif; ?>
                </button>
                <button type="button" class="mod-nav-btn <?= $vistaActiva === 'ajustes' ? 'active' : '' ?>" data-sec="ajustes">
                    <span>Ajustes del foro</span>
                </button>
            </aside>

            <!-- Columna derecha -->
            <div class="mod-content">
                <!-- 4 Tarjetas KPI -->
                <div class="mod-kpis-grid" id="modKpisBar">
                    <div class="mod-kpi-card">
                        <span class="mod-kpi-num amber"><?= $kpiReportesPend ?></span>
                        <span class="mod-kpi-lbl">Reportes pendientes</span>
                    </div>
                    <div class="mod-kpi-card">
                        <span class="mod-kpi-num cyan"><?= $kpiPostsHoy ?></span>
                        <span class="mod-kpi-lbl">Publicaciones hoy</span>
                    </div>
                    <div class="mod-kpi-card">
                        <span class="mod-kpi-num cyan"><?= $kpiMiembrosNuevos ?></span>
                        <span class="mod-kpi-lbl">Miembros nuevos</span>
                    </div>
                    <div class="mod-kpi-card">
                        <span class="mod-kpi-num red"><?= $kpiExpulsados ?></span>
                        <span class="mod-kpi-lbl">Usuarios expulsados</span>
                    </div>
                </div>

                <!-- Sección: Solicitudes de acceso (comunidades privadas) -->
                <section class="mod-card js-sec" data-en="resumen miembros" <?= !in_array($vistaActiva, ['resumen', 'miembros'], true) ? 'hidden' : '' ?>>
                    <div class="mod-card-cab">
                        <h2 class="mod-card-titulo">Solicitudes de acceso (<?= $kpiSolicitudes ?>)</h2>
                        <p class="mod-card-desc">Acepta o rechaza las solicitudes para entrar en esta comunidad privada.</p>
                    </div>

                    <?php if (empty($solicitudesPendientes)): ?>
                        <div class="mod-vacio">No hay solicitudes de acceso pendientes.</div>
                    <?php else: ?>
                        <?php foreach ($solicitudesPendientes as $sol): ?>
                            <?php
                            $uidSol = (int)$sol['usuario_id'];
                            $iniSol = modSiglas((string)$sol['usuario']);
                            ?>
                            <div class="mod-miembro-fila">
                                <div class="mod-miembro-izq">
                                    <span class="mod-avatar miembro">
                                        <?php if (!empty($sol['avatar'])): ?>
                                            <img src="<?= htmlspecialchars($sol['avatar']) ?>" alt="<?= htmlspecialchars($sol['usuario']) ?>" onerror="this.style.display='none'; this.nextElementSibling.style.display='';">
                                            <span style="display:none;"><?= htmlspecialchars($iniSol) ?></span>
                                        <?php else: ?>
                                            <?= htmlspecialchars($iniSol) ?>
                                        <?php endif; ?>
                                    </span>
                                    <div>
                                        <a href="<?= htmlspecialchars(modUrlPerfil($uidSol, $uidActual)) ?>" class="mod-miembro-nombre">
                                            <?= htmlspecialchars($sol['usuario']) ?>
                                        </a>
                                        <div class="mod-miembro-sub">
                                            Solicitó acceso <?= htmlspecialchars(modTiempoRelativo($sol['creado_en'] ?? null)) ?>
                                        </div>
                                    </div>
                                </div>

                                <div class="mod-acciones-fila">
                                    <form method="POST" class="mod-form-inline">
                                        <input type="hidden" name="accion" value="aceptar_solicitud">
                                        <input type="hidden" name="solicitud_id" value="<?= (int)$sol['id'] ?>">
                                        <input type="hidden" name="usuario_id" value="<?= $uidSol ?>">
                                        <button type="submit" class="mod-btn aprobar">Aceptar</button>
                                    </form>

                                    <form method="POST" class="mod-form-inline js-confirm-form" data-confirm-msg="¿Rechazar la solicitud de <?= htmlspecialchars($sol['usuario']) ?>?">
                                        <input type="hidden" name="accion" value="rechazar_solicitud">
                                        <input type="hidden" name="solicitud_id" value="<?= (int)$sol['id'] ?>">
                                        <button type="submit" class="mod-btn peligro">Rechazar</button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </section>

                <!-- Sección: Cola de reportes -->
                <section class="mod-card js-sec" data-en="resumen reportes" <?= !in_array($vistaActiva, ['resumen', 'reportes'], true) ? 'hidden' : '' ?>>
                    <div class="mod-card-cab">
                        <h2 class="mod-card-titulo">Cola de reportes</h2>
                    </div>

                    <?php if (empty($postsCola)): ?>
                        <div class="mod-vacio">No hay reportes ni publicaciones pendientes en este momento.</div>
                    <?php else: ?>
                        <?php foreach ($postsCola as $p): ?>
                            <?php
                            $pid = (int)$p['id'];
                            $numRep = max(1, (int)$p['total_reportes']);
                            $esPend = (($p['estado_moderacion'] ?? '') === 'pendiente');
                            $motivo = trim((string)($p['ultimo_motivo'] ?? ''));
                            $etqMotivo = $esPend ? 'Revisión' : ($motivo !== '' ? mb_strimwidth($motivo, 0, 18, '', 'UTF-8') : 'Reportada');
                            $claseMotivo = ($esPend || stripos($etqMotivo, 'spam') !== false) ? 'ambar' : 'rojo';
                            ?>
                            <article class="mod-rep-item">
                                <div class="mod-rep-meta">
                                    <span class="mod-motivo-pill <?= $claseMotivo ?>"><?= htmlspecialchars($etqMotivo) ?></span>
                                    <span><?= $numRep ?> <?= $numRep === 1 ? 'reporte' : 'reportes' ?></span>
                                    <span>
                                        <a href="<?= htmlspecialchars(modUrlPerfil((int)$p['usuario_id'], $uidActual)) ?>" class="fx-autor-link">
                                            <?= htmlspecialchars($p['autor_nombre']) ?>
                                        </a>
                                        &middot; <?= htmlspecialchars(modTiempoRelativo($p['fecha'])) ?>
                                    </span>
                                </div>

                                <h3 class="mod-rep-titulo"><?= htmlspecialchars($p['titulo']) ?></h3>
                                <p class="mod-rep-extracto"><?= htmlspecialchars(mb_strimwidth(strip_tags((string)$p['contenido']), 0, 140, '...', 'UTF-8')) ?></p>

                                <div class="mod-acciones-fila">
                                    <form method="POST" class="mod-form-inline">
                                        <input type="hidden" name="accion" value="aprobar_post">
                                        <input type="hidden" name="publicacion_id" value="<?= $pid ?>">
                                        <button type="submit" class="mod-btn aprobar">Aprobar</button>
                                    </form>

                                    <form method="POST" class="mod-form-inline js-confirm-form" data-confirm-msg="¿Eliminar esta publicación del foro?">
                                        <input type="hidden" name="accion" value="eliminar_post">
                                        <input type="hidden" name="publicacion_id" value="<?= $pid ?>">
                                        <button type="submit" class="mod-btn peligro">Eliminar publicación</button>
                                    </form>

                                    <?php if ((int)$p['usuario_id'] !== $uidActual): ?>
                                        <form method="POST" class="mod-form-inline js-confirm-form" data-confirm-msg="¿Expulsar a <?= htmlspecialchars($p['autor_nombre']) ?> de la comunidad?">
                                            <input type="hidden" name="accion" value="expulsar_miembro">
                                            <input type="hidden" name="usuario_id" value="<?= (int)$p['usuario_id'] ?>">
                                            <button type="submit" class="mod-btn peligro">Expulsar autor</button>
                                        </form>
                                    <?php endif; ?>

                                    <a href="publicacion.php?id=<?= $pid ?>" class="mod-btn">Ver completa</a>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </section>

                <!-- Sección: Miembros y roles -->
                <section class="mod-card js-sec" data-en="resumen reportes miembros" <?= !in_array($vistaActiva, ['resumen', 'reportes', 'miembros'], true) ? 'hidden' : '' ?>>
                    <div class="mod-card-cab">
                        <h2 class="mod-card-titulo">Miembros y roles</h2>
                    </div>

                    <?php foreach ($miembrosActivos as $m): ?>
                        <?php
                        $uidM = (int)$m['id'];
                        $rolM = strtolower((string)$m['rol']);
                        $iniM = modSiglas((string)$m['usuario']);
                        $silenciado = ((int)$m['silenciado'] === 1);
                        ?>
                        <div class="mod-miembro-fila">
                            <div class="mod-miembro-izq">
                                <span class="mod-avatar <?= htmlspecialchars($rolM) ?>">
                                    <?php if (!empty($m['avatar'])): ?>
                                        <img src="<?= htmlspecialchars($m['avatar']) ?>" alt="<?= htmlspecialchars($m['usuario']) ?>" onerror="this.style.display='none'; this.nextElementSibling.style.display='';">
                                        <span style="display:none;"><?= htmlspecialchars($iniM) ?></span>
                                    <?php else: ?>
                                        <?= htmlspecialchars($iniM) ?>
                                    <?php endif; ?>
                                </span>
                                <div>
                                    <a href="<?= htmlspecialchars(modUrlPerfil($uidM, $uidActual)) ?>" class="mod-miembro-nombre">
                                        <?= htmlspecialchars($m['usuario']) ?>
                                    </a>
                                    <div class="mod-miembro-sub">
                                        Miembro desde <?= htmlspecialchars(modMesAnio($m['fecha_union'] ?? null)) ?>
                                        <?= $silenciado ? ' · Silenciado' : '' ?>
                                    </div>
                                </div>
                            </div>

                            <div class="mod-acciones-fila">
                                <?php if ($rolM === 'creador'): ?>
                                    <span class="mod-rol-pill creador">Creador</span>
                                <?php elseif ($rolM === 'moderador'): ?>
                                    <span class="mod-rol-pill moderador">Moderador</span>
                                    <?php if ($esCreador): ?>
                                        <form method="POST" class="mod-form-inline">
                                            <input type="hidden" name="accion" value="cambiar_rol">
                                            <input type="hidden" name="usuario_id" value="<?= $uidM ?>">
                                            <input type="hidden" name="nuevo_rol" value="miembro">
                                            <button type="submit" class="mod-btn">Quitar rol</button>
                                        </form>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <?php if ($esCreador): ?>
                                        <form method="POST" class="mod-form-inline">
                                            <input type="hidden" name="accion" value="cambiar_rol">
                                            <input type="hidden" name="usuario_id" value="<?= $uidM ?>">
                                            <input type="hidden" name="nuevo_rol" value="moderador">
                                            <button type="submit" class="mod-btn">Nombrar moderador</button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if ($uidM !== $uidActual): ?>
                                        <form method="POST" class="mod-form-inline">
                                            <input type="hidden" name="accion" value="silenciar_miembro">
                                            <input type="hidden" name="usuario_id" value="<?= $uidM ?>">
                                            <button type="submit" class="mod-btn peligro"><?= $silenciado ? 'Quitar silencio' : 'Silenciar' ?></button>
                                        </form>

                                        <form method="POST" class="mod-form-inline js-confirm-form" data-confirm-msg="¿Expulsar a <?= htmlspecialchars($m['usuario']) ?> de este foro?">
                                            <input type="hidden" name="accion" value="expulsar_miembro">
                                            <input type="hidden" name="usuario_id" value="<?= $uidM ?>">
                                            <button type="submit" class="mod-btn peligro">Expulsar</button>
                                        </form>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </section>

                <!-- Usuarios expulsados (solo en pestaña Miembros) -->
                <section class="mod-card js-sec" data-en="miembros" <?= $vistaActiva !== 'miembros' ? 'hidden' : '' ?>>
                    <div class="mod-card-cab">
                        <h2 class="mod-card-titulo">Usuarios expulsados (<?= count($miembrosExpulsados) ?>)</h2>
                    </div>
                    <?php if (empty($miembrosExpulsados)): ?>
                        <div class="mod-vacio">No hay usuarios expulsados en esta comunidad.</div>
                    <?php else: ?>
                        <?php foreach ($miembrosExpulsados as $exp): ?>
                            <div class="mod-miembro-fila">
                                <div class="mod-miembro-izq">
                                    <span class="mod-avatar miembro"><?= htmlspecialchars(modSiglas((string)$exp['usuario'])) ?></span>
                                    <a href="<?= htmlspecialchars(modUrlPerfil((int)$exp['id'], $uidActual)) ?>" class="mod-miembro-nombre">
                                        <?= htmlspecialchars($exp['usuario']) ?>
                                    </a>
                                </div>
                                <form method="POST" class="mod-form-inline">
                                    <input type="hidden" name="accion" value="readmitir_miembro">
                                    <input type="hidden" name="usuario_id" value="<?= (int)$exp['id'] ?>">
                                    <button type="submit" class="mod-btn aprobar">Readmitir</button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </section>

                <!-- Sección: Ajustes del foro (incluye Normas, Etiquetas de publicación y Vista previa) -->
                <div class="js-sec" data-en="ajustes" <?= $vistaActiva !== 'ajustes' ? 'hidden' : '' ?>>
                    <div class="cc-layout" style="grid-template-columns: minmax(0, 1fr) 290px;">
                        <form method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="accion" value="guardar_config">

                            <!-- Tarjeta 1: Información y apariencia -->
                            <div class="mod-card" style="margin-bottom: 18px;">
                                <div class="mod-card-cab">
                                    <h2 class="mod-card-titulo">Información y apariencia</h2>
                                    <p class="mod-card-desc">Actualiza el nombre, juego asociado, color, icono y portada.</p>
                                </div>

                                <div class="cc-campo">
                                    <label for="modNombre" class="cc-label">Nombre de la comunidad</label>
                                    <input type="text" id="modNombre" name="nombre" class="cc-input" maxlength="40" required value="<?= htmlspecialchars($foro['nombre']) ?>">
                                </div>

                                <div class="cc-campo">
                                    <label for="fxGsSearch" class="cc-label">Juego asociado</label>
                                    <div id="fxGameSelect" class="fx-gs-root">
                                        <input
                                            type="text"
                                            id="fxGsSearch"
                                            class="cc-input"
                                            placeholder="Busca un juego o déjalo vacío para «General»"
                                            autocomplete="off"
                                            value="<?= htmlspecialchars((string)($foro['juego_titulo'] ?? '')) ?>"
                                        >
                                        <input type="hidden" name="juego_id" id="juegoIdLocal" value="<?= !empty($foro['juego_id']) ? (int)$foro['juego_id'] : '' ?>">
                                        <div id="fxGsDropdown" class="fx-gs-dropdown" hidden>
                                            <ul id="fxGsList" class="fx-gs-list" role="listbox"></ul>
                                        </div>
                                    </div>
                                </div>

                                <div class="cc-campo">
                                    <label for="modDesc" class="cc-label">Descripción</label>
                                    <textarea id="modDesc" name="descripcion" class="cc-textarea" maxlength="300"><?= htmlspecialchars((string)($foro['descripcion'] ?? '')) ?></textarea>
                                </div>

                                <div class="cc-campo">
                                    <span class="cc-label">Color del foro</span>
                                    <input type="hidden" name="icono_color" id="modColorInput" value="<?= htmlspecialchars($colorActual) ?>">
                                    <div class="cc-colores-grid" id="modColoresGrid">
                                        <?php foreach ($paletaColores as $colHex): ?>
                                            <button
                                                type="button"
                                                class="cc-color-btn <?= $colorActual === $colHex ? 'activo' : '' ?>"
                                                data-color="<?= htmlspecialchars($colHex) ?>"
                                                style="background-color: <?= htmlspecialchars($colHex) ?>;"
                                            ></button>
                                        <?php endforeach; ?>
                                    </div>
                                </div>

                                <div class="cc-uploads-grid">
                                    <div class="cc-campo">
                                        <span class="cc-label">Cambiar icono (opcional)</span>
                                        <label class="cc-upload-drop">
                                            <span class="cc-upload-ico">&#8679;</span>
                                            <span class="cc-upload-btn-fake">Subir</span>
                                            <span class="cc-upload-nombre" id="modIconoNom">Sin cambios</span>
                                            <input type="file" name="icono_img" id="modIconoFile" accept="image/jpeg,image/png,image/webp,image/gif" hidden>
                                        </label>
                                    </div>

                                    <div class="cc-campo">
                                        <span class="cc-label">Cambiar portada (opcional)</span>
                                        <label class="cc-upload-drop">
                                            <span class="cc-upload-ico">&#8679;</span>
                                            <span class="cc-upload-btn-fake">Subir</span>
                                            <span class="cc-upload-nombre" id="modPortadaNom">Sin cambios</span>
                                            <input type="file" name="portada_img" id="modPortadaFile" accept="image/jpeg,image/png,image/webp,image/gif" hidden>
                                        </label>
                                    </div>
                                </div>
                            </div>

                            <!-- Tarjeta 2: Privacidad y permisos -->
                            <div class="mod-card" style="margin-bottom: 18px;">
                                <div class="mod-card-cab">
                                    <h2 class="mod-card-titulo">Privacidad y permisos</h2>
                                    <p class="mod-card-desc">Controla quién puede ver y publicar en tu comunidad.</p>
                                </div>

                                <div class="cc-radio-lista" id="modPrivLista">
                                    <label class="cc-radio-card <?= $privActual === 'publico' ? 'activo' : '' ?>">
                                        <input type="radio" name="privacidad" value="publico" <?= $privActual === 'publico' ? 'checked' : '' ?>>
                                        <div>
                                            <div class="cc-radio-titulo">Público</div>
                                            <div class="cc-radio-desc">Cualquiera puede ver el foro y publicar en él.</div>
                                        </div>
                                    </label>
                                    <label class="cc-radio-card <?= $privActual === 'restringido' ? 'activo' : '' ?>">
                                        <input type="radio" name="privacidad" value="restringido" <?= $privActual === 'restringido' ? 'checked' : '' ?>>
                                        <div>
                                            <div class="cc-radio-titulo">Restringido</div>
                                            <div class="cc-radio-desc">Cualquiera puede verlo, pero solo los miembros aprobados publican.</div>
                                        </div>
                                    </label>
                                    <label class="cc-radio-card <?= $privActual === 'privado' ? 'activo' : '' ?>">
                                        <input type="radio" name="privacidad" value="privado" <?= $privActual === 'privado' ? 'checked' : '' ?>>
                                        <div>
                                            <div class="cc-radio-titulo">Privado</div>
                                            <div class="cc-radio-desc">Solo los miembros invitados pueden verlo y participar.</div>
                                        </div>
                                    </label>
                                </div>

                                <div class="cc-toggle-fila">
                                    <div>
                                        <div class="cc-toggle-titulo">Revisar las primeras publicaciones</div>
                                        <div class="cc-toggle-desc">Un moderador aprueba las publicaciones de los miembros nuevos.</div>
                                    </div>
                                    <label class="cc-switch">
                                        <input type="checkbox" name="revisar_primeros_posts" value="1" <?= $revPrimerosActual ? 'checked' : '' ?>>
                                        <span class="cc-slider"></span>
                                    </label>
                                </div>

                                <div class="cc-toggle-fila">
                                    <div>
                                        <div class="cc-toggle-titulo">Permitir fotos y vídeos</div>
                                        <div class="cc-toggle-desc">Los miembros podrán adjuntar archivos multimedia.</div>
                                    </div>
                                    <label class="cc-switch">
                                        <input type="checkbox" name="permitir_media" value="1" <?= $permMediaActual ? 'checked' : '' ?>>
                                        <span class="cc-slider"></span>
                                    </label>
                                </div>
                            </div>

                            <!-- Tarjeta 3: Normas -->
                            <div class="mod-card" style="margin-bottom: 18px;">
                                <div class="mod-card-cab">
                                    <h2 class="mod-card-titulo">Normas</h2>
                                    <p class="mod-card-desc">Se mostrarán en el foro y al crear una publicación. Máximo 8.</p>
                                </div>

                                <div class="cc-normas-lista" id="modNormasLista">
                                    <?php foreach ($normasActuales as $i => $txtN): ?>
                                        <div class="cc-norma-fila">
                                            <span class="cc-norma-num"><?= $i + 1 ?></span>
                                            <input type="text" name="normas[]" class="cc-input" maxlength="200" value="<?= htmlspecialchars((string)$txtN) ?>">
                                            <button type="button" class="cc-norma-del" aria-label="Eliminar norma">&times;</button>
                                        </div>
                                    <?php endforeach; ?>
                                </div>

                                <div id="modNuevaNormaBox" class="cc-nueva-etiqueta-box" hidden style="margin-bottom: 12px;">
                                    <input type="text" id="modInputNuevaNorma" class="cc-input" maxlength="200" placeholder="Escribe la nueva norma...">
                                    <button type="button" id="modBtnConfirmarNorma" class="cc-btn-anadir-norma">Confirmar</button>
                                    <button type="button" id="modBtnCancelarNorma" class="cc-norma-del" aria-label="Cancelar">&times;</button>
                                </div>

                                <div class="cc-normas-pie">
                                    <button type="button" id="modBtnAnadirNorma" class="cc-btn-anadir-norma">+ Añadir norma</button>
                                    <span class="cc-contador" id="modNormasCnt"><?= count($normasActuales) ?> / 8</span>
                                </div>
                            </div>

                            <!-- Tarjeta 4: Etiquetas de publicación -->
                            <div class="mod-card" style="margin-bottom: 18px;">
                                <div class="mod-card-cab">
                                    <h2 class="mod-card-titulo">Etiquetas de publicación</h2>
                                    <p class="mod-card-desc">Los miembros elegirán una al publicar. Ayudan a filtrar el contenido.</p>
                                </div>

                                <div class="cc-etiquetas-wrap" id="modEtiquetasWrap">
                                    <?php foreach ($etiquetasActuales as $etq): ?>
                                        <span class="cc-etiqueta-chip">
                                            <?= htmlspecialchars((string)$etq) ?>
                                            <input type="hidden" name="etiquetas[]" value="<?= htmlspecialchars((string)$etq) ?>">
                                            <button type="button" class="js-del-etiqueta" aria-label="Quitar">&times;</button>
                                        </span>
                                    <?php endforeach; ?>
                                    <button type="button" id="modBtnNuevaEtq" class="cc-btn-nueva-etiqueta">+ Nueva etiqueta</button>
                                </div>

                                <div id="modNuevaEtqBox" class="cc-nueva-etiqueta-box" hidden>
                                    <input type="text" id="modInputNuevaEtq" class="cc-input" maxlength="24" placeholder="Ej. Build, Tutorial, Duda, Meme...">
                                    <button type="button" id="modBtnGuardarEtq" class="cc-btn-anadir-norma">Confirmar</button>
                                    <button type="button" id="modBtnCancelarEtq" class="cc-norma-del" aria-label="Cancelar">&times;</button>
                                </div>
                            </div>

                            <div style="display:flex;justify-content:flex-end;margin-top:8px;">
                                <button type="submit" class="mod-btn primario" style="height:38px;padding:0 20px;">Guardar configuración</button>
                            </div>
                        </form>

                        <!-- Miniatura de vista previa en vivo -->
                        <aside class="cc-preview-col">
                            <div class="cc-preview-label">Vista previa</div>
                            <div class="cc-preview-card">
                                <div
                                    id="modPvBanner"
                                    class="cc-preview-banner"
                                    style="background-color: <?= htmlspecialchars($colorActual) ?>;<?= $portadaImgActual !== '' ? " background-image: url('" . htmlspecialchars($portadaImgActual, ENT_QUOTES) . "');" : '' ?>"
                                >
                                    <span id="modPvSiglas" class="cc-preview-siglas" <?= $iconoImgActual !== '' ? 'hidden' : '' ?>><?= htmlspecialchars($siglasForo) ?></span>
                                    <img
                                        id="modPvIconoImg"
                                        class="cc-preview-icono-img"
                                        src="<?= htmlspecialchars($iconoImgActual) ?>"
                                        alt="Vista previa del icono"
                                        <?= $iconoImgActual === '' ? 'hidden' : '' ?>
                                    >
                                </div>
                                <div class="cc-preview-body">
                                    <h3 id="modPvNombre" class="cc-preview-nombre"><?= htmlspecialchars($foro['nombre']) ?></h3>
                                    <div class="cc-preview-slug">f/<?= htmlspecialchars($slugForo) ?></div>
                                    <span id="modPvJuego" class="cc-preview-juego"><?= htmlspecialchars((string)($foro['juego_titulo'] ?: 'General')) ?></span>
                                    <p id="modPvDesc" class="cc-preview-desc"><?= htmlspecialchars((string)($foro['descripcion'] ?: 'Aquí aparecerá la descripción de tu comunidad.')) ?></p>
                                    <div class="cc-preview-pie">
                                        <span><strong><?= count($miembrosActivos) ?></strong> <?= count($miembrosActivos) === 1 ? 'miembro' : 'miembros' ?></span>
                                        <span id="modPvPriv" class="cc-preview-priv"><?= htmlspecialchars($labelPrivActual) ?></span>
                                    </div>
                                </div>
                            </div>
                            <div class="cc-preview-nota">Así aparecerá en la lista de foros.</div>
                        </aside>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- Modal propio de confirmación -->
    <div id="modConfirmModal" class="mod-modal-overlay" hidden role="dialog" aria-modal="true" aria-labelledby="modConfirmTitulo">
        <div class="mod-modal-box">
            <h3 id="modConfirmTitulo" class="mod-modal-titulo">Confirmar acción</h3>
            <p id="modConfirmTexto" class="mod-modal-texto"></p>
            <div class="mod-modal-acciones">
                <button type="button" id="modConfirmCancelar" class="mod-btn">Cancelar</button>
                <button type="button" id="modConfirmAceptar" class="mod-btn peligro">Confirmar</button>
            </div>
        </div>
    </div>

    <?php include 'includes/footer.php'; ?>

    <script src="js/rawg-juegos.js?v=<?= $vRawg ?>"></script>
    <script src="js/moderacion.js?v=<?= @filemtime('js/moderacion.js') ?: 1 ?>"></script>
</body>
</html>