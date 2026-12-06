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
$origen = $_POST['origen'] ?? '';
$rutaErrorBase = ($origen === 'pagina') ? '../../editar-perfil.php' : '../../perfil.php';
$sepError = str_contains($rutaErrorBase, '?') ? '&' : '?';

$nuevoUsuario = trim($_POST['usuario'] ?? '');
$nuevoCorreo = trim($_POST['correo'] ?? '');
$bio = trim($_POST['bio'] ?? '');
$avatarUrl = trim($_POST['avatar_url'] ?? '');
$passwordActual = $_POST['password_actual'] ?? '';
$nuevaPassword = $_POST['nueva_password'] ?? '';
$repetirPassword = $_POST['repetir_password'] ?? '';
$eliminarAvatar = isset($_POST['eliminar_avatar']);

$mostrarComunidadesPerfil = isset($_POST['mostrar_comunidades_perfil']) ? 1 : 0;
$mostrarInsigniasPerfil = isset($_POST['mostrar_insignias_perfil']) ? 1 : 0;

$ocultasRaw = $_POST['comunidades_ocultas'] ?? [];
$idsOcultas = [];
if (is_array($ocultasRaw)) {
    foreach ($ocultasRaw as $idRaw) {
        $idInt = (int)$idRaw;
        if ($idInt > 0) {
            $idsOcultas[$idInt] = true;
        }
    }
}

if ($nuevoUsuario === '' || mb_strlen($nuevoUsuario, 'UTF-8') < 3) {
    header('Location: ' . $rutaErrorBase . $sepError . 'error=usuario_invalido');
    exit;
}

if ($nuevoCorreo === '' || !filter_var($nuevoCorreo, FILTER_VALIDATE_EMAIL)) {
    header('Location: ' . $rutaErrorBase . $sepError . 'error=correo_invalido');
    exit;
}

$stmtCheckUser = $pdo->prepare("SELECT id FROM usuarios WHERE usuario = :u AND id != :uid LIMIT 1");
$stmtCheckUser->execute(['u' => $nuevoUsuario, 'uid' => $uid]);
if ($stmtCheckUser->fetch()) {
    header('Location: ' . $rutaErrorBase . $sepError . 'error=usuario_ocupado');
    exit;
}

$stmtCheckCorreo = $pdo->prepare("SELECT id FROM usuarios WHERE correo = :c AND id != :uid LIMIT 1");
$stmtCheckCorreo->execute(['c' => $nuevoCorreo, 'uid' => $uid]);
if ($stmtCheckCorreo->fetch()) {
    header('Location: ' . $rutaErrorBase . $sepError . 'error=correo_ocupado');
    exit;
}

$stmtActual = $pdo->prepare("SELECT avatar, password FROM usuarios WHERE id = :uid LIMIT 1");
$stmtActual->execute(['uid' => $uid]);
$actual = $stmtActual->fetch();

if (!$actual) {
    header('Location: ../../login.php');
    exit;
}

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
        header('Location: ' . $rutaErrorBase . $sepError . 'error=formato_imagen');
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

$bioFinal = $bio !== '' ? mb_substr($bio, 0, 280, 'UTF-8') : null;

$quiereCambiarPassword = ($passwordActual !== '' || $nuevaPassword !== '' || $repetirPassword !== '');
$nuevoHashPassword = null;

if ($quiereCambiarPassword) {
    if ($passwordActual === '' || $nuevaPassword === '' || $repetirPassword === '') {
        header('Location: ' . $rutaErrorBase . $sepError . 'error=password_incompleta');
        exit;
    }

    if (!password_verify($passwordActual, (string)$actual['password'])) {
        header('Location: ' . $rutaErrorBase . $sepError . 'error=password_actual_mal');
        exit;
    }

    if (strlen($nuevaPassword) < 6) {
        header('Location: ' . $rutaErrorBase . $sepError . 'error=password_corta');
        exit;
    }

    if ($nuevaPassword !== $repetirPassword) {
        header('Location: ' . $rutaErrorBase . $sepError . 'error=password_no_coincide');
        exit;
    }

    $nuevoHashPassword = password_hash($nuevaPassword, PASSWORD_DEFAULT);
}

$pdo->beginTransaction();
try {
    if ($nuevoHashPassword !== null) {
        $stmtUpdate = $pdo->prepare("
            UPDATE usuarios
            SET usuario = :u, correo = :c, avatar = :a, bio = :b, password = :p,
                mostrar_comunidades_perfil = :mc, mostrar_insignias_perfil = :mi
            WHERE id = :uid
        ");
        $stmtUpdate->execute([
            'u'   => $nuevoUsuario,
            'c'   => $nuevoCorreo,
            'a'   => $avatarFinal,
            'b'   => $bioFinal,
            'p'   => $nuevoHashPassword,
            'mc'  => $mostrarComunidadesPerfil,
            'mi'  => $mostrarInsigniasPerfil,
            'uid' => $uid
        ]);
    } else {
        $stmtUpdate = $pdo->prepare("
            UPDATE usuarios
            SET usuario = :u, correo = :c, avatar = :a, bio = :b,
                mostrar_comunidades_perfil = :mc, mostrar_insignias_perfil = :mi
            WHERE id = :uid
        ");
        $stmtUpdate->execute([
            'u'   => $nuevoUsuario,
            'c'   => $nuevoCorreo,
            'a'   => $avatarFinal,
            'b'   => $bioFinal,
            'mc'  => $mostrarComunidadesPerfil,
            'mi'  => $mostrarInsigniasPerfil,
            'uid' => $uid
        ]);
    }

    // Actualizar visibilidad individual de cada membresía del usuario
    $stmtMisComs = $pdo->prepare("SELECT comunidad_id FROM comunidad_miembros WHERE usuario_id = :uid");
    $stmtMisComs->execute(['uid' => $uid]);
    $misComIds = $stmtMisComs->fetchAll(PDO::FETCH_COLUMN);

    $stmtVis = $pdo->prepare("
        UPDATE comunidad_miembros
        SET visible_en_perfil = :vis
        WHERE comunidad_id = :cid AND usuario_id = :uid
    ");
    foreach ($misComIds as $cidItem) {
        $cidInt = (int)$cidItem;
        $visible = isset($idsOcultas[$cidInt]) ? 0 : 1;
        $stmtVis->execute([
            'vis' => $visible,
            'cid' => $cidInt,
            'uid' => $uid
        ]);
    }

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    header('Location: ' . $rutaErrorBase . $sepError . 'error=general');
    exit;
}

$_SESSION['usuario_activo']['usuario'] = $nuevoUsuario;
$_SESSION['usuario_activo']['correo'] = $nuevoCorreo;
$_SESSION['usuario_activo']['avatar'] = $avatarFinal;

header('Location: ../../perfil.php?ok=1');
exit;