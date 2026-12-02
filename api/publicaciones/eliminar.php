<?php
session_start();
require_once '../config/db.php';

if (!isset($_SESSION['usuario_activo'])) {
    header('Location: ../../login.php');
    exit;
}

$postId = (int)($_GET['id'] ?? 0);
$usuarioId = (int)$_SESSION['usuario_activo']['id'];

if ($postId > 0) {
    $stmt = $pdo->prepare("DELETE FROM publicaciones WHERE id = :pid AND usuario_id = :uid");
    $stmt->execute(['pid' => $postId, 'uid' => $usuarioId]);
}

$volver = $_SERVER['HTTP_REFERER'] ?? '../../publicaciones.php';
if (str_contains($volver, 'publicacion.php')) {
    header('Location: ../../publicaciones.php');
} else {
    header('Location: ' . $volver);
}
exit;