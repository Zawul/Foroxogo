<?php
session_start();
require_once '../config/db.php';

if (!isset($_SESSION['usuario_activo'])) {
    header('Location: ../../login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../../publicaciones.php');
    exit;
}

$usuarioId = (int)$_SESSION['usuario_activo']['id'];
$postId = (int)($_POST['publicacion_id'] ?? 0);
$parentId = isset($_POST['parent_comment_id']) && $_POST['parent_comment_id'] !== '' ? (int)$_POST['parent_comment_id'] : null;
$contenido = trim($_POST['contenido'] ?? '');

if ($postId > 0 && $contenido !== '') {
    $stmt = $pdo->prepare("INSERT INTO comentarios (publicacion_id, usuario_id, parent_comment_id, contenido) VALUES (:pid, :uid, :parent, :c)");
    $stmt->execute([
        'pid'    => $postId,
        'uid'    => $usuarioId,
        'parent' => $parentId,
        'c'      => $contenido
    ]);
}

header("Location: ../../publicacion.php?id={$postId}");
exit;