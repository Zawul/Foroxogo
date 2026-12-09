<?php
session_start();
require_once 'api/config/db.php';
require_once 'includes/permisos_moderacion.php';

$uidActual = isset($_SESSION['usuario_activo']['id']) ? (int)$_SESSION['usuario_activo']['id'] : 0;
$estadoUsuario = fxObtenerEstadoUsuario($pdo, $uidActual);
$usuarioSuspendido = $estadoUsuario['esta_suspendido'];
$usuarioSilenciado = $estadoUsuario['esta_silenciado'];
$esAdminGlobal = ($estadoUsuario['rol'] === 'admin');

$slug = trim((string)($_GET['f'] ?? ''));
$idParam = (int)($_GET['id'] ?? 0);

function urlPerfilUsuario(int $usuarioId, int $uidSesion): string {
    if ($uidSesion > 0 && $uidSesion === $usuarioId) {
        return 'perfil.php';
    }
    return 'ver-perfil.php?id=' . $usuarioId;
}

function frSiglas(string $texto): string {
    $palabras = preg_split('/\s+/u', trim($texto)) ?: [];
    if (count($palabras) >= 2) {
        return mb_strtoupper(mb_substr($palabras[0], 0, 1, 'UTF-8') . mb_substr($palabras[1], 0, 1, 'UTF-8'), 'UTF-8');
    }
    return mb_strtoupper(mb_substr($texto, 0, 2, 'UTF-8'), 'UTF-8');
}

function frTiempoRelativo(?string $fecha): string {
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

function frFechaLarga(?string $fecha): string {
    if (!$fecha) return 'abril de 2026';
    $ts = strtotime($fecha);
    if (!$ts) return 'abril de 2026';
    $meses = [
        1 => 'enero', 2 => 'febrero', 3 => 'marzo', 4 => 'abril',
        5 => 'mayo', 6 => 'junio', 7 => 'julio', 8 => 'agosto',
        9 => 'septiembre', 10 => 'octubre', 11 => 'noviembre', 12 => 'diciembre',
    ];
    return (int)date('j', $ts) . ' de ' . ($meses[(int)date('n', $ts)] ?? '') . ' de ' . date('Y', $ts);
}

function frColsTabla(PDO $pdo, string $tabla): array {
    $cols = [];
    try {
        foreach ($pdo->query("SHOW COLUMNS FROM `{$tabla}`")->fetchAll() as $col) {
            $cols[$col['Field']] = true;
        }
    } catch (Throwable $e) {}
    return $cols;
}

$colsCom   = frColsTabla($pdo, 'comunidades');
$colsPosts = frColsTabla($pdo, 'publicaciones');
$colsMem   = frColsTabla($pdo, 'comunidad_miembros');

$selJuegoId = isset($colsCom['juego_id']) ? 'c.juego_id' : 'NULL AS juego_id';
$joinJuego = isset($colsCom['juego_id']) ? 'LEFT JOIN juegos j ON c.juego_id = j.id' : '';
$selJuegoTitulo = isset($colsCom['juego_id']) ? 'j.titulo AS juego_titulo' : 'NULL AS juego_titulo';
$selCreadoEn = isset($colsCom['creado_en']) ? 'c.creado_en' : (isset($colsCom['fecha_creacion']) ? 'c.fecha_creacion AS creado_en' : 'NULL AS creado_en');

if ($slug !== '') {
    $stmtForo = $pdo->prepare("
        SELECT c.*, {$selJuegoId}, {$selJuegoTitulo}, {$selCreadoEn}
        FROM comunidades c
        {$joinJuego}
        WHERE c.slug = :slug
        LIMIT 1
    ");
    $stmtForo->execute(['slug' => $slug]);
} elseif ($idParam > 0) {
    $stmtForo = $pdo->prepare("
        SELECT c.*, {$selJuegoId}, {$selJuegoTitulo}, {$selCreadoEn}
        FROM comunidades c
        {$joinJuego}
        WHERE c.id = :id
        LIMIT 1
    ");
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
$foroSuspendido = fxForoEstaSuspendido($foro);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $foroSuspendido) {
    header('Location: foro.php?f=' . urlencode($slugForo));
    exit;
}

$vStyle = @filemtime('css/style.css') ?: 1;
$vForo  = @filemtime('css/foro.css') ?: 1;

if ($foroSuspendido) {
    ?>
    <!DOCTYPE html>
    <html lang="es">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Comunidad suspendida - ForoXogo</title>
        <link rel="stylesheet" href="css/style.css?v=<?= $vStyle ?>">
        <link rel="stylesheet" href="css/foro.css?v=<?= $vForo ?>">
    </head>
    <body>
        <?php include 'includes/header.php'; ?>
        <main class="fr-main">
            <a href="foros.php" class="fr-volver">&larr; Volver a todos los foros</a>
            <section class="fr-panel" style="margin-top:16px;">
                <div class="fr-vacio">
                    <strong>Esta comunidad est&aacute; suspendida.</strong><br>
                    No es visible ni se puede unir, publicar, comentar o realizar ninguna acci&oacute;n en ella.
                </div>
            </section>
        </main>
        <?php include 'includes/footer.php'; ?>
    </body>
    </html>
    <?php
    exit;
}

$privacidad = strtolower((string)($foro['privacidad'] ?? ''));
if (!empty($foro['privada']) && (int)$foro['privada'] === 1) {
    $privacidad = 'privado';
} elseif ($privacidad === '') {
    $privacidad = 'publico';
}

$permitirMedia = array_key_exists('permitir_media', $foro) ? ((int)$foro['permitir_media'] === 1) : true;
$revisarPrimeros = array_key_exists('revisar_primeros_posts', $foro) ? ((int)$foro['revisar_primeros_posts'] === 1) : false;
$etiquetasForo = [];
if (!empty($foro['etiquetas_json'])) {
    $dec = json_decode((string)$foro['etiquetas_json'], true);
    if (is_array($dec)) $etiquetasForo = $dec;
}

$miRol = '';
$esMiembro = false;
$estaExpulsado = false;

if ($uidActual > 0) {
    $stmtMi = $pdo->prepare("
        SELECT rol, expulsado
        FROM comunidad_miembros
        WHERE comunidad_id = :cid AND usuario_id = :uid
        LIMIT 1
    ");
    $stmtMi->execute(['cid' => $cid, 'uid' => $uidActual]);
    $rowMi = $stmtMi->fetch();
    if ($rowMi) {
        $estaExpulsado = ((int)$rowMi['expulsado'] === 1);
        if (!$estaExpulsado) {
            $esMiembro = true;
            $miRol = strtolower((string)$rowMi['rol']);
        }
    }
}

$esModerador = (in_array($miRol, ['creador', 'moderador'], true) || $esAdminGlobal) && !$usuarioSuspendido;
$msgAviso = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $uidActual > 0) {
    $accion = (string)($_POST['accion'] ?? '');

    if ($usuarioSuspendido) {
        header('Location: foro.php?f=' . urlencode($slugForo));
        exit;
    }

    if ($accion === 'toggle_solicitud' && !$estaExpulsado && !$esMiembro && $privacidad === 'privado') {
        try {
            $stmtCheckSol = $pdo->prepare("
                SELECT id, estado FROM comunidad_solicitudes
                WHERE comunidad_id = :cid AND usuario_id = :uid
                LIMIT 1
            ");
            $stmtCheckSol->execute(['cid' => $cid, 'uid' => $uidActual]);
            $solActual = $stmtCheckSol->fetch();

            if ($solActual && strtolower((string)$solActual['estado']) === 'pendiente') {
                $pdo->prepare("DELETE FROM comunidad_solicitudes WHERE id = :id")
                    ->execute(['id' => (int)$solActual['id']]);
            } elseif ($solActual) {
                $pdo->prepare("UPDATE comunidad_solicitudes SET estado = 'pendiente', creado_en = NOW() WHERE id = :id")
                    ->execute(['id' => (int)$solActual['id']]);
            } else {
                $pdo->prepare("
                    INSERT INTO comunidad_solicitudes (comunidad_id, usuario_id, estado, creado_en)
                    VALUES (:cid, :uid, 'pendiente', NOW())
                ")->execute(['cid' => $cid, 'uid' => $uidActual]);
            }
        } catch (Throwable $e) {}

        header('Location: foro.php?f=' . urlencode($slugForo));
        exit;
    }

    if ($accion === 'dejar_foro' && !$estaExpulsado && $esMiembro && $miRol !== 'creador') {
        $pdo->prepare("DELETE FROM comunidad_miembros WHERE comunidad_id = :cid AND usuario_id = :uid AND rol != 'creador'")
            ->execute(['cid' => $cid, 'uid' => $uidActual]);
        header('Location: foro.php?f=' . urlencode($slugForo));
        exit;
    }

    if ($accion === 'toggle_unirse' && !$estaExpulsado && $privacidad !== 'privado') {
        if ($esMiembro && $miRol !== 'creador') {
            $pdo->prepare("DELETE FROM comunidad_miembros WHERE comunidad_id = :cid AND usuario_id = :uid AND rol != 'creador'")
                ->execute(['cid' => $cid, 'uid' => $uidActual]);
        } elseif (!$esMiembro) {
            $pdo->prepare("INSERT INTO comunidad_miembros (comunidad_id, usuario_id, rol, expulsado) VALUES (:cid, :uid, 'miembro', 0)")
                ->execute(['cid' => $cid, 'uid' => $uidActual]);
        }
        header('Location: foro.php?f=' . urlencode($slugForo));
        exit;
    }

    if ($esModerador) {
        $pidMod = (int)($_POST['publicacion_id'] ?? 0);
        try {
            if ($pidMod > 0) {
                if ($accion === 'toggle_fijar' && isset($colsPosts['fijada'])) {
                    $pdo->prepare("UPDATE publicaciones SET fijada = IF(COALESCE(fijada, 0) = 1, 0, 1) WHERE id = :pid AND comunidad_id = :cid")
                        ->execute(['pid' => $pidMod, 'cid' => $cid]);
                    $msgAviso = 'Estado fijado actualizado.';
                } elseif ($accion === 'toggle_comentarios' && isset($colsPosts['comentarios_bloqueados'])) {
                    $pdo->prepare("UPDATE publicaciones SET comentarios_bloqueados = IF(COALESCE(comentarios_bloqueados, 0) = 1, 0, 1) WHERE id = :pid AND comunidad_id = :cid")
                        ->execute(['pid' => $pidMod, 'cid' => $cid]);
                    $msgAviso = 'Estado de comentarios actualizado.';
                } elseif ($accion === 'aprobar_post') {
                    if (isset($colsPosts['estado_moderacion'])) {
                        $pdo->prepare("UPDATE publicaciones SET estado_moderacion = 'aprobada' WHERE id = :pid AND comunidad_id = :cid")
                            ->execute(['pid' => $pidMod, 'cid' => $cid]);
                    }
                    try {
                        $pdo->prepare("DELETE FROM comunidad_reportes WHERE publicacion_id = :pid")->execute(['pid' => $pidMod]);
                    } catch (Throwable $e) {}
                    $msgAviso = 'Publicación aprobada.';
                } elseif ($accion === 'eliminar_post' && isset($colsPosts['estado_moderacion'])) {
                    $pdo->prepare("UPDATE publicaciones SET estado_moderacion = 'eliminada' WHERE id = :pid AND comunidad_id = :cid")
                        ->execute(['pid' => $pidMod, 'cid' => $cid]);
                    $msgAviso = 'Publicación eliminada.';
                }
            }

            if ($accion === 'expulsar_autor' && isset($colsMem['expulsado'])) {
                $uidExp = (int)($_POST['usuario_id'] ?? 0);
                if ($uidExp > 0 && $uidExp !== $uidActual) {
                    $condNoCreador = isset($colsMem['rol']) ? " AND rol != 'creador'" : "";
                    $pdo->prepare("
                        UPDATE comunidad_miembros
                        SET expulsado = 1
                        WHERE comunidad_id = :cid AND usuario_id = :uid{$condNoCreador}
                    ")->execute(['cid' => $cid, 'uid' => $uidExp]);
                    $msgAviso = 'Usuario expulsado del foro.';
                }
            }
        } catch (Throwable $e) {}

        $qs = $msgAviso !== '' ? ('&mod_msg=' . urlencode($msgAviso)) : '';
        header('Location: foro.php?f=' . urlencode($slugForo) . $qs);
        exit;
    }
}

$msgAviso = trim((string)($_GET['mod_msg'] ?? ''));

$estadoSolicitud = '';
if ($uidActual > 0 && !$esMiembro && !$estaExpulsado && !$usuarioSuspendido && $privacidad === 'privado') {
    try {
        $stmtSol = $pdo->prepare("
            SELECT estado FROM comunidad_solicitudes
            WHERE comunidad_id = :cid AND usuario_id = :uid
            LIMIT 1
        ");
        $stmtSol->execute(['cid' => $cid, 'uid' => $uidActual]);
        $estadoSolicitud = strtolower((string)($stmtSol->fetchColumn() ?: ''));
    } catch (Throwable $e) {
        $estadoSolicitud = '';
    }
}

$puedeVerContenido = ($privacidad !== 'privado') || $esMiembro || $esAdminGlobal;
$puedePublicar = !$usuarioSuspendido && !$usuarioSilenciado && !$estaExpulsado && (
    $privacidad === 'publico' ||
    ($privacidad === 'restringido' && $esMiembro) ||
    ($privacidad === 'privado' && $esMiembro)
);

$stmtMiembros = $pdo->prepare("
    SELECT u.id, u.usuario, u.avatar, cm.rol
    FROM comunidad_miembros cm
    INNER JOIN usuarios u ON cm.usuario_id = u.id
    WHERE cm.comunidad_id = :cid AND cm.expulsado = 0
    ORDER BY FIELD(cm.rol, 'creador', 'moderador', 'miembro'), u.usuario ASC
");
$stmtMiembros->execute(['cid' => $cid]);
$miembros = $stmtMiembros->fetchAll();

$moderadores = array_values(array_filter($miembros, fn($m) => in_array(strtolower((string)$m['rol']), ['creador', 'moderador'], true)));
$rolesPorUsuario = [];
$creadorNombre = 'Comunidad';
foreach ($miembros as $m) {
    $rolesPorUsuario[(int)$m['id']] = strtolower((string)$m['rol']);
    if (strtolower((string)$m['rol']) === 'creador') {
        $creadorNombre = $m['usuario'];
    }
}

$normas = [];
try {
    $colsNormas = frColsTabla($pdo, 'comunidad_normas');
    $colTextoN = null;
    foreach (['texto', 'norma', 'descripcion', 'titulo', 'contenido'] as $cand) {
        if (isset($colsNormas[$cand])) {
            $colTextoN = $cand;
            break;
        }
    }
    if ($colTextoN === null) {
        foreach (array_keys($colsNormas) as $campo) {
            if (!in_array($campo, ['id', 'comunidad_id', 'orden', 'creado_en', 'fecha'], true)) {
                $colTextoN = $campo;
                break;
            }
        }
    }

    if ($colTextoN !== null) {
        $orderNormas = isset($colsNormas['orden']) ? "ORDER BY orden ASC, id ASC" : "ORDER BY id ASC";
        $stmtNormas = $pdo->prepare("
            SELECT `{$colTextoN}`
            FROM comunidad_normas
            WHERE comunidad_id = :cid
            {$orderNormas}
        ");
        $stmtNormas->execute(['cid' => $cid]);
        $normas = array_values(array_filter(
            array_map('trim', $stmtNormas->fetchAll(PDO::FETCH_COLUMN) ?: []),
            fn($n) => $n !== ''
        ));
    }
} catch (Throwable $e) {
    $normas = [];
}

$tieneReportes = false;
try {
    $tieneReportes = (bool)$pdo->query("SHOW TABLES LIKE 'comunidad_reportes'")->fetch();
} catch (Throwable $e) {
    $tieneReportes = false;
}
$selReportes = $tieneReportes
    ? "(SELECT COUNT(*) FROM comunidad_reportes r WHERE r.publicacion_id = p.id) AS total_reportes"
    : "0 AS total_reportes";

$selFijada = isset($colsPosts['fijada']) ? "COALESCE(p.fijada, 0) AS fijada" : "0 AS fijada";
$selComBloq = isset($colsPosts['comentarios_bloqueados']) ? "COALESCE(p.comentarios_bloqueados, 0) AS comentarios_bloqueados" : "0 AS comentarios_bloqueados";
$selEstadoMod = isset($colsPosts['estado_moderacion']) ? "COALESCE(p.estado_moderacion, 'aprobada') AS estado_moderacion" : "'aprobada' AS estado_moderacion";
$selEtqPost = isset($colsPosts['etiqueta_foro']) ? "p.etiqueta_foro" : "NULL AS etiqueta_foro";

$publicaciones = [];
$mediaPorPost = [];
if ($puedeVerContenido) {
    $filtroEstado = ($esModerador && isset($colsPosts['estado_moderacion']))
        ? "COALESCE(p.estado_moderacion, 'aprobada') != 'eliminada'"
        : (isset($colsPosts['estado_moderacion']) ? "COALESCE(p.estado_moderacion, 'aprobada') = 'aprobada'" : "1 = 1");

    $orderPosts = isset($colsPosts['fijada']) ? "p.fijada DESC, p.fecha DESC, p.id DESC" : "p.fecha DESC, p.id DESC";

    $stmtPosts = $pdo->prepare("
        SELECT p.id, p.usuario_id, p.titulo, p.contenido, p.fecha, {$selEtqPost},
               {$selFijada},
               {$selComBloq},
               {$selEstadoMod},
               u.usuario AS autor_nombre,
               COALESCE((SELECT SUM(v.tipo) FROM votos v WHERE v.publicacion_id = p.id), 0) AS total_votos,
               (SELECT COUNT(*) FROM comentarios cm WHERE cm.publicacion_id = p.id) AS total_comentarios,
               {$selReportes}
        FROM publicaciones p
        INNER JOIN usuarios u ON p.usuario_id = u.id
        WHERE p.comunidad_id = :cid AND {$filtroEstado}
        ORDER BY {$orderPosts}
    ");
    $stmtPosts->execute(['cid' => $cid]);
    $publicaciones = $stmtPosts->fetchAll();

    if (!empty($publicaciones)) {
        $postIds = array_map(fn($p) => (int)$p['id'], $publicaciones);
        $ph = implode(',', array_fill(0, count($postIds), '?'));
        try {
            $stmtMed = $pdo->prepare("
                SELECT publicacion_id, ruta, tipo
                FROM publicacion_media
                WHERE publicacion_id IN ($ph)
                ORDER BY orden ASC, id ASC
            ");
            $stmtMed->execute($postIds);
            foreach ($stmtMed->fetchAll() as $m) {
                $mediaPorPost[(int)$m['publicacion_id']][] = $m;
            }
        } catch (Throwable $e) {}
    }
}

$totalReportadas = 0;
foreach ($publicaciones as $p) {
    if ((int)$p['total_reportes'] > 0) $totalReportadas++;
}

$siglasForo = frSiglas((string)($foro['icono'] ?: $foro['nombre']));
$colorForo = $foro['icono_color'] ?: '#8B5CF6';
$iconoImg = trim((string)($foro['icono_img'] ?? ''));
$portadaImg = trim((string)($foro['portada_img'] ?? ''));
$enLineaEstimado = max(1, min(count($miembros), (int)ceil(count($miembros) * 0.08)));

$labelPrivacidad = match ($privacidad) {
    'restringido' => 'Restringido',
    'privado'     => 'Privado',
    default       => 'Público',
};
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($foro['nombre']) ?> - ForoXogo</title>
    <link rel="stylesheet" href="css/style.css?v=<?= $vStyle ?>">
    <link rel="stylesheet" href="css/foro.css?v=<?= $vForo ?>">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main class="fr-main">
        <a href="foros.php" class="fr-volver">&larr; Todos los foros</a>

        <?php if ($msgAviso !== ''): ?>
            <div style="padding:10px 14px;border-radius:10px;background:rgba(16,185,129,0.14);border:1px solid rgba(16,185,129,0.42);color:#6EE7B7;font-size:0.85rem;font-weight:700;margin-bottom:14px;">
                <?= htmlspecialchars($msgAviso) ?>
            </div>
        <?php endif; ?>

        <?php if ($usuarioSuspendido): ?>
            <div style="padding:10px 14px;border-radius:10px;background:rgba(239,68,68,0.16);border:1px solid rgba(239,68,68,0.45);color:#FCA5A5;font-size:0.85rem;font-weight:700;margin-bottom:14px;">
                Tu cuenta est&aacute; suspendida: no puedes unirte, publicar, comentar ni realizar acciones en el sitio.
            </div>
        <?php endif; ?>

        <section class="fr-hero-card">
            <div
                class="fr-hero-banner"
                style="<?= $portadaImg !== '' ? "background-image:url('" . htmlspecialchars($portadaImg, ENT_QUOTES) . "');background-size:cover;background-position:center;" : "background:linear-gradient(135deg, " . htmlspecialchars($colorForo) . " 0%, #0A373E 100%);" ?>"
            ></div>

            <div class="fr-hero-body">
                <div class="fr-hero-top">
                    <div class="fr-hero-identidad">
                        <div class="fr-hero-avatar" style="background: <?= htmlspecialchars($colorForo) ?>; overflow:hidden;">
                            <?php if ($iconoImg !== ''): ?>
                                <img
                                    src="<?= htmlspecialchars($iconoImg) ?>"
                                    alt="<?= htmlspecialchars($foro['nombre']) ?>"
                                    style="width:100%;height:100%;object-fit:cover;display:block;"
                                    onerror="this.style.display='none'; this.nextElementSibling.style.display='';"
                                >
                                <span style="display:none;"><?= htmlspecialchars($siglasForo) ?></span>
                            <?php else: ?>
                                <?= htmlspecialchars($siglasForo) ?>
                            <?php endif; ?>
                        </div>

                        <div class="fr-hero-info">
                            <div class="fr-hero-titulo-fila">
                                <h1 class="fr-hero-titulo"><?= htmlspecialchars($foro['nombre']) ?></h1>
                                <span class="fr-badge-foro">Foro</span>
                                <?php if ($privacidad !== 'publico'): ?>
                                    <span class="fr-badge-foro"><?= htmlspecialchars($labelPrivacidad) ?></span>
                                <?php endif; ?>
                            </div>

                            <?php if (!empty($foro['juego_titulo'])): ?>
                                <div class="fr-badge-juego-row">
                                    <a href="juego.php?id=<?= (int)$foro['juego_id'] ?>" class="fr-badge-juego">
                                        <?= htmlspecialchars($foro['juego_titulo']) ?>
                                    </a>
                                </div>
                            <?php endif; ?>

                            <p class="fr-hero-desc">
                                f/<?= htmlspecialchars($slugForo) ?> &middot; creado por <?= htmlspecialchars($creadorNombre) ?>.
                                <?= htmlspecialchars($foro['descripcion'] ?: 'Espacio de la comunidad para compartir guías, builds y debates.') ?>
                            </p>
                        </div>
                    </div>

                    <div class="fr-hero-acciones">
                        <?php if ($uidActual <= 0): ?>
                            <a href="login.php" class="fr-btn-unirse" style="display:inline-flex;align-items:center;text-decoration:none;">
                                <?= $privacidad === 'privado' ? 'Solicitar unirse' : 'Unirse' ?>
                            </a>
                        <?php elseif ($usuarioSuspendido || $estaExpulsado): ?>
                            <span class="fr-badge-foro" style="padding:8px 12px;">Acceso restringido</span>
                        <?php elseif ($esMiembro): ?>
                            <?php if ($miRol === 'creador'): ?>
                                <button type="button" class="fr-btn-unirse unido" disabled>Unido</button>
                            <?php else: ?>
                                <form method="POST" class="js-confirm-form" data-confirm-msg="¿Quieres dejar el foro <?= htmlspecialchars($foro['nombre']) ?>?" style="margin:0;">
                                    <input type="hidden" name="accion" value="dejar_foro">
                                    <button type="submit" class="fr-btn-unirse unido">Dejar foro</button>
                                </form>
                            <?php endif; ?>
                        <?php elseif ($privacidad === 'privado'): ?>
                            <form method="POST" style="margin:0;">
                                <input type="hidden" name="accion" value="toggle_solicitud">
                                <button
                                    type="submit"
                                    id="btnToggleSolicitud"
                                    class="fr-btn-unirse <?= $estadoSolicitud === 'pendiente' ? 'solicitada' : '' ?>"
                                    data-solicitada="<?= $estadoSolicitud === 'pendiente' ? '1' : '0' ?>"
                                >
                                    <?= $estadoSolicitud === 'pendiente' ? 'Solicitud enviada' : 'Solicitar unirse' ?>
                                </button>
                            </form>
                        <?php else: ?>
                            <form method="POST" style="margin:0;">
                                <input type="hidden" name="accion" value="toggle_unirse">
                                <button type="submit" class="fr-btn-unirse">Unirse</button>
                            </form>
                        <?php endif; ?>

                        <?php if ($puedePublicar): ?>
                            <a href="crear-publicacion.php?comunidad_id=<?= $cid ?>" class="fr-btn-publicar">
                                + Publicar en el foro
                            </a>
                        <?php endif; ?>

                        <?php if ($esModerador): ?>
                            <button type="button" id="btnToggleModerar" class="fr-btn-moderar activo">Moderar</button>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="fr-hero-stats">
                    <span><strong><?= number_format(count($miembros), 0, ',', '.') ?></strong> miembros</span>
                    <span><strong><?= $enLineaEstimado ?></strong> en línea</span>
                    <span><strong><?= count($publicaciones) ?></strong> publicaciones</span>
                </div>
            </div>
        </section>

        <?php if (!$puedeVerContenido): ?>
            <section class="fr-panel">
                <div class="fr-vacio">
                    <?php if ($estadoSolicitud === 'pendiente'): ?>
                        Esta comunidad es privada. Tu solicitud está pendiente de aprobación por parte del equipo de moderación.
                    <?php elseif ($estadoSolicitud === 'rechazada'): ?>
                        Esta comunidad es privada. Tu solicitud anterior fue rechazada; puedes volver a solicitar acceso si lo deseas.
                    <?php else: ?>
                        Esta comunidad es privada. Solicita unirte para que el equipo de moderación revise tu acceso.
                    <?php endif; ?>
                </div>
            </section>
        <?php else: ?>
            <div class="fr-layout">
                <section class="fr-panel">
                    <nav class="fr-tabs-nav" role="tablist">
                        <button type="button" class="fr-tab-btn active" data-tab="publicaciones">Publicaciones</button>
                        <button type="button" class="fr-tab-btn" data-tab="miembros">Miembros</button>
                        <button type="button" class="fr-tab-btn" data-tab="acerca">Acerca de</button>
                    </nav>

                    <div class="fr-tab-panel" id="tab-publicaciones">
                        <div class="fr-pills-grupo" id="filtrosForoPosts">
                            <button type="button" class="fr-pill active" data-filtro="recientes">Recientes</button>
                            <button type="button" class="fr-pill" data-filtro="populares">Populares</button>
                            <button type="button" class="fr-pill" data-filtro="fijadas">Fijadas</button>
                            <?php if ($esModerador): ?>
                                <button type="button" class="fr-pill" data-filtro="reportadas">
                                    Reportadas <span class="fr-pill-badge-rojo"><?= $totalReportadas ?></span>
                                </button>
                            <?php endif; ?>
                            <?php foreach ($etiquetasForo as $etq): ?>
                                <button type="button" class="fr-pill" data-filtro="etq:<?= htmlspecialchars(mb_strtolower((string)$etq, 'UTF-8')) ?>">
                                    <?= htmlspecialchars((string)$etq) ?>
                                </button>
                            <?php endforeach; ?>
                        </div>

                        <?php if (empty($publicaciones)): ?>
                            <div class="fr-vacio">Aún no hay publicaciones en este foro. ¡Sé el primero en publicar!</div>
                        <?php else: ?>
                            <div id="listaPostsForo">
                                <?php foreach ($publicaciones as $p): ?>
                                    <?php
                                    $pid = (int)$p['id'];
                                    $uidAutor = (int)$p['usuario_id'];
                                    $autorEnForo = isset($rolesPorUsuario[$uidAutor]);
                                    $rolAutor = $rolesPorUsuario[$uidAutor] ?? '';
                                    $esFijada = ((int)$p['fijada'] === 1);
                                    $comBloq = ((int)$p['comentarios_bloqueados'] === 1);
                                    $numRep = (int)$p['total_reportes'];
                                    $etqPost = trim((string)($p['etiqueta_foro'] ?? ''));
                                    $tsFecha = strtotime((string)$p['fecha']) ?: 0;
                                    $extracto = preg_replace('/\s+/', ' ', trim(strip_tags((string)$p['contenido'])));

                                    $medios = $mediaPorPost[$pid] ?? [];
                                    $primerFoto = null;
                                    $tieneVideo = false;
                                    foreach ($medios as $m) {
                                        $tM = strtolower((string)($m['tipo'] ?? ''));
                                        $rM = (string)($m['ruta'] ?? '');
                                        if (str_contains($tM, 'video') || preg_match('/\.(mp4|webm)$/i', $rM)) {
                                            $tieneVideo = true;
                                        } elseif ($primerFoto === null && $rM !== '') {
                                            $primerFoto = $rM;
                                        }
                                    }
                                    ?>
                                    <article
                                        class="fr-post-row"
                                        data-fecha="<?= $tsFecha ?>"
                                        data-votos="<?= (int)$p['total_votos'] ?>"
                                        data-fijada="<?= $esFijada ? '1' : '0' ?>"
                                        data-reportes="<?= $numRep ?>"
                                        data-etiqueta="<?= htmlspecialchars(mb_strtolower($etqPost, 'UTF-8')) ?>"
                                    >
                                        <div class="fr-post-votos">
                                            <span class="fr-post-votos-num"><?= (int)$p['total_votos'] ?></span>
                                            <span class="fr-post-votos-lbl">votos</span>
                                        </div>

                                        <div class="fr-post-centro">
                                            <div class="fr-post-meta">
                                                <?php if ($esFijada): ?>
                                                    <span class="fr-chip-fijada">Fijada</span>
                                                <?php endif; ?>
                                                <?php if ($etqPost !== ''): ?>
                                                    <span class="fr-chip-etiqueta"><?= htmlspecialchars($etqPost) ?></span>
                                                <?php endif; ?>
                                                <?php if ($esModerador && $numRep > 0): ?>
                                                    <span class="fr-chip-reportada">Reportada &middot; <?= $numRep ?></span>
                                                <?php endif; ?>

                                                <span>
                                                    <a href="<?= htmlspecialchars(urlPerfilUsuario($uidAutor, $uidActual)) ?>" class="fx-autor-link">
                                                        <?= htmlspecialchars($p['autor_nombre']) ?>
                                                    </a>
                                                    <?php if (in_array($rolAutor, ['creador', 'moderador'], true)): ?>
                                                        &middot; <?= $rolAutor === 'creador' ? 'Creador' : 'Moderador' ?>
                                                    <?php endif; ?>
                                                    <?php if (!$autorEnForo): ?>
                                                        &middot; <span style="color:#94A3B8;">Fuera del foro</span>
                                                    <?php endif; ?>
                                                    &middot; <?= htmlspecialchars(frTiempoRelativo($p['fecha'])) ?>
                                                </span>
                                            </div>

                                            <a href="publicacion.php?id=<?= $pid ?>" class="fr-post-titulo-link">
                                                <h2 class="fr-post-titulo"><?= htmlspecialchars($p['titulo']) ?></h2>
                                            </a>
                                            <p class="fr-post-extracto"><?= htmlspecialchars($extracto) ?></p>

                                            <div class="fr-post-pie">
                                                <?= (int)$p['total_comentarios'] ?> comentarios
                                                <?= $comBloq ? '&middot; Comentarios bloqueados' : '' ?>
                                            </div>

                                            <?php if ($esModerador): ?>
                                                <div class="fr-mod-box js-mod-tools">
                                                    <span class="fr-mod-label">Herramientas de moderación</span>

                                                    <?php if ($numRep > 0 || ($p['estado_moderacion'] ?? '') === 'pendiente'): ?>
                                                        <form method="POST" class="fr-mod-form">
                                                            <input type="hidden" name="accion" value="aprobar_post">
                                                            <input type="hidden" name="publicacion_id" value="<?= $pid ?>">
                                                            <button type="submit" class="fr-mod-btn aprobar">Aprobar</button>
                                                        </form>
                                                    <?php endif; ?>

                                                    <?php if (isset($colsPosts['fijada'])): ?>
                                                        <form method="POST" class="fr-mod-form">
                                                            <input type="hidden" name="accion" value="toggle_fijar">
                                                            <input type="hidden" name="publicacion_id" value="<?= $pid ?>">
                                                            <button type="submit" class="fr-mod-btn"><?= $esFijada ? 'Quitar fijado' : 'Fijar' ?></button>
                                                        </form>
                                                    <?php endif; ?>

                                                    <?php if (isset($colsPosts['comentarios_bloqueados'])): ?>
                                                        <form method="POST" class="fr-mod-form">
                                                            <input type="hidden" name="accion" value="toggle_comentarios">
                                                            <input type="hidden" name="publicacion_id" value="<?= $pid ?>">
                                                            <button type="submit" class="fr-mod-btn"><?= $comBloq ? 'Abrir comentarios' : 'Bloquear comentarios' ?></button>
                                                        </form>
                                                    <?php endif; ?>

                                                    <?php if (isset($colsPosts['estado_moderacion'])): ?>
                                                        <form method="POST" class="fr-mod-form js-confirm-form" data-confirm-msg="¿Eliminar esta publicación del foro?">
                                                            <input type="hidden" name="accion" value="eliminar_post">
                                                            <input type="hidden" name="publicacion_id" value="<?= $pid ?>">
                                                            <button type="submit" class="fr-mod-btn peligro">Eliminar</button>
                                                        </form>
                                                    <?php endif; ?>

                                                    <?php if ($autorEnForo && $uidAutor !== $uidActual && $rolAutor !== 'creador' && isset($colsMem['expulsado'])): ?>
                                                        <form method="POST" class="fr-mod-form js-confirm-form" data-confirm-msg="¿Expulsar a <?= htmlspecialchars($p['autor_nombre']) ?> de este foro?">
                                                            <input type="hidden" name="accion" value="expulsar_autor">
                                                            <input type="hidden" name="publicacion_id" value="<?= $pid ?>">
                                                            <input type="hidden" name="usuario_id" value="<?= $uidAutor ?>">
                                                            <button type="submit" class="fr-mod-btn peligro">Expulsar autor</button>
                                                        </form>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>

                                        <?php if ($tieneVideo || $primerFoto): ?>
                                            <a href="publicacion.php?id=<?= $pid ?>" class="fr-post-media">
                                                <?php if ($tieneVideo): ?>
                                                    <span class="fr-media-play">&#9654;</span>
                                                <?php else: ?>
                                                    <img src="<?= htmlspecialchars($primerFoto) ?>" alt="Miniatura" loading="lazy">
                                                <?php endif; ?>
                                            </a>
                                        <?php endif; ?>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                            <div id="vacioFiltroForo" class="fr-vacio" style="display:none;">No hay publicaciones en este filtro.</div>
                        <?php endif; ?>
                    </div>

                    <div class="fr-tab-panel" id="tab-miembros" hidden>
                        <?php if (empty($miembros)): ?>
                            <div class="fr-vacio">Todavía no hay miembros en este foro.</div>
                        <?php else: ?>
                            <?php foreach ($miembros as $m): ?>
                                <?php
                                $rolM = strtolower((string)$m['rol']);
                                $iniM = frSiglas((string)$m['usuario']);
                                ?>
                                <div class="fr-mod-user">
                                    <a href="<?= htmlspecialchars(urlPerfilUsuario((int)$m['id'], $uidActual)) ?>" class="fr-user-link">
                                        <span class="fr-user-avatar">
                                            <?php if (!empty($m['avatar'])): ?>
                                                <img src="<?= htmlspecialchars($m['avatar']) ?>" alt="<?= htmlspecialchars($m['usuario']) ?>" onerror="this.style.display='none'; this.nextElementSibling.style.display='';">
                                                <span style="display:none;"><?= htmlspecialchars($iniM) ?></span>
                                            <?php else: ?>
                                                <?= htmlspecialchars($iniM) ?>
                                            <?php endif; ?>
                                        </span>
                                        <span><?= htmlspecialchars($m['usuario']) ?></span>
                                    </a>
                                    <span class="fr-rol-pill <?= htmlspecialchars($rolM) ?>"><?= ucfirst($rolM) ?></span>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <div class="fr-tab-panel" id="tab-acerca" hidden>
                        <p class="fr-side-texto"><?= nl2br(htmlspecialchars($foro['descripcion'] ?: 'Sin descripción disponible.')) ?></p>
                        <div class="fr-side-fecha" style="margin-bottom:10px;">
                            Creado el <?= htmlspecialchars(frFechaLarga($foro['creado_en'] ?? null)) ?> por <?= htmlspecialchars($creadorNombre) ?>
                        </div>
                        <div class="fr-side-fecha">
                            Privacidad: <?= htmlspecialchars($labelPrivacidad) ?> &middot;
                            Multimedia: <?= $permitirMedia ? 'Permitida' : 'Solo texto' ?>
                            <?= $revisarPrimeros ? ' · Revisión activa para nuevos miembros' : '' ?>
                        </div>
                    </div>
                </section>

                <aside class="fr-sidebar">
                    <div class="fr-side-card">
                        <h2 class="fr-side-titulo">Acerca de la comunidad</h2>
                        <p class="fr-side-texto"><?= htmlspecialchars($foro['descripcion'] ?: 'Un espacio para compartir guías, builds y trucos con la comunidad.') ?></p>
                        <div class="fr-side-fecha">Creado el <?= htmlspecialchars(frFechaLarga($foro['creado_en'] ?? null)) ?></div>
                    </div>

                    <div class="fr-side-card">
                        <h2 class="fr-side-titulo">Normas</h2>
                        <?php if (empty($normas)): ?>
                            <div class="fr-side-fecha">Esta comunidad aún no ha definido normas.</div>
                        <?php else: ?>
                            <ol class="fr-normas-lista">
                                <?php foreach ($normas as $i => $nTexto): ?>
                                    <li class="fr-norma-item">
                                        <span class="fr-norma-num"><?= $i + 1 ?></span>
                                        <span><?= htmlspecialchars($nTexto) ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ol>
                        <?php endif; ?>
                    </div>

                    <div class="fr-side-card">
                        <h2 class="fr-side-titulo">Moderadores</h2>
                        <?php foreach ($moderadores as $mod): ?>
                            <?php
                            $rolMod = strtolower((string)$mod['rol']);
                            $iniMod = frSiglas((string)$mod['usuario']);
                            $bgMod = $rolMod === 'creador' ? '#8B5CF6' : '#0E7490';
                            ?>
                            <div class="fr-mod-user">
                                <a href="<?= htmlspecialchars(urlPerfilUsuario((int)$mod['id'], $uidActual)) ?>" class="fr-user-link">
                                    <span class="fr-user-avatar" style="background: <?= $bgMod ?>;">
                                        <?php if (!empty($mod['avatar'])): ?>
                                            <img src="<?= htmlspecialchars($mod['avatar']) ?>" alt="<?= htmlspecialchars($mod['usuario']) ?>" onerror="this.style.display='none'; this.nextElementSibling.style.display='';">
                                            <span style="display:none;"><?= htmlspecialchars($iniMod) ?></span>
                                        <?php else: ?>
                                            <?= htmlspecialchars($iniMod) ?>
                                        <?php endif; ?>
                                    </span>
                                    <span><?= htmlspecialchars($mod['usuario']) ?></span>
                                </a>
                                <span class="fr-rol-pill <?= htmlspecialchars($rolMod) ?>"><?= $rolMod === 'creador' ? 'Creador' : 'Moderador' ?></span>
                            </div>
                        <?php endforeach; ?>

                        <?php if ($esModerador): ?>
                            <a href="moderacion.php?f=<?= urlencode($slugForo) ?>" class="fr-btn-panel-mod" style="text-decoration:none;box-sizing:border-box;">
                                Panel de moderación
                            </a>
                        <?php endif; ?>
                    </div>
                </aside>
            </div>
        <?php endif; ?>
    </main>

    <div id="frConfirmModal" class="fr-modal-overlay" hidden role="dialog" aria-modal="true" aria-labelledby="frConfirmTitulo">
        <div class="fr-modal-box">
            <h3 id="frConfirmTitulo" class="fr-modal-titulo">Confirmar acción</h3>
            <p id="frConfirmTexto" class="fr-modal-texto"></p>
            <div class="fr-modal-acciones">
                <button type="button" id="frConfirmCancelar" class="fr-mod-btn">Cancelar</button>
                <button type="button" id="frConfirmAceptar" class="fr-mod-btn peligro">Confirmar</button>
            </div>
        </div>
    </div>

    <?php include 'includes/footer.php'; ?>

    <script src="js/foro.js"></script>
</body>
</html>