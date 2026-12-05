<?php
session_start();
require_once 'api/config/db.php';

if (!isset($_SESSION['usuario_activo']['id'])) {
    header('Location: login.php');
    exit;
}

$uidActual = (int)$_SESSION['usuario_activo']['id'];
$slug = trim($_GET['f'] ?? '');

if ($slug === '') {
    header('Location: foros.php');
    exit;
}

$stmtCom = $pdo->prepare("SELECT * FROM comunidades WHERE slug = :slug LIMIT 1");
$stmtCom->execute(['slug' => $slug]);
$comunidad = $stmtCom->fetch();

if (!$comunidad) {
    header('Location: foros.php');
    exit;
}

$cid = (int)$comunidad['id'];

$stmtRol = $pdo->prepare("SELECT rol FROM comunidad_miembros WHERE comunidad_id = :cid AND usuario_id = :uid AND expulsado = 0 LIMIT 1");
$stmtRol->execute(['cid' => $cid, 'uid' => $uidActual]);
$miRol = $stmtRol->fetchColumn();

if (!in_array($miRol, ['creador', 'moderador'], true)) {
    header('Location: foro.php?f=' . urlencode($slug));
    exit;
}

$seccion = $_GET['sec'] ?? 'reportes';
if (!in_array($seccion, ['resumen', 'reportes', 'miembros', 'normas', 'ajustes'], true)) {
    $seccion = 'reportes';
}

// Estadísticas
$stmtPend = $pdo->prepare("SELECT COUNT(*) FROM reportes WHERE comunidad_id = :cid AND estado = 'pendiente'");
$stmtPend->execute(['cid' => $cid]);
$totalPendientes = (int)$stmtPend->fetchColumn();

$stmtHoy = $pdo->prepare("SELECT COUNT(*) FROM publicaciones WHERE comunidad_id = :cid AND DATE(fecha) = CURDATE()");
$stmtHoy->execute(['cid' => $cid]);
$pubsHoy = (int)$stmtHoy->fetchColumn();

$stmtNuevos = $pdo->prepare("SELECT COUNT(*) FROM comunidad_miembros WHERE comunidad_id = :cid AND expulsado = 0 AND fecha_union >= DATE_SUB(NOW(), INTERVAL 7 DAY)");
$stmtNuevos->execute(['cid' => $cid]);
$miembrosNuevos = (int)$stmtNuevos->fetchColumn();

$stmtExp = $pdo->prepare("SELECT COUNT(*) FROM comunidad_miembros WHERE comunidad_id = :cid AND expulsado = 1");
$stmtExp->execute(['cid' => $cid]);
$totalExpulsados = (int)$stmtExp->fetchColumn();

// Cola de reportes agrupada por publicación o comentario
$stmtReportes = $pdo->prepare("
    SELECT MIN(r.id) AS reporte_id, r.publicacion_id, r.comentario_id, r.motivo,
           COUNT(*) AS total_reportes, MAX(r.fecha_reporte) AS ultimo_reporte,
           p.titulo AS post_titulo, p.contenido AS post_contenido, p.usuario_id AS post_autor_id,
           up.usuario AS post_autor_nombre,
           c.contenido AS com_contenido, c.usuario_id AS com_autor_id, c.publicacion_id AS com_post_id,
           uc.usuario AS com_autor_nombre
    FROM reportes r
    LEFT JOIN publicaciones p ON r.publicacion_id = p.id
    LEFT JOIN usuarios up ON p.usuario_id = up.id
    LEFT JOIN comentarios c ON r.comentario_id = c.id
    LEFT JOIN usuarios uc ON c.usuario_id = uc.id
    WHERE r.comunidad_id = :cid AND r.estado = 'pendiente'
    GROUP BY r.publicacion_id, r.comentario_id, r.motivo
    ORDER BY ultimo_reporte DESC
");
$stmtReportes->execute(['cid' => $cid]);
$colaReportes = $stmtReportes->fetchAll();

// Miembros y roles
$stmtMiembros = $pdo->prepare("
    SELECT cm.usuario_id, cm.rol, cm.silenciado_hasta, cm.expulsado, cm.fecha_union,
           u.usuario
    FROM comunidad_miembros cm
    INNER JOIN usuarios u ON cm.usuario_id = u.id
    WHERE cm.comunidad_id = :cid AND cm.expulsado = 0
    ORDER BY FIELD(cm.rol, 'creador', 'moderador', 'miembro'), cm.fecha_union ASC
");
$stmtMiembros->execute(['cid' => $cid]);
$miembros = $stmtMiembros->fetchAll();

// Normas
$stmtNormas = $pdo->prepare("SELECT id, orden_num, texto FROM comunidad_normas WHERE comunidad_id = :cid ORDER BY orden_num ASC, id ASC");
$stmtNormas->execute(['cid' => $cid]);
$normas = $stmtNormas->fetchAll();

$meses = [1=>'enero',2=>'febrero',3=>'marzo',4=>'abril',5=>'mayo',6=>'junio',7=>'julio',8=>'agosto',9=>'septiembre',10=>'octubre',11=>'noviembre',12=>'diciembre'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel de moderación - f/<?= htmlspecialchars($comunidad['slug']) ?> - ForoXogo</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/moderacion.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main class="mod-main">
        <a href="foro.php?f=<?= urlencode($comunidad['slug']) ?>" class="mod-volver">&larr; Volver a f/<?= htmlspecialchars($comunidad['slug']) ?></a>
        <h1 class="mod-titulo">Panel de moderación</h1>

        <div id="modAviso" class="mod-alerta" style="display:none;"></div>

        <div class="mod-layout">
            <!-- Menú lateral -->
            <aside class="mod-menu">
                <a href="moderacion.php?f=<?= urlencode($slug) ?>&sec=resumen" class="mod-menu-item <?= $seccion === 'resumen' ? 'active' : '' ?>">Resumen</a>
                <a href="moderacion.php?f=<?= urlencode($slug) ?>&sec=reportes" class="mod-menu-item <?= $seccion === 'reportes' ? 'active' : '' ?>">
                    <span>Cola de reportes</span>
                    <?php if ($totalPendientes > 0): ?>
                        <span class="mod-badge-ambar"><?= $totalPendientes ?></span>
                    <?php endif; ?>
                </a>
                <a href="moderacion.php?f=<?= urlencode($slug) ?>&sec=miembros" class="mod-menu-item <?= $seccion === 'miembros' ? 'active' : '' ?>">Miembros</a>
                <a href="moderacion.php?f=<?= urlencode($slug) ?>&sec=normas" class="mod-menu-item <?= $seccion === 'normas' ? 'active' : '' ?>">Normas</a>
                <a href="moderacion.php?f=<?= urlencode($slug) ?>&sec=ajustes" class="mod-menu-item <?= $seccion === 'ajustes' ? 'active' : '' ?>">Ajustes del foro</a>
            </aside>

            <!-- Columna principal -->
            <div class="mod-contenido">
                <!-- 4 Tarjetas de estadísticas -->
                <div class="mod-stats-grid">
                    <div class="mod-stat-card">
                        <span class="mod-stat-num ambar"><?= $totalPendientes ?></span>
                        <span class="mod-stat-lbl">Reportes pendientes</span>
                    </div>
                    <div class="mod-stat-card">
                        <span class="mod-stat-num cyan"><?= $pubsHoy ?></span>
                        <span class="mod-stat-lbl">Publicaciones hoy</span>
                    </div>
                    <div class="mod-stat-card">
                        <span class="mod-stat-num cyan"><?= $miembrosNuevos ?></span>
                        <span class="mod-stat-lbl">Miembros nuevos</span>
                    </div>
                    <div class="mod-stat-card">
                        <span class="mod-stat-num rojo"><?= $totalExpulsados ?></span>
                        <span class="mod-stat-lbl">Usuarios expulsados</span>
                    </div>
                </div>

                <?php if ($seccion === 'resumen' || $seccion === 'reportes'): ?>
                    <!-- Cola de reportes -->
                    <section class="mod-panel-card">
                        <h2 class="mod-panel-titulo">Cola de reportes</h2>
                        <?php if (empty($colaReportes)): ?>
                            <p class="mod-vacio">No hay reportes pendientes en este momento.</p>
                        <?php else: ?>
                            <div class="mod-lista">
                                <?php foreach ($colaReportes as $rep): ?>
                                    <?php
                                        $esComentario = !empty($rep['comentario_id']);
                                        $autorId = $esComentario ? (int)$rep['com_autor_id'] : (int)$rep['post_autor_id'];
                                        $autorNombre = $esComentario ? $rep['com_autor_nombre'] : $rep['post_autor_nombre'];
                                        $postEnlaceId = $esComentario ? (int)$rep['com_post_id'] : (int)$rep['publicacion_id'];
                                    ?>
                                    <div class="mod-reporte-item">
                                        <div class="mod-reporte-meta">
                                            <span class="mod-motivo-pill <?= $esComentario ? 'ambar' : 'rojo' ?>">
                                                <?= htmlspecialchars($rep['motivo']) ?>
                                            </span>
                                            <span><?= (int)$rep['total_reportes'] ?> reportes</span>
                                            <span>
                                                <?= $esComentario ? 'Comentario de ' : '' ?><?= htmlspecialchars($autorNombre ?? 'Usuario') ?>
                                                &middot; <?= function_exists('tiempoRelativo') ? tiempoRelativo($rep['ultimo_reporte']) : date('d/m/Y', strtotime($rep['ultimo_reporte'])) ?>
                                            </span>
                                        </div>

                                        <?php if (!$esComentario): ?>
                                            <h3 class="mod-reporte-titulo"><?= htmlspecialchars($rep['post_titulo'] ?? '') ?></h3>
                                            <p class="mod-reporte-texto"><?= htmlspecialchars(mb_strimwidth(strip_tags((string)$rep['post_contenido']), 0, 150, '...')) ?></p>
                                        <?php else: ?>
                                            <p class="mod-reporte-texto"><?= htmlspecialchars(mb_strimwidth(strip_tags((string)$rep['com_contenido']), 0, 150, '...')) ?></p>
                                        <?php endif; ?>

                                        <div class="mod-reporte-acciones">
                                            <button type="button" class="mod-btn verde" data-accion="aprobar_reporte" data-id="<?= (int)$rep['reporte_id'] ?>">Aprobar</button>

                                            <?php if (!$esComentario): ?>
                                                <button type="button" class="mod-btn rojo" data-accion="eliminar_post" data-id="<?= (int)$rep['publicacion_id'] ?>">Eliminar publicación</button>
                                            <?php else: ?>
                                                <button type="button" class="mod-btn rojo" data-accion="eliminar_comentario" data-id="<?= (int)$rep['comentario_id'] ?>">Eliminar comentario</button>
                                            <?php endif; ?>

                                            <?php if ($autorId !== (int)$comunidad['creador_id'] && $autorId !== $uidActual): ?>
                                                <button type="button" class="mod-btn rojo" data-accion="expulsar_usuario" data-id="<?= $autorId ?>">Expulsar autor</button>
                                            <?php endif; ?>

                                            <?php if (!$esComentario && $postEnlaceId > 0): ?>
                                                <a href="publicacion.php?id=<?= $postEnlaceId ?>" class="mod-btn neutro">Ver completa</a>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>

                <?php if ($seccion === 'resumen' || $seccion === 'miembros'): ?>
                    <!-- Miembros y roles -->
                    <section class="mod-panel-card">
                        <h2 class="mod-panel-titulo">Miembros y roles</h2>
                        <div class="mod-lista">
                            <?php foreach ($miembros as $m): ?>
                                <?php
                                    $tsUnion = strtotime($m['fecha_union']);
                                    $desdeTxt = 'Miembro desde ' . $meses[(int)date('n', $tsUnion)] . ' de ' . date('Y', $tsUnion);
                                    $silenciado = !empty($m['silenciado_hasta']) && strtotime($m['silenciado_hasta']) > time();
                                ?>
                                <div class="mod-miembro-fila">
                                    <div class="mod-miembro-info">
                                        <span class="mod-avatar <?= $m['rol'] === 'moderador' ? 'cyan' : ($m['rol'] === 'miembro' ? 'gris' : '') ?>">
                                            <?= strtoupper(mb_substr($m['usuario'], 0, 2, 'UTF-8')) ?>
                                        </span>
                                        <div>
                                            <div class="mod-miembro-nombre">
                                                <?= htmlspecialchars($m['usuario']) ?>
                                                <?php if ($silenciado): ?>
                                                    <span class="mod-tag-silenciado">Silenciado</span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="mod-miembro-sub"><?= htmlspecialchars($desdeTxt) ?></div>
                                        </div>
                                    </div>

                                    <div class="mod-miembro-acciones">
                                        <?php if ($m['rol'] === 'creador'): ?>
                                            <span class="mod-rol-pill purple">Creador</span>
                                        <?php elseif ($m['rol'] === 'moderador'): ?>
                                            <span class="mod-rol-pill cyan">Moderador</span>
                                            <?php if ($miRol === 'creador'): ?>
                                                <button type="button" class="mod-btn neutro" data-accion="quitar_mod" data-id="<?= (int)$m['usuario_id'] ?>">Quitar rol</button>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <?php if ($miRol === 'creador'): ?>
                                                <button type="button" class="mod-btn neutro" data-accion="nombrar_mod" data-id="<?= (int)$m['usuario_id'] ?>">Nombrar moderador</button>
                                            <?php endif; ?>
                                            <button type="button" class="mod-btn rojo" data-accion="silenciar_usuario" data-id="<?= (int)$m['usuario_id'] ?>">
                                                <?= $silenciado ? 'Quitar silencio' : 'Silenciar' ?>
                                            </button>
                                            <button type="button" class="mod-btn rojo" data-accion="expulsar_usuario" data-id="<?= (int)$m['usuario_id'] ?>">Expulsar</button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endif; ?>

                <?php if ($seccion === 'normas'): ?>
                    <section class="mod-panel-card">
                        <h2 class="mod-panel-titulo">Normas de la comunidad</h2>
                        <form id="formNormasForo" class="mod-form">
                            <textarea name="normas_texto" rows="6" placeholder="Una norma por línea..."><?php
                                echo htmlspecialchars(implode("\n", array_column($normas, 'texto')));
                            ?></textarea>
                            <button type="submit" class="mod-btn-guardar">Guardar normas</button>
                        </form>
                    </section>
                <?php endif; ?>

                <?php if ($seccion === 'ajustes'): ?>
                    <section class="mod-panel-card">
                        <h2 class="mod-panel-titulo">Ajustes del foro</h2>
                        <form id="formAjustesForo" class="mod-form">
                            <label>Nombre de la comunidad</label>
                            <input type="text" name="nombre" value="<?= htmlspecialchars($comunidad['nombre']) ?>" required maxlength="100">

                            <label>Descripción</label>
                            <textarea name="descripcion" rows="4"><?= htmlspecialchars($comunidad['descripcion'] ?? '') ?></textarea>

                            <label>Icono (2-3 letras)</label>
                            <input type="text" name="icono" value="<?= htmlspecialchars($comunidad['icono']) ?>" maxlength="4" required>

                            <label class="mod-check">
                                <input type="checkbox" name="es_privada" value="1" <?= (int)$comunidad['es_privada'] === 1 ? 'checked' : '' ?>>
                                <span>Comunidad privada (solo miembros aprobados pueden publicar)</span>
                            </label>

                            <button type="submit" class="mod-btn-guardar">Guardar ajustes</button>
                        </form>
                    </section>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <?php include 'includes/footer.php'; ?>

    <script>
    document.addEventListener('DOMContentLoaded', () => {
        const cid = <?= $cid ?>;
        const aviso = document.getElementById('modAviso');

        function mostrarAviso(texto, ok = true) {
            aviso.textContent = texto;
            aviso.className = 'mod-alerta ' + (ok ? 'ok' : 'error');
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

        document.querySelectorAll('button[data-accion]').forEach(btn => {
            btn.addEventListener('click', async () => {
                const data = await enviarAccion({
                    accion: btn.dataset.accion,
                    target_id: parseInt(btn.dataset.id, 10)
                });
                if (data.ok) {
                    window.location.reload();
                } else {
                    mostrarAviso(data.error || 'Error al realizar la acción.', false);
                }
            });
        });

        const formNormas = document.getElementById('formNormasForo');
        if (formNormas) {
            formNormas.addEventListener('submit', async (e) => {
                e.preventDefault();
                const data = await enviarAccion({
                    accion: 'guardar_normas',
                    normas_texto: formNormas.normas_texto.value
                });
                mostrarAviso(data.ok ? 'Normas actualizadas correctamente.' : (data.error || 'Error al guardar.'), data.ok);
            });
        }

        const formAjustes = document.getElementById('formAjustesForo');
        if (formAjustes) {
            formAjustes.addEventListener('submit', async (e) => {
                e.preventDefault();
                const data = await enviarAccion({
                    accion: 'guardar_ajustes',
                    nombre: formAjustes.nombre.value,
                    descripcion: formAjustes.descripcion.value,
                    icono: formAjustes.icono.value,
                    es_privada: formAjustes.es_privada.checked ? 1 : 0
                });
                mostrarAviso(data.ok ? 'Ajustes guardados.' : (data.error || 'Error al guardar.'), data.ok);
            });
        }
    });
    </script>
</body>
</html>