<?php
header('Content-Type: application/json; charset=utf-8');
require_once '../config/db.php';

$busqueda = trim($_GET['q'] ?? '');

if ($busqueda !== '') {
    $like = '%' . $busqueda . '%';
    $stmt = $pdo->prepare("
        SELECT 
            j.id,
            j.titulo,
            j.categoria,
            j.descripcion,
            j.imagen,
            j.fecha_lanzamiento,
            COUNT(p.id) AS total_publicaciones
        FROM juegos j
        LEFT JOIN publicaciones p ON p.juego_id = j.id
        WHERE j.titulo LIKE :q1
           OR j.categoria LIKE :q2
           OR j.descripcion LIKE :q3
        GROUP BY j.id
        ORDER BY total_publicaciones DESC, j.titulo ASC
    ");
    $stmt->execute([
        'q1' => $like,
        'q2' => $like,
        'q3' => $like
    ]);
} else {
    $stmt = $pdo->query("
        SELECT 
            j.id,
            j.titulo,
            j.categoria,
            j.descripcion,
            j.imagen,
            j.fecha_lanzamiento,
            COUNT(p.id) AS total_publicaciones
        FROM juegos j
        LEFT JOIN publicaciones p ON p.juego_id = j.id
        GROUP BY j.id
        ORDER BY total_publicaciones DESC, j.titulo ASC
    ");
}

$juegos = $stmt->fetchAll();

echo json_encode([
    'status' => 'ok',
    'juegos' => $juegos
], JSON_UNESCAPED_UNICODE);