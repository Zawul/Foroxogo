<?php
session_start();
require_once '../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../../login.php');
    exit;
}

$identificador = trim($_POST['identificador'] ?? '');
$password = $_POST['password'] ?? '';

if ($identificador === '' || $password === '') {
    header('Location: ../../login.php?error=campos');
    exit;
}

$stmt = $pdo->prepare("SELECT id, usuario, correo, password FROM usuarios WHERE correo = :id1 OR usuario = :id2 LIMIT 1");
$stmt->execute(['id1' => $identificador, 'id2' => $identificador]);
$usuario = $stmt->fetch();

if ($usuario && password_verify($password, $usuario['password'])) {
    $_SESSION['usuario_activo'] = [
        'id'      => (int)$usuario['id'],
        'usuario' => $usuario['usuario'],
        'correo'  => $usuario['correo']
    ];
    header('Location: ../../index.php');
    exit;
}

header('Location: ../../login.php?error=credenciales');
exit;