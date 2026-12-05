<?php
session_start();
require_once 'api/config/db.php';

$uidActual = isset($_SESSION['usuario_activo']['id']) ? (int)$_SESSION['usuario_activo']['id'] : 0;

$busqueda = trim($_GET['q'] ?? '');
$filtro = trim($_GET['filtro'] ?? 'Todos');
$orden = trim($_GET['orden'] ?? 'populares');

$etiquetasValidas = ['Todos', 'Mis comunidades', 'Minecraft', 'Valorant', 'Zelda', 'Hollow Knight', 'General'];
if (!in_array($filtro, $etiquetasValidas, true)) {
    $filtro = 'Todos';
}

if (!in_array($orden, ['populares', 'recientes', 'activos'], true)) {
    $orden = 'populares';
}

$whereParts = ["1=1"];
$params = [];

if ($uidActual > 0) {
    $whereParts[] = "(c.es_privada = 0 OR EXISTS (
        SELECT 1 FROM comunidad_miembros cm_priv
        WHERE cm_priv.comunidad_id = c.id AND cm_priv.usuario_id = :uid_priv AND cm_priv.expulsado = 0
    ))";
    $params['uid_priv'] = $uidActual;
} else {
    $whereParts[] = "c.es_privada = 0";
}

if ($filtro === 'Mis comunidades') {
    if ($uidActual > 0) {
        $whereParts[] = "EXISTS (
            SELECT 1 FROM comunidad_miembros cm_mio
            WHERE cm_mio.comunidad_id = c.id AND cm_mio.usuario_id = :uid_mio AND cm_mio.expulsado = 0
        )";
        $params['uid_mio'] = $uidActual;
    } else {
        $whereParts[] = "1=0";
    }
} elseif ($filtro !== 'Todos') {
    $whereParts[] = "c.etiqueta = :etiqueta";
    $params['etiqueta'] = $filtro;
}

if ($busqueda !== '') {
    $whereParts[] = "(c.nombre LIKE :q_nombre OR c.slug LIKE :q_slug OR c.descripcion LIKE :q_desc)";
    $like = '%' . $busqueda . '%';
    $params['q_nombre'] = $like;
    $params['q_slug'] = $like;
    $params['q_desc'] = $like;
}

$orderBy = "total_miembros DESC, pubs_hoy DESC, c.id DESC";
if ($orden === 'recientes') {
    $orderBy = "c.fecha_creacion DESC, c.id DESC";
} elseif ($orden === 'activos') {
    $orderBy = "pubs_hoy DESC, total_miembros DESC, c.id DESC";
}

$selectUnido = "0 AS estoy_unido";
if ($uidActual > 0) {
    $selectUnido = "EXISTS (
        SELECT 1 FROM comunidad_miembros cm_u
        WHERE cm_u.comunidad_id = c.id AND cm_u.usuario_id = :uid_unido AND cm_u.expulsado = 0
    ) AS estoy_unido";
    $params['uid_unido'] = $uidActual;
}

$sql = "
    SELECT c.id, c.slug, c.nombre, c.descripcion, c.etiqueta, c.icono, c.icono_color, c.fecha_creacion,
           (SELECT COUNT(*) FROM comunidad_miembros cm WHERE cm.comunidad_id = c.id AND cm.expulsado = 0) AS total_miembros,
           (SELECT COUNT(*) FROM publicaciones p WHERE p.comunidad_id = c.id AND p.estado_moderacion != 'eliminada' AND DATE(p.fecha) = CURDATE()) AS pubs_hoy,
           $selectUnido
    FROM comunidades c
    WHERE " . implode(" AND ", $whereParts) . "
    ORDER BY $orderBy
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$comunidades = $stmt->fetchAll();

$limiteInicial = 6;
$hayMasInicial = count($comunidades) > $limiteInicial;
$comunidadesVisibles = array_slice($comunidades, 0, $limiteInicial);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Foros - ForoXogo</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/foros.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main class="foros-main">
        <div id="forosAviso" class="foros-alerta" style="display:none;"></div>

        <!-- Cabecera: Título, frase y + Crear comunidad -->
        <div class="foros-top-bar">
            <div>
                <h1 class="foros-titulo">Foros</h1>
                <p class="foros-subtitulo">Únete a una comunidad o crea la tuya y modérala a tu manera.</p>
            </div>

            <?php if ($uidActual > 0): ?>
                <a href="crear-comunidad.php" class="foros-btn-crear">+ Crear comunidad</a>
            <?php else: ?>
                <a href="login.php" class="foros-btn-crear">+ Crear comunidad</a>
            <?php endif; ?>
        </div>

        <!-- Buscador y selector de orden -->
        <div class="foros-controles-fila">
            <div class="foros-buscador-wrap">
                <input
                    type="search"
                    id="inputBuscarForos"
                    value="<?= htmlspecialchars($busqueda) ?>"
                    placeholder="Buscar foros..."
                    aria-label="Buscar foros"
                    class="foros-buscador-input"
                >
            </div>

            <select id="selectOrdenForos" aria-label="Ordenar foros" class="foros-select-orden">
                <option value="populares" <?= $orden === 'populares' ? 'selected' : '' ?>>Más populares</option>
                <option value="recientes" <?= $orden === 'recientes' ? 'selected' : '' ?>>Más recientes</option>
                <option value="activos" <?= $orden === 'activos' ? 'selected' : '' ?>>Más activos hoy</option>
            </select>
        </div>

        <!-- Píldoras de filtro -->
        <div class="foros-filtros-fila" id="listaFiltrosForos" role="tablist" aria-label="Filtrar foros">
            <?php foreach ($etiquetasValidas as $etq): ?>
                <?php
                    if ($etq === 'Mis comunidades' && $uidActual === 0) {
                        continue;
                    }
                ?>
                <button
                    type="button"
                    class="foros-filtro-pill <?= $filtro === $etq ? 'active' : '' ?>"
                    data-filtro="<?= htmlspecialchars($etq) ?>"
                >
                    <?= htmlspecialchars($etq) ?>
                </button>
            <?php endforeach; ?>
        </div>

        <!-- Rejilla de comunidades -->
        <div class="foros-grid" id="gridComunidades">
            <?php if (empty($comunidadesVisibles)): ?>
                <p class="foros-vacio">No se encontraron comunidades con esos filtros.</p>
            <?php else: ?>
                <?php foreach ($comunidadesVisibles as $com): ?>
                    <?php
                        $unido = !empty($com['estoy_unido']);
                        $colorIcono = !empty($com['icono_color']) ? $com['icono_color'] : '#8B5CF6';
                        $siglas = mb_strtoupper(mb_substr($com['icono'] ?: $com['nombre'], 0, 2, 'UTF-8'), 'UTF-8');
                    ?>
                    <article class="foro-card" data-cid="<?= (int)$com['id'] ?>">
                        <div class="foro-card-top">
                            <a href="foro.php?f=<?= urlencode($com['slug']) ?>" class="foro-card-icono" style="background-color: <?= htmlspecialchars($colorIcono) ?>;">
                                <?= htmlspecialchars($siglas) ?>
                            </a>

                            <div class="foro-card-titulos">
                                <h2 class="foro-card-nombre">
                                    <a href="foro.php?f=<?= urlencode($com['slug']) ?>"><?= htmlspecialchars($com['nombre']) ?></a>
                                </h2>
                                <a href="foro.php?f=<?= urlencode($com['slug']) ?>" class="foro-card-slug">
                                    f/<?= htmlspecialchars($com['slug']) ?>
                                </a>
                            </div>
                        </div>

                        <p class="foro-card-desc">
                            <?= htmlspecialchars($com['descripcion'] ?: 'Comunidad de ForoXogo para debatir y compartir.') ?>
                        </p>

                        <div class="foro-card-etiqueta-fila">
                            <span class="foro-card-etiqueta"><?= htmlspecialchars($com['etiqueta'] ?: 'General') ?></span>
                        </div>

                        <div class="foro-card-pie">
                            <div class="foro-card-stats">
                                <span><strong><?= number_format((int)$com['total_miembros'], 0, ',', '.') ?></strong> miembros</span>
                                <span class="foro-punto">&middot;</span>
                                <span><strong><?= (int)$com['pubs_hoy'] ?></strong> hoy</span>
                            </div>

                            <?php if ($uidActual > 0): ?>
                                <button
                                    type="button"
                                    class="foro-btn-unirse <?= $unido ? 'unido' : '' ?>"
                                    data-cid="<?= (int)$com['id'] ?>"
                                >
                                    <?= $unido ? 'Unido' : 'Unirse' ?>
                                </button>
                            <?php else: ?>
                                <a href="login.php" class="foro-btn-unirse">Unirse</a>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- Cargar más foros -->
        <div class="foros-cargar-wrap">
            <button
                type="button"
                id="btnCargarMasForos"
                class="foro-btn-cargar-mas"
                <?= $hayMasInicial ? '' : 'style="display:none;"' ?>
            >
                Cargar más foros
            </button>
        </div>
    </main>

    <?php include 'includes/footer.php'; ?>

    <script>
    document.addEventListener('DOMContentLoaded', () => {
        const inputBuscar = document.getElementById('inputBuscarForos');
        const selectOrden = document.getElementById('selectOrdenForos');
        const pillsFiltro = document.querySelectorAll('.foros-filtro-pill');
        const grid = document.getElementById('gridComunidades');
        const btnCargarMas = document.getElementById('btnCargarMasForos');
        const aviso = document.getElementById('forosAviso');
        const usuarioLogueado = <?= $uidActual > 0 ? 'true' : 'false' ?>;

        let filtroActual = <?= json_encode($filtro) ?>;
        let offsetActual = <?= count($comunidadesVisibles) ?>;
        let timerBusqueda = null;

        function mostrarAviso(texto) {
            aviso.textContent = texto;
            aviso.style.display = 'block';
        }

        function escaparHtml(str) {
            const div = document.createElement('div');
            div.textContent = str ?? '';
            return div.innerHTML;
        }

        function renderTarjeta(com) {
            const unido = Boolean(com.estoy_unido);
            const slugEsc = encodeURIComponent(com.slug);
            const btnHtml = usuarioLogueado
                ? `<button type="button" class="foro-btn-unirse ${unido ? 'unido' : ''}" data-cid="${com.id}">${unido ? 'Unido' : 'Unirse'}</button>`
                : `<a href="login.php" class="foro-btn-unirse">Unirse</a>`;

            return `
                <article class="foro-card" data-cid="${com.id}">
                    <div class="foro-card-top">
                        <a href="foro.php?f=${slugEsc}" class="foro-card-icono" style="background-color: ${escaparHtml(com.icono_color || '#8B5CF6')};">
                            ${escaparHtml(com.siglas)}
                        </a>
                        <div class="foro-card-titulos">
                            <h2 class="foro-card-nombre">
                                <a href="foro.php?f=${slugEsc}">${escaparHtml(com.nombre)}</a>
                            </h2>
                            <a href="foro.php?f=${slugEsc}" class="foro-card-slug">
                                f/${escaparHtml(com.slug)}
                            </a>
                        </div>
                    </div>
                    <p class="foro-card-desc">${escaparHtml(com.descripcion || 'Comunidad de ForoXogo para debatir y compartir.')}</p>
                    <div class="foro-card-etiqueta-fila">
                        <span class="foro-card-etiqueta">${escaparHtml(com.etiqueta || 'General')}</span>
                    </div>
                    <div class="foro-card-pie">
                        <div class="foro-card-stats">
                            <span><strong>${escaparHtml(com.miembros_fmt)}</strong> miembros</span>
                            <span class="foro-punto">&middot;</span>
                            <span><strong>${com.pubs_hoy}</strong> hoy</span>
                        </div>
                        ${btnHtml}
                    </div>
                </article>
            `;
        }

        async function cargarComunidades({ append = false } = {}) {
            const q = inputBuscar.value.trim();
            const orden = selectOrden.value;
            const offset = append ? offsetActual : 0;

            const params = new URLSearchParams({
                q,
                filtro: filtroActual,
                orden,
                offset: String(offset),
                limit: '6'
            });

            const res = await fetch(`api/comunidades/listar.php?${params.toString()}`);
            const data = await res.json();
            if (!data.ok) return;

            if (!append) {
                grid.innerHTML = data.items.length
                    ? data.items.map(renderTarjeta).join('')
                    : '<p class="foros-vacio">No se encontraron comunidades con esos filtros.</p>';
                offsetActual = data.items.length;
            } else {
                grid.insertAdjacentHTML('beforeend', data.items.map(renderTarjeta).join(''));
                offsetActual += data.items.length;
            }

            btnCargarMas.style.display = data.hay_mas ? 'inline-flex' : 'none';
        }

        pillsFiltro.forEach(pill => {
            pill.addEventListener('click', () => {
                pillsFiltro.forEach(p => p.classList.remove('active'));
                pill.classList.add('active');
                filtroActual = pill.dataset.filtro;
                cargarComunidades({ append: false });
            });
        });

        inputBuscar.addEventListener('input', () => {
            clearTimeout(timerBusqueda);
            timerBusqueda = setTimeout(() => cargarComunidades({ append: false }), 220);
        });

        selectOrden.addEventListener('change', () => {
            cargarComunidades({ append: false });
        });

        btnCargarMas.addEventListener('click', () => {
            cargarComunidades({ append: true });
        });

        grid.addEventListener('click', async (e) => {
            const btn = e.target.closest('button.foro-btn-unirse');
            if (!btn || !usuarioLogueado) return;

            const cid = parseInt(btn.dataset.cid, 10);
            const res = await fetch('api/comunidades/accion.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ comunidad_id: cid, accion: 'toggle_unirse' })
            });
            const data = await res.json();

            if (data.ok) {
                btn.textContent = data.unido ? 'Unido' : 'Unirse';
                btn.classList.toggle('unido', data.unido);

                const card = btn.closest('.foro-card');
                const fuerte = card ? card.querySelector('.foro-card-stats strong') : null;
                if (fuerte) {
                    const actualNum = parseInt(fuerte.textContent.replace(/\./g, ''), 10) || 0;
                    const nuevoNum = Math.max(0, actualNum + (data.unido ? 1 : -1));
                    fuerte.textContent = nuevoNum.toLocaleString('es-ES');
                }
            } else {
                mostrarAviso(data.error || 'No se pudo actualizar la membresía.');
            }
        });
    });
    </script>
</body>
</html>