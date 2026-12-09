<?php
session_start();
require_once dirname(__DIR__, 2) . '/api/config/db.php';
require_once dirname(__DIR__, 2) . '/includes/seguridad_password.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../../login.php');
    exit;
}

$identificador = trim((string)($_POST['usuario'] ?? $_POST['usuario_correo'] ?? ''));
$password = (string)($_POST['password'] ?? '');

if ($identificador === '' || $password === '') {
    header('Location: ../../login.php?error=credenciales');
    exit;
}

$stmt = $pdo->prepare("
    SELECT id, usuario, correo, `PASSWORD`, avatar, rol, estado
    FROM usuarios
    WHERE usuario = :u OR correo = :c
    LIMIT 1
");
$stmt->execute([
    'u' => $identificador,
    'c' => $identificador,
]);
$user = $stmt->fetch();

if (!$user || !fxVerificarPassword($password, (string)($user['PASSWORD'] ?? ''))) {
    header('Location: ../../login.php?error=credenciales');
    exit;
}

$estadoUser = strtolower((string)($user['estado'] ?? 'activo'));
if ($estadoUser === 'suspendido') {
    header('Location: ../../login.php?error=suspendido');
    exit;
}

if (fxPasswordNecesitaRehash((string)$user['PASSWORD'])) {
    $nuevoHash = fxHashearPassword($password);
    $pdo->prepare("UPDATE usuarios SET `PASSWORD` = :pass WHERE id = :id LIMIT 1")
        ->execute(['pass' => $nuevoHash, 'id' => (int)$user['id']]);
}

session_regenerate_id(true);
$_SESSION['usuario_activo'] = [
    'id'      => (int)$user['id'],
    'usuario' => (string)$user['usuario'],
    'correo'  => (string)($user['correo'] ?? ''),
    'avatar'  => (string)($user['avatar'] ?? ''),
    'rol'     => strtolower((string)($user['rol'] ?? 'usuario')),
    'estado'  => $estadoUser,
];

header('Location: ../../index.php');
exit;