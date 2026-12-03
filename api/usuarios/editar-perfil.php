<?php
session_start();
require_once '../config/db.php';

if (!isset($_SESSION['usuario_activo'])) {
    header('Location: ../../login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../../perfil.php');
    exit;
}

$uid = (int)$_SESSION['usuario_activo']['id'];
$nuevoUsuario = trim($_POST['usuario'] ?? '');
$bio = trim($_POST['bio'] ?? '');
$avatarUrl = trim($_POST['avatar_url'] ?? '');
$nuevaPassword = $_POST['nueva_password'] ?? '';
$eliminarAvatar = isset($_POST['eliminar_avatar']);
$redirBase = (isset($_POST['origen']) && $_POST['origen'] === 'pagina')
    ? '../../editar-perfil.php'
    : '../../perfil.php';

if ($nuevoUsuario === '' || mb_strlen($nuevoUsuario, 'UTF-8') < 3) {
    header('Location: ' . $redirBase . '?error=usuario_invalido');
    exit;
}

$stmtCheck = $pdo->prepare("SELECT id FROM usuarios WHERE usuario = :u AND id != :uid LIMIT 1");
$stmtCheck->execute(['u' => $nuevoUsuario, 'uid' => $uid]);
if ($stmtCheck->fetch()) {
    header('Location: ' . $redirBase . '?error=usuario_ocupado');
    exit;
}

$stmtActual = $pdo->prepare("SELECT avatar FROM usuarios WHERE id = :uid LIMIT 1");
$stmtActual->execute(['uid' => $uid]);
$actual = $stmtActual->fetch();
$avatarFinal = $actual['avatar'] ?? null;

if ($eliminarAvatar) {
    $avatarFinal = null;
}

if (isset($_FILES['avatar_file']) && $_FILES['avatar_file']['error'] === UPLOAD_ERR_OK) {
    $tmpName = $_FILES['avatar_file']['tmp_name'];
    $mime = mime_content_type($tmpName);
    $permitidos = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif'
    ];

    if (!isset($permitidos[$mime])) {
        header('Location: ' . $redirBase . '?error=formato_imagen');
        exit;
    }

    $dirAvatars = __DIR__ . '/../../img/avatars';
    if (!is_dir($dirAvatars)) {
        mkdir($dirAvatars, 0775, true);
    }

    $nombreArchivo = 'avatar_' . $uid . '_' . time() . '.' . $permitidos[$mime];
    if (move_uploaded_file($tmpName, $dirAvatars . '/' . $nombreArchivo)) {
        $avatarFinal = 'img/avatars/' . $nombreArchivo;
    }
} elseif ($avatarUrl !== '') {
    $avatarFinal = $avatarUrl;
}

$bioFinal = $bio !== '' ? $bio : null;

if ($nuevaPassword !== '') {
    $hash = password_hash($nuevaPassword, PASSWORD_DEFAULT);
    $stmtUpdate = $pdo->prepare("UPDATE usuarios SET usuario = :u, avatar = :a, bio = :b, password = :p WHERE id = :uid");
    $stmtUpdate->execute([
        'u'   => $nuevoUsuario,
        'a'   => $avatarFinal,
        'b'   => $bioFinal,
        'p'   => $hash,
        'uid' => $uid
    ]);
} else {
    $stmtUpdate = $pdo->prepare("UPDATE usuarios SET usuario = :u, avatar = :a, bio = :b WHERE id = :uid");
    $stmtUpdate->execute([
        'u'   => $nuevoUsuario,
        'a'   => $avatarFinal,
        'b'   => $bioFinal,
        'uid' => $uid
    ]);
}

$_SESSION['usuario_activo']['usuario'] = $nuevoUsuario;
$_SESSION['usuario_activo']['avatar'] = $avatarFinal;

header('Location: ../../perfil.php?ok=1');
exit;