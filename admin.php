<?php
session_start();
require_once 'api/config/db.php';
require_once 'includes/permisos_moderacion.php';

$uidActual = isset($_SESSION['usuario_activo']['id']) ? (int)$_SESSION['usuario_activo']['id'] : 0;
if ($uidActual <= 0) {
    header('Location: login.php');
    exit;
}

function admTablaExiste(PDO $pdo, string $tabla): bool {
    try {
        return (bool)$pdo->query("SHOW TABLES LIKE " . $pdo->quote($tabla))->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

function admColsTabla(PDO $pdo, string $tabla): array {
    $cols = [];
    try {
        foreach ($pdo->query("SHOW COLUMNS FROM `{$tabla}`")->fetchAll() as $c) {
            $cols[$c['Field']] = true;
        }
    } catch (Throwable $e) {}
    return $cols;
}

function admDetalleColsTabla(PDO $pdo, string $tabla): array {
    $det = [];
    try {
        foreach ($pdo->query("SHOW COLUMNS FROM `{$tabla}`")->fetchAll() as $c) {
            $det[] = $c;
        }
    } catch (Throwable $e) {}
    return $det;
}

function admListarTablasBD(PDO $pdo): array {
    $tablas = [];
    try {
        foreach ($pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN) as $t) {
            $nom = (string)$t;
            if (preg_match('/^[a-zA-Z0-9_]+$/', $nom)) {
                $tablas[] = $nom;
            }
        }
    } catch (Throwable $e) {}
    return $tablas;
}

function admSiglas(string $txt): string {
    $p = preg_split('/\s+/u', trim($txt)) ?: [];
    if (count($p) >= 2) {
        return mb_strtoupper(mb_substr($p[0], 0, 1, 'UTF-8') . mb_substr($p[1], 0, 1, 'UTF-8'), 'UTF-8');
    }
    return mb_strtoupper(mb_substr($txt ?: 'FX', 0, 2, 'UTF-8'), 'UTF-8');
}

function admTiempoRelativo(?string $fecha): string {
    if (!$fecha) return '-';
    $ts = strtotime($fecha);
    if (!$ts) return $fecha;
    $diff = max(0, time() - $ts);
    if ($diff < 60) return 'hace unos segundos';
    if ($diff < 3600) return 'hace ' . (int)floor($diff / 60) . ' min';
    if ($diff < 86400) return 'hace ' . (int)floor($diff / 3600) . ' h';
    $d = (int)floor($diff / 86400);
    return 'hace ' . $d . ($d === 1 ? ' día' : ' días');
}

function admMesCorto(?string $fecha): string {
    if (!$fecha) return '-';
    $ts = strtotime($fecha);
    if (!$ts) return '-';
    $meses = [1 => 'ene', 2 => 'feb', 3 => 'mar', 4 => 'abr', 5 => 'may', 6 => 'jun', 7 => 'jul', 8 => 'ago', 9 => 'sep', 10 => 'oct', 11 => 'nov', 12 => 'dic'];
    return ($meses[(int)date('n', $ts)] ?? '') . ' ' . date('Y', $ts);
}

function admFormatNum(int $n): string {
    if ($n >= 1000) {
        return number_format($n / 1000, 1, '.', '') . 'K';
    }
    return (string)$n;
}

function admBuildUrl(array $overrides = []): string {
    $base = [
        'sec' => $_GET['sec'] ?? 'resumen',
        'tabla' => $_GET['tabla'] ?? '',
        'editar_id' => $_GET['editar_id'] ?? '',
        'q' => $_GET['q'] ?? '',
        'rol' => $_GET['rol'] ?? '',
        'estado' => $_GET['estado'] ?? '',
        'priv' => $_GET['priv'] ?? '',
        'sitio' => $_GET['sitio'] ?? '',
        'pill' => $_GET['pill'] ?? '',
        'pag' => 1,
    ];
    $merged = array_merge($base, $overrides);
    $clean = [];
    foreach ($merged as $k => $v) {
        if ($v === '' || $v === null) continue;
        if ($k === 'pag' && (int)$v <= 1) continue;
        $clean[$k] = $v;
    }
    return 'admin.php' . (!empty($clean) ? ('?' . http_build_query($clean)) : '');
}

$colsU   = admTablaExiste($pdo, 'usuarios') ? admColsTabla($pdo, 'usuarios') : [];
$colsC   = admTablaExiste($pdo, 'comunidades') ? admColsTabla($pdo, 'comunidades') : [];
$colsP   = admTablaExiste($pdo, 'publicaciones') ? admColsTabla($pdo, 'publicaciones') : [];
$colsJ   = admTablaExiste($pdo, 'juegos') ? admColsTabla($pdo, 'juegos') : [];
$colsCM  = admTablaExiste($pdo, 'comunidad_miembros') ? admColsTabla($pdo, 'comunidad_miembros') : [];
$colsPM  = admTablaExiste($pdo, 'publicacion_media') ? admColsTabla($pdo, 'publicacion_media') : [];
$colsV   = admTablaExiste($pdo, 'votos') ? admColsTabla($pdo, 'votos') : [];

$tablaRep = admTablaExiste($pdo, 'comunidad_reportes')
    ? 'comunidad_reportes'
    : (admTablaExiste($pdo, 'reportes') ? 'reportes' : null);
$colsRep = $tablaRep !== null ? admColsTabla($pdo, $tablaRep) : [];
$tieneRegistro = admTablaExiste($pdo, 'admin_registro');

$colUserNom = isset($colsU['usuario']) ? 'usuario' : (isset($colsU['nombre']) ? 'nombre' : 'id');
$colMailU   = isset($colsU['correo']) ? 'correo' : (isset($colsU['email']) ? 'email' : null);
$colAvatarU = isset($colsU['avatar']) ? 'avatar' : (isset($colsU['foto']) ? 'foto' : null);
$colFechaU  = isset($colsU['fecha_registro']) ? 'fecha_registro' : (isset($colsU['creado_en']) ? 'creado_en' : (isset($colsU['fecha']) ? 'fecha' : null));

$estadoActualAdm = fxObtenerEstadoUsuario($pdo, $uidActual);
if ($estadoActualAdm['rol'] !== 'admin') {
    header('Location: index.php');
    exit;
}

$nombreAdmin = (string)($_SESSION['usuario_activo']['usuario'] ?? 'Admin');

function admRegistrarAccion(PDO $pdo, bool $tieneRegistro, int $adminId, string $accion, string $tipo, ?int $objId, string $detalle): void {
    if (!$tieneRegistro) return;
    try {
        $pdo->prepare("
            INSERT INTO admin_registro (admin_id, accion, tipo_objetivo, objetivo_id, detalle, creado_en)
            VALUES (:aid, :acc, :tipo, :oid, :det, NOW())
        ")->execute([
            'aid'  => $adminId,
            'acc'  => $accion,
            'tipo' => $tipo,
            'oid'  => $objId,
            'det'  => mb_substr($detalle, 0, 255, 'UTF-8'),
        ]);
    } catch (Throwable $e) {}
}

$sec = strtolower(trim((string)($_GET['sec'] ?? 'resumen')));
if (!in_array($sec, ['resumen', 'reportes', 'usuarios', 'foros', 'publicaciones', 'bd', 'registro'], true)) {
    $sec = 'resumen';
}

$todasTablasBD = admListarTablasBD($pdo);
$tablaActivaBD = trim((string)($_GET['tabla'] ?? ($_POST['tabla_bd'] ?? '')));
if (!in_array($tablaActivaBD, $todasTablasBD, true)) {
    $tablaActivaBD = $todasTablasBD[0] ?? '';
}

$msgOk = '';
$msgErr = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = (string)($_POST['accion'] ?? '');
    $volverSec = (string)($_POST['volver_sec'] ?? $sec);

    try {
        if ($accion === 'bd_insertar' && $tablaActivaBD !== '') {
            $detCols = admDetalleColsTabla($pdo, $tablaActivaBD);
            $datos = (array)($_POST['campos'] ?? []);
            $insCols = [];
            $insParams = [];

            foreach ($detCols as $cInfo) {
                $campo = (string)$cInfo['Field'];
                $extra = strtolower((string)($cInfo['Extra'] ?? ''));
                if (str_contains($extra, 'auto_increment')) continue;
                if (!array_key_exists($campo, $datos)) continue;

                $val = trim((string)$datos[$campo]);
                if ($val === '') continue;

                if ($campo === 'contrasena' || $campo === 'password') {
                    $val = password_hash($val, PASSWORD_DEFAULT);
                }
                $insCols[] = "`{$campo}`";
                $insParams[$campo] = $val;
            }

            if (empty($insCols)) {
                $msgErr = 'Rellena al menos un campo para insertar el registro.';
            } else {
                $ph = implode(', ', array_map(fn($k) => ":{$k}", array_keys($insParams)));
                $pdo->prepare("INSERT INTO `{$tablaActivaBD}` (" . implode(', ', $insCols) . ") VALUES ({$ph})")
                    ->execute($insParams);
                $nuevoId = (int)$pdo->lastInsertId();
                admRegistrarAccion($pdo, $tieneRegistro, $uidActual, 'bd_insertar', 'sistema', $nuevoId ?: null, "{$nombreAdmin} insertó un registro en '{$tablaActivaBD}'");
                $msgOk = "Registro insertado en la tabla '{$tablaActivaBD}'." . ($nuevoId > 0 ? " (ID #{$nuevoId})" : "");
            }
            $volverSec = 'bd';

        } elseif ($accion === 'bd_actualizar' && $tablaActivaBD !== '') {
            $detCols = admDetalleColsTabla($pdo, $tablaActivaBD);
            $pkCol = null;
            foreach ($detCols as $cInfo) {
                if (strtoupper((string)($cInfo['Key'] ?? '')) === 'PRI') {
                    $pkCol = (string)$cInfo['Field'];
                    break;
                }
            }
            $pkCol = $pkCol ?? (isset(array_column($detCols, 'Field', 'Field')['id']) ? 'id' : null);
            $pkVal = (string)($_POST['pk_valor'] ?? '');
            $datos = (array)($_POST['campos'] ?? []);

            if ($pkCol === null || $pkVal === '') {
                $msgErr = 'No se pudo identificar la clave primaria del registro.';
            } else {
                $sets = [];
                $paramsUpd = ['_pk' => $pkVal];
                $idxP = 0;

                foreach ($detCols as $cInfo) {
                    $campo = (string)$cInfo['Field'];
                    if ($campo === $pkCol) continue;
                    $extra = strtolower((string)($cInfo['Extra'] ?? ''));
                    if (str_contains($extra, 'auto_increment')) continue;
                    if (!array_key_exists($campo, $datos)) continue;

                    $paramName = 'c_' . ($idxP++);
                    $sets[] = "`{$campo}` = :{$paramName}";
                    $paramsUpd[$paramName] = ($datos[$campo] === '') ? null : (string)$datos[$campo];
                }

                if (!empty($sets)) {
                    $pdo->prepare("UPDATE `{$tablaActivaBD}` SET " . implode(', ', $sets) . " WHERE `{$pkCol}` = :_pk LIMIT 1")
                        ->execute($paramsUpd);
                    admRegistrarAccion($pdo, $tieneRegistro, $uidActual, 'bd_actualizar', 'sistema', null, "{$nombreAdmin} actualizó {$pkCol}={$pkVal} en '{$tablaActivaBD}'");
                    $msgOk = "Registro ({$pkCol} = {$pkVal}) actualizado en '{$tablaActivaBD}'.";
                }
            }
            $volverSec = 'bd';

        } elseif ($accion === 'bd_eliminar' && $tablaActivaBD !== '') {
            $detCols = admDetalleColsTabla($pdo, $tablaActivaBD);
            $pkCol = null;
            foreach ($detCols as $cInfo) {
                if (strtoupper((string)($cInfo['Key'] ?? '')) === 'PRI') {
                    $pkCol = (string)$cInfo['Field'];
                    break;
                }
            }
            $pkCol = $pkCol ?? 'id';
            $pkVal = (string)($_POST['pk_valor'] ?? '');

            if ($pkVal !== '') {
                $pdo->prepare("DELETE FROM `{$tablaActivaBD}` WHERE `{$pkCol}` = :_pk LIMIT 1")
                    ->execute(['_pk' => $pkVal]);
                admRegistrarAccion($pdo, $tieneRegistro, $uidActual, 'bd_eliminar', 'sistema', null, "{$nombreAdmin} eliminó {$pkCol}={$pkVal} de '{$tablaActivaBD}'");
                $msgOk = "Registro ({$pkCol} = {$pkVal}) eliminado de '{$tablaActivaBD}'.";
            }
            $volverSec = 'bd';

        } elseif ($accion === 'usuario_silenciar' && isset($colsU['estado'])) {
            $uidObj = (int)($_POST['usuario_id'] ?? 0);
            if ($uidObj > 0 && $uidObj !== $uidActual) {
                $dias = max(1, (int)($_POST['dias'] ?? 7));
                if (isset($colsU['silenciado_hasta'])) {
                    $pdo->prepare("UPDATE usuarios SET estado = 'silenciado', silenciado_hasta = DATE_ADD(NOW(), INTERVAL :d DAY) WHERE id = :id")
                        ->execute(['d' => $dias, 'id' => $uidObj]);
                } else {
                    $pdo->prepare("UPDATE usuarios SET estado = 'silenciado' WHERE id = :id")->execute(['id' => $uidObj]);
                }
                admRegistrarAccion($pdo, $tieneRegistro, $uidActual, 'silenciar_usuario', 'usuario', $uidObj, "{$nombreAdmin} silenció al usuario #{$uidObj} durante {$dias} días");
                $msgOk = 'Usuario silenciado correctamente.';
            }
        } elseif ($accion === 'usuario_suspender' && isset($colsU['estado'])) {
            $uidObj = (int)($_POST['usuario_id'] ?? 0);
            if ($uidObj > 0 && $uidObj !== $uidActual) {
                $pdo->prepare("UPDATE usuarios SET estado = 'suspendido' WHERE id = :id")->execute(['id' => $uidObj]);
                admRegistrarAccion($pdo, $tieneRegistro, $uidActual, 'suspender_usuario', 'usuario', $uidObj, "{$nombreAdmin} suspendió al usuario #{$uidObj}");
                $msgOk = 'Usuario suspendido correctamente.';
            }
        } elseif ($accion === 'usuario_reactivar' && isset($colsU['estado'])) {
            $uidObj = (int)($_POST['usuario_id'] ?? 0);
            if ($uidObj > 0) {
                if (isset($colsU['silenciado_hasta'])) {
                    $pdo->prepare("UPDATE usuarios SET estado = 'activo', silenciado_hasta = NULL WHERE id = :id")->execute(['id' => $uidObj]);
                } else {
                    $pdo->prepare("UPDATE usuarios SET estado = 'activo' WHERE id = :id")->execute(['id' => $uidObj]);
                }
                admRegistrarAccion($pdo, $tieneRegistro, $uidActual, 'reactivar_usuario', 'usuario', $uidObj, "{$nombreAdmin} reactivó al usuario #{$uidObj}");
                $msgOk = 'Usuario reactivado.';
            }
        } elseif ($accion === 'usuarios_masivo' && isset($colsU['estado'])) {
            $ids = array_values(array_filter(array_map('intval', (array)($_POST['usuario_ids'] ?? [])), fn($id) => $id > 0 && $id !== $uidActual));
            $subAcc = (string)($_POST['sub_accion'] ?? '');
            $nuevoRol = (string)($_POST['nuevo_rol'] ?? '');
            if (!empty($ids)) {
                foreach ($ids as $idObj) {
                    if ($subAcc === 'silenciar') {
                        $pdo->prepare("UPDATE usuarios SET estado = 'silenciado'" . (isset($colsU['silenciado_hasta']) ? ", silenciado_hasta = DATE_ADD(NOW(), INTERVAL 7 DAY)" : "") . " WHERE id = :id")->execute(['id' => $idObj]);
                    } elseif ($subAcc === 'suspender') {
                        $pdo->prepare("UPDATE usuarios SET estado = 'suspendido' WHERE id = :id")->execute(['id' => $idObj]);
                    } elseif ($subAcc === 'rol' && in_array($nuevoRol, ['usuario', 'moderador', 'admin'], true) && isset($colsU['rol'])) {
                        $pdo->prepare("UPDATE usuarios SET rol = :rol WHERE id = :id")->execute(['rol' => $nuevoRol, 'id' => $idObj]);
                    }
                }
                admRegistrarAccion($pdo, $tieneRegistro, $uidActual, 'accion_masiva_usuarios', 'usuario', null, "{$nombreAdmin} aplicó '{$subAcc}' a " . count($ids) . " usuarios");
                $msgOk = 'Acción aplicada a ' . count($ids) . ' usuarios.';
            }
        } elseif (in_array($accion, ['foro_revisar', 'foro_aprobar', 'foro_suspender', 'foro_reactivar', 'foro_cerrar', 'foro_reabrir'], true) && isset($colsC['estado'])) {
            $fidObj = (int)($_POST['foro_id'] ?? 0);
            if ($fidObj > 0) {
                $mapaEst = [
                    'foro_revisar'   => 'en_revision',
                    'foro_aprobar'   => 'activo',
                    'foro_suspender' => 'suspendido',
                    'foro_reactivar' => 'activo',
                    'foro_cerrar'    => 'cerrado',
                    'foro_reabrir'   => 'activo',
                ];
                $nuevoEst = $mapaEst[$accion];
                $pdo->prepare("UPDATE comunidades SET estado = :est WHERE id = :id")->execute(['est' => $nuevoEst, 'id' => $fidObj]);
                admRegistrarAccion($pdo, $tieneRegistro, $uidActual, $accion, 'foro', $fidObj, "{$nombreAdmin} cambió el estado del foro #{$fidObj} a {$nuevoEst}");
                $msgOk = $nuevoEst === 'suspendido'
                    ? 'Foro suspendido: ya no es visible ni admite publicaciones o comentarios.'
                    : 'Estado del foro actualizado.';
            }
        } elseif (in_array($accion, ['post_aprobar', 'post_ocultar', 'post_eliminar', 'post_restaurar', 'post_rechazar'], true) && isset($colsP['estado_moderacion'])) {
            $pidObj = (int)($_POST['publicacion_id'] ?? 0);
            if ($pidObj > 0) {
                $mapaPost = [
                    'post_aprobar'   => 'aprobada',
                    'post_restaurar' => 'aprobada',
                    'post_ocultar'   => 'oculta',
                    'post_eliminar'  => 'eliminada',
                    'post_rechazar'  => 'eliminada',
                ];
                $nuevoEstP = $mapaPost[$accion];
                $pdo->prepare("UPDATE publicaciones SET estado_moderacion = :est WHERE id = :id")->execute(['est' => $nuevoEstP, 'id' => $pidObj]);
                if (in_array($accion, ['post_aprobar', 'post_restaurar'], true) && $tablaRep !== null && isset($colsRep['publicacion_id'])) {
                    $pdo->prepare("DELETE FROM `{$tablaRep}` WHERE publicacion_id = :pid")->execute(['pid' => $pidObj]);
                }
                admRegistrarAccion($pdo, $tieneRegistro, $uidActual, $accion, 'publicacion', $pidObj, "{$nombreAdmin} marcó la publicación #{$pidObj} como {$nuevoEstP}");
                $msgOk = 'Publicación actualizada.';
            }
        } elseif ($accion === 'reporte_ignorar' && $tablaRep !== null && isset($colsRep['publicacion_id'])) {
            $pidObj = (int)($_POST['publicacion_id'] ?? 0);
            if ($pidObj > 0) {
                $pdo->prepare("DELETE FROM `{$tablaRep}` WHERE publicacion_id = :pid")->execute(['pid' => $pidObj]);
                admRegistrarAccion($pdo, $tieneRegistro, $uidActual, 'ignorar_reporte', 'reporte', $pidObj, "{$nombreAdmin} ignoró los reportes de la publicación #{$pidObj}");
                $msgOk = 'Reportes descartados.';
            }
        }
    } catch (Throwable $e) {
        $msgErr = 'No se pudo completar la acción: ' . $e->getMessage();
    }

    $sec = in_array($volverSec, ['resumen', 'reportes', 'usuarios', 'foros', 'publicaciones', 'bd', 'registro'], true) ? $volverSec : $sec;
}

$totalUsuarios = (int)$pdo->query("SELECT COUNT(*) FROM usuarios")->fetchColumn();
$usuariosHoy = ($colFechaU !== null)
    ? (int)$pdo->query("SELECT COUNT(*) FROM usuarios WHERE DATE(`{$colFechaU}`) = CURDATE()")->fetchColumn()
    : 0;
$usuariosSuspendidos = isset($colsU['estado'])
    ? (int)$pdo->query("SELECT COUNT(*) FROM usuarios WHERE estado = 'suspendido'")->fetchColumn()
    : 0;
$usuariosSilenciados = isset($colsU['estado'])
    ? (int)$pdo->query("SELECT COUNT(*) FROM usuarios WHERE estado = 'silenciado'")->fetchColumn()
    : 0;

$totalForos = !empty($colsC) ? (int)$pdo->query("SELECT COUNT(*) FROM comunidades")->fetchColumn() : 0;
$colFechaC = isset($colsC['creado_en']) ? 'creado_en' : (isset($colsC['fecha_creacion']) ? 'fecha_creacion' : null);
$forosSemana = ($colFechaC !== null)
    ? (int)$pdo->query("SELECT COUNT(*) FROM comunidades WHERE `{$colFechaC}` >= DATE_SUB(NOW(), INTERVAL 7 DAY)")->fetchColumn()
    : 0;
$forosRevision = isset($colsC['estado'])
    ? (int)$pdo->query("SELECT COUNT(*) FROM comunidades WHERE estado = 'en_revision'")->fetchColumn()
    : 0;

$totalPosts = !empty($colsP) ? (int)$pdo->query("SELECT COUNT(*) FROM publicaciones")->fetchColumn() : 0;
$colFechaP = isset($colsP['fecha']) ? 'fecha' : (isset($colsP['creado_en']) ? 'creado_en' : null);
$postsHoy = ($colFechaP !== null)
    ? (int)$pdo->query("SELECT COUNT(*) FROM publicaciones WHERE DATE(`{$colFechaP}`) = CURDATE()")->fetchColumn()
    : 0;

$totalReportesPend = 0;
$reportesPorDia = [];
for ($d = 6; $d >= 0; $d--) {
    $claveDia = date('Y-m-d', strtotime("-{$d} days"));
    $reportesPorDia[$claveDia] = 0;
}

if ($tablaRep !== null) {
    $totalReportesPend = (int)$pdo->query("SELECT COUNT(*) FROM `{$tablaRep}`")->fetchColumn();
    $colFechaRep = isset($colsRep['creado_en']) ? 'creado_en' : (isset($colsRep['fecha']) ? 'fecha' : null);
    if ($colFechaRep !== null) {
        try {
            $rowsDia = $pdo->query("
                SELECT DATE(`{$colFechaRep}`) AS dia, COUNT(*) AS cnt
                FROM `{$tablaRep}`
                WHERE `{$colFechaRep}` >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
                GROUP BY DATE(`{$colFechaRep}`)
            ")->fetchAll();
            foreach ($rowsDia as $rd) {
                if (isset($reportesPorDia[$rd['dia']])) {
                    $reportesPorDia[$rd['dia']] = (int)$rd['cnt'];
                }
            }
        } catch (Throwable $e) {}
    }
} elseif (isset($colsP['estado_moderacion'])) {
    $totalReportesPend = (int)$pdo->query("SELECT COUNT(*) FROM publicaciones WHERE estado_moderacion = 'pendiente'")->fetchColumn();
}

$colaReportes = [];
if (!empty($colsP)) {
    $colMotivoRep = isset($colsRep['motivo']) ? 'motivo' : (isset($colsRep['razon']) ? 'razon' : null);
    $subCntRep = ($tablaRep !== null && isset($colsRep['publicacion_id']))
        ? "(SELECT COUNT(*) FROM `{$tablaRep}` r WHERE r.publicacion_id = p.id)"
        : "0";
    $subMotRep = ($tablaRep !== null && isset($colsRep['publicacion_id']) && $colMotivoRep !== null)
        ? "(SELECT r2.`{$colMotivoRep}` FROM `{$tablaRep}` r2 WHERE r2.publicacion_id = p.id ORDER BY r2.id DESC LIMIT 1)"
        : "'Revisión'";
    $condCola = ($tablaRep !== null && isset($colsRep['publicacion_id']))
        ? "(EXISTS (SELECT 1 FROM `{$tablaRep}` r3 WHERE r3.publicacion_id = p.id)" . (isset($colsP['estado_moderacion']) ? " OR COALESCE(p.estado_moderacion, 'aprobada') = 'pendiente'" : "") . ")"
        : (isset($colsP['estado_moderacion']) ? "COALESCE(p.estado_moderacion, 'aprobada') = 'pendiente'" : "1 = 0");

    try {
        $sqlCola = "
            SELECT p.id, p.usuario_id, p.titulo, p.contenido,
                   " . ($colFechaP ? "p.`{$colFechaP}` AS fecha," : "NULL AS fecha,") . "
                   " . (isset($colsP['comunidad_id']) ? "p.comunidad_id," : "NULL AS comunidad_id,") . "
                   u.`{$colUserNom}` AS autor_nombre,
                   " . (!empty($colsC) && isset($colsP['comunidad_id']) ? "c.slug AS foro_slug," : "NULL AS foro_slug,") . "
                   {$subCntRep} AS total_reportes,
                   {$subMotRep} AS motivo
            FROM publicaciones p
            LEFT JOIN usuarios u ON p.usuario_id = u.id
            " . (!empty($colsC) && isset($colsP['comunidad_id']) ? "LEFT JOIN comunidades c ON p.comunidad_id = c.id" : "") . "
            WHERE {$condCola}
              " . (isset($colsP['estado_moderacion']) ? "AND COALESCE(p.estado_moderacion, 'aprobada') != 'eliminada'" : "") . "
            ORDER BY total_reportes DESC, p.id DESC
            LIMIT 30
        ";
        $colaReportes = $pdo->query($sqlCola)->fetchAll();
    } catch (Throwable $e) {
        $colaReportes = [];
    }
}

$actividadReciente = [];
if ($tieneRegistro) {
    try {
        $actividadReciente = $pdo->query("
            SELECT ar.*, u.`{$colUserNom}` AS admin_nombre
            FROM admin_registro ar
            LEFT JOIN usuarios u ON ar.admin_id = u.id
            ORDER BY ar.creado_en DESC, ar.id DESC
            LIMIT 50
        ")->fetchAll();
    } catch (Throwable $e) {}
}

$q = trim((string)($_GET['q'] ?? ''));
$like = '%' . $q . '%';
$filtroRol    = strtolower(trim((string)($_GET['rol'] ?? '')));
$filtroEstado = strtolower(trim((string)($_GET['estado'] ?? '')));
$filtroPriv   = strtolower(trim((string)($_GET['priv'] ?? '')));
$filtroSitio  = strtolower(trim((string)($_GET['sitio'] ?? '')));
$pill         = strtolower(trim((string)($_GET['pill'] ?? 'todos')));
$pag          = max(1, (int)($_GET['pag'] ?? 1));
$porPag       = 8;

$bdDetalleCols = [];
$bdFilas = [];
$bdTotalFilas = 0;
$bdPkCol = null;
$bdFilaEditar = null;
$editarIdParam = (string)($_GET['editar_id'] ?? '');

if ($sec === 'bd' && $tablaActivaBD !== '') {
    $bdDetalleCols = admDetalleColsTabla($pdo, $tablaActivaBD);
    foreach ($bdDetalleCols as $cInfo) {
        if (strtoupper((string)($cInfo['Key'] ?? '')) === 'PRI') {
            $bdPkCol = (string)$cInfo['Field'];
            break;
        }
    }
    if ($bdPkCol === null && isset(array_column($bdDetalleCols, 'Field', 'Field')['id'])) {
        $bdPkCol = 'id';
    }

    $whereBD = [];
    $paramsBD = [];
    if ($q !== '' && !empty($bdDetalleCols)) {
        $condsBD = [];
        foreach ($bdDetalleCols as $idxB => $cInfo) {
            $colB = (string)$cInfo['Field'];
            $pName = 'qb' . $idxB;
            $condsBD[] = "CAST(COALESCE(`{$colB}`, '') AS CHAR) LIKE :{$pName}";
            $paramsBD[$pName] = $like;
        }
        $whereBD[] = "(" . implode(' OR ', $condsBD) . ")";
    }

    $sqlCountBD = "SELECT COUNT(*) FROM `{$tablaActivaBD}`" . (!empty($whereBD) ? (" WHERE " . implode(' AND ', $whereBD)) : "");
    $stCntBD = $pdo->prepare($sqlCountBD);
    $stCntBD->execute($paramsBD);
    $bdTotalFilas = (int)$stCntBD->fetchColumn();

    $totPagsBD = max(1, (int)ceil($bdTotalFilas / $porPag));
    if ($pag > $totPagsBD) $pag = $totPagsBD;
    $offsetBD = ($pag - 1) * $porPag;

    $orderBD = $bdPkCol !== null ? " ORDER BY `{$bdPkCol}` DESC" : "";
    $sqlSelectBD = "SELECT * FROM `{$tablaActivaBD}`" . (!empty($whereBD) ? (" WHERE " . implode(' AND ', $whereBD)) : "") . "{$orderBD} LIMIT {$porPag} OFFSET {$offsetBD}";
    $stSelBD = $pdo->prepare($sqlSelectBD);
    $stSelBD->execute($paramsBD);
    $bdFilas = $stSelBD->fetchAll();

    if ($editarIdParam !== '' && $bdPkCol !== null) {
        $stEd = $pdo->prepare("SELECT * FROM `{$tablaActivaBD}` WHERE `{$bdPkCol}` = :pk LIMIT 1");
        $stEd->execute(['pk' => $editarIdParam]);
        $bdFilaEditar = $stEd->fetch() ?: null;
    }
}

$usuariosListado = [];
$totalUsuariosFiltrados = 0;
if ($sec === 'usuarios') {
    $whereU = [];
    $paramsU = [];

    if ($q !== '') {
        $condU = ["u.`{$colUserNom}` LIKE :qu0"];
        $paramsU['qu0'] = $like;
        if ($colMailU !== null) {
            $condU[] = "COALESCE(u.`{$colMailU}`, '') LIKE :qu1";
            $paramsU['qu1'] = $like;
        }
        $whereU[] = "(" . implode(' OR ', $condU) . ")";
    }
    if ($filtroRol !== '' && isset($colsU['rol'])) {
        $whereU[] = "LOWER(COALESCE(u.rol, 'usuario')) = :rol";
        $paramsU['rol'] = $filtroRol;
    }
    if ($filtroEstado !== '' && isset($colsU['estado'])) {
        $whereU[] = "LOWER(COALESCE(u.estado, 'activo')) = :est";
        $paramsU['est'] = $filtroEstado;
    }
    if ($pill === 'silenciados' && isset($colsU['estado'])) {
        $whereU[] = "u.estado = 'silenciado'";
    } elseif ($pill === 'suspendidos' && isset($colsU['estado'])) {
        $whereU[] = "u.estado = 'suspendido'";
    } elseif ($pill === 'nuevos' && $colFechaU !== null) {
        $whereU[] = "u.`{$colFechaU}` >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
    }

    $subPostsU = (!empty($colsP) && isset($colsP['usuario_id']))
        ? "(SELECT COUNT(*) FROM publicaciones pu WHERE pu.usuario_id = u.id)"
        : "0";
    $subRepU = ($tablaRep !== null && isset($colsRep['publicacion_id']) && isset($colsP['usuario_id']))
        ? "(SELECT COUNT(*) FROM `{$tablaRep}` ru INNER JOIN publicaciones pru ON ru.publicacion_id = pru.id WHERE pru.usuario_id = u.id)"
        : "0";

    $sqlU = "
        SELECT u.id,
               u.`{$colUserNom}` AS usuario,
               " . ($colMailU ? "COALESCE(u.`{$colMailU}`, '') AS correo," : "'' AS correo,") . "
               " . ($colAvatarU ? "COALESCE(u.`{$colAvatarU}`, '') AS avatar," : "'' AS avatar,") . "
               " . (isset($colsU['rol']) ? "COALESCE(u.rol, 'usuario') AS rol," : "'usuario' AS rol,") . "
               " . (isset($colsU['estado']) ? "COALESCE(u.estado, 'activo') AS estado," : "'activo' AS estado,") . "
               " . (isset($colsU['silenciado_hasta']) ? "u.silenciado_hasta," : "NULL AS silenciado_hasta,") . "
               " . ($colFechaU ? "u.`{$colFechaU}` AS alta," : "NULL AS alta,") . "
               {$subPostsU} AS total_posts,
               {$subRepU} AS total_reportes
        FROM usuarios u
        " . (!empty($whereU) ? ("WHERE " . implode(' AND ', $whereU)) : "") . "
        ORDER BY u.id DESC
    ";
    $stU = $pdo->prepare($sqlU);
    $stU->execute($paramsU);
    $todosU = $stU->fetchAll();

    if ($pill === 'reportes') {
        $todosU = array_values(array_filter($todosU, fn($u) => (int)$u['total_reportes'] > 0));
    }

    $totalUsuariosFiltrados = count($todosU);
    $usuariosListado = array_slice($todosU, ($pag - 1) * $porPag, $porPag);
}

$forosListado = [];
$totalForosFiltrados = 0;
if ($sec === 'foros' && !empty($colsC)) {
    $colNomC = isset($colsC['nombre']) ? 'nombre' : 'id';
    $colSlugC = isset($colsC['slug']) ? 'slug' : 'id';
    $colIconoImgC = isset($colsC['icono_img']) ? 'icono_img' : null;
    $colColorC = isset($colsC['icono_color']) ? 'icono_color' : null;
    $selPrivC = isset($colsC['privacidad'])
        ? "COALESCE(c.privacidad, 'publico')"
        : (isset($colsC['privada']) ? "IF(COALESCE(c.privada, 0) = 1, 'privado', 'publico')" : "'publico'");
    $selEstC = isset($colsC['estado']) ? "COALESCE(c.estado, 'activo')" : "'activo'";

    $subMemC = !empty($colsCM)
        ? "(SELECT COUNT(*) FROM comunidad_miembros cm WHERE cm.comunidad_id = c.id" . (isset($colsCM['expulsado']) ? " AND COALESCE(cm.expulsado, 0) = 0" : "") . ")"
        : "0";
    $subCreadorC = !empty($colsCM)
        ? "(SELECT u2.`{$colUserNom}` FROM comunidad_miembros cmc INNER JOIN usuarios u2 ON cmc.usuario_id = u2.id WHERE cmc.comunidad_id = c.id AND cmc.rol = 'creador' LIMIT 1)"
        : "'Comunidad'";
    $subRepC = ($tablaRep !== null && isset($colsRep['publicacion_id']) && isset($colsP['comunidad_id']))
        ? "(SELECT COUNT(*) FROM `{$tablaRep}` rc INNER JOIN publicaciones prc ON rc.publicacion_id = prc.id WHERE prc.comunidad_id = c.id)"
        : "0";

    $whereF = [];
    $paramsF = [];
    if ($q !== '') {
        $whereF[] = "(c.`{$colNomC}` LIKE :qf0 OR CAST(c.`{$colSlugC}` AS CHAR) LIKE :qf1)";
        $paramsF['qf0'] = $like;
        $paramsF['qf1'] = $like;
    }

    $sqlF = "
        SELECT c.id,
               c.`{$colNomC}` AS nombre,
               c.`{$colSlugC}` AS slug,
               " . ($colIconoImgC ? "COALESCE(c.`{$colIconoImgC}`, '') AS icono_img," : "'' AS icono_img,") . "
               " . ($colColorC ? "COALESCE(c.`{$colColorC}`, '#8B5CF6') AS icono_color," : "'#8B5CF6' AS icono_color,") . "
               {$selPrivC} AS privacidad,
               {$selEstC} AS estado,
               {$subMemC} AS total_miembros,
               COALESCE({$subCreadorC}, 'Comunidad') AS creador_nombre,
               {$subRepC} AS total_reportes
        FROM comunidades c
        " . (!empty($whereF) ? ("WHERE " . implode(' AND ', $whereF)) : "") . "
        ORDER BY total_reportes DESC, total_miembros DESC, c.id DESC
    ";
    $stF = $pdo->prepare($sqlF);
    $stF->execute($paramsF);
    $todosF = $stF->fetchAll();

    $todosF = array_values(array_filter($todosF, function ($f) use ($filtroEstado, $filtroPriv, $pill) {
        $est = strtolower((string)$f['estado']);
        $prv = strtolower((string)$f['privacidad']);
        if ($filtroEstado !== '' && $est !== $filtroEstado) return false;
        if ($filtroPriv !== '' && $prv !== $filtroPriv) return false;
        if ($pill === 'revision' && $est !== 'en_revision') return false;
        if ($pill === 'reportes' && (int)$f['total_reportes'] <= 0) return false;
        if ($pill === 'privados' && $prv !== 'privado') return false;
        if ($pill === 'suspendidos' && !in_array($est, ['suspendido', 'cerrado'], true)) return false;
        return true;
    }));

    $totalForosFiltrados = count($todosF);
    $forosListado = array_slice($todosF, ($pag - 1) * $porPag, $porPag);
}

$postsListado = [];
$totalPostsFiltrados = 0;
if ($sec === 'publicaciones' && !empty($colsP)) {
    $subVotos = (!empty($colsV) && isset($colsV['publicacion_id']))
        ? (isset($colsV['tipo']) ? "COALESCE((SELECT SUM(v.tipo) FROM votos v WHERE v.publicacion_id = p.id), 0)" : "(SELECT COUNT(*) FROM votos v WHERE v.publicacion_id = p.id)")
        : "0";
    $subRepP = ($tablaRep !== null && isset($colsRep['publicacion_id']))
        ? "(SELECT COUNT(*) FROM `{$tablaRep}` rp WHERE rp.publicacion_id = p.id)"
        : "0";
    $subFotosP = (!empty($colsPM) && isset($colsPM['publicacion_id']))
        ? "(SELECT COUNT(*) FROM publicacion_media pmf WHERE pmf.publicacion_id = p.id AND LOWER(COALESCE(pmf.tipo, '')) NOT LIKE 'video%')"
        : "0";
    $subVideosP = (!empty($colsPM) && isset($colsPM['publicacion_id']))
        ? "(SELECT COUNT(*) FROM publicacion_media pmv WHERE pmv.publicacion_id = p.id AND (LOWER(COALESCE(pmv.tipo, '')) LIKE 'video%' OR pmv.ruta LIKE '%.mp4' OR pmv.ruta LIKE '%.webm'))"
        : "0";

    $colTitJ = isset($colsJ['titulo']) ? 'titulo' : (isset($colsJ['nombre']) ? 'nombre' : 'id');

    $whereP = [];
    $paramsP = [];
    if ($q !== '') {
        $whereP[] = "(p.titulo LIKE :qp0 OR COALESCE(u.`{$colUserNom}`, '') LIKE :qp1)";
        $paramsP['qp0'] = $like;
        $paramsP['qp1'] = $like;
    }

    $sqlP = "
        SELECT p.id, p.usuario_id, p.titulo,
               " . (isset($colsP['comunidad_id']) ? "p.comunidad_id," : "NULL AS comunidad_id,") . "
               " . (isset($colsP['juego_id']) ? "p.juego_id," : "NULL AS juego_id,") . "
               " . ($colFechaP ? "p.`{$colFechaP}` AS fecha," : "NULL AS fecha,") . "
               " . (isset($colsP['estado_moderacion']) ? "COALESCE(p.estado_moderacion, 'aprobada') AS estado_moderacion," : "'aprobada' AS estado_moderacion,") . "
               COALESCE(u.`{$colUserNom}`, 'Usuario') AS autor_nombre,
               " . (!empty($colsC) && isset($colsP['comunidad_id']) ? "c.slug AS foro_slug," : "NULL AS foro_slug,") . "
               " . (!empty($colsJ) && isset($colsP['juego_id']) ? "j.`{$colTitJ}` AS juego_titulo," : "NULL AS juego_titulo,") . "
               {$subVotos} AS total_votos,
               {$subRepP} AS total_reportes,
               {$subFotosP} AS num_fotos,
               {$subVideosP} AS num_videos
        FROM publicaciones p
        LEFT JOIN usuarios u ON p.usuario_id = u.id
        " . (!empty($colsC) && isset($colsP['comunidad_id']) ? "LEFT JOIN comunidades c ON p.comunidad_id = c.id" : "") . "
        " . (!empty($colsJ) && isset($colsP['juego_id']) ? "LEFT JOIN juegos j ON p.juego_id = j.id" : "") . "
        " . (!empty($whereP) ? ("WHERE " . implode(' AND ', $whereP)) : "") . "
        ORDER BY p.id DESC
    ";
    $stP = $pdo->prepare($sqlP);
    $stP->execute($paramsP);
    $todosP = $stP->fetchAll();

    $todosP = array_values(array_filter($todosP, function ($p) use ($filtroSitio, $filtroEstado, $pill) {
        $est = strtolower((string)$p['estado_moderacion']);
        $esForo = ((int)$p['comunidad_id'] > 0);
        if ($filtroSitio === 'juegos' && $esForo) return false;
        if ($filtroSitio === 'foros' && !$esForo) return false;
        if ($filtroEstado !== '' && $est !== $filtroEstado) return false;
        if ($pill === 'reportadas' && (int)$p['total_reportes'] <= 0) return false;
        if ($pill === 'pendientes' && $est !== 'pendiente') return false;
        if ($pill === 'ocultas' && $est !== 'oculta') return false;
        if ($pill === 'video' && (int)$p['num_videos'] <= 0) return false;
        if ($pill === 'fotos' && (int)$p['num_fotos'] <= 0) return false;
        return true;
    }));

    $totalPostsFiltrados = count($todosP);
    $postsListado = array_slice($todosP, ($pag - 1) * $porPag, $porPag);
}

$vStyle = @filemtime('css/style.css') ?: 1;
$vAdmin = @filemtime('css/admin.css') ?: 1;
$diasSemana = ['Sun' => 'D', 'Mon' => 'L', 'Tue' => 'M', 'Wed' => 'X', 'Thu' => 'J', 'Fri' => 'V', 'Sat' => 'S'];
$maxBar = max(1, max($reportesPorDia ?: [1]));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel de administración - ForoXogo</title>
    <link rel="stylesheet" href="css/style.css?v=<?= $vStyle ?>">
    <link rel="stylesheet" href="css/admin.css?v=<?= $vAdmin ?>">
</head>
<body>
    <div class="adm-super-bar">
        <div class="adm-super-inner">
            <div class="adm-super-texto">
                <span class="adm-super-pill">&#9733; Modo superusuario</span>
                <span>Est&aacute;s viendo ForoXogo con permisos de administrador. Tus acciones quedan en el registro.</span>
            </div>
            <a href="index.php" class="adm-super-salir">Salir del modo admin</a>
        </div>
    </div>

    <?php include 'includes/header.php'; ?>

    <main class="adm-main">
        <?php if ($msgOk !== ''): ?>
            <div class="adm-alerta ok"><?= htmlspecialchars($msgOk) ?></div>
        <?php endif; ?>
        <?php if ($msgErr !== ''): ?>
            <div class="adm-alerta error"><?= htmlspecialchars($msgErr) ?></div>
        <?php endif; ?>

        <div class="adm-layout">
            <aside class="adm-sidebar">
                <a href="admin.php?sec=resumen" class="adm-nav-link <?= $sec === 'resumen' ? 'active' : '' ?>">
                    <span>Resumen</span>
                </a>
                <a href="admin.php?sec=reportes" class="adm-nav-link <?= $sec === 'reportes' ? 'active' : '' ?>">
                    <span>Reportes</span>
                    <span class="adm-nav-badge <?= $totalReportesPend > 0 ? 'warn' : '' ?>"><?= $totalReportesPend ?></span>
                </a>
                <a href="admin.php?sec=usuarios" class="adm-nav-link <?= $sec === 'usuarios' ? 'active' : '' ?>">
                    <span>Usuarios</span>
                    <span class="adm-nav-badge"><?= admFormatNum($totalUsuarios) ?></span>
                </a>
                <a href="admin.php?sec=foros" class="adm-nav-link <?= $sec === 'foros' ? 'active' : '' ?>">
                    <span>Foros</span>
                    <span class="adm-nav-badge"><?= admFormatNum($totalForos) ?></span>
                </a>
                <a href="admin.php?sec=publicaciones" class="adm-nav-link <?= $sec === 'publicaciones' ? 'active' : '' ?>">
                    <span>Publicaciones</span>
                    <span class="adm-nav-badge"><?= admFormatNum($totalPosts) ?></span>
                </a>
                <a href="admin.php?sec=bd" class="adm-nav-link <?= $sec === 'bd' ? 'active' : '' ?>">
                    <span>Base de datos</span>
                    <span class="adm-nav-badge"><?= count($todasTablasBD) ?></span>
                </a>
                <a href="admin.php?sec=registro" class="adm-nav-link <?= $sec === 'registro' ? 'active' : '' ?>">
                    <span>Registro de acciones</span>
                </a>
            </aside>

            <div class="adm-content">

                <?php if ($sec === 'resumen'): ?>
                    <div class="adm-sec-header">
                        <h1 class="adm-sec-title">Panel de administraci&oacute;n</h1>
                        <p class="adm-sec-sub">Vista global de usuarios, foros y publicaciones.</p>
                    </div>

                    <div class="adm-kpis-grid">
                        <div class="adm-kpi-card">
                            <span class="adm-kpi-num cyan"><?= admFormatNum($totalUsuarios) ?></span>
                            <span class="adm-kpi-lbl">Usuarios</span>
                            <span class="adm-kpi-sub">+<?= $usuariosHoy ?> hoy</span>
                        </div>
                        <div class="adm-kpi-card">
                            <span class="adm-kpi-num amber"><?= $totalReportesPend ?></span>
                            <span class="adm-kpi-lbl">Reportes pendientes</span>
                            <span class="adm-kpi-sub"><?= count($colaReportes) ?> elementos en cola</span>
                        </div>
                        <div class="adm-kpi-card">
                            <span class="adm-kpi-num violet"><?= admFormatNum($totalForos) ?></span>
                            <span class="adm-kpi-lbl">Foros</span>
                            <span class="adm-kpi-sub">+<?= $forosSemana ?> esta semana</span>
                        </div>
                        <div class="adm-kpi-card">
                            <span class="adm-kpi-num cyan"><?= admFormatNum($totalPosts) ?></span>
                            <span class="adm-kpi-lbl">Publicaciones</span>
                            <span class="adm-kpi-sub">+<?= $postsHoy ?> hoy</span>
                        </div>
                        <div class="adm-kpi-card">
                            <span class="adm-kpi-num red"><?= $usuariosSuspendidos ?></span>
                            <span class="adm-kpi-lbl">Usuarios suspendidos</span>
                            <span class="adm-kpi-sub"><?= $usuariosSilenciados ?> silenciados</span>
                        </div>
                        <div class="adm-kpi-card">
                            <span class="adm-kpi-num amber"><?= $forosRevision ?></span>
                            <span class="adm-kpi-lbl">Foros en revisi&oacute;n</span>
                            <span class="adm-kpi-sub">Requieren atenci&oacute;n</span>
                        </div>
                    </div>

                    <div class="adm-resumen-grid">
                        <section class="adm-card">
                            <div class="adm-card-cab">
                                <h2 class="adm-card-titulo">Cola global de reportes</h2>
                                <a href="admin.php?sec=reportes" class="adm-link-cyan">Ver todos (<?= count($colaReportes) ?>)</a>
                            </div>

                            <?php if (empty($colaReportes)): ?>
                                <div class="adm-vacio">No hay reportes pendientes en la cola global.</div>
                            <?php else: ?>
                                <?php foreach (array_slice($colaReportes, 0, 5) as $r): ?>
                                    <article class="adm-rep-item">
                                        <div class="adm-rep-meta">
                                            <span class="adm-badge amber">Publicaci&oacute;n</span>
                                            <?php if (!empty($r['foro_slug'])): ?>
                                                <span>f/<?= htmlspecialchars((string)$r['foro_slug']) ?></span>
                                            <?php endif; ?>
                                            <span>&middot; <?= htmlspecialchars((string)($r['autor_nombre'] ?? 'Usuario')) ?></span>
                                            <span class="adm-badge red"><?= max(1, (int)$r['total_reportes']) ?> reportes</span>
                                            <?php if (!empty($r['motivo'])): ?>
                                                <span>&middot; <?= htmlspecialchars((string)$r['motivo']) ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <h3 class="adm-rep-titulo">&laquo;<?= htmlspecialchars(mb_strimwidth((string)$r['titulo'], 0, 95, '...', 'UTF-8')) ?>&raquo;</h3>
                                        <div class="adm-acciones-row">
                                            <a href="publicacion.php?id=<?= (int)$r['id'] ?>" class="adm-btn">Ver en contexto</a>
                                            <form method="POST" class="adm-form-inline">
                                                <input type="hidden" name="volver_sec" value="resumen">
                                                <input type="hidden" name="accion" value="reporte_ignorar">
                                                <input type="hidden" name="publicacion_id" value="<?= (int)$r['id'] ?>">
                                                <button type="submit" class="adm-btn">Ignorar</button>
                                            </form>
                                            <form method="POST" class="adm-form-inline">
                                                <input type="hidden" name="volver_sec" value="resumen">
                                                <input type="hidden" name="accion" value="post_ocultar">
                                                <input type="hidden" name="publicacion_id" value="<?= (int)$r['id'] ?>">
                                                <button type="submit" class="adm-btn warn">Ocultar</button>
                                            </form>
                                            <?php if ((int)$r['usuario_id'] !== $uidActual): ?>
                                                <form method="POST" class="adm-form-inline">
                                                    <input type="hidden" name="volver_sec" value="resumen">
                                                    <input type="hidden" name="accion" value="usuario_suspender">
                                                    <input type="hidden" name="usuario_id" value="<?= (int)$r['usuario_id'] ?>">
                                                    <button type="submit" class="adm-btn danger">Suspender autor</button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </article>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </section>

                        <div>
                            <section class="adm-card">
                                <div class="adm-card-cab">
                                    <h2 class="adm-card-titulo">Reportes por d&iacute;a</h2>
                                    <span class="adm-sec-sub">&Uacute;ltimos 7 d&iacute;as</span>
                                </div>
                                <div class="adm-chart-bars">
                                    <?php foreach ($reportesPorDia as $fechaDia => $cntDia): ?>
                                        <?php
                                        $pct = (int)round(($cntDia / $maxBar) * 100);
                                        $lblDia = $diasSemana[date('D', strtotime($fechaDia))] ?? '?';
                                        ?>
                                        <div class="adm-bar-col">
                                            <span class="adm-bar-val"><?= $cntDia ?></span>
                                            <div class="adm-bar-fill" style="height: <?= max(8, $pct) ?>%;"></div>
                                            <span class="adm-bar-lbl"><?= $lblDia ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </section>

                            <section class="adm-card">
                                <div class="adm-card-cab">
                                    <h2 class="adm-card-titulo">Actividad de moderaci&oacute;n</h2>
                                    <a href="admin.php?sec=registro" class="adm-link-cyan">Ver registro completo</a>
                                </div>
                                <?php if (empty($actividadReciente)): ?>
                                    <div class="adm-vacio">Todav&iacute;a no hay acciones registradas.</div>
                                <?php else: ?>
                                    <?php foreach (array_slice($actividadReciente, 0, 5) as $act): ?>
                                        <div class="adm-feed-item">
                                            <span class="adm-avatar"><?= htmlspecialchars(admSiglas((string)($act['admin_nombre'] ?? 'AD'))) ?></span>
                                            <div>
                                                <div class="adm-feed-txt"><?= htmlspecialchars((string)$act['detalle']) ?></div>
                                                <div class="adm-feed-time"><?= htmlspecialchars(admTiempoRelativo($act['creado_en'] ?? null)) ?></div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </section>
                        </div>
                    </div>

                <?php elseif ($sec === 'reportes'): ?>
                    <div class="adm-sec-header">
                        <h1 class="adm-sec-title">Cola global de reportes</h1>
                        <p class="adm-sec-sub">Revisa publicaciones reportadas o pendientes de aprobaci&oacute;n en todo el sitio.</p>
                    </div>

                    <section class="adm-card">
                        <?php if (empty($colaReportes)): ?>
                            <div class="adm-vacio">No hay reportes pendientes ahora mismo.</div>
                        <?php else: ?>
                            <?php foreach ($colaReportes as $r): ?>
                                <article class="adm-rep-item">
                                    <div class="adm-rep-meta">
                                        <span class="adm-badge amber">Publicaci&oacute;n</span>
                                        <?php if (!empty($r['foro_slug'])): ?>
                                            <span>f/<?= htmlspecialchars((string)$r['foro_slug']) ?></span>
                                        <?php endif; ?>
                                        <span>&middot; <?= htmlspecialchars((string)($r['autor_nombre'] ?? 'Usuario')) ?></span>
                                        <span class="adm-badge red"><?= max(1, (int)$r['total_reportes']) ?> reportes</span>
                                        <span>&middot; <?= htmlspecialchars(admTiempoRelativo($r['fecha'] ?? null)) ?></span>
                                    </div>
                                    <h3 class="adm-rep-titulo"><?= htmlspecialchars((string)$r['titulo']) ?></h3>
                                    <div class="adm-acciones-row">
                                        <a href="publicacion.php?id=<?= (int)$r['id'] ?>" class="adm-btn">Ver completa</a>
                                        <form method="POST" class="adm-form-inline">
                                            <input type="hidden" name="volver_sec" value="reportes">
                                            <input type="hidden" name="accion" value="post_aprobar">
                                            <input type="hidden" name="publicacion_id" value="<?= (int)$r['id'] ?>">
                                            <button type="submit" class="adm-btn ok">Aprobar y limpiar</button>
                                        </form>
                                        <form method="POST" class="adm-form-inline">
                                            <input type="hidden" name="volver_sec" value="reportes">
                                            <input type="hidden" name="accion" value="post_ocultar">
                                            <input type="hidden" name="publicacion_id" value="<?= (int)$r['id'] ?>">
                                            <button type="submit" class="adm-btn warn">Ocultar</button>
                                        </form>
                                        <form method="POST" class="adm-form-inline">
                                            <input type="hidden" name="volver_sec" value="reportes">
                                            <input type="hidden" name="accion" value="post_eliminar">
                                            <input type="hidden" name="publicacion_id" value="<?= (int)$r['id'] ?>">
                                            <button type="submit" class="adm-btn danger">Eliminar</button>
                                        </form>
                                        <?php if ((int)$r['usuario_id'] !== $uidActual): ?>
                                            <form method="POST" class="adm-form-inline">
                                                <input type="hidden" name="volver_sec" value="reportes">
                                                <input type="hidden" name="accion" value="usuario_suspender">
                                                <input type="hidden" name="usuario_id" value="<?= (int)$r['usuario_id'] ?>">
                                                <button type="submit" class="adm-btn danger">Suspender autor</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </section>

                <?php elseif ($sec === 'usuarios'): ?>
                    <div class="adm-sec-header">
                        <h1 class="adm-sec-title">Usuarios</h1>
                        <p class="adm-sec-sub">Todos los usuarios de ForoXogo: roles, sanciones y actividad.</p>
                    </div>

                    <form method="GET" action="admin.php" class="adm-toolbar">
                        <input type="hidden" name="sec" value="usuarios">
                        <input type="hidden" name="pill" value="<?= htmlspecialchars($pill) ?>">
                        <input type="search" name="q" class="adm-search-input" placeholder="Buscar por nombre o correo..." value="<?= htmlspecialchars($q) ?>">
                        <select name="rol" class="adm-select" onchange="this.form.submit()">
                            <option value="">Todos los roles</option>
                            <option value="admin" <?= $filtroRol === 'admin' ? 'selected' : '' ?>>Admin</option>
                            <option value="moderador" <?= $filtroRol === 'moderador' ? 'selected' : '' ?>>Moderador</option>
                            <option value="usuario" <?= $filtroRol === 'usuario' ? 'selected' : '' ?>>Usuario</option>
                        </select>
                        <select name="estado" class="adm-select" onchange="this.form.submit()">
                            <option value="">Cualquier estado</option>
                            <option value="activo" <?= $filtroEstado === 'activo' ? 'selected' : '' ?>>Activo</option>
                            <option value="silenciado" <?= $filtroEstado === 'silenciado' ? 'selected' : '' ?>>Silenciado</option>
                            <option value="suspendido" <?= $filtroEstado === 'suspendido' ? 'selected' : '' ?>>Suspendido</option>
                        </select>
                        <button type="submit" class="adm-btn primary" style="height:38px;padding:0 14px;">Filtrar</button>
                    </form>

                    <div class="adm-pills-row">
                        <?php
                        $pillsU = ['todos' => 'Todos', 'reportes' => 'Con reportes', 'silenciados' => 'Silenciados', 'suspendidos' => 'Suspendidos', 'nuevos' => 'Nuevos (7 días)'];
                        foreach ($pillsU as $kP => $lblP):
                        ?>
                            <a href="<?= htmlspecialchars(admBuildUrl(['sec' => 'usuarios', 'pill' => $kP, 'pag' => 1])) ?>" class="adm-pill <?= $pill === $kP ? 'active' : '' ?>">
                                <?= htmlspecialchars($lblP) ?>
                            </a>
                        <?php endforeach; ?>
                    </div>

                    <form method="POST" id="admBulkForm" class="adm-bulk-bar" hidden>
                        <input type="hidden" name="volver_sec" value="usuarios">
                        <input type="hidden" name="accion" value="usuarios_masivo">
                        <input type="hidden" name="sub_accion" id="admBulkSubAcc" value="">
                        <input type="hidden" name="nuevo_rol" id="admBulkRol" value="">
                        <div id="admBulkHiddenIds"></div>

                        <div><strong id="admBulkCount">0</strong> seleccionados</div>
                        <div class="adm-acciones-row">
                            <button type="button" class="adm-btn warn" data-bulk="silenciar">Silenciar</button>
                            <button type="button" class="adm-btn danger" data-bulk="suspender">Suspender</button>
                            <select id="admSelectRolMasivo" class="adm-select" style="height:29px;font-size:0.75rem;">
                                <option value="">Cambiar rol...</option>
                                <option value="usuario">Usuario</option>
                                <option value="moderador">Moderador</option>
                                <option value="admin">Admin</option>
                            </select>
                            <button type="button" class="adm-btn" id="admBulkClear">Quitar selecci&oacute;n</button>
                        </div>
                    </form>

                    <div class="adm-table-wrap">
                        <table class="adm-table">
                            <thead>
                                <tr>
                                    <th style="width:32px;"><input type="checkbox" id="admCheckAll"></th>
                                    <th>Usuario</th>
                                    <th>Rol</th>
                                    <th>Estado</th>
                                    <th>Publ.</th>
                                    <th>Reportes</th>
                                    <th>Alta</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($usuariosListado)): ?>
                                    <tr><td colspan="8" class="adm-vacio">No se encontraron usuarios.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($usuariosListado as $u): ?>
                                        <?php
                                        $uidFila = (int)$u['id'];
                                        $rolU = strtolower((string)$u['rol']);
                                        $estU = strtolower((string)$u['estado']);
                                        $repU = (int)$u['total_reportes'];
                                        $clsRol = $rolU === 'admin' ? 'violet' : ($rolU === 'moderador' ? 'cyan' : 'neutral');
                                        $clsEst = $estU === 'suspendido' ? 'red' : ($estU === 'silenciado' ? 'amber' : 'green');
                                        $clsRep = $repU >= 5 ? 'high' : ($repU > 0 ? 'med' : 'zero');
                                        $urlPerf = ($uidFila === $uidActual) ? 'perfil.php' : ('ver-perfil.php?id=' . $uidFila);
                                        ?>
                                        <tr>
                                            <td>
                                                <?php if ($uidFila !== $uidActual): ?>
                                                    <input type="checkbox" class="adm-row-check" value="<?= $uidFila ?>">
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="adm-entity-cell">
                                                    <span class="adm-avatar">
                                                        <?php if (!empty($u['avatar'])): ?>
                                                            <img src="<?= htmlspecialchars((string)$u['avatar']) ?>" alt="" onerror="this.style.display='none'; this.nextElementSibling.style.display='';">
                                                            <span style="display:none;"><?= htmlspecialchars(admSiglas((string)$u['usuario'])) ?></span>
                                                        <?php else: ?>
                                                            <?= htmlspecialchars(admSiglas((string)$u['usuario'])) ?>
                                                        <?php endif; ?>
                                                    </span>
                                                    <div>
                                                        <a href="<?= htmlspecialchars($urlPerf) ?>" class="adm-entity-title"><?= htmlspecialchars((string)$u['usuario']) ?></a>
                                                        <div class="adm-entity-sub"><?= htmlspecialchars((string)$u['correo']) ?></div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td><span class="adm-badge <?= $clsRol ?>"><?= ucfirst($rolU) ?></span></td>
                                            <td>
                                                <span class="adm-badge <?= $clsEst ?>">
                                                    <?= ucfirst($estU) ?>
                                                    <?php if ($estU === 'silenciado' && !empty($u['silenciado_hasta'])): ?>
                                                        (<?= date('d/m', strtotime((string)$u['silenciado_hasta'])) ?>)
                                                    <?php endif; ?>
                                                </span>
                                            </td>
                                            <td><?= (int)$u['total_posts'] ?></td>
                                            <td><span class="adm-rep-num <?= $clsRep ?>"><?= $repU ?></span></td>
                                            <td><?= htmlspecialchars(admMesCorto($u['alta'] ?? null)) ?></td>
                                            <td>
                                                <div class="adm-acciones-row">
                                                    <a href="<?= htmlspecialchars($urlPerf) ?>" class="adm-btn">Ver</a>
                                                    <?php if ($uidFila !== $uidActual): ?>
                                                        <?php if ($estU === 'suspendido' || $estU === 'silenciado'): ?>
                                                            <form method="POST" class="adm-form-inline">
                                                                <input type="hidden" name="volver_sec" value="usuarios">
                                                                <input type="hidden" name="accion" value="usuario_reactivar">
                                                                <input type="hidden" name="usuario_id" value="<?= $uidFila ?>">
                                                                <button type="submit" class="adm-btn ok">Reactivar</button>
                                                            </form>
                                                        <?php else: ?>
                                                            <form method="POST" class="adm-form-inline">
                                                                <input type="hidden" name="volver_sec" value="usuarios">
                                                                <input type="hidden" name="accion" value="usuario_silenciar">
                                                                <input type="hidden" name="usuario_id" value="<?= $uidFila ?>">
                                                                <button type="submit" class="adm-btn warn">Silenciar</button>
                                                            </form>
                                                            <form method="POST" class="adm-form-inline">
                                                                <input type="hidden" name="volver_sec" value="usuarios">
                                                                <input type="hidden" name="accion" value="usuario_suspender">
                                                                <input type="hidden" name="usuario_id" value="<?= $uidFila ?>">
                                                                <button type="submit" class="adm-btn danger">Suspender</button>
                                                            </form>
                                                        <?php endif; ?>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>

                        <?php
                        $totPagsU = max(1, (int)ceil($totalUsuariosFiltrados / $porPag));
                        $desdeU = $totalUsuariosFiltrados > 0 ? (($pag - 1) * $porPag + 1) : 0;
                        $hastaU = min($totalUsuariosFiltrados, $pag * $porPag);
                        ?>
                        <div class="adm-table-footer">
                            <span>Mostrando <?= $desdeU ?>&ndash;<?= $hastaU ?> de <?= number_format($totalUsuariosFiltrados, 0, ',', '.') ?></span>
                            <div class="adm-acciones-row">
                                <?php if ($pag > 1): ?>
                                    <a href="<?= htmlspecialchars(admBuildUrl(['sec' => 'usuarios', 'pag' => $pag - 1])) ?>" class="adm-btn">Anterior</a>
                                <?php endif; ?>
                                <?php if ($pag < $totPagsU): ?>
                                    <a href="<?= htmlspecialchars(admBuildUrl(['sec' => 'usuarios', 'pag' => $pag + 1])) ?>" class="adm-btn">Siguiente</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                <?php elseif ($sec === 'foros'): ?>
                    <div class="adm-sec-header">
                        <h1 class="adm-sec-title">Foros</h1>
                        <p class="adm-sec-sub">Todas las comunidades creadas por los usuarios.</p>
                    </div>

                    <form method="GET" action="admin.php" class="adm-toolbar">
                        <input type="hidden" name="sec" value="foros">
                        <input type="hidden" name="pill" value="<?= htmlspecialchars($pill) ?>">
                        <input type="search" name="q" class="adm-search-input" placeholder="Buscar foro..." value="<?= htmlspecialchars($q) ?>">
                        <select name="estado" class="adm-select" onchange="this.form.submit()">
                            <option value="">Cualquier estado</option>
                            <option value="activo" <?= $filtroEstado === 'activo' ? 'selected' : '' ?>>Activo</option>
                            <option value="en_revision" <?= $filtroEstado === 'en_revision' ? 'selected' : '' ?>>En revisi&oacute;n</option>
                            <option value="suspendido" <?= $filtroEstado === 'suspendido' ? 'selected' : '' ?>>Suspendido</option>
                            <option value="cerrado" <?= $filtroEstado === 'cerrado' ? 'selected' : '' ?>>Cerrado</option>
                        </select>
                        <select name="priv" class="adm-select" onchange="this.form.submit()">
                            <option value="">Toda privacidad</option>
                            <option value="publico" <?= $filtroPriv === 'publico' ? 'selected' : '' ?>>P&uacute;blico</option>
                            <option value="restringido" <?= $filtroPriv === 'restringido' ? 'selected' : '' ?>>Restringido</option>
                            <option value="privado" <?= $filtroPriv === 'privado' ? 'selected' : '' ?>>Privado</option>
                        </select>
                        <button type="submit" class="adm-btn primary" style="height:38px;padding:0 14px;">Filtrar</button>
                    </form>

                    <div class="adm-pills-row">
                        <?php
                        $pillsF = ['todos' => 'Todos', 'revision' => 'En revisión', 'reportes' => 'Con reportes', 'privados' => 'Privados', 'suspendidos' => 'Suspendidos'];
                        foreach ($pillsF as $kP => $lblP):
                        ?>
                            <a href="<?= htmlspecialchars(admBuildUrl(['sec' => 'foros', 'pill' => $kP, 'pag' => 1])) ?>" class="adm-pill <?= $pill === $kP ? 'active' : '' ?>">
                                <?= htmlspecialchars($lblP) ?>
                            </a>
                        <?php endforeach; ?>
                    </div>

                    <div class="adm-table-wrap">
                        <table class="adm-table">
                            <thead>
                                <tr>
                                    <th>Foro</th>
                                    <th>Creador</th>
                                    <th>Miembros</th>
                                    <th>Privacidad</th>
                                    <th>Reportes</th>
                                    <th>Estado</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($forosListado)): ?>
                                    <tr><td colspan="7" class="adm-vacio">No se encontraron foros.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($forosListado as $f): ?>
                                        <?php
                                        $fid = (int)$f['id'];
                                        $estF = strtolower((string)$f['estado']);
                                        $privF = strtolower((string)$f['privacidad']);
                                        $repF = (int)$f['total_reportes'];
                                        $clsEstF = in_array($estF, ['suspendido', 'cerrado'], true) ? 'red' : ($estF === 'en_revision' ? 'amber' : 'green');
                                        $lblEstF = match ($estF) {
                                            'en_revision' => 'En revisión',
                                            'suspendido'  => 'Suspendido',
                                            'cerrado'     => 'Cerrado',
                                            default       => 'Activo',
                                        };
                                        $clsRepF = $repF >= 5 ? 'high' : ($repF > 0 ? 'med' : 'zero');
                                        ?>
                                        <tr>
                                            <td>
                                                <div class="adm-entity-cell">
                                                    <span class="adm-avatar square" style="background: <?= htmlspecialchars((string)$f['icono_color']) ?>;">
                                                        <?php if (!empty($f['icono_img'])): ?>
                                                            <img src="<?= htmlspecialchars((string)$f['icono_img']) ?>" alt="" onerror="this.style.display='none'; this.nextElementSibling.style.display='';">
                                                            <span style="display:none;"><?= htmlspecialchars(admSiglas((string)$f['nombre'])) ?></span>
                                                        <?php else: ?>
                                                            <?= htmlspecialchars(admSiglas((string)$f['nombre'])) ?>
                                                        <?php endif; ?>
                                                    </span>
                                                    <div>
                                                        <a href="foro.php?f=<?= urlencode((string)$f['slug']) ?>" class="adm-entity-title"><?= htmlspecialchars((string)$f['nombre']) ?></a>
                                                        <div class="adm-entity-sub">f/<?= htmlspecialchars((string)$f['slug']) ?></div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td><?= htmlspecialchars((string)$f['creador_nombre']) ?></td>
                                            <td><?= number_format((int)$f['total_miembros'], 0, ',', '.') ?></td>
                                            <td><span class="adm-badge neutral"><?= ucfirst($privF) ?></span></td>
                                            <td><span class="adm-rep-num <?= $clsRepF ?>"><?= $repF ?></span></td>
                                            <td><span class="adm-badge <?= $clsEstF ?>"><?= htmlspecialchars($lblEstF) ?></span></td>
                                            <td>
                                                <div class="adm-acciones-row">
                                                    <a href="foro.php?f=<?= urlencode((string)$f['slug']) ?>" class="adm-btn">Ver</a>
                                                    <?php if ($estF === 'activo'): ?>
                                                        <form method="POST" class="adm-form-inline">
                                                            <input type="hidden" name="volver_sec" value="foros">
                                                            <input type="hidden" name="accion" value="foro_revisar">
                                                            <input type="hidden" name="foro_id" value="<?= $fid ?>">
                                                            <button type="submit" class="adm-btn warn">Revisar</button>
                                                        </form>
                                                        <form method="POST" class="adm-form-inline">
                                                            <input type="hidden" name="volver_sec" value="foros">
                                                            <input type="hidden" name="accion" value="foro_suspender">
                                                            <input type="hidden" name="foro_id" value="<?= $fid ?>">
                                                            <button type="submit" class="adm-btn danger">Suspender</button>
                                                        </form>
                                                    <?php elseif ($estF === 'en_revision'): ?>
                                                        <form method="POST" class="adm-form-inline">
                                                            <input type="hidden" name="volver_sec" value="foros">
                                                            <input type="hidden" name="accion" value="foro_aprobar">
                                                            <input type="hidden" name="foro_id" value="<?= $fid ?>">
                                                            <button type="submit" class="adm-btn ok">Aprobar</button>
                                                        </form>
                                                        <form method="POST" class="adm-form-inline">
                                                            <input type="hidden" name="volver_sec" value="foros">
                                                            <input type="hidden" name="accion" value="foro_suspender">
                                                            <input type="hidden" name="foro_id" value="<?= $fid ?>">
                                                            <button type="submit" class="adm-btn danger">Suspender</button>
                                                        </form>
                                                    <?php else: ?>
                                                        <form method="POST" class="adm-form-inline">
                                                            <input type="hidden" name="volver_sec" value="foros">
                                                            <input type="hidden" name="accion" value="foro_reactivar">
                                                            <input type="hidden" name="foro_id" value="<?= $fid ?>">
                                                            <button type="submit" class="adm-btn ok">Reactivar</button>
                                                        </form>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>

                        <?php
                        $totPagsF = max(1, (int)ceil($totalForosFiltrados / $porPag));
                        $desdeF = $totalForosFiltrados > 0 ? (($pag - 1) * $porPag + 1) : 0;
                        $hastaF = min($totalForosFiltrados, $pag * $porPag);
                        ?>
                        <div class="adm-table-footer">
                            <span>Mostrando <?= $desdeF ?>&ndash;<?= $hastaF ?> de <?= number_format($totalForosFiltrados, 0, ',', '.') ?></span>
                            <div class="adm-acciones-row">
                                <?php if ($pag > 1): ?>
                                    <a href="<?= htmlspecialchars(admBuildUrl(['sec' => 'foros', 'pag' => $pag - 1])) ?>" class="adm-btn">Anterior</a>
                                <?php endif; ?>
                                <?php if ($pag < $totPagsF): ?>
                                    <a href="<?= htmlspecialchars(admBuildUrl(['sec' => 'foros', 'pag' => $pag + 1])) ?>" class="adm-btn">Siguiente</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                <?php elseif ($sec === 'publicaciones'): ?>
                    <div class="adm-sec-header">
                        <h1 class="adm-sec-title">Publicaciones</h1>
                        <p class="adm-sec-sub">Todas las publicaciones, de juegos y de foros.</p>
                    </div>

                    <form method="GET" action="admin.php" class="adm-toolbar">
                        <input type="hidden" name="sec" value="publicaciones">
                        <input type="hidden" name="pill" value="<?= htmlspecialchars($pill) ?>">
                        <input type="search" name="q" class="adm-search-input" placeholder="Buscar por título o autor..." value="<?= htmlspecialchars($q) ?>">
                        <select name="sitio" class="adm-select" onchange="this.form.submit()">
                            <option value="">Todo el sitio</option>
                            <option value="juegos" <?= $filtroSitio === 'juegos' ? 'selected' : '' ?>>Solo juegos</option>
                            <option value="foros" <?= $filtroSitio === 'foros' ? 'selected' : '' ?>>Solo foros</option>
                        </select>
                        <select name="estado" class="adm-select" onchange="this.form.submit()">
                            <option value="">Cualquier estado</option>
                            <option value="aprobada" <?= $filtroEstado === 'aprobada' ? 'selected' : '' ?>>Visible</option>
                            <option value="pendiente" <?= $filtroEstado === 'pendiente' ? 'selected' : '' ?>>Pendiente</option>
                            <option value="oculta" <?= $filtroEstado === 'oculta' ? 'selected' : '' ?>>Oculta</option>
                            <option value="eliminada" <?= $filtroEstado === 'eliminada' ? 'selected' : '' ?>>Eliminada</option>
                        </select>
                        <button type="submit" class="adm-btn primary" style="height:38px;padding:0 14px;">Filtrar</button>
                    </form>

                    <div class="adm-pills-row">
                        <?php
                        $pillsP = ['todos' => 'Todas', 'reportadas' => 'Reportadas', 'pendientes' => 'Pendientes de aprobar', 'ocultas' => 'Ocultas', 'video' => 'Con vídeo', 'fotos' => 'Con fotos'];
                        foreach ($pillsP as $kP => $lblP):
                        ?>
                            <a href="<?= htmlspecialchars(admBuildUrl(['sec' => 'publicaciones', 'pill' => $kP, 'pag' => 1])) ?>" class="adm-pill <?= $pill === $kP ? 'active' : '' ?>">
                                <?= htmlspecialchars($lblP) ?>
                            </a>
                        <?php endforeach; ?>
                    </div>

                    <div class="adm-table-wrap">
                        <table class="adm-table">
                            <thead>
                                <tr>
                                    <th>Publicaci&oacute;n</th>
                                    <th>Autor</th>
                                    <th>Votos</th>
                                    <th>Reportes</th>
                                    <th>Estado</th>
                                    <th>Fecha</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($postsListado)): ?>
                                    <tr><td colspan="7" class="adm-vacio">No se encontraron publicaciones.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($postsListado as $p): ?>
                                        <?php
                                        $pid = (int)$p['id'];
                                        $estP = strtolower((string)$p['estado_moderacion']);
                                        $repP = (int)$p['total_reportes'];
                                        $clsEstP = match ($estP) {
                                            'aprobada'  => 'green',
                                            'pendiente' => 'amber',
                                            'oculta'    => 'amber',
                                            default     => 'red',
                                        };
                                        $lblEstP = match ($estP) {
                                            'aprobada'  => 'Visible',
                                            'pendiente' => 'Pendiente de aprobar',
                                            'oculta'    => 'Oculta',
                                            default     => 'Eliminada',
                                        };
                                        $clsRepP = $repP >= 5 ? 'high' : ($repP > 0 ? 'med' : 'zero');
                                        $contextoP = !empty($p['foro_slug']) ? ('f/' . $p['foro_slug']) : (string)($p['juego_titulo'] ?? 'General');
                                        ?>
                                        <tr>
                                            <td>
                                                <a href="publicacion.php?id=<?= $pid ?>" class="adm-entity-title"><?= htmlspecialchars((string)$p['titulo']) ?></a>
                                                <div class="adm-entity-sub">
                                                    <?= htmlspecialchars($contextoP) ?>
                                                    <?php if ((int)$p['num_fotos'] > 0): ?> &middot; <?= (int)$p['num_fotos'] ?> fotos<?php endif; ?>
                                                    <?php if ((int)$p['num_videos'] > 0): ?> &middot; V&iacute;deo<?php endif; ?>
                                                </div>
                                            </td>
                                            <td><?= htmlspecialchars((string)$p['autor_nombre']) ?></td>
                                            <td><?= (int)$p['total_votos'] ?></td>
                                            <td><span class="adm-rep-num <?= $clsRepP ?>"><?= $repP ?></span></td>
                                            <td><span class="adm-badge <?= $clsEstP ?>"><?= htmlspecialchars($lblEstP) ?></span></td>
                                            <td><?= htmlspecialchars(admTiempoRelativo($p['fecha'] ?? null)) ?></td>
                                            <td>
                                                <div class="adm-acciones-row">
                                                    <a href="publicacion.php?id=<?= $pid ?>" class="adm-btn">Ver</a>
                                                    <?php if ($estP === 'aprobada'): ?>
                                                        <form method="POST" class="adm-form-inline">
                                                            <input type="hidden" name="volver_sec" value="publicaciones">
                                                            <input type="hidden" name="accion" value="post_ocultar">
                                                            <input type="hidden" name="publicacion_id" value="<?= $pid ?>">
                                                            <button type="submit" class="adm-btn warn">Ocultar</button>
                                                        </form>
                                                        <form method="POST" class="adm-form-inline">
                                                            <input type="hidden" name="volver_sec" value="publicaciones">
                                                            <input type="hidden" name="accion" value="post_eliminar">
                                                            <input type="hidden" name="publicacion_id" value="<?= $pid ?>">
                                                            <button type="submit" class="adm-btn danger">Eliminar</button>
                                                        </form>
                                                    <?php elseif ($estP === 'pendiente'): ?>
                                                        <form method="POST" class="adm-form-inline">
                                                            <input type="hidden" name="volver_sec" value="publicaciones">
                                                            <input type="hidden" name="accion" value="post_aprobar">
                                                            <input type="hidden" name="publicacion_id" value="<?= $pid ?>">
                                                            <button type="submit" class="adm-btn ok">Aprobar</button>
                                                        </form>
                                                        <form method="POST" class="adm-form-inline">
                                                            <input type="hidden" name="volver_sec" value="publicaciones">
                                                            <input type="hidden" name="accion" value="post_rechazar">
                                                            <input type="hidden" name="publicacion_id" value="<?= $pid ?>">
                                                            <button type="submit" class="adm-btn danger">Rechazar</button>
                                                        </form>
                                                    <?php else: ?>
                                                        <form method="POST" class="adm-form-inline">
                                                            <input type="hidden" name="volver_sec" value="publicaciones">
                                                            <input type="hidden" name="accion" value="post_restaurar">
                                                            <input type="hidden" name="publicacion_id" value="<?= $pid ?>">
                                                            <button type="submit" class="adm-btn ok">Restaurar</button>
                                                        </form>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>

                        <?php
                        $totPagsP = max(1, (int)ceil($totalPostsFiltrados / $porPag));
                        $desdeP = $totalPostsFiltrados > 0 ? (($pag - 1) * $porPag + 1) : 0;
                        $hastaP = min($totalPostsFiltrados, $pag * $porPag);
                        ?>
                        <div class="adm-table-footer">
                            <span>Mostrando <?= $desdeP ?>&ndash;<?= $hastaP ?> de <?= number_format($totalPostsFiltrados, 0, ',', '.') ?></span>
                            <div class="adm-acciones-row">
                                <?php if ($pag > 1): ?>
                                    <a href="<?= htmlspecialchars(admBuildUrl(['sec' => 'publicaciones', 'pag' => $pag - 1])) ?>" class="adm-btn">Anterior</a>
                                <?php endif; ?>
                                <?php if ($pag < $totPagsP): ?>
                                    <a href="<?= htmlspecialchars(admBuildUrl(['sec' => 'publicaciones', 'pag' => $pag + 1])) ?>" class="adm-btn">Siguiente</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                <?php elseif ($sec === 'bd'): ?>
                    <div class="adm-sec-header">
                        <h1 class="adm-sec-title">Base de datos — foroxogo</h1>
                        <p class="adm-sec-sub">Consulta, inserta, actualiza y elimina datos en todas las tablas de la base de datos.</p>
                    </div>

                    <div class="adm-pills-row">
                        <?php foreach ($todasTablasBD as $tNom): ?>
                            <a href="<?= htmlspecialchars(admBuildUrl(['sec' => 'bd', 'tabla' => $tNom, 'editar_id' => '', 'pag' => 1])) ?>" class="adm-pill <?= $tablaActivaBD === $tNom ? 'active' : '' ?>">
                                <?= htmlspecialchars($tNom) ?>
                            </a>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($tablaActivaBD !== ''): ?>
                        <?php if ($bdFilaEditar !== null && $bdPkCol !== null): ?>
                            <section class="adm-card">
                                <div class="adm-card-cab">
                                    <h2 class="adm-card-titulo">Actualizar registro en <code><?= htmlspecialchars($tablaActivaBD) ?></code> (<?= htmlspecialchars($bdPkCol) ?> = <?= htmlspecialchars((string)$bdFilaEditar[$bdPkCol]) ?>)</h2>
                                    <a href="<?= htmlspecialchars(admBuildUrl(['sec' => 'bd', 'tabla' => $tablaActivaBD, 'editar_id' => '', 'pag' => $pag])) ?>" class="adm-link-cyan">Cancelar edición</a>
                                </div>
                                <form method="POST" action="<?= htmlspecialchars(admBuildUrl(['sec' => 'bd', 'tabla' => $tablaActivaBD, 'pag' => $pag])) ?>">
                                    <input type="hidden" name="volver_sec" value="bd">
                                    <input type="hidden" name="tabla_bd" value="<?= htmlspecialchars($tablaActivaBD) ?>">
                                    <input type="hidden" name="accion" value="bd_actualizar">
                                    <input type="hidden" name="pk_valor" value="<?= htmlspecialchars((string)$bdFilaEditar[$bdPkCol]) ?>">

                                    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:10px;margin-bottom:14px;">
                                        <?php foreach ($bdDetalleCols as $cInfo): ?>
                                            <?php
                                            $cField = (string)$cInfo['Field'];
                                            $cExtra = strtolower((string)($cInfo['Extra'] ?? ''));
                                            if ($cField === $bdPkCol || str_contains($cExtra, 'auto_increment')) continue;
                                            $valAct = (string)($bdFilaEditar[$cField] ?? '');
                                            ?>
                                            <div>
                                                <label style="display:block;font-size:0.74rem;font-weight:700;color:#94A3B8;margin-bottom:4px;"><?= htmlspecialchars($cField) ?></label>
                                                <input type="text" name="campos[<?= htmlspecialchars($cField) ?>]" class="adm-search-input" style="width:100%;min-width:0;box-sizing:border-box;" value="<?= htmlspecialchars($valAct) ?>">
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <button type="submit" class="adm-btn ok" style="height:36px;padding:0 16px;">Guardar cambios (UPDATE)</button>
                                </form>
                            </section>
                        <?php else: ?>
                            <section class="adm-card">
                                <div class="adm-card-cab">
                                    <h2 class="adm-card-titulo">Insertar nuevo registro en <code><?= htmlspecialchars($tablaActivaBD) ?></code></h2>
                                </div>
                                <form method="POST" action="<?= htmlspecialchars(admBuildUrl(['sec' => 'bd', 'tabla' => $tablaActivaBD, 'pag' => $pag])) ?>">
                                    <input type="hidden" name="volver_sec" value="bd">
                                    <input type="hidden" name="tabla_bd" value="<?= htmlspecialchars($tablaActivaBD) ?>">
                                    <input type="hidden" name="accion" value="bd_insertar">

                                    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:10px;margin-bottom:14px;">
                                        <?php foreach ($bdDetalleCols as $cInfo): ?>
                                            <?php
                                            $cField = (string)$cInfo['Field'];
                                            $cExtra = strtolower((string)($cInfo['Extra'] ?? ''));
                                            if (str_contains($cExtra, 'auto_increment')) continue;
                                            ?>
                                            <div>
                                                <label style="display:block;font-size:0.74rem;font-weight:700;color:#94A3B8;margin-bottom:4px;">
                                                    <?= htmlspecialchars($cField) ?> <span style="color:#64748B;">(<?= htmlspecialchars((string)$cInfo['Type']) ?>)</span>
                                                </label>
                                                <input type="text" name="campos[<?= htmlspecialchars($cField) ?>]" class="adm-search-input" style="width:100%;min-width:0;box-sizing:border-box;" placeholder="<?= htmlspecialchars((string)($cInfo['Default'] ?? '')) ?>">
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <button type="submit" class="adm-btn primary" style="height:36px;padding:0 16px;">+ Insertar registro (INSERT)</button>
                                </form>
                            </section>
                        <?php endif; ?>

                        <form method="GET" action="admin.php" class="adm-toolbar">
                            <input type="hidden" name="sec" value="bd">
                            <input type="hidden" name="tabla" value="<?= htmlspecialchars($tablaActivaBD) ?>">
                            <input type="search" name="q" class="adm-search-input" placeholder="Buscar en <?= htmlspecialchars($tablaActivaBD) ?>..." value="<?= htmlspecialchars($q) ?>">
                            <button type="submit" class="adm-btn primary" style="height:38px;padding:0 14px;">Consultar (SELECT)</button>
                            <?php if ($q !== ''): ?>
                                <a href="<?= htmlspecialchars(admBuildUrl(['sec' => 'bd', 'tabla' => $tablaActivaBD, 'q' => ''])) ?>" class="adm-btn" style="height:38px;">Limpiar</a>
                            <?php endif; ?>
                        </form>

                        <div class="adm-table-wrap">
                            <table class="adm-table">
                                <thead>
                                    <tr>
                                        <?php foreach ($bdDetalleCols as $cInfo): ?>
                                            <th><?= htmlspecialchars((string)$cInfo['Field']) ?></th>
                                        <?php endforeach; ?>
                                        <?php if ($bdPkCol !== null): ?>
                                            <th>Acciones</th>
                                        <?php endif; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($bdFilas)): ?>
                                        <tr><td colspan="<?= count($bdDetalleCols) + ($bdPkCol !== null ? 1 : 0) ?>" class="adm-vacio">No hay registros en esta tabla con ese criterio.</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($bdFilas as $fila): ?>
                                            <?php $pkValFila = $bdPkCol !== null ? (string)($fila[$bdPkCol] ?? '') : ''; ?>
                                            <tr>
                                                <?php foreach ($bdDetalleCols as $cInfo): ?>
                                                    <?php
                                                    $cField = (string)$cInfo['Field'];
                                                    $valCell = (string)($fila[$cField] ?? '');
                                                    $valCorto = mb_strimwidth($valCell, 0, 70, '...', 'UTF-8');
                                                    ?>
                                                    <td title="<?= htmlspecialchars($valCell) ?>"><?= htmlspecialchars($valCorto) ?></td>
                                                <?php endforeach; ?>

                                                <?php if ($bdPkCol !== null && $pkValFila !== ''): ?>
                                                    <td>
                                                        <div class="adm-acciones-row">
                                                            <a href="<?= htmlspecialchars(admBuildUrl(['sec' => 'bd', 'tabla' => $tablaActivaBD, 'editar_id' => $pkValFila, 'pag' => $pag])) ?>" class="adm-btn warn">Editar</a>
                                                            <form method="POST" action="<?= htmlspecialchars(admBuildUrl(['sec' => 'bd', 'tabla' => $tablaActivaBD, 'pag' => $pag])) ?>" class="adm-form-inline" onsubmit="return confirm('¿Eliminar este registro de <?= htmlspecialchars($tablaActivaBD) ?>?');">
                                                                <input type="hidden" name="volver_sec" value="bd">
                                                                <input type="hidden" name="tabla_bd" value="<?= htmlspecialchars($tablaActivaBD) ?>">
                                                                <input type="hidden" name="accion" value="bd_eliminar">
                                                                <input type="hidden" name="pk_valor" value="<?= htmlspecialchars($pkValFila) ?>">
                                                                <button type="submit" class="adm-btn danger">Eliminar</button>
                                                            </form>
                                                        </div>
                                                    </td>
                                                <?php endif; ?>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>

                            <?php
                            $totPagsBD = max(1, (int)ceil($bdTotalFilas / $porPag));
                            $desdeBD = $bdTotalFilas > 0 ? (($pag - 1) * $porPag + 1) : 0;
                            $hastaBD = min($bdTotalFilas, $pag * $porPag);
                            ?>
                            <div class="adm-table-footer">
                                <span>Mostrando <?= $desdeBD ?>&ndash;<?= $hastaBD ?> de <?= number_format($bdTotalFilas, 0, ',', '.') ?> registros en <code><?= htmlspecialchars($tablaActivaBD) ?></code></span>
                                <div class="adm-acciones-row">
                                    <?php if ($pag > 1): ?>
                                        <a href="<?= htmlspecialchars(admBuildUrl(['sec' => 'bd', 'tabla' => $tablaActivaBD, 'pag' => $pag - 1])) ?>" class="adm-btn">Anterior</a>
                                    <?php endif; ?>
                                    <?php if ($pag < $totPagsBD): ?>
                                        <a href="<?= htmlspecialchars(admBuildUrl(['sec' => 'bd', 'tabla' => $tablaActivaBD, 'pag' => $pag + 1])) ?>" class="adm-btn">Siguiente</a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                <?php elseif ($sec === 'registro'): ?>
                    <div class="adm-sec-header">
                        <h1 class="adm-sec-title">Registro de acciones</h1>
                        <p class="adm-sec-sub">Historial de auditor&iacute;a de todas las operaciones realizadas en modo superusuario.</p>
                    </div>

                    <div class="adm-table-wrap">
                        <table class="adm-table">
                            <thead>
                                <tr>
                                    <th>Administrador</th>
                                    <th>Tipo</th>
                                    <th>Detalle</th>
                                    <th>Fecha</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($actividadReciente)): ?>
                                    <tr><td colspan="4" class="adm-vacio">Todav&iacute;a no hay acciones en el registro.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($actividadReciente as $act): ?>
                                        <tr>
                                            <td><strong><?= htmlspecialchars((string)($act['admin_nombre'] ?? 'Admin')) ?></strong></td>
                                            <td><span class="adm-badge violet"><?= htmlspecialchars(ucfirst((string)$act['tipo_objetivo'])) ?></span></td>
                                            <td><?= htmlspecialchars((string)$act['detalle']) ?></td>
                                            <td><?= htmlspecialchars(admTiempoRelativo($act['creado_en'] ?? null)) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <?php include 'includes/footer.php'; ?>

    <script src="js/admin.js"></script>
</body>
</html>