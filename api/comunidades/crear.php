<?php
session_start();
require_once '../config/db.php';

if (!isset($_SESSION['usuario_activo']['id'])) {
    header('Location: ../../login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../../crear-comunidad.php');
    exit;
}

$uid = (int)$_SESSION['usuario_activo']['id'];
$nombre = trim($_POST['nombre'] ?? '');
$slug = strtolower(trim($_POST['slug'] ?? ''));
$slug = preg_replace('/[^a-z0-9\-]/', '', $slug);
$icono = mb_strtoupper(trim($_POST['icono'] ?? 'FX'), 'UTF-8');
$descripcion = trim($_POST['descripcion'] ?? '');
$normasRaw = trim($_POST['normas'] ?? '');
$esPrivada = isset($_POST['es_privada']) ? 1 : 0;

if ($nombre === '' || $slug === '') {
    header('Location: ../../crear-comunidad.php?error=campos');
    exit;
}

$stmtCheck = $pdo->prepare("SELECT id FROM comunidades WHERE slug = :slug LIMIT 1");
$stmtCheck->execute(['slug' => $slug]);
if ($stmtCheck->fetch()) {
    header('Location: ../../crear-comunidad.php?error=slug_ocupado');
    exit;
}

$pdo->beginTransaction();
try {
    $stmtCom = $pdo->prepare("
        INSERT INTO comunidades (slug, nombre, descripcion, icono, es_privada, creador_id)
        VALUES (:slug, :nombre, :desc, :icono, :privada, :creador)
    ");
    $stmtCom->execute([
        'slug'    => $slug,
        'nombre'  => mb_substr($nombre, 0, 100, 'UTF-8'),
        'desc'    => $descripcion !== '' ? $descripcion : null,
        'icono'   => mb_substr($icono !== '' ? $icono : 'FX', 0, 4, 'UTF-8'),
        'privada' => $esPrivada,
        'creador' => $uid,
    ]);
    $cid = (int)$pdo->lastInsertId();

    $pdo->prepare("INSERT INTO comunidad_miembros (comunidad_id, usuario_id, rol) VALUES (:cid, :uid, 'creador')")
        ->execute(['cid' => $cid, 'uid' => $uid]);

    if ($normasRaw !== '') {
        $lineas = preg_split('/\r\n|\r|\n/', $normasRaw);
        $stmtNorma = $pdo->prepare("INSERT INTO comunidad_normas (comunidad_id, orden_num, texto) VALUES (:cid, :ord, :txt)");
        $orden = 1;
        foreach ($lineas as $linea) {
            $txt = trim($linea);
            if ($txt !== '') {
                $stmtNorma->execute(['cid' => $cid, 'ord' => $orden++, 'txt' => mb_substr($txt, 0, 255, 'UTF-8')]);
            }
        }
    }

    $pdo->commit();
    header('Location: ../../foro.php?f=' . urlencode($slug));
    exit;
} catch (Throwable $e) {
    $pdo->rollBack();
    header('Location: ../../crear-comunidad.php?error=campos');
    exit;
}