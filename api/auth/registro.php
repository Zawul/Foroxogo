<?php
session_start();
require_once dirname(__DIR__, 2) . '/api/config/db.php';
require_once dirname(__DIR__, 2) . '/includes/seguridad_password.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../../registro.php');
    exit;
}

$usuario = trim((string)($_POST['usuario'] ?? ''));
$correo = trim((string)($_POST['correo'] ?? ''));
$password = (string)($_POST['password'] ?? '');
$confirmar = (string)($_POST['confirmar_password'] ?? '');

if (mb_strlen($usuario, 'UTF-8') < 3 || !filter_var($correo, FILTER_VALIDATE_EMAIL) || mb_strlen($password, 'UTF-8') < 6 || $password !== $confirmar) {
    header('Location: ../../registro.php?error=datos');
    exit;
}

$stmtCheck = $pdo->prepare("SELECT id FROM usuarios WHERE usuario = :u OR correo = :c LIMIT 1");
$stmtCheck->execute(['u' => $usuario, 'c' => $correo]);
if ($stmtCheck->fetch()) {
    header('Location: ../../registro.php?error=existe');
    exit;
}

$passwordHash = fxHashearPassword($password);

$stmtIns = $pdo->prepare("
    INSERT INTO usuarios (usuario, correo, `PASSWORD`, rol, estado)
    VALUES (:usuario, :correo, :password, 'usuario', 'activo')
");
$stmtIns->execute([
    'usuario'  => $usuario,
    'correo'   => $correo,
    'password' => $passwordHash,
]);

$_SESSION['usuario_activo'] = [
    'id'      => (int)$pdo->lastInsertId(),
    'usuario' => $usuario,
    'correo'  => $correo,
    'avatar'  => '',
    'rol'     => 'usuario',
    'estado'  => 'activo',
];

header('Location: ../../index.php');
exit;