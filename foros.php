<?php
session_start();
require_once 'api/config/db.php';
require_once 'includes/permisos_moderacion.php';

$uidActual = isset($_SESSION['usuario_activo']['id']) ? (int)$_SESSION['usuario_activo']['id'] : 0;
$estadoUsuario = fxObtenerEstadoUsuario($pdo, $uidActual);
$usuarioSuspendido = $estadoUsuario['esta_suspendido'];

function fxSiglasForo(string $texto): string {
    $palabras = preg_split('/\s+/u', trim($texto)) ?: [];
    if (count($palabras) >= 2) {
        return mb_strtoupper(mb_substr($palabras[0], 0, 1, 'UTF-8') . mb_substr($palabras[1], 0, 1, 'UTF-8'), 'UTF-8');
    }
    return mb_strtoupper(mb_substr($texto ?: 'FX', 0, 2, 'UTF-8'), 'UTF-8');
}

$colsCom = [];
try {
    foreach ($pdo->query("SHOW COLUMNS FROM comunidades")->fetchAll() as $col) {
        $colsCom[$col['Field']] = true;
    }
} catch (Throwable $e) {
    $colsCom = [];
}

$selJuegoId = isset($colsCom['juego_id']) ? 'c.juego_id' : 'NULL AS juego_id';
$joinJuego = isset($colsCom['juego_id']) ? 'LEFT JOIN juegos j ON c.juego_id = j.id' : '';
$selJuegoTitulo = isset($colsCom['juego_id']) ? 'j.titulo AS juego_titulo' : 'NULL AS juego_titulo';
$selCreadoEn = isset($colsCom['creado_en']) ? 'c.creado_en' : (isset($colsCom['fecha_creacion']) ? 'c.fecha_creacion AS creado_en' : 'NULL AS creado_en');

if (isset($colsCom['privacidad'])) {
    $selPrivacidad = "COALESCE(c.privacidad, 'publico')";
} elseif (isset($colsCom['privada'])) {
    $selPrivacidad = "IF(COALESCE(c.privada, 0) = 1, 'privado', 'publico')";
} else {
    $selPrivacidad = "'publico'";
}

// Procesar acción POST Unirse / Dejar
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $uidActual > 0 && ($_POST['accion'] ?? '') === 'toggle_unirse_foro') {
    if ($usuarioSuspendido) {
        header('Location: foros.php');
        exit;
    }

    $cidObj = (int)($_POST['comunidad_id'] ?? 0);
    if ($cidObj > 0 && !fxForoIdEstaSuspendido($pdo, $cidObj)) {
        $stmtForo = $pdo->prepare("SELECT * FROM comunidades WHERE id = :cid LIMIT 1");
        $stmtForo->execute(['cid' => $cidObj]);
        $rowF = $stmtForo->fetch();

        $privForo = 'publico';
        if ($rowF) {
            if (!empty($rowF['privacidad'])) {
                $privForo = strtolower((string)$rowF['privacidad']);
            } elseif (!empty($rowF['privada']) && (int)$rowF['privada'] === 1) {
                $privForo = 'privado';
            }
        }

        if ($rowF && $privForo !== 'privado') {
            $stmtMem = $pdo->prepare("SELECT rol, expulsado FROM comunidad_miembros WHERE comunidad_id = :cid AND usuario_id = :uid LIMIT 1");
            $stmtMem->execute(['cid' => $cidObj, 'uid' => $uidActual]);
            $rowMem = $stmtMem->fetch();

            if ($rowMem) {
                if ((int)$rowMem['expulsado'] === 0 && strtolower((string)$rowMem['rol']) !== 'creador') {
                    $pdo->prepare("DELETE FROM comunidad_miembros WHERE comunidad_id = :cid AND usuario_id = :uid")
                        ->execute(['cid' => $cidObj, 'uid' => $uidActual]);
                }
            } else {
                $pdo->prepare("INSERT INTO comunidad_miembros (comunidad_id, usuario_id, rol, expulsado) VALUES (:cid, :uid, 'miembro', 0)")
                    ->execute(['cid' => $cidObj, 'uid' => $uidActual]);
            }
        }
    }
    header('Location: foros.php');
    exit;
}

// Consultar solo comunidades NO suspendidas
$whereVisible = fxCondicionForoVisible($pdo, 'c');
$comunidades = [];
try {
    $stmtCom = $pdo->query("
        SELECT c.*,
               {$selJuegoId},
               {$selJuegoTitulo},
               {$selCreadoEn},
               {$selPrivacidad} AS priv_real,
               (SELECT COUNT(*) FROM comunidad_miembros cm WHERE cm.comunidad_id = c.id AND cm.expulsado = 0) AS total_miembros,
               (SELECT COUNT(*) FROM publicaciones p WHERE p.comunidad_id = c.id AND COALESCE(p.estado_moderacion, 'aprobada') = 'aprobada') AS total_posts
        FROM comunidades c
        {$joinJuego}
        WHERE {$whereVisible}
        ORDER BY total_miembros DESC, c.id ASC
    ");
    $comunidades = $stmtCom->fetchAll();
} catch (Throwable $e) {
    $comunidades = [];
}

$misComunidades = [];
$misSolicitudesPendientes = [];
if ($uidActual > 0) {
    try {
        $stmtMis = $pdo->prepare("SELECT comunidad_id FROM comunidad_miembros WHERE usuario_id = :uid AND expulsado = 0");
        $stmtMis->execute(['uid' => $uidActual]);
        foreach ($stmtMis->fetchAll(PDO::FETCH_COLUMN) as $cidM) {
            $misComunidades[(int)$cidM] = true;
        }
    } catch (Throwable $e) {}

    try {
        $stmtSol = $pdo->prepare("SELECT comunidad_id FROM comunidad_solicitudes WHERE usuario_id = :uid AND estado = 'pendiente'");
        $stmtSol->execute(['uid' => $uidActual]);
        foreach ($stmtSol->fetchAll(PDO::FETCH_COLUMN) as $cidS) {
            $misSolicitudesPendientes[(int)$cidS] = true;
        }
    } catch (Throwable $e) {}
}

$coloresFallback = ['#8B5CF6', '#C8103E', '#0A7A8F', '#475569', '#B85400', '#167938'];

$vStyle = @filemtime('css/style.css') ?: 1;
$vForos = @filemtime('css/foros.css') ?: 1;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Explora los foros - ForoXogo</title>
    <link rel="stylesheet" href="css/style.css?v=<?= $vStyle ?>">
    <link rel="stylesheet" href="css/foros.css?v=<?= $vForos ?>">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main class="fxs-main">
        <?php if ($usuarioSuspendido): ?>
            <div style="padding:12px 16px;border-radius:10px;background:rgba(239,68,68,0.14);border:1px solid rgba(239,68,68,0.45);color:#FCA5A5;font-size:0.86rem;font-weight:600;margin-bottom:16px;">
                Tu cuenta est&aacute; suspendida: no puedes unirte a comunidades ni crear contenido.
            </div>
        <?php endif; ?>

        <section class="fxs-cab-card">
            <div>
                <h1 class="fxs-titulo">Explora los foros</h1>
                <p class="fxs-subtitulo">&Uacute;nete a una comunidad o crea la tuya y mod&eacute;rala a tu manera.</p>
            </div>
            <?php if (!$usuarioSuspendido): ?>
                <a href="<?= $uidActual > 0 ? 'crear-comunidad.php' : 'login.php' ?>" class="fxs-btn-crear">
                    + Crear comunidad
                </a>
            <?php endif; ?>
        </section>

        <div class="fxs-controles-fila">
            <input
                type="search"
                id="fxsBuscarInput"
                class="fxs-input-buscar"
                placeholder="Buscar foros..."
                autocomplete="off"
            >
            <select id="fxsOrdenSelect" class="fxs-select-orden" aria-label="Ordenar foros">
                <option value="populares">M&aacute;s populares</option>
                <option value="recientes">M&aacute;s recientes</option>
                <option value="alfabetico">A - Z</option>
            </select>
        </div>

        <div class="fxs-filtros-fila" id="fxsFiltrosGrupo">
            <button type="button" class="fxs-filtro-btn active" data-filtro="todos">Todos</button>
            <?php if ($uidActual > 0): ?>
                <button type="button" class="fxs-filtro-btn" data-filtro="mios">Mis comunidades</button>
            <?php endif; ?>
            <button type="button" class="fxs-filtro-btn" data-filtro="general">General</button>
        </div>

        <div class="fxs-grid" id="fxsGridForos">
            <?php if (empty($comunidades)): ?>
                <div class="fxs-vacio">Todav&iacute;a no hay foros disponibles.</div>
            <?php else: ?>
                <?php foreach ($comunidades as $idx => $c): ?>
                    <?php
                    $cid = (int)$c['id'];
                    $nombre = (string)$c['nombre'];
                    $slug = (string)$c['slug'];
                    $desc = (string)($c['descripcion'] ?? 'Espacio de la comunidad para debatir, compartir y ayudar.');
                    $juegoId = !empty($c['juego_id']) ? (int)$c['juego_id'] : 0;
                    $juegoTit = trim((string)($c['juego_titulo'] ?? ''));
                    $esGeneral = ($juegoId <= 0 || $juegoTit === '');

                    $priv = strtolower((string)($c['priv_real'] ?? 'publico'));
                    $esPrivado = ($priv === 'privado');
                    $esMiembro = isset($misComunidades[$cid]);
                    $solPendiente = isset($misSolicitudesPendientes[$cid]);

                    $siglas = fxSiglasForo((string)($c['icono'] ?: $nombre));
                    $colorBanner = $c['icono_color'] ?: $coloresFallback[$idx % count($coloresFallback)];
                    $portadaImg = trim((string)($c['portada_img'] ?? ''));
                    $iconoImg = trim((string)($c['icono_img'] ?? ''));

                    $miembrosNum = (int)($c['total_miembros'] ?? 0);
                    $hoyNum = max(1, (int)($c['total_posts'] ?? 0));
                    $tsCreacion = !empty($c['creado_en']) ? (strtotime((string)$c['creado_en']) ?: $cid) : $cid;
                    ?>
                    <article
                        class="fxs-card"
                        data-nombre="<?= htmlspecialchars(mb_strtolower($nombre . ' ' . $slug . ' ' . $desc, 'UTF-8')) ?>"
                        data-general="<?= $esGeneral ? '1' : '0' ?>"
                        data-miembro="<?= $esMiembro ? '1' : '0' ?>"
                        data-miembros="<?= $miembrosNum ?>"
                        data-fecha="<?= $tsCreacion ?>"
                    >
                        <a
                            href="foro.php?f=<?= urlencode($slug) ?>"
                            class="fxs-card-banner"
                            style="<?= $portadaImg !== '' ? "background-image:url('" . htmlspecialchars($portadaImg, ENT_QUOTES) . "');" : "background:" . htmlspecialchars($colorBanner) . ";" ?>"
                        >
                            <?php if ($iconoImg !== ''): ?>
                                <img src="<?= htmlspecialchars($iconoImg) ?>" alt="<?= htmlspecialchars($nombre) ?>" class="fxs-card-icono-img">
                            <?php elseif ($portadaImg === ''): ?>
                                <span class="fxs-card-siglas"><?= htmlspecialchars($siglas) ?></span>
                            <?php endif; ?>
                        </a>

                        <div class="fxs-card-body">
                            <h2 class="fxs-card-titulo">
                                <a href="foro.php?f=<?= urlencode($slug) ?>"><?= htmlspecialchars($nombre) ?></a>
                            </h2>
                            <div class="fxs-card-slug">f/<?= htmlspecialchars($slug) ?></div>

                            <?php if ($esGeneral || $esPrivado): ?>
                                <div class="fxs-card-badges">
                                    <?php if ($esGeneral): ?>
                                        <span class="fxs-badge-juego">General</span>
                                    <?php endif; ?>
                                    <?php if ($esPrivado): ?>
                                        <span class="fxs-badge-priv">Privado</span>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>

                            <p class="fxs-card-desc"><?= htmlspecialchars($desc) ?></p>

                            <div class="fxs-card-pie">
                                <span class="fxs-card-stats">
                                    <strong><?= number_format($miembrosNum, 0, ',', '.') ?></strong> miembros &middot;
                                    <strong><?= $hoyNum ?></strong> hoy
                                </span>

                                <?php if ($uidActual <= 0): ?>
                                    <a href="login.php" class="fxs-btn-unirse">
                                        <?= $esPrivado ? 'Solicitar' : 'Unirse' ?>
                                    </a>
                                <?php elseif ($usuarioSuspendido): ?>
                                    <span class="fxs-badge-priv">Suspendido</span>
                                <?php elseif ($esMiembro): ?>
                                    <form method="POST" style="margin:0;">
                                        <input type="hidden" name="accion" value="toggle_unirse_foro">
                                        <input type="hidden" name="comunidad_id" value="<?= $cid ?>">
                                        <button type="submit" class="fxs-btn-unirse unido">Unido</button>
                                    </form>
                                <?php elseif ($esPrivado): ?>
                                    <a href="foro.php?f=<?= urlencode($slug) ?>" class="fxs-btn-unirse <?= $solPendiente ? 'solicitada' : '' ?>">
                                        <?= $solPendiente ? 'Solicitada' : 'Solicitar' ?>
                                    </a>
                                <?php else: ?>
                                    <form method="POST" style="margin:0;">
                                        <input type="hidden" name="accion" value="toggle_unirse_foro">
                                        <input type="hidden" name="comunidad_id" value="<?= $cid ?>">
                                        <button type="submit" class="fxs-btn-unirse">Unirse</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div id="fxsVacioFiltrado" class="fxs-vacio" style="display:none;margin-top:16px;">
            No se encontraron foros con esos criterios.
        </div>

        <?php if (count($comunidades) > 6): ?>
            <div class="fxs-cargar-wrap" id="fxsCargarWrap">
                <button type="button" id="fxsBtnCargarMas" class="fxs-btn-cargar">Cargar m&aacute;s foros</button>
            </div>
        <?php endif; ?>
    </main>

    <?php include 'includes/footer.php'; ?>

    <script src="js/foros.js"></script>
</body>
</html>