<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once '../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido.']);
    exit;
}

if (!isset($_SESSION['usuario_activo']['id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Debes iniciar sesión para seguir juegos.']);
    exit;
}

$uid = (int)$_SESSION['usuario_activo']['id'];$rawInput = file_get_contents('php://input');
$jsonData = json_decode($rawInput ?: '', true);
$juegoId = (int)($jsonData['juego_id'] ?? ($_POST['juego_id'] ?? 0));

if ($juegoId <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'ID de juego no válido.']);
    exit;
}

$stmtJuego =$pdo->prepare("SELECT id FROM juegos WHERE id = :jid LIMIT 1");
$stmtJuego->execute(['jid' =>$juegoId]);
if (!$stmtJuego->fetch()) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'El juego no existe.']);
    exit;
}

$stmtCheck =$pdo->prepare("
    SELECT id FROM juegos_seguidos
    WHERE usuario_id = :uid AND juego_id = :jid
    LIMIT 1
");
$stmtCheck->execute(['uid' => $uid, 'jid' =>$juegoId]);
$existe =$stmtCheck->fetch();

if ($existe) {
    $stmtDel =$pdo->prepare("DELETE FROM juegos_seguidos WHERE id = :id");
    $stmtDel->execute(['id' => (int)$existe['id']]);$seguido = false;
} else {
    $stmtIns =$pdo->prepare("
        INSERT IGNORE INTO juegos_seguidos (usuario_id, juego_id)
        VALUES (:uid, :jid)
    ");
    $stmtIns->execute(['uid' =>$uid, 'jid' => $juegoId]);$seguido = true;
}

$stmtTotal =$pdo->prepare("SELECT COUNT(*) FROM juegos_seguidos WHERE juego_id = :jid");
$stmtTotal->execute(['jid' =>$juegoId]);
$totalSeguidores = (int)$stmtTotal->fetchColumn();

echo json_encode([
    'ok'               => true,
    'juego_id'         => $juegoId,
    'seguido'          => $seguido,
    'total_seguidores' => $totalSeguidores,
]);