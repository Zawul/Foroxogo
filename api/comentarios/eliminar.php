<?php
session_start();
require_once '../config/db.php';

if (!isset($_SESSION['usuario_activo'])) {
    header('Location: ../../login.php');
    exit;
}

$comentarioId = (int)($_GET['id'] ?? 0);
$postId = (int)($_GET['post_id'] ?? 0);
$usuarioId = (int)$_SESSION['usuario_activo']['id'];

if ($comentarioId > 0) {
    $stmt = $pdo->prepare("DELETE FROM comentarios WHERE id = :cid AND usuario_id = :uid");
    $stmt->execute(['cid' => $comentarioId, 'uid' => $usuarioId]);
}

header("Location: ../../publicacion.php?id={$postId}");
exit;