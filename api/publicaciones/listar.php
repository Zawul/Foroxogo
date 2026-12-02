<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once '../config/db.php';

$usuarioIdActivo = $_SESSION['usuario_activo']['id'] ?? null;
$busqueda = trim($_GET['q'] ?? '');
$juegoId = isset($_GET['juego_id']) ? (int)$_GET['juego_id'] : 0;
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 0;

$condiciones = [];
$params = ['uid' => $usuarioIdActivo];

if ($juegoId > 0) {
    $condiciones[] = "p.juego_id = :jid";
    $params['jid'] = $juegoId;
}

if ($busqueda !== '') {
    $like = '%' . $busqueda . '%';
    $condiciones[] = "(p.titulo LIKE :q1 OR p.contenido LIKE :q2 OR j.titulo LIKE :q3 OR u.usuario LIKE :q4)";
    $params['q1'] = $like;
    $params['q2'] = $like;
    $params['q3'] = $like;
    $params['q4'] = $like;
}

$whereSQL = !empty($condiciones) ? 'WHERE ' . implode(' AND ', $condiciones) : '';
$limitSQL = $limit > 0 ? "LIMIT {$limit}" : '';

$sql = "
    SELECT 
        p.id,
        p.titulo,
        p.contenido,
        p.fecha,
        u.usuario AS autor,
        j.id AS juego_id,
        j.titulo AS juego_nombre,
        COALESCE((SELECT SUM(v.tipo) FROM votos v WHERE v.publicacion_id = p.id), 0) AS total_votos,
        (SELECT COUNT(*) FROM comentarios c WHERE c.publicacion_id = p.id) AS total_comentarios,
        (SELECT v2.tipo FROM votos v2 WHERE v2.publicacion_id = p.id AND v2.usuario_id = :uid LIMIT 1) AS voto_usuario
    FROM publicaciones p
    INNER JOIN usuarios u ON p.usuario_id = u.id
    INNER JOIN juegos j ON p.juego_id = j.id
    {$whereSQL}
    ORDER BY p.fecha DESC, p.id DESC
    {$limitSQL}
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$publicaciones = $stmt->fetchAll();

foreach ($publicaciones as &$post) {
    $post['tiempo_relativo'] = tiempoRelativo($post['fecha']);
}

echo json_encode([
    'status' => 'ok',
    'publicaciones' => $publicaciones
], JSON_UNESCAPED_UNICODE);