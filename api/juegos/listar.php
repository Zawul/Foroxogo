<?php
header('Content-Type: application/json; charset=utf-8');
require_once '../config/db.php';

try {
    $stmt =$pdo->query("
        SELECT id, titulo, categoria, imagen, fecha_lanzamiento
        FROM juegos
        ORDER BY titulo ASC
    ");
    $juegos =$stmt->fetchAll();

    echo json_encode([
        'ok' => true,
        'juegos' => $juegos,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'juegos' => [],
    ]);
}