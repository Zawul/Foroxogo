<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once '../config/db.php';

if (!isset($_SESSION['usuario_activo'])) {
    http_response_code(401);
    echo json_encode(['status' => 'unauthorized']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$postId = (int)($data['publicacion_id'] ?? 0);
$tipoNuevo = (int)($data['tipo'] ?? 0);
$usuarioId = (int)$_SESSION['usuario_activo']['id'];

if ($postId <= 0 || !in_array($tipoNuevo, [1, -1], true)) {
    http_response_code(400);
    echo json_encode(['status' => 'error']);
    exit;
}

$stmtCheck = $pdo->prepare("SELECT id, tipo FROM votos WHERE publicacion_id = :pid AND usuario_id = :uid LIMIT 1");
$stmtCheck->execute(['pid' => $postId, 'uid' => $usuarioId]);
$existente = $stmtCheck->fetch();

$votoActual = 0;

if ($existente) {
    if ((int)$existente['tipo'] === $tipoNuevo) {
        $pdo->prepare("DELETE FROM votos WHERE id = :id")->execute(['id' => $existente['id']]);
        $votoActual = 0;
    } else {
        $pdo->prepare("UPDATE votos SET tipo = :tipo WHERE id = :id")->execute(['tipo' => $tipoNuevo, 'id' => $existente['id']]);
        $votoActual = $tipoNuevo;
    }
} else {
    $pdo->prepare("INSERT INTO votos (publicacion_id, usuario_id, tipo) VALUES (:pid, :uid, :tipo)")
        ->execute(['pid' => $postId, 'uid' => $usuarioId, 'tipo' => $tipoNuevo]);
    $votoActual = $tipoNuevo;
}

$stmtTotal = $pdo->prepare("SELECT COALESCE(SUM(tipo), 0) AS total FROM votos WHERE publicacion_id = :pid");
$stmtTotal->execute(['pid' => $postId]);
$total = (int)$stmtTotal->fetch()['total'];

echo json_encode([
    'status'      => 'ok',
    'total_votos' => $total,
    'voto_actual' => $votoActual
]);