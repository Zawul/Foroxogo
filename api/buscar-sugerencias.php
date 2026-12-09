<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config/db.php';

$q = trim((string)($_GET['q'] ?? ''));
if (mb_strlen($q, 'UTF-8') < 1) {
    echo json_encode([
        'juegos' => [],
        'foros' => [],
        'publicaciones' => [],
        'usuarios' => [],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$like = '%' . $q . '%';

function fxColsTabla(PDO $pdo, string $tabla): array {
    $cols = [];
    try {
        foreach ($pdo->query("SHOW COLUMNS FROM `{$tabla}`")->fetchAll() as $c) {
            $cols[$c['Field']] = true;
        }
    } catch (Throwable $e) {}
    return $cols;
}

function fxBuscarSiglas(string $txt): string {
    $palabras = preg_split('/\s+/u', trim($txt)) ?: [];
    if (count($palabras) >= 2) {
        return mb_strtoupper(mb_substr($palabras[0], 0, 1, 'UTF-8') . mb_substr($palabras[1], 0, 1, 'UTF-8'), 'UTF-8');
    }
    return mb_strtoupper(mb_substr($txt ?: 'FX', 0, 2, 'UTF-8'), 'UTF-8');
}

function fxBuscarTiempo(?string $fecha): string {
    if (!$fecha) return '';
    $ts = strtotime($fecha);
    if (!$ts) return $fecha;
    $diff = max(0, time() - $ts);
    if ($diff < 60) return 'hace unos segundos';
    if ($diff < 3600) return 'hace ' . (int)floor($diff / 60) . ' min';
    if ($diff < 86400) return 'hace ' . (int)floor($diff / 3600) . ' h';
    $d = (int)floor($diff / 86400);
    return 'hace ' . $d . ($d === 1 ? ' día' : ' días');
}

$colsJ = fxColsTabla($pdo, 'juegos');
$colsC = fxColsTabla($pdo, 'comunidades');
$colsP = fxColsTabla($pdo, 'publicaciones');
$colsU = fxColsTabla($pdo, 'usuarios');
$colsCM = fxColsTabla($pdo, 'comunidad_miembros');

// 1. Juegos (incluye imagen/portada)
$juegos = [];
if (!empty($colsJ)) {
    $colTitJ = isset($colsJ['titulo']) ? 'titulo' : (isset($colsJ['nombre']) ? 'nombre' : 'id');
    $colGenJ = isset($colsJ['genero']) ? 'j.genero' : (isset($colsJ['generos']) ? 'j.generos' : "''");
    $colImgJ = null;
    foreach (['imagen', 'portada', 'cover', 'background_image', 'img', 'icono', 'foto'] as $candImgJ) {
        if (isset($colsJ[$candImgJ])) {
            $colImgJ = $candImgJ;
            break;
        }
    }
    $selImgJ = $colImgJ !== null ? "COALESCE(j.`{$colImgJ}`, '') AS imagen" : "'' AS imagen";

    $subPostsJ = (!empty($colsP) && isset($colsP['juego_id']))
        ? "(SELECT COUNT(*) FROM publicaciones pj WHERE pj.juego_id = j.id" . (isset($colsP['estado_moderacion']) ? " AND COALESCE(pj.estado_moderacion, 'aprobada') NOT IN ('eliminada', 'eliminado', 'rechazada', 'rechazado')" : "") . ")"
        : "0";

    try {
        $stmtJ = $pdo->prepare("
            SELECT j.id, j.`{$colTitJ}` AS titulo, {$colGenJ} AS genero, {$selImgJ}, {$subPostsJ} AS total_posts
            FROM juegos j
            WHERE j.`{$colTitJ}` LIKE :qj0
            ORDER BY j.`{$colTitJ}` ASC
            LIMIT 3
        ");
        $stmtJ->execute(['qj0' => $like]);
        foreach ($stmtJ->fetchAll() as $row) {
            $juegos[] = [
                'id' => (int)$row['id'],
                'titulo' => (string)$row['titulo'],
                'siglas' => fxBuscarSiglas((string)$row['titulo']),
                'imagen' => trim((string)($row['imagen'] ?? '')),
                'subtitulo' => trim((string)($row['genero'] ?? '')) !== '' ? (string)$row['genero'] : 'Juego',
                'total_posts' => (int)$row['total_posts'],
            ];
        }
    } catch (Throwable $e) {}
}

// 2. Foros (incluye icono_img)
$foros = [];
if (!empty($colsC)) {
    $colNomC = isset($colsC['nombre']) ? 'nombre' : (isset($colsC['titulo']) ? 'titulo' : 'id');
    $colSlugC = isset($colsC['slug']) ? 'slug' : 'id';
    $colIconoC = isset($colsC['icono']) ? 'icono' : null;
    $colIconoImgC = isset($colsC['icono_img']) ? 'icono_img' : (isset($colsC['imagen']) ? 'imagen' : null);
    $colColorC = isset($colsC['icono_color']) ? 'icono_color' : null;

    $condsF = [];
    $paramsF = [];
    foreach (['nombre', 'titulo', 'slug', 'descripcion', 'icono'] as $candC) {
        if (isset($colsC[$candC])) {
            $k = 'qf' . count($condsF);
            $condsF[] = "CAST(COALESCE(`{$candC}`, '') AS CHAR) LIKE :{$k}";
            $paramsF[$k] = $like;
        }
    }

    if (!empty($condsF)) {
        try {
            $stmtF = $pdo->prepare("
                SELECT *
                FROM comunidades
                WHERE (" . implode(' OR ', $condsF) . ")
                ORDER BY id ASC
                LIMIT 3
            ");
            $stmtF->execute($paramsF);
            foreach ($stmtF->fetchAll() as $row) {
                $fid = (int)$row['id'];
                $totalM = 0;
                if (!empty($colsCM) && isset($colsCM['comunidad_id'])) {
                    $stM = $pdo->prepare("SELECT COUNT(*) FROM comunidad_miembros WHERE comunidad_id = :cid" . (isset($colsCM['expulsado']) ? " AND COALESCE(expulsado, 0) = 0" : ""));
                    $stM->execute(['cid' => $fid]);
                    $totalM = (int)$stM->fetchColumn();
                }

                $nombreF = (string)($row[$colNomC] ?? ('Foro #' . $fid));
                $slugF = (string)($row[$colSlugC] ?? $fid);
                $iconoF = $colIconoC !== null ? (string)($row[$colIconoC] ?? '') : '';
                $iconoImgF = $colIconoImgC !== null ? trim((string)($row[$colIconoImgC] ?? '')) : '';
                $colorF = ($colColorC !== null && !empty($row[$colColorC])) ? (string)$row[$colColorC] : '#8B5CF6';

                $foros[] = [
                    'id' => $fid,
                    'slug' => $slugF,
                    'nombre' => $nombreF,
                    'siglas' => fxBuscarSiglas($iconoF ?: $nombreF),
                    'icono_img' => $iconoImgF,
                    'color' => $colorF,
                    'miembros_fmt' => number_format($totalM, 0, ',', '.'),
                ];
            }
        } catch (Throwable $e) {}
    }
}

// 3. Publicaciones
$publicaciones = [];
if (!empty($colsP)) {
    $colTitP = isset($colsP['titulo']) ? 'titulo' : (isset($colsP['nombre']) ? 'nombre' : 'id');
    $colFechaP = isset($colsP['fecha']) ? 'fecha' : (isset($colsP['creado_en']) ? 'creado_en' : null);
    $colUidP = isset($colsP['usuario_id']) ? 'usuario_id' : (isset($colsP['autor_id']) ? 'autor_id' : null);
    $colComP = isset($colsP['comunidad_id']) ? 'comunidad_id' : null;
    $colJuegoP = isset($colsP['juego_id']) ? 'juego_id' : null;

    $condsP = [];
    $paramsP = [];
    foreach (['titulo', 'nombre', 'contenido', 'texto', 'cuerpo', 'descripcion', 'etiqueta_foro', 'etiqueta'] as $candP) {
        if (isset($colsP[$candP])) {
            $k = 'qp' . count($condsP);
            $condsP[] = "COALESCE(`{$candP}`, '') LIKE :{$k}";
            $paramsP[$k] = $like;
        }
    }

    if (!empty($condsP)) {
        try {
            $stmtP = $pdo->prepare("
                SELECT *
                FROM publicaciones
                WHERE (" . implode(' OR ', $condsP) . ")
                ORDER BY id DESC
                LIMIT 10
            ");
            $stmtP->execute($paramsP);

            foreach ($stmtP->fetchAll() as $row) {
                if (isset($colsP['estado_moderacion'])) {
                    $estP = strtolower((string)($row['estado_moderacion'] ?? 'aprobada'));
                    if (in_array($estP, ['eliminada', 'eliminado', 'rechazada', 'rechazado'], true)) {
                        continue;
                    }
                }

                $autor = 'Usuario';
                if ($colUidP !== null && !empty($row[$colUidP]) && !empty($colsU)) {
                    $colUN = isset($colsU['usuario']) ? 'usuario' : (isset($colsU['nombre']) ? 'nombre' : null);
                    if ($colUN !== null) {
                        $stU = $pdo->prepare("SELECT `{$colUN}` FROM usuarios WHERE id = :uid LIMIT 1");
                        $stU->execute(['uid' => (int)$row[$colUidP]]);
                        $uVal = $stU->fetchColumn();
                        if ($uVal !== false && (string)$uVal !== '') $autor = (string)$uVal;
                    }
                }

                $contexto = 'Publicación';
                if ($colComP !== null && !empty($row[$colComP]) && !empty($colsC)) {
                    $colCN = isset($colsC['nombre']) ? 'nombre' : (isset($colsC['titulo']) ? 'titulo' : null);
                    if ($colCN !== null) {
                        $stC = $pdo->prepare("SELECT `{$colCN}` FROM comunidades WHERE id = :cid LIMIT 1");
                        $stC->execute(['cid' => (int)$row[$colComP]]);
                        $cVal = $stC->fetchColumn();
                        if ($cVal !== false && (string)$cVal !== '') $contexto = (string)$cVal;
                    }
                } elseif ($colJuegoP !== null && !empty($row[$colJuegoP]) && !empty($colsJ)) {
                    $colJT = isset($colsJ['titulo']) ? 'titulo' : (isset($colsJ['nombre']) ? 'nombre' : null);
                    if ($colJT !== null) {
                        $stJ = $pdo->prepare("SELECT `{$colJT}` FROM juegos WHERE id = :jid LIMIT 1");
                        $stJ->execute(['jid' => (int)$row[$colJuegoP]]);
                        $jVal = $stJ->fetchColumn();
                        if ($jVal !== false && (string)$jVal !== '') $contexto = (string)$jVal;
                    }
                }

                $publicaciones[] = [
                    'id' => (int)$row['id'],
                    'titulo' => (string)($row[$colTitP] ?? ('Publicación #' . (int)$row['id'])),
                    'contexto' => $contexto,
                    'autor' => $autor,
                    'tiempo' => $colFechaP !== null ? fxBuscarTiempo($row[$colFechaP] ?? null) : '',
                ];

                if (count($publicaciones) >= 3) break;
            }
        } catch (Throwable $e) {}
    }
}

// 4. Usuarios (incluye avatar)
$usuarios = [];
if (!empty($colsU)) {
    $colUserNom = isset($colsU['usuario']) ? 'usuario' : (isset($colsU['nombre']) ? 'nombre' : 'id');
    $colAvatarU = isset($colsU['avatar']) ? 'avatar' : (isset($colsU['foto']) ? 'foto' : (isset($colsU['foto_perfil']) ? 'foto_perfil' : null));
    $selAvatarU = $colAvatarU !== null ? "COALESCE(u.`{$colAvatarU}`, '') AS avatar" : "'' AS avatar";
    $selNivel = isset($colsU['nivel']) ? 'COALESCE(u.nivel, 1)' : '1';
    $subPostsU = (!empty($colsP) && isset($colsP['usuario_id']))
        ? "(SELECT COUNT(*) FROM publicaciones pu WHERE pu.usuario_id = u.id" . (isset($colsP['estado_moderacion']) ? " AND COALESCE(pu.estado_moderacion, 'aprobada') NOT IN ('eliminada', 'eliminado', 'rechazada', 'rechazado')" : "") . ")"
        : "0";

    try {
        $stmtU = $pdo->prepare("
            SELECT u.id, u.`{$colUserNom}` AS usuario, {$selAvatarU}, {$selNivel} AS nivel, {$subPostsU} AS total_posts
            FROM usuarios u
            WHERE u.`{$colUserNom}` LIKE :qu0
            ORDER BY total_posts DESC, u.id ASC
            LIMIT 3
        ");
        $stmtU->execute(['qu0' => $like]);
        foreach ($stmtU->fetchAll() as $row) {
            $usuarios[] = [
                'id' => (int)$row['id'],
                'usuario' => (string)$row['usuario'],
                'siglas' => fxBuscarSiglas((string)$row['usuario']),
                'avatar' => trim((string)($row['avatar'] ?? '')),
                'nivel' => (int)$row['nivel'],
                'total_posts' => (int)$row['total_posts'],
            ];
        }
    } catch (Throwable $e) {}
}

echo json_encode([
    'juegos' => $juegos,
    'foros' => $foros,
    'publicaciones' => $publicaciones,
    'usuarios' => $usuarios,
], JSON_UNESCAPED_UNICODE);