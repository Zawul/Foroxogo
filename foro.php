<?php
session_start();
require_once 'api/config/db.php';

$slug = trim($_GET['f'] ?? '');
if ($slug === '') {
    header('Location: foros.php');
    exit;
}

$stmtCom = $pdo->prepare("
    SELECT c.*, u.usuario AS creador_nombre
    FROM comunidades c
    INNER JOIN usuarios u ON c.creador_id = u.id
    WHERE c.slug = :slug
    LIMIT 1
");
$stmtCom->execute(['slug' => $slug]);
$comunidad = $stmtCom->fetch();

if (!$comunidad) {
    header('Location: foros.php');
    exit;
}

$cid = (int)$comunidad['id'];
$uidActual = isset($_SESSION['usuario_activo']['id']) ? (int)$_SESSION['usuario_activo']['id'] : 0;

// Estado del usuario actual en la comunidad
$miMembresia = null;
if ($uidActual > 0) {
    $stmtMem = $pdo->prepare("SELECT rol, silenciado_hasta, expulsado FROM comunidad_miembros WHERE comunidad_id = :cid AND usuario_id = :uid LIMIT 1");
    $stmtMem->execute(['cid' => $cid, 'uid' => $uidActual]);
    $miMembresia = $stmtMem->fetch();
}

$esExpulsado = $miMembresia && (int)$miMembresia['expulsado'] === 1;
$esMiembro = $miMembresia && !$esExpulsado;
$esModerador = $esMiembro && in_array($miMembresia['rol'], ['creador', 'moderador'], true);

// Contadores de miembros y moderadores
$stmtTotalMiembros = $pdo->prepare("SELECT COUNT(*) FROM comunidad_miembros WHERE comunidad_id = :cid AND expulsado = 0");
$stmtTotalMiembros->execute(['cid' => $cid]);
$totalMiembros = (int)$stmtTotalMiembros->fetchColumn();

$enLinea = max(1, (int)round($totalMiembros * 0.03) + 1);

$stmtMods = $pdo->prepare("
    SELECT u.id, u.usuario, u.avatar, cm.rol
    FROM comunidad_miembros cm
    INNER JOIN usuarios u ON cm.usuario_id = u.id
    WHERE cm.comunidad_id = :cid AND cm.expulsado = 0 AND cm.rol IN ('creador', 'moderador')
    ORDER BY FIELD(cm.rol, 'creador', 'moderador'), u.usuario ASC
");
$stmtMods->execute(['cid' => $cid]);
$moderadores = $stmtMods->fetchAll();

// Normas
$stmtNormas = $pdo->prepare("SELECT orden_num, texto FROM comunidad_normas WHERE comunidad_id = :cid ORDER BY orden_num ASC, id ASC");
$stmtNormas->execute(['cid' => $cid]);
$normas = $stmtNormas->fetchAll();

// Reportes pendientes
$totalReportesPendientes = 0;
if ($esModerador) {
    $stmtRepCount = $pdo->prepare("SELECT COUNT(*) FROM reportes WHERE comunidad_id = :cid AND estado = 'pendiente'");
    $stmtRepCount->execute(['cid' => $cid]);
    $totalReportesPendientes = (int)$stmtRepCount->fetchColumn();
}

// Pestaña de orden/filtro
$tab = $_GET['tab'] ?? 'recientes';
if (!in_array($tab, ['recientes', 'populares', 'reportadas'], true) || ($tab === 'reportadas' && !$esModerador)) {
    $tab = 'recientes';
}

$orderSql = "p.fijada DESC, p.fecha DESC, p.id DESC";
$whereExtra = "";
if ($tab === 'populares') {
    $orderSql = "p.fijada DESC, total_votos DESC, p.fecha DESC";
} elseif ($tab === 'reportadas' && $esModerador) {
    $whereExtra = " AND reportes_pendientes > 0";
    $orderSql = "reportes_pendientes DESC, p.fecha DESC";
}

$stmtPosts = $pdo->prepare("
    SELECT p.id, p.usuario_id, p.titulo, p.contenido, p.fecha, p.fijada, p.comentarios_bloqueados,
           u.usuario AS autor_nombre,
           cm.rol AS autor_rol,
           COALESCE((SELECT SUM(v.tipo) FROM votos v WHERE v.publicacion_id = p.id), 0) AS total_votos,
           (SELECT COUNT(*) FROM comentarios c WHERE c.publicacion_id = p.id) AS total_comentarios,
           (SELECT COUNT(*) FROM reportes r WHERE r.publicacion_id = p.id AND r.estado = 'pendiente') AS reportes_pendientes
    FROM publicaciones p
    INNER JOIN usuarios u ON p.usuario_id = u.id
    LEFT JOIN comunidad_miembros cm ON cm.comunidad_id = p.comunidad_id AND cm.usuario_id = p.usuario_id
    WHERE p.comunidad_id = :cid AND p.estado_moderacion != 'eliminada'
    HAVING 1=1 $whereExtra
    ORDER BY $orderSql
");
$stmtPosts->execute(['cid' => $cid]);
$publicaciones = $stmtPosts->fetchAll();

$meses = [1=>'enero',2=>'febrero',3=>'marzo',4=>'abril',5=>'mayo',6=>'junio',7=>'julio',8=>'agosto',9=>'septiembre',10=>'octubre',11=>'noviembre',12=>'diciembre'];
$tsCreada = strtotime($comunidad['fecha_creacion']);
$fechaCreadaTexto = date('j', $tsCreada) . ' de ' . $meses[(int)date('n', $tsCreada)] . ' de ' . date('Y', $tsCreada);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>f/<?= htmlspecialchars($comunidad['slug']) ?> - <?= htmlspecialchars($comunidad['nombre']) ?> - ForoXogo</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/foro.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main class="foro-main">
        <div id="foroAviso" class="foro-alerta" style="display:none;"></div>

        <!-- Cabecera de comunidad -->
        <section class="foro-cabecera">
            <div class="foro-banner" style="background: linear-gradient(120deg, <?= htmlspecialchars($comunidad['banner_color']) ?>, #112433 65%, #1A1D2B);"></div>

            <div class="foro-cabecera-cuerpo">
                <div class="foro-cabecera-fila">
                    <div class="foro-identidad">
                        <div class="foro-icono-cuadrado"><?= htmlspecialchars($comunidad['icono']) ?></div>
                        <div class="foro-titulos">
                            <h1 class="foro-nombre"><?= htmlspecialchars($comunidad['nombre']) ?></h1>
                            <p class="foro-meta">
                                f/<?= htmlspecialchars($comunidad['slug']) ?>
                                &middot; <?= number_format($totalMiembros, 0, ',', '.') ?> miembros
                                &middot; <?= $enLinea ?> en línea
                                &middot; creado por <?= htmlspecialchars($comunidad['creador_nombre']) ?>
                            </p>
                        </div>
                    </div>

                    <div class="foro-acciones">
                        <?php if ($uidActual > 0 && !$esExpulsado): ?>
                            <button type="button" id="btnUnirseForo" data-cid="<?= $cid ?>" class="foro-btn-secundario <?= $esMiembro ? 'unido' : '' ?>">
                                <?= $esMiembro ? 'Unido' : 'Unirse' ?>
                            </button>
                            <a href="crear-publicacion.php?comunidad_id=<?= $cid ?>" class="foro-btn-primario">+ Publicar en el foro</a>
                            <?php if ($esModerador): ?>
                                <a href="moderacion.php?f=<?= urlencode($comunidad['slug']) ?>" class="foro-btn-secundario">Moderar</a>
                            <?php endif; ?>
                        <?php elseif ($esExpulsado): ?>
                            <span class="foro-tag-expulsado">Expulsado de esta comunidad</span>
                        <?php else: ?>
                            <a href="login.php" class="foro-btn-primario">Inicia sesión para participar</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </section>

        <!-- Contenido principal + Barra lateral -->
        <div class="foro-grid">
            <section class="foro-feed-card">
                <div class="foro-tabs">
                    <a href="foro.php?f=<?= urlencode($comunidad['slug']) ?>&tab=recientes" class="foro-tab <?= $tab === 'recientes' ? 'active' : '' ?>">Recientes</a>
                    <a href="foro.php?f=<?= urlencode($comunidad['slug']) ?>&tab=populares" class="foro-tab <?= $tab === 'populares' ? 'active' : '' ?>">Populares</a>
                    <?php if ($esModerador): ?>
                        <a href="foro.php?f=<?= urlencode($comunidad['slug']) ?>&tab=reportadas" class="foro-tab <?= $tab === 'reportadas' ? 'active' : '' ?>">
                            Reportadas
                            <?php if ($totalReportesPendientes > 0): ?>
                                <span class="foro-badge-rojo"><?= $totalReportesPendientes ?></span>
                            <?php endif; ?>
                        </a>
                    <?php endif; ?>
                </div>

                <?php if (empty($publicaciones)): ?>
                    <p class="foro-vacio">No hay publicaciones en esta pestaña todavía.</p>
                <?php else: ?>
                    <div class="foro-lista-posts">
                        <?php foreach ($publicaciones as $post): ?>
                            <article class="foro-post-item" data-post-id="<?= (int)$post['id'] ?>">
                                <div class="foro-post-votos">
                                    <span class="foro-votos-num"><?= (int)$post['total_votos'] ?></span>
                                    <span class="foro-votos-lbl">votos</span>
                                </div>

                                <div class="foro-post-cuerpo">
                                    <div class="foro-post-meta">
                                        <?php if ((int)$post['fijada'] === 1): ?>
                                            <span class="foro-pill-fijada">Fijada</span>
                                        <?php endif; ?>

                                        <?php if ($esModerador && (int)$post['reportes_pendientes'] > 0): ?>
                                            <span class="foro-pill-reportada">Reportada &middot; <?= (int)$post['reportes_pendientes'] ?></span>
                                        <?php endif; ?>

                                        <?php if ((int)$post['comentarios_bloqueados'] === 1): ?>
                                            <span class="foro-pill-bloqueada">Comentarios bloqueados</span>
                                        <?php endif; ?>

                                        <span>
                                            <?= htmlspecialchars($post['autor_nombre']) ?>
                                            <?php if (!empty($post['autor_rol']) && in_array($post['autor_rol'], ['creador', 'moderador'], true)): ?>
                                                &middot; <?= ucfirst($post['autor_rol']) ?>
                                            <?php endif; ?>
                                        </span>
                                        <span>&middot; <?= function_exists('tiempoRelativo') ? tiempoRelativo($post['fecha']) : date('d/m/Y', strtotime($post['fecha'])) ?></span>
                                    </div>

                                    <h2 class="foro-post-titulo">
                                        <a href="publicacion.php?id=<?= (int)$post['id'] ?>"><?= htmlspecialchars($post['titulo']) ?></a>
                                    </h2>

                                    <p class="foro-post-extracto"><?= htmlspecialchars(mb_strimwidth(strip_tags($post['contenido']), 0, 180, '...')) ?></p>

                                    <?php if ((int)$post['total_comentarios'] > 0): ?>
                                        <div class="foro-post-pie">
                                            <a href="publicacion.php?id=<?= (int)$post['id'] ?>"><?= (int)$post['total_comentarios'] ?> comentarios</a>
                                        </div>
                                    <?php endif; ?>

                                    <?php if ($esModerador): ?>
                                        <div class="foro-mod-strip">
                                            <span class="foro-mod-label">Herramientas de moderación</span>

                                            <?php if ((int)$post['reportes_pendientes'] > 0): ?>
                                                <button type="button" class="foro-mod-btn mod-aprobar" data-accion="aprobar_post" data-id="<?= (int)$post['id'] ?>">Aprobar</button>
                                            <?php endif; ?>

                                            <button type="button" class="foro-mod-btn" data-accion="fijar_post" data-id="<?= (int)$post['id'] ?>">
                                                <?= (int)$post['fijada'] === 1 ? 'Quitar fijado' : 'Fijar' ?>
                                            </button>

                                            <button type="button" class="foro-mod-btn" data-accion="bloquear_comentarios" data-id="<?= (int)$post['id'] ?>">
                                                <?= (int)$post['comentarios_bloqueados'] === 1 ? 'Desbloquear comentarios' : 'Bloquear comentarios' ?>
                                            </button>

                                            <button type="button" class="foro-mod-btn mod-peligro" data-accion="eliminar_post" data-id="<?= (int)$post['id'] ?>">Eliminar</button>

                                            <?php if ((int)$post['usuario_id'] !== (int)$comunidad['creador_id'] && (int)$post['usuario_id'] !== $uidActual): ?>
                                                <button type="button" class="foro-mod-btn mod-peligro" data-accion="expulsar_usuario" data-id="<?= (int)$post['usuario_id'] ?>">Expulsar autor</button>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

            <!-- Barra lateral -->
            <aside class="foro-sidebar">
                <div class="foro-side-card">
                    <h2 class="foro-side-titulo">Acerca de la comunidad</h2>
                    <p class="foro-side-desc"><?= nl2br(htmlspecialchars($comunidad['descripcion'] ?: 'Sin descripción disponible.')) ?></p>
                    <p class="foro-side-fecha">Creado el <?= htmlspecialchars($fechaCreadaTexto) ?></p>
                </div>

                <div class="foro-side-card">
                    <h2 class="foro-side-titulo">Normas</h2>
                    <?php if (empty($normas)): ?>
                        <p class="foro-side-desc">Esta comunidad aún no ha definido normas específicas.</p>
                    <?php else: ?>
                        <ol class="foro-normas-lista">
                            <?php foreach ($normas as $n): ?>
                                <li>
                                    <span class="foro-norma-num"><?= (int)$n['orden_num'] ?></span>
                                    <span><?= htmlspecialchars($n['texto']) ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    <?php endif; ?>
                </div>

                <div class="foro-side-card">
                    <h2 class="foro-side-titulo">Moderadores</h2>
                    <div class="foro-mods-lista">
                        <?php foreach ($moderadores as $mod): ?>
                            <div class="foro-mod-fila">
                                <a href="ver-perfil.php?usuario=<?= urlencode($mod['usuario']) ?>" class="foro-mod-user">
                                    <span class="foro-mod-avatar <?= $mod['rol'] === 'moderador' ? 'cyan' : '' ?>">
                                        <?= strtoupper(mb_substr($mod['usuario'], 0, 2, 'UTF-8')) ?>
                                    </span>
                                    <span><?= htmlspecialchars($mod['usuario']) ?></span>
                                </a>
                                <span class="foro-rol-badge <?= $mod['rol'] === 'moderador' ? 'cyan' : 'purple' ?>">
                                    <?= ucfirst($mod['rol']) ?>
                                </span>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($esModerador): ?>
                        <a href="moderacion.php?f=<?= urlencode($comunidad['slug']) ?>" class="foro-btn-panel-mod">Panel de moderación</a>
                    <?php endif; ?>
                </div>
            </aside>
        </div>
    </main>

    <?php include 'includes/footer.php'; ?>

    <script>
    document.addEventListener('DOMContentLoaded', () => {
        const aviso = document.getElementById('foroAviso');
        const cid = <?= $cid ?>;

        function mostrarAviso(texto, ok = true) {
            aviso.textContent = texto;
            aviso.className = 'foro-alerta ' + (ok ? 'ok' : 'error');
            aviso.style.display = 'block';
        }

        async function enviarAccion(payload) {
            const res = await fetch('api/comunidades/accion.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ comunidad_id: cid, ...payload })
            });
            return res.json();
        }

        const btnUnirse = document.getElementById('btnUnirseForo');
        if (btnUnirse) {
            btnUnirse.addEventListener('click', async () => {
                const data = await enviarAccion({ accion: 'toggle_unirse' });
                if (data.ok) {
                    btnUnirse.textContent = data.unido ? 'Unido' : 'Unirse';
                    btnUnirse.classList.toggle('unido', data.unido);
                } else {
                    mostrarAviso(data.error || 'No se pudo actualizar tu suscripción.', false);
                }
            });
        }

        document.querySelectorAll('.foro-mod-btn').forEach(btn => {
            btn.addEventListener('click', async () => {
                const accion = btn.dataset.accion;
                const id = parseInt(btn.dataset.id, 10);
                const data = await enviarAccion({ accion, target_id: id });
                if (data.ok) {
                    window.location.reload();
                } else {
                    mostrarAviso(data.error || 'No se pudo ejecutar la acción.', false);
                }
            });
        });
    });
    </script>
</body>
</html>