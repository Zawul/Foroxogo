<?php
session_start();
require_once '../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../../registro.php');
    exit;
}

$usuario = trim($_POST['usuario'] ?? '');
$correo = trim($_POST['correo'] ?? '');
$password = $_POST['password'] ?? '';
$confirmar = $_POST['confirmar_password'] ?? '';

if ($usuario === '' || $correo === '' || $password === '' || $password !== $confirmar) {
    header('Location: ../../registro.php?error=datos');
    exit;
}

$stmtCheck = $pdo->prepare("SELECT id FROM usuarios WHERE usuario = :u OR correo = :c LIMIT 1");
$stmtCheck->execute(['u' => $usuario, 'c' => $correo]);

if ($stmtCheck->fetch()) {
    header('Location: ../../registro.php?error=existe');
    exit;
}

$hash = password_hash($password, PASSWORD_DEFAULT);
$stmtInsert = $pdo->prepare("INSERT INTO usuarios (usuario, correo, password) VALUES (:u, :c, :p)");
$stmtInsert->execute(['u' => $usuario, 'c' => $correo, 'p' => $hash]);

$_SESSION['usuario_activo'] = [
    'id'      => (int)$pdo->lastInsertId(),
    'usuario' => $usuario,
    'correo'  => $correo
];

header('Location: ../../index.php');
exit;