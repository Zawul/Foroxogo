<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once '../config/db.php';

$uidActual = isset($_SESSION['usuario_activo']['id']) ? (int)$_SESSION['usuario_activo']['id'] : 0;

$busqueda = trim($_GET['q'] ?? '');
$filtro = trim($_GET['filtro'] ?? 'Todos');
$orden = trim($_GET['orden'] ?? 'populares');
$offset = max(0, (int)($_GET['offset'] ?? 0));
$limit = min(24, max(1, (int)($_GET['limit'] ?? 6)));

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
    SELECT c.id, c.slug, c.nombre, c.descripcion, c.etiqueta, c.icono, c.icono_color,
           (SELECT COUNT(*) FROM comunidad_miembros cm WHERE cm.comunidad_id = c.id AND cm.expulsado = 0) AS total_miembros,
           (SELECT COUNT(*) FROM publicaciones p WHERE p.comunidad_id = c.id AND p.estado_moderacion != 'eliminada' AND DATE(p.fecha) = CURDATE()) AS pubs_hoy,
           $selectUnido
    FROM comunidades c
    WHERE " . implode(" AND ", $whereParts) . "
    ORDER BY $orderBy
    LIMIT :limit_plus OFFSET :offset_val
";

$stmt = $pdo->prepare($sql);
foreach ($params as $k => $v) {
    $stmt->bindValue(':' . $k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$stmt->bindValue(':limit_plus', $limit + 1, PDO::PARAM_INT);
$stmt->bindValue(':offset_val', $offset, PDO::PARAM_INT);
$stmt->execute();
$filas = $stmt->fetchAll();

$hayMas = count($filas) > $limit;
$filas = array_slice($filas, 0, $limit);

$items = array_map(function ($com) {
    $totalMiembros = (int)$com['total_miembros'];
    return [
        'id'           => (int)$com['id'],
        'slug'         => $com['slug'],
        'nombre'       => $com['nombre'],
        'descripcion'  => $com['descripcion'] ?? '',
        'etiqueta'     => $com['etiqueta'] ?: 'General',
        'siglas'       => mb_strtoupper(mb_substr($com['icono'] ?: $com['nombre'], 0, 2, 'UTF-8'), 'UTF-8'),
        'icono_color'  => $com['icono_color'] ?: '#8B5CF6',
        'miembros_fmt' => number_format($totalMiembros, 0, ',', '.'),
        'pubs_hoy'     => (int)$com['pubs_hoy'],
        'estoy_unido'  => !empty($com['estoy_unido']),
    ];
}, $filas);

echo json_encode([
    'ok'      => true,
    'items'   => $items,
    'hay_mas' => $hayMas,
]);