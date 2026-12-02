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
$avatarUrl = trim($_POST['avatar_url'] ?? '');
$nuevaPassword = $_POST['nueva_password'] ?? '';
$eliminarAvatar = isset($_POST['eliminar_avatar']);

if ($nuevoUsuario === '' || mb_strlen($nuevoUsuario) < 3) {
    header('Location: ../../perfil.php?error=usuario_invalido');
    exit;
}

// Comprobar que el nombre de usuario no lo use otra persona
$stmtCheck = $pdo->prepare("SELECT id FROM usuarios WHERE usuario = :u AND id != :uid LIMIT 1");
$stmtCheck->execute(['u' => $nuevoUsuario, 'uid' => $uid]);
if ($stmtCheck->fetch()) {
    header('Location: ../../perfil.php?error=usuario_ocupado');
    exit;
}

// Obtener datos actuales
$stmtActual = $pdo->prepare("SELECT avatar FROM usuarios WHERE id = :uid LIMIT 1");
$stmtActual->execute(['uid' => $uid]);
$actual = $stmtActual->fetch();
$avatarFinal = $actual['avatar'] ?? null;

if ($eliminarAvatar) {
    $avatarFinal = null;
}

// Subida de imagen local si se seleccionó un archivo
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
        header('Location: ../../perfil.php?error=formato_imagen');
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

if ($nuevaPassword !== '') {
    $hash = password_hash($nuevaPassword, PASSWORD_DEFAULT);
    $stmtUpdate = $pdo->prepare("UPDATE usuarios SET usuario = :u, avatar = :a, password = :p WHERE id = :uid");
    $stmtUpdate->execute([
        'u'   => $nuevoUsuario,
        'a'   => $avatarFinal,
        'p'   => $hash,
        'uid' => $uid
    ]);
} else {
    $stmtUpdate = $pdo->prepare("UPDATE usuarios SET usuario = :u, avatar = :a WHERE id = :uid");
    $stmtUpdate->execute([
        'u'   => $nuevoUsuario,
        'a'   => $avatarFinal,
        'uid' => $uid
    ]);
}

// Actualizar la sesión activa
$_SESSION['usuario_activo']['usuario'] = $nuevoUsuario;
$_SESSION['usuario_activo']['avatar'] = $avatarFinal;

header('Location: ../../perfil.php?ok=1');
exit;