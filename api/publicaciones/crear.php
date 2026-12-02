<?php
session_start();
require_once '../config/db.php';

if (!isset($_SESSION['usuario_activo'])) {
    header('Location: ../../login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../../crear-publicacion.php');
    exit;
}

$usuarioId = (int)$_SESSION['usuario_activo']['id'];
$juegoId = (int)($_POST['juego_id'] ?? 0);
$titulo = trim($_POST['titulo'] ?? '');
$contenido = trim($_POST['contenido'] ?? '');

if ($juegoId <= 0 || $titulo === '' || $contenido === '') {
    header('Location: ../../crear-publicacion.php?error=campos');
    exit;
}

$stmt = $pdo->prepare("INSERT INTO publicaciones (usuario_id, juego_id, titulo, contenido) VALUES (:uid, :jid, :t, :c)");
$stmt->execute([
    'uid' => $usuarioId,
    'jid' => $juegoId,
    't'   => $titulo,
    'c'   => $contenido
]);

$nuevoId = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO votos (publicacion_id, usuario_id, tipo) VALUES (:pid, :uid, 1)")
    ->execute(['pid' => $nuevoId, 'uid' => $usuarioId]);

header('Location: ../../publicaciones.php');
exit;