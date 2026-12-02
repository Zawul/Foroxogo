<?php
header('Content-Type: application/json; charset=utf-8');
require_once '../config/db.php';

$postId = (int)($_GET['publicacion_id'] ?? 0);

if ($postId <= 0) {
    http_response_code(400);
    echo json_encode([
        'status' => 'error',
        'message' => 'ID de publicación no válido'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$stmt = $pdo->prepare("
    SELECT 
        c.id,
        c.publicacion_id,
        c.parent_comment_id,
        c.contenido,
        c.fecha,
        u.usuario AS autor
    FROM comentarios c
    INNER JOIN usuarios u ON c.usuario_id = u.id
    WHERE c.publicacion_id = :pid
    ORDER BY c.fecha ASC, c.id ASC
");
$stmt->execute(['pid' => $postId]);
$comentarios = $stmt->fetchAll();

foreach ($comentarios as &$c) {
    $c['id'] = (int)$c['id'];
    $c['publicacion_id'] = (int)$c['publicacion_id'];
    $c['parent_comment_id'] = $c['parent_comment_id'] !== null ? (int)$c['parent_comment_id'] : null;
    $c['tiempo_relativo'] = tiempoRelativo($c['fecha']);
}
unset($c);

function construirArbolComentarios(array $elementos, ?int $parentId = null): array {
    $rama = [];
    foreach ($elementos as $elemento) {
        if ($elemento['parent_comment_id'] === $parentId) {
            $hijos = construirArbolComentarios($elementos, $elemento['id']);
            $elemento['respuestas'] = $hijos;
            $rama[] = $elemento;
        }
    }
    return $rama;
}

echo json_encode([
    'status' => 'ok',
    'total' => count($comentarios),
    'comentarios' => construirArbolComentarios($comentarios, null)
], JSON_UNESCAPED_UNICODE);