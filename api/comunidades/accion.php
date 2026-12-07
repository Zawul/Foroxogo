<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once '../config/db.php';

if (!isset($_SESSION['usuario_activo']['id'])) {
    echo json_encode(['ok' => false, 'error' => 'Debes iniciar sesión.', 'mensaje' => 'Debes iniciar sesión para reportar.']);
    exit;
}

$uid = (int)$_SESSION['usuario_activo']['id'];
$input = json_decode(file_get_contents('php://input'), true) ?? [];
$cid = (int)($input['comunidad_id'] ?? 0);
$accion = $input['accion'] ?? '';
$targetId = (int)($input['target_id'] ?? 0);

if ($accion === '') {
    echo json_encode(['ok' => false, 'error' => 'Parámetros inválidos.', 'mensaje' => 'Acción no válida.']);
    exit;
}

if ($accion === 'reportar_publicacion') {
    $pid = (int)($input['publicacion_id'] ?? $input['post_id'] ?? $targetId);
    $motivo = trim((string)($input['motivo'] ?? 'Contenido reportado desde el detalle de publicación'));
    if ($motivo === '') {
        $motivo = 'Contenido reportado desde el detalle de publicación';
    }
    $motivoCorto = mb_substr($motivo, 0, 255, 'UTF-8');

    if ($pid <= 0) {
        echo json_encode(['ok' => false, 'error' => 'Publicación no válida.', 'mensaje' => 'Publicación no válida.']);
        exit;
    }

    $stmtPub = $pdo->prepare("SELECT id, comunidad_id FROM publicaciones WHERE id = :pid LIMIT 1");
    $stmtPub->execute(['pid' => $pid]);
    $pub = $stmtPub->fetch();

    if (!$pub) {
        echo json_encode(['ok' => false, 'error' => 'Publicación no encontrada.', 'mensaje' => 'La publicación no existe.']);
        exit;
    }

    $comIdPub = !empty($pub['comunidad_id']) ? (int)$pub['comunidad_id'] : null;

    $stmtDup = $pdo->prepare("
        SELECT id FROM comunidad_reportes
        WHERE publicacion_id = :pid AND usuario_id = :uid AND estado = 'pendiente'
        LIMIT 1
    ");
    $stmtDup->execute(['pid' => $pid, 'uid' => $uid]);
    if ($stmtDup->fetch()) {
        echo json_encode(['ok' => true, 'mensaje' => 'Ya has reportado esta publicación y está pendiente de revisión.']);
        exit;
    }

    $stmtInsRep = $pdo->prepare("
        INSERT INTO comunidad_reportes (publicacion_id, comunidad_id, usuario_id, motivo, estado, creado_en)
        VALUES (:pid, :cid, :uid, :motivo, 'pendiente', NOW())
    ");
    $stmtInsRep->execute([
        'pid'    => $pid,
        'cid'    => $comIdPub,
        'uid'    => $uid,
        'motivo' => $motivoCorto,
    ]);

    if ($comIdPub !== null) {
        $stmtRepCom = $pdo->prepare("
            INSERT INTO reportes (comunidad_id, publicacion_id, comentario_id, reportado_por, motivo, detalle, estado, fecha_reporte)
            VALUES (:cid, :pid, NULL, :uid, :motivo, :detalle, 'pendiente', NOW())
        ");
        $stmtRepCom->execute([
            'cid'     => $comIdPub,
            'pid'     => $pid,
            'uid'     => $uid,
            'motivo'  => mb_substr($motivo, 0, 80, 'UTF-8'),
            'detalle' => $motivoCorto,
        ]);
    }

    echo json_encode(['ok' => true, 'mensaje' => 'Publicación reportada correctamente.']);
    exit;
}

if ($cid <= 0) {
    echo json_encode(['ok' => false, 'error' => 'Parámetros inválidos.']);
    exit;
}

$stmtCom = $pdo->prepare("SELECT id, creador_id FROM comunidades WHERE id = :cid LIMIT 1");
$stmtCom->execute(['cid' => $cid]);
$com = $stmtCom->fetch();
if (!$com) {
    echo json_encode(['ok' => false, 'error' => 'Comunidad no encontrada.']);
    exit;
}

$stmtMem = $pdo->prepare("SELECT rol, expulsado FROM comunidad_miembros WHERE comunidad_id = :cid AND usuario_id = :uid LIMIT 1");
$stmtMem->execute(['cid' => $cid, 'uid' => $uid]);
$mem = $stmtMem->fetch();

if ($accion === 'toggle_unirse') {
    if ($mem && (int)$mem['expulsado'] === 1) {
        echo json_encode(['ok' => false, 'error' => 'Has sido expulsado de esta comunidad.']);
        exit;
    }
    if ($mem) {
        if ($mem['rol'] === 'creador') {
            echo json_encode(['ok' => false, 'error' => 'El creador no puede abandonar su comunidad.']);
            exit;
        }
        $pdo->prepare("DELETE FROM comunidad_miembros WHERE comunidad_id = :cid AND usuario_id = :uid")->execute(['cid' => $cid, 'uid' => $uid]);
        echo json_encode(['ok' => true, 'unido' => false]);
    } else {
        $pdo->prepare("INSERT INTO comunidad_miembros (comunidad_id, usuario_id, rol) VALUES (:cid, :uid, 'miembro')")->execute(['cid' => $cid, 'uid' => $uid]);
        echo json_encode(['ok' => true, 'unido' => true]);
    }
    exit;
}

// A partir de aquí se requiere rol de creador o moderador
if (!$mem || (int)$mem['expulsado'] === 1 || !in_array($mem['rol'], ['creador', 'moderador'], true)) {
    echo json_encode(['ok' => false, 'error' => 'No tienes permisos de moderación.']);
    exit;
}

$esCreador = $mem['rol'] === 'creador';

switch ($accion) {
    case 'fijar_post':
        $pdo->prepare("UPDATE publicaciones SET fijada = 1 - fijada WHERE id = :id AND comunidad_id = :cid")->execute(['id' => $targetId, 'cid' => $cid]);
        echo json_encode(['ok' => true]);
        break;

    case 'bloquear_comentarios':
        $pdo->prepare("UPDATE publicaciones SET comentarios_bloqueados = 1 - comentarios_bloqueados WHERE id = :id AND comunidad_id = :cid")->execute(['id' => $targetId, 'cid' => $cid]);
        echo json_encode(['ok' => true]);
        break;

    case 'aprobar_post':
        $pdo->prepare("UPDATE publicaciones SET estado_moderacion = 'aprobada' WHERE id = :id AND comunidad_id = :cid")->execute(['id' => $targetId, 'cid' => $cid]);
        $pdo->prepare("UPDATE reportes SET estado = 'descartado' WHERE publicacion_id = :id AND comunidad_id = :cid")->execute(['id' => $targetId, 'cid' => $cid]);
        echo json_encode(['ok' => true]);
        break;

    case 'eliminar_post':
        $pdo->prepare("UPDATE publicaciones SET estado_moderacion = 'eliminada' WHERE id = :id AND comunidad_id = :cid")->execute(['id' => $targetId, 'cid' => $cid]);
        $pdo->prepare("UPDATE reportes SET estado = 'resuelto' WHERE publicacion_id = :id AND comunidad_id = :cid")->execute(['id' => $targetId, 'cid' => $cid]);
        echo json_encode(['ok' => true]);
        break;

    case 'eliminar_comentario':
        $pdo->prepare("DELETE FROM comentarios WHERE id = :id")->execute(['id' => $targetId]);
        $pdo->prepare("UPDATE reportes SET estado = 'resuelto' WHERE comentario_id = :id AND comunidad_id = :cid")->execute(['id' => $targetId, 'cid' => $cid]);
        echo json_encode(['ok' => true]);
        break;

    case 'aprobar_reporte':
        $stmtR = $pdo->prepare("SELECT publicacion_id, comentario_id FROM reportes WHERE id = :id AND comunidad_id = :cid LIMIT 1");
        $stmtR->execute(['id' => $targetId, 'cid' => $cid]);
        $rep = $stmtR->fetch();
        if ($rep) {
            if (!empty($rep['publicacion_id'])) {
                $pdo->prepare("UPDATE reportes SET estado = 'descartado' WHERE publicacion_id = :pid AND comunidad_id = :cid")->execute(['pid' => $rep['publicacion_id'], 'cid' => $cid]);
            } elseif (!empty($rep['comentario_id'])) {
                $pdo->prepare("UPDATE reportes SET estado = 'descartado' WHERE comentario_id = :cid_rep AND comunidad_id = :cid")->execute(['cid_rep' => $rep['comentario_id'], 'cid' => $cid]);
            }
        }
        echo json_encode(['ok' => true]);
        break;

    case 'expulsar_usuario':
        if ($targetId === (int)$com['creador_id'] || $targetId === $uid) {
            echo json_encode(['ok' => false, 'error' => 'No puedes expulsar a este usuario.']);
            exit;
        }
        $pdo->prepare("
            INSERT INTO comunidad_miembros (comunidad_id, usuario_id, rol, expulsado)
            VALUES (:cid, :uid, 'miembro', 1)
            ON DUPLICATE KEY UPDATE expulsado = 1, rol = 'miembro'
        ")->execute(['cid' => $cid, 'uid' => $targetId]);
        echo json_encode(['ok' => true]);
        break;

    case 'silenciar_usuario':
        if ($targetId === (int)$com['creador_id'] || $targetId === $uid) {
            echo json_encode(['ok' => false, 'error' => 'No puedes silenciar a este usuario.']);
            exit;
        }
        $stmtSil = $pdo->prepare("SELECT silenciado_hasta FROM comunidad_miembros WHERE comunidad_id = :cid AND usuario_id = :uid LIMIT 1");
        $stmtSil->execute(['cid' => $cid, 'uid' => $targetId]);
        $hasta = $stmtSil->fetchColumn();
        $nuevoHasta = (!empty($hasta) && strtotime($hasta) > time()) ? null : date('Y-m-d H:i:s', strtotime('+24 hours'));
        $pdo->prepare("UPDATE comunidad_miembros SET silenciado_hasta = :h WHERE comunidad_id = :cid AND usuario_id = :uid")->execute(['h' => $nuevoHasta, 'cid' => $cid, 'uid' => $targetId]);
        echo json_encode(['ok' => true]);
        break;

    case 'nombrar_mod':
    case 'quitar_mod':
        if (!$esCreador) {
            echo json_encode(['ok' => false, 'error' => 'Solo el creador puede cambiar roles.']);
            exit;
        }
        $nuevoRol = ($accion === 'nombrar_mod') ? 'moderador' : 'miembro';
        $pdo->prepare("UPDATE comunidad_miembros SET rol = :rol WHERE comunidad_id = :cid AND usuario_id = :uid AND rol != 'creador'")->execute(['rol' => $nuevoRol, 'cid' => $cid, 'uid' => $targetId]);
        echo json_encode(['ok' => true]);
        break;

    case 'guardar_normas':
        $lineas = preg_split('/\r\n|\r|\n/', trim($input['normas_texto'] ?? ''));
        $pdo->prepare("DELETE FROM comunidad_normas WHERE comunidad_id = :cid")->execute(['cid' => $cid]);
        $stmtInsNorma = $pdo->prepare("INSERT INTO comunidad_normas (comunidad_id, orden_num, texto) VALUES (:cid, :ord, :txt)");
        $orden = 1;
        foreach ($lineas as $linea) {
            $txt = trim($linea);
            if ($txt !== '') {
                $stmtInsNorma->execute(['cid' => $cid, 'ord' => $orden++, 'txt' => mb_substr($txt, 0, 255, 'UTF-8')]);
            }
        }
        echo json_encode(['ok' => true]);
        break;

    case 'guardar_ajustes':
        $nombre = trim($input['nombre'] ?? '');
        $desc = trim($input['descripcion'] ?? '');
        $icono = mb_strtoupper(trim($input['icono'] ?? 'FX'), 'UTF-8');
        $privada = !empty($input['es_privada']) ? 1 : 0;
        if ($nombre === '') {
            echo json_encode(['ok' => false, 'error' => 'El nombre es obligatorio.']);
            exit;
        }
        $pdo->prepare("UPDATE comunidades SET nombre = :n, descripcion = :d, icono = :i, es_privada = :p WHERE id = :cid")
            ->execute(['n' => $nombre, 'd' => $desc, 'i' => mb_substr($icono, 0, 4, 'UTF-8'), 'p' => $privada, 'cid' => $cid]);
        echo json_encode(['ok' => true]);
        break;

    default:
        echo json_encode(['ok' => false, 'error' => 'Acción no reconocida.']);
}