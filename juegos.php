<?php
session_start();
require_once 'api/config/db.php';

$uidActual = isset($_SESSION['usuario_activo']['id']) ? (int)$_SESSION['usuario_activo']['id'] : 0;

$buscar = trim((string)($_GET['q'] ?? ''));
$categoriaActiva = trim((string)($_GET['categoria'] ?? 'Todos'));
$orden = $_GET['orden'] ?? 'publicaciones';
if (!in_array($orden, ['publicaciones', 'alfabetico', 'recientes'], true)) {
    $orden = 'publicaciones';
}

$categoriasFiltros = [
    'Todos',
    'Sandbox',
    'Shooter',
    'Aventura',
    'RPG',
    'Simulación',
    'Plataformas',
    'Roguelike',
    'Deportes',
];

$orderBySql = match ($orden) {
    'alfabetico' => 'j.titulo ASC',
    'recientes'  => 'j.fecha_lanzamiento DESC, j.id DESC',
    default      => 'total_publicaciones DESC, j.titulo ASC',
};

$where = [];
$params = [];

if ($buscar !== '') {
    $where[] = 'j.titulo LIKE :buscar';
    $params['buscar'] = '%' . $buscar . '%';
}

if ($categoriaActiva !== '' && mb_strtolower($categoriaActiva, 'UTF-8') !== 'todos') {
    $where[] = 'LOWER(j.categoria) LIKE LOWER(:categoria)';
    $params['categoria'] = '%' . $categoriaActiva . '%';
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$sql = "
    SELECT
        j.id,
        j.titulo,
        j.categoria,
        j.imagen,
        j.fecha_lanzamiento,
        (
            SELECT COUNT(*)
            FROM publicaciones p
            WHERE p.juego_id = j.id
              AND COALESCE(p.estado_moderacion, 'aprobada') = 'aprobada'
        ) AS total_publicaciones,
        (
            SELECT COUNT(*)
            FROM comunidades c
            WHERE c.juego_id = j.id
              AND COALESCE(c.estado, 'activo') = 'activo'
        ) AS total_foros,
        CASE WHEN :uid_sel > 0 AND EXISTS (
            SELECT 1 FROM juegos_seguidos js
            WHERE js.juego_id = j.id AND js.usuario_id = :uid_where
        ) THEN 1 ELSE 0 END AS lo_sigue
    FROM juegos j
    {$whereSql}
    ORDER BY {$orderBySql}
";

$params['uid_sel'] = $uidActual;
$params['uid_where'] = $uidActual;

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$juegos = $stmt->fetchAll();

$paletaPortadas = ['#167938', '#C8103E', '#0A7A8F', '#526273', '#B85400', '#5E8C08', '#7C2AE8', '#9E0B36', '#1842D6'];

function siglasJuego(string $titulo): string {
    $palabras = preg_split('/\s+/u', trim($titulo)) ?: [];
    if (count($palabras) >= 2) {
        $ini = mb_substr($palabras[0], 0, 1, 'UTF-8') . mb_substr($palabras[1], 0, 1, 'UTF-8');
        return mb_strtoupper($ini, 'UTF-8');
    }
    return mb_strtoupper(mb_substr($titulo, 0, 2, 'UTF-8'), 'UTF-8');
}

$vStyle  = @filemtime('css/style.css') ?: 1;
$vJuegos = @filemtime('css/juegos.css') ?: 1;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Juegos - ForoXogo</title>
    <link rel="stylesheet" href="css/style.css?v=<?= $vStyle ?>">
    <link rel="stylesheet" href="css/juegos.css?v=<?= $vJuegos ?>">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main class="jg-main">
        <section class="jg-banner">
            <h1 class="jg-banner-titulo">Explora nuestros juegos</h1>
            <p class="jg-banner-sub">Encuentra tu comunidad, comparte trucos y conversa sobre tus títulos favoritos.</p>
        </section>

        <form method="GET" id="formFiltrosJuegos">
            <input type="hidden" name="categoria" id="inputCategoria" value="<?= htmlspecialchars($categoriaActiva) ?>">

            <div class="jg-filtros-bar">
                <div class="jg-buscar-box">
                    <span class="jg-buscar-lupa">&#128269;</span>
                    <input
                        type="search"
                        name="q"
                        id="inputBuscarJuego"
                        class="jg-buscar-input"
                        value="<?= htmlspecialchars($buscar) ?>"
                        placeholder="Buscar un juego..."
                        autocomplete="off"
                    >
                </div>

                <select name="orden" id="selectOrdenJuego" class="jg-orden-select" aria-label="Ordenar juegos">
                    <option value="publicaciones" <?= $orden === 'publicaciones' ? 'selected' : '' ?>>Más publicaciones</option>
                    <option value="alfabetico" <?= $orden === 'alfabetico' ? 'selected' : '' ?>>Alfabético (A-Z)</option>
                    <option value="recientes" <?= $orden === 'recientes' ? 'selected' : '' ?>>Más recientes</option>
                </select>
            </div>

            <div class="jg-categorias-fila" role="tablist" aria-label="Filtrar por categoría">
                <?php foreach ($categoriasFiltros as $cat): ?>
                    <?php $activa = (mb_strtolower($categoriaActiva, 'UTF-8') === mb_strtolower($cat, 'UTF-8')); ?>
                    <button
                        type="button"
                        class="jg-cat-pill <?= $activa ? 'active' : '' ?>"
                        data-categoria="<?= htmlspecialchars($cat) ?>"
                    >
                        <?= htmlspecialchars($cat) ?>
                    </button>
                <?php endforeach; ?>
            </div>
        </form>

        <div class="jg-contador" id="contadorJuegos">
            <?= count($juegos) ?> <?= count($juegos) === 1 ? 'juego' : 'juegos' ?>
        </div>

        <?php if (empty($juegos)): ?>
            <div class="jg-vacio">No se encontraron juegos con los filtros actuales.</div>
        <?php else: ?>
            <div class="jg-grid" id="gridJuegos">
                <?php foreach ($juegos as $idx => $j): ?>
                    <?php
                    $jid = (int)$j['id'];
                    $colorFondo = $paletaPortadas[$idx % count($paletaPortadas)];
                    $siglas = siglasJuego((string)$j['titulo']);
                    $tieneImagen = !empty($j['imagen']) && $j['imagen'] !== 'img/default-game.jpg';
                    $loSigue = !empty($j['lo_sigue']);
                    $nPosts = (int)$j['total_publicaciones'];
                    $nForos = (int)$j['total_foros'];
                    ?>
                    <article class="jg-card" <?= $idx >= 6 ? 'data-extra="1" hidden style="display:none;"' : '' ?>>
                        <a href="juego.php?id=<?= $jid ?>" class="jg-portada-link">
                            <div class="jg-portada-box" style="background: <?= htmlspecialchars($colorFondo) ?>;">
                                <?php if ($tieneImagen): ?>
                                    <img src="<?= htmlspecialchars($j['imagen']) ?>" alt="<?= htmlspecialchars($j['titulo']) ?>" class="jg-portada-img" loading="lazy">
                                <?php else: ?>
                                    <span class="jg-portada-siglas"><?= htmlspecialchars($siglas) ?></span>
                                <?php endif; ?>
                            </div>
                        </a>

                        <div class="jg-card-body">
                            <a href="juego.php?id=<?= $jid ?>" class="jg-card-titulo-link">
                                <h2 class="jg-card-titulo"><?= htmlspecialchars($j['titulo']) ?></h2>
                            </a>

                            <span class="jg-badge-cat"><?= htmlspecialchars($j['categoria'] ?: 'General') ?></span>

                            <div class="jg-card-pie">
                                <span class="jg-stats">
                                    <strong><?= $nPosts ?></strong> publicaciones &middot; <strong><?= $nForos ?></strong> foros
                                </span>

                                <button
                                    type="button"
                                    class="jg-btn-seguir <?= $loSigue ? 'siguiendo' : '' ?>"
                                    data-juego-id="<?= $jid ?>"
                                    aria-pressed="<?= $loSigue ? 'true' : 'false' ?>"
                                >
                                    <?= $loSigue ? 'Siguiendo' : 'Seguir' ?>
                                </button>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>

            <?php if (count($juegos) > 6): ?>
                <div class="jg-cargar-mas-wrap">
                    <button type="button" id="btnCargarMasJuegos" class="jg-btn-cargar-mas">
                        Cargar más juegos
                    </button>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </main>

    <?php include 'includes/footer.php'; ?>

    <script src="js/juegos.js"></script>
</body>
</html>