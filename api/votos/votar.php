<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'mensaje' => 'Método no permitido.']);
    exit;
}

$uid = (int)($_SESSION['usuario_activo']['id'] ?? 0);
if ($uid <= 0) {
    echo json_encode(['ok' => false, 'mensaje' => 'Inicia sesión para votar.']);
    exit;
}

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) {
    $data = $_POST;
}

$publicacionId = (int)($data['publicacion_id'] ?? 0);
$valorRaw = $data['tipo'] ?? ($data['voto'] ?? 0);
$tipo = ((int)$valorRaw > 0) ? 1 : (((int)$valorRaw < 0) ? -1 : 0);  

if ($publicacionId <= 0 || $tipo === 0) {
    echo json_encode(['ok' => false, 'mensaje' => 'Datos de voto no válidos.']);
    exit;
}

try {
    $stmtCheck = $pdo->prepare("SELECT id, tipo FROM votos WHERE publicacion_id = :pid AND usuario_id = :uid LIMIT 1");
    $stmtCheck->execute(['pid' => $publicacionId, 'uid' => $uid]);
    $existente = $stmtCheck->fetch();

    if ($existente) {
        if ((int)$existente['tipo'] === $tipo) {
            // Si pulsa la misma flecha otra vez, quita el voto
            $stmtDel = $pdo->prepare("DELETE FROM votos WHERE id = :id");
            $stmtDel->execute(['id' => (int)$existente['id']]);
        } else {
            // Cambia de flecha arriba a abajo o viceversa
            $stmtUpd = $pdo->prepare("UPDATE votos SET tipo = :tipo WHERE id = :id");
            $stmtUpd->execute(['tipo' => $tipo, 'id' => (int)$existente['id']]);
        }
    } else {
        $stmtIns = $pdo->prepare("INSERT INTO votos (publicacion_id, usuario_id, tipo) VALUES (:pid, :uid, :tipo)");
        $stmtIns->execute(['pid' => $publicacionId, 'uid' => $uid, 'tipo' => $tipo]);
    }

    $stmtSum = $pdo->prepare("SELECT COALESCE(SUM(tipo), 0) FROM votos WHERE publicacion_id = :pid");
    $stmtSum->execute(['pid' => $publicacionId]);
    $total = (int)$stmtSum->fetchColumn();

    echo json_encode(['ok' => true, 'total' => $total]);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'mensaje' => 'No se pudo registrar el voto.']);
}