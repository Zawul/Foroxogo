<?php
session_start();
require_once 'api/config/db.php';

$uidActual = isset($_SESSION['usuario_activo']['id']) ? (int)$_SESSION['usuario_activo']['id'] : 0;

$q = trim((string)($_GET['q'] ?? ''));
$tab = strtolower(trim((string)($_GET['tab'] ?? 'todo')));
if (!in_array($tab, ['todo', 'juegos', 'foros', 'publicaciones', 'usuarios'], true)) {
    $tab = 'todo';
}

$orden = strtolower(trim((string)($_GET['orden'] ?? 'relevancia')));
if (!in_array($orden, ['relevancia', 'recientes', 'votadas'], true)) {
    $orden = 'relevancia';
}

$donde = strtolower(trim((string)($_GET['donde'] ?? 'todo')));
if (!in_array($donde, ['todo', 'juegos', 'foros', 'mios'], true)) {
    $donde = 'todo';
}

$conFotos = isset($_GET['fotos']) && $_GET['fotos'] === '1';
$conVideo = isset($_GET['video']) && $_GET['video'] === '1';

$fechaFiltro = strtolower(trim((string)($_GET['fecha'] ?? 'cualquiera')));
if (!in_array($fechaFiltro, ['cualquiera', 'hoy', 'semana', 'mes'], true)) {
    $fechaFiltro = 'cualquiera';
}

$etiquetaFiltro = trim((string)($_GET['etiqueta'] ?? ''));
$pagina = max(1, (int)($_GET['pag'] ?? 1));
$porPagina = 8;

function bsTablaExiste(PDO $pdo, string $tabla): bool {
    try {
        return (bool)$pdo->query("SHOW TABLES LIKE " . $pdo->quote($tabla))->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

function bsColsTabla(PDO $pdo, string $tabla): array {
    $cols = [];
    try {
        foreach ($pdo->query("SHOW COLUMNS FROM `{$tabla}`")->fetchAll() as $c) {
            $cols[$c['Field']] = true;
        }
    } catch (Throwable $e) {}
    return $cols;
}

function bsSiglas(string $txt): string {
    $palabras = preg_split('/\s+/u', trim($txt)) ?: [];
    if (count($palabras) >= 2) {
        return mb_strtoupper(mb_substr($palabras[0], 0, 1, 'UTF-8') . mb_substr($palabras[1], 0, 1, 'UTF-8'), 'UTF-8');
    }
    return mb_strtoupper(mb_substr($txt ?: 'FX', 0, 2, 'UTF-8'), 'UTF-8');
}

function bsRenderAvatar(string $img, string $siglas, string $bgColor = '', bool $esRedondo = false): string {
    $img = trim($img);
    $clases = 'bs-sigla-box' . ($esRedondo ? ' is-avatar' : '');
    $style = $bgColor !== '' ? 'background: ' . htmlspecialchars($bgColor, ENT_QUOTES) . '; border-color: transparent;' : '';

    if ($img !== '') {
        $src = htmlspecialchars($img, ENT_QUOTES);
        $sig = htmlspecialchars($siglas);
        return "<span class=\"{$clases}\" style=\"{$style}\">"
             . "<img src=\"{$src}\" alt=\"{$sig}\" loading=\"lazy\" onerror=\"this.style.display='none'; this.nextElementSibling.style.display='';\">"
             . "<span style=\"display:none;\">{$sig}</span>"
             . "</span>";
    }

    return "<span class=\"{$clases}\" style=\"{$style}\">" . htmlspecialchars($siglas) . "</span>";
}

function bsTiempoRelativo(?string $fecha): string {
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

function bsCumpleFecha(?string $fecha, string $filtro): bool {
    if ($filtro === 'cualquiera') return true;
    if (!$fecha) return false;
    $ts = strtotime($fecha);
    if (!$ts) return false;
    $ahora = time();
    if ($filtro === 'hoy') {
        return date('Y-m-d', $ts) === date('Y-m-d', $ahora);
    }
    if ($filtro === 'semana') {
        return $ts >= ($ahora - 7 * 86400);
    }
    if ($filtro === 'mes') {
        return $ts >= ($ahora - 30 * 86400);
    }
    return true;
}

function bsBuildUrl(array $overrides = []): string {
    $params = array_merge([
        'q' => $_GET['q'] ?? '',
        'tab' => $_GET['tab'] ?? 'todo',
        'orden' => $_GET['orden'] ?? 'relevancia',
        'donde' => $_GET['donde'] ?? 'todo',
        'fotos' => $_GET['fotos'] ?? '',
        'video' => $_GET['video'] ?? '',
        'fecha' => $_GET['fecha'] ?? 'cualquiera',
        'etiqueta' => $_GET['etiqueta'] ?? '',
        'pag' => 1,
    ], $overrides);

    $limpios = [];
    foreach ($params as $k => $v) {
        if ($v === '' || $v === null) continue;
        if ($k === 'tab' && $v === 'todo') continue;
        if ($k === 'orden' && $v === 'relevancia') continue;
        if ($k === 'donde' && $v === 'todo') continue;
        if ($k === 'fecha' && $v === 'cualquiera') continue;
        if ($k === 'pag' && (int)$v === 1) continue;
        $limpios[$k] = $v;
    }
    $queryStr = http_build_query($limpios);
    return 'buscar.php' . ($queryStr !== '' ? ('?' . $queryStr) : '');
}

$colsJ = bsTablaExiste($pdo, 'juegos') ? bsColsTabla($pdo, 'juegos') : [];
$colsC = bsTablaExiste($pdo, 'comunidades') ? bsColsTabla($pdo, 'comunidades') : [];
$colsP = bsTablaExiste($pdo, 'publicaciones') ? bsColsTabla($pdo, 'publicaciones') : [];
$colsU = bsTablaExiste($pdo, 'usuarios') ? bsColsTabla($pdo, 'usuarios') : [];
$colsCM = bsTablaExiste($pdo, 'comunidad_miembros') ? bsColsTabla($pdo, 'comunidad_miembros') : [];
$colsPM = bsTablaExiste($pdo, 'publicacion_media') ? bsColsTabla($pdo, 'publicacion_media') : [];
$colsVotos = bsTablaExiste($pdo, 'votos') ? bsColsTabla($pdo, 'votos') : [];
$colsComs = bsTablaExiste($pdo, 'comentarios') ? bsColsTabla($pdo, 'comentarios') : [];

$colImgJ = null;
foreach (['imagen', 'portada', 'cover', 'background_image', 'img', 'icono', 'foto'] as $candImgJ) {
    if (isset($colsJ[$candImgJ])) {
        $colImgJ = $candImgJ;
        break;
    }
}

// Acción POST Unirse / Dejar foro desde resultados
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $uidActual > 0 && ($_POST['accion'] ?? '') === 'toggle_unirse_busqueda' && !empty($colsCM)) {
    $cidObj = (int)($_POST['comunidad_id'] ?? 0);
    if ($cidObj > 0) {
        $colExpCM = isset($colsCM['expulsado']) ? 'expulsado' : null;
        $colRolCM = isset($colsCM['rol']) ? 'rol' : null;

        $selExp = $colExpCM ? "COALESCE(`{$colExpCM}`, 0) AS expulsado" : "0 AS expulsado";
        $selRol = $colRolCM ? "`{$colRolCM}` AS rol" : "'miembro' AS rol";

        $stmtMem = $pdo->prepare("SELECT {$selRol}, {$selExp} FROM comunidad_miembros WHERE comunidad_id = :cid AND usuario_id = :uid LIMIT 1");
        $stmtMem->execute(['cid' => $cidObj, 'uid' => $uidActual]);
        $rowMem = $stmtMem->fetch();

        if ($rowMem) {
            if ((int)$rowMem['expulsado'] === 0 && strtolower((string)$rowMem['rol']) !== 'creador') {
                $pdo->prepare("DELETE FROM comunidad_miembros WHERE comunidad_id = :cid AND usuario_id = :uid")
                    ->execute(['cid' => $cidObj, 'uid' => $uidActual]);
            }
        } else {
            if ($colExpCM && $colRolCM) {
                $pdo->prepare("INSERT INTO comunidad_miembros (comunidad_id, usuario_id, rol, expulsado) VALUES (:cid, :uid, 'miembro', 0)")
                    ->execute(['cid' => $cidObj, 'uid' => $uidActual]);
            } elseif ($colRolCM) {
                $pdo->prepare("INSERT INTO comunidad_miembros (comunidad_id, usuario_id, rol) VALUES (:cid, :uid, 'miembro')")
                    ->execute(['cid' => $cidObj, 'uid' => $uidActual]);
            } else {
                $pdo->prepare("INSERT INTO comunidad_miembros (comunidad_id, usuario_id) VALUES (:cid, :uid)")
                    ->execute(['cid' => $cidObj, 'uid' => $uidActual]);
            }
        }
    }
    $redirectUrl = (string)($_POST['volver_url'] ?? '');
    if ($redirectUrl === '' || str_contains($redirectUrl, "\n") || str_contains($redirectUrl, "\r")) {
        $redirectUrl = bsBuildUrl(['pag' => $pagina]);
    }
    header('Location: ' . $redirectUrl);
    exit;
}

$like = '%' . $q . '%';
$qLower = mb_strtolower($q, 'UTF-8');

// Membresías del usuario actual (cargar ANTES de foros y publicaciones)
$misComunidades = [];
if ($uidActual > 0 && !empty($colsCM)) {
    try {
        $sqlMis = "SELECT comunidad_id FROM comunidad_miembros WHERE usuario_id = :uid" . (isset($colsCM['expulsado']) ? " AND COALESCE(expulsado, 0) = 0" : "");
        $stmtMis = $pdo->prepare($sqlMis);
        $stmtMis->execute(['uid' => $uidActual]);
        foreach ($stmtMis->fetchAll(PDO::FETCH_COLUMN) as $cidM) {
            $misComunidades[(int)$cidM] = true;
        }
    } catch (Throwable $e) {}
}

// 1. Juegos (se ocultan si el filtro Dónde es solo foros o mis foros)
$juegosRes = [];
if (!empty($colsJ) && !in_array($donde, ['foros', 'mios'], true)) {
    $colTitJ = isset($colsJ['titulo']) ? 'titulo' : (isset($colsJ['nombre']) ? 'nombre' : 'id');
    $colGenJ = isset($colsJ['genero']) ? 'j.genero' : (isset($colsJ['generos']) ? 'j.generos' : "''");
    $selImgJ = $colImgJ !== null ? "COALESCE(j.`{$colImgJ}`, '') AS imagen" : "'' AS imagen";

    $subPostsJ = (!empty($colsP) && isset($colsP['juego_id']))
        ? "(SELECT COUNT(*) FROM publicaciones pj WHERE pj.juego_id = j.id" . (isset($colsP['estado_moderacion']) ? " AND COALESCE(pj.estado_moderacion, 'aprobada') NOT IN ('eliminada', 'eliminado', 'rechazada', 'rechazado')" : "") . ")"
        : "0";
    $subForosJ = (!empty($colsC) && isset($colsC['juego_id']))
        ? "(SELECT COUNT(*) FROM comunidades cj WHERE cj.juego_id = j.id)"
        : "0";

    try {
        $sqlJ = "
            SELECT j.id,
                   j.`{$colTitJ}` AS titulo,
                   {$colGenJ} AS genero,
                   {$selImgJ},
                   {$subPostsJ} AS total_posts,
                   {$subForosJ} AS total_foros
            FROM juegos j
        ";
        $paramsJ = [];
        if ($q !== '') {
            $sqlJ .= " WHERE j.`{$colTitJ}` LIKE :qj0";
            $paramsJ['qj0'] = $like;
        }
        $stmtJ = $pdo->prepare($sqlJ);
        $stmtJ->execute($paramsJ);
        $juegosRes = $stmtJ->fetchAll();

        usort($juegosRes, function ($a, $b) use ($orden, $qLower) {
            if ($orden === 'recientes') {
                return ((int)$b['id'] <=> (int)$a['id']);
            }
            if ($orden === 'votadas') {
                return ((int)$b['total_posts'] <=> (int)$a['total_posts'])
                    ?: ((int)$b['total_foros'] <=> (int)$a['total_foros']);
            }
            if ($qLower !== '') {
                $aEmp = str_starts_with(mb_strtolower((string)$a['titulo'], 'UTF-8'), $qLower) ? 1 : 0;
                $bEmp = str_starts_with(mb_strtolower((string)$b['titulo'], 'UTF-8'), $qLower) ? 1 : 0;
                if ($aEmp !== $bEmp) return $bEmp <=> $aEmp;
            }
            return ((int)$b['total_posts'] <=> (int)$a['total_posts'])
                ?: strcasecmp((string)$a['titulo'], (string)$b['titulo']);
        });
    } catch (Throwable $e) {
        $juegosRes = [];
    }
}

// 2. Foros (se ocultan si Dónde = solo juegos; si Dónde = mis foros, solo los míos)
$forosRes = [];
if (!empty($colsC) && $donde !== 'juegos') {
    $colNomC = isset($colsC['nombre']) ? 'nombre' : (isset($colsC['titulo']) ? 'titulo' : 'id');
    $colSlugC = isset($colsC['slug']) ? 'slug' : 'id';
    $colDescC = isset($colsC['descripcion']) ? 'descripcion' : null;
    $colIconoC = isset($colsC['icono']) ? 'icono' : null;
    $colIconoImgC = isset($colsC['icono_img']) ? 'icono_img' : (isset($colsC['imagen']) ? 'imagen' : null);
    $colColorC = isset($colsC['icono_color']) ? 'icono_color' : null;

    $colsTextoC = [];
    foreach (['nombre', 'titulo', 'slug', 'descripcion', 'icono'] as $candC) {
        if (isset($colsC[$candC])) {
            $colsTextoC[] = "CAST(COALESCE(`{$candC}`, '') AS CHAR)";
        }
    }

    $whereF = [];
    $paramsF = [];
    if ($q !== '' && !empty($colsTextoC)) {
        $condsF = [];
        foreach ($colsTextoC as $idxC => $exprSql) {
            $k = 'qf' . $idxC;
            $condsF[] = "{$exprSql} LIKE :{$k}";
            $paramsF[$k] = $like;
        }
        $whereF[] = "(" . implode(' OR ', $condsF) . ")";
    }

    try {
        $sqlF = "SELECT * FROM comunidades" . (!empty($whereF) ? (" WHERE " . implode(' AND ', $whereF)) : "") . " ORDER BY id ASC";
        $stmtF = $pdo->prepare($sqlF);
        $stmtF->execute($paramsF);
        foreach ($stmtF->fetchAll() as $row) {
            $fid = (int)$row['id'];
            if ($donde === 'mios' && !isset($misComunidades[$fid])) {
                continue;
            }

            $nombreF = (string)($row[$colNomC] ?? ('Foro #' . $fid));
            $slugF = (string)($row[$colSlugC] ?? $fid);
            $descF = $colDescC !== null ? (string)($row[$colDescC] ?? '') : '';
            $iconoF = $colIconoC !== null ? (string)($row[$colIconoC] ?? '') : '';
            $iconoImgF = $colIconoImgC !== null ? trim((string)($row[$colIconoImgC] ?? '')) : '';
            $colorF = $colColorC !== null && !empty($row[$colColorC]) ? (string)$row[$colColorC] : '#8B5CF6';

            $totalMiembrosF = 0;
            if (!empty($colsCM) && isset($colsCM['comunidad_id'])) {
                $sqlCntM = "SELECT COUNT(*) FROM comunidad_miembros WHERE comunidad_id = :cid" . (isset($colsCM['expulsado']) ? " AND COALESCE(expulsado, 0) = 0" : "");
                $stM = $pdo->prepare($sqlCntM);
                $stM->execute(['cid' => $fid]);
                $totalMiembrosF = (int)$stM->fetchColumn();
            }

            $forosRes[] = [
                'id' => $fid,
                'nombre' => $nombreF,
                'slug' => $slugF,
                'descripcion' => $descF,
                'icono' => $iconoF,
                'icono_img' => $iconoImgF,
                'icono_color' => $colorF,
                'total_miembros' => $totalMiembrosF,
            ];
        }

        usort($forosRes, function ($a, $b) use ($orden, $qLower) {
            if ($orden === 'recientes') {
                return ((int)$b['id'] <=> (int)$a['id']);
            }
            if ($orden === 'votadas') {
                return ((int)$b['total_miembros'] <=> (int)$a['total_miembros']);
            }
            if ($qLower !== '') {
                $aEmp = str_starts_with(mb_strtolower((string)$a['nombre'], 'UTF-8'), $qLower) ? 1 : 0;
                $bEmp = str_starts_with(mb_strtolower((string)$b['nombre'], 'UTF-8'), $qLower) ? 1 : 0;
                if ($aEmp !== $bEmp) return $bEmp <=> $aEmp;
            }
            return ((int)$b['total_miembros'] <=> (int)$a['total_miembros'])
                ?: strcasecmp((string)$a['nombre'], (string)$b['nombre']);
        });
    } catch (Throwable $e) {
        $forosRes = [];
    }
}

// 3. Publicaciones: primero traemos las coincidencias base por texto (q) para calcular contadores reales de cada filtro
$postsBase = [];
if (!empty($colsP)) {
    $colTitP = isset($colsP['titulo']) ? 'titulo' : (isset($colsP['nombre']) ? 'nombre' : 'id');
    $colContP = isset($colsP['contenido']) ? 'contenido' : (isset($colsP['texto']) ? 'texto' : (isset($colsP['cuerpo']) ? 'cuerpo' : null));
    $colFechaP = isset($colsP['fecha']) ? 'fecha' : (isset($colsP['creado_en']) ? 'creado_en' : (isset($colsP['fecha_creacion']) ? 'fecha_creacion' : null));
    $colUidP = isset($colsP['usuario_id']) ? 'usuario_id' : (isset($colsP['autor_id']) ? 'autor_id' : null);
    $colComP = isset($colsP['comunidad_id']) ? 'comunidad_id' : null;
    $colJuegoP = isset($colsP['juego_id']) ? 'juego_id' : null;
    $colEtqP = isset($colsP['etiqueta_foro']) ? 'etiqueta_foro' : (isset($colsP['etiqueta']) ? 'etiqueta' : null);
    $colImgPost = isset($colsP['imagen']) ? 'imagen' : null;

    $colsTextoP = [];
    foreach (['titulo', 'nombre', 'contenido', 'texto', 'cuerpo', 'descripcion', 'etiqueta_foro', 'etiqueta', 'tipo_contenido'] as $candP) {
        if (isset($colsP[$candP])) {
            $colsTextoP[] = "`{$candP}`";
        }
    }

    $whereP = [];
    $paramsP = [];

    if ($q !== '' && !empty($colsTextoP)) {
        $condsP = [];
        foreach ($colsTextoP as $idxP => $colSql) {
            $k = 'qp' . $idxP;
            $condsP[] = "COALESCE({$colSql}, '') LIKE :{$k}";
            $paramsP[$k] = $like;
        }
        $whereP[] = "(" . implode(' OR ', $condsP) . ")";
    }

    try {
        $sqlP = "SELECT * FROM publicaciones" . (!empty($whereP) ? (" WHERE " . implode(' AND ', $whereP)) : "") . " ORDER BY id DESC";
        $stmtP = $pdo->prepare($sqlP);
        $stmtP->execute($paramsP);
        $filasP = $stmtP->fetchAll();

        foreach ($filasP as $rowP) {
            if (isset($colsP['estado_moderacion'])) {
                $estP = strtolower((string)($rowP['estado_moderacion'] ?? 'aprobada'));
                if (in_array($estP, ['eliminada', 'eliminado', 'rechazada', 'rechazado'], true)) {
                    continue;
                }
            }

            $pid = (int)$rowP['id'];
            $uidAutor = ($colUidP !== null && !empty($rowP[$colUidP])) ? (int)$rowP[$colUidP] : 0;
            $cidPost = ($colComP !== null && !empty($rowP[$colComP])) ? (int)$rowP[$colComP] : 0;
            $jidPost = ($colJuegoP !== null && !empty($rowP[$colJuegoP])) ? (int)$rowP[$colJuegoP] : 0;

            $numFotosP = 0;
            $numVideosP = 0;
            if (!empty($colsPM) && isset($colsPM['publicacion_id'])) {
                $stMed = $pdo->prepare("SELECT * FROM publicacion_media WHERE publicacion_id = :pid");
                $stMed->execute(['pid' => $pid]);
                foreach ($stMed->fetchAll() as $mRow) {
                    $tipoM = strtolower((string)($mRow['tipo'] ?? ''));
                    $rutaM = strtolower((string)($mRow['ruta'] ?? ''));
                    if (str_contains($tipoM, 'video') || str_ends_with($rutaM, '.mp4') || str_ends_with($rutaM, '.webm')) {
                        $numVideosP++;
                    } else {
                        $numFotosP++;
                    }
                }
            }
            if ($numFotosP === 0 && $colImgPost !== null && trim((string)($rowP[$colImgPost] ?? '')) !== '') {
                $numFotosP = 1;
            }

            $autorNombre = 'Usuario';
            if ($uidAutor > 0 && !empty($colsU)) {
                $colUN = isset($colsU['usuario']) ? 'usuario' : (isset($colsU['nombre']) ? 'nombre' : null);
                if ($colUN !== null) {
                    $stU = $pdo->prepare("SELECT `{$colUN}` FROM usuarios WHERE id = :uid LIMIT 1");
                    $stU->execute(['uid' => $uidAutor]);
                    $uVal = $stU->fetchColumn();
                    if ($uVal !== false && (string)$uVal !== '') {
                        $autorNombre = (string)$uVal;
                    }
                }
            }

            $foroNombre = null;
            $foroSlug = null;
            $foroIconoImg = '';
            if ($cidPost > 0 && !empty($colsC)) {
                $colCN = isset($colsC['nombre']) ? 'nombre' : (isset($colsC['titulo']) ? 'titulo' : null);
                $colCS = isset($colsC['slug']) ? 'slug' : null;
                $colCI = isset($colsC['icono_img']) ? 'icono_img' : (isset($colsC['imagen']) ? 'imagen' : null);
                $stC = $pdo->prepare("SELECT * FROM comunidades WHERE id = :cid LIMIT 1");
                $stC->execute(['cid' => $cidPost]);
                $cRow = $stC->fetch();
                if ($cRow) {
                    $foroNombre = $colCN ? (string)($cRow[$colCN] ?? '') : null;
                    $foroSlug = $colCS ? (string)($cRow[$colCS] ?? $cidPost) : (string)$cidPost;
                    $foroIconoImg = $colCI ? trim((string)($cRow[$colCI] ?? '')) : '';
                }
            }

            $juegoTitulo = null;
            $juegoImagen = '';
            if ($jidPost > 0 && !empty($colsJ)) {
                $colJT = isset($colsJ['titulo']) ? 'titulo' : (isset($colsJ['nombre']) ? 'nombre' : null);
                if ($colJT !== null) {
                    $selJPost = "`{$colJT}` AS titulo" . ($colImgJ !== null ? ", COALESCE(`{$colImgJ}`, '') AS imagen" : ", '' AS imagen");
                    $stJ = $pdo->prepare("SELECT {$selJPost} FROM juegos WHERE id = :jid LIMIT 1");
                    $stJ->execute(['jid' => $jidPost]);
                    $jRow = $stJ->fetch();
                    if ($jRow) {
                        $juegoTitulo = (string)($jRow['titulo'] ?? '');
                        $juegoImagen = trim((string)($jRow['imagen'] ?? ''));
                    }
                }
            }

            $totalVotosP = 0;
            if (!empty($colsVotos) && isset($colsVotos['publicacion_id'])) {
                if (isset($colsVotos['tipo'])) {
                    $stV = $pdo->prepare("SELECT COALESCE(SUM(tipo), 0) FROM votos WHERE publicacion_id = :pid");
                } else {
                    $stV = $pdo->prepare("SELECT COUNT(*) FROM votos WHERE publicacion_id = :pid");
                }
                $stV->execute(['pid' => $pid]);
                $totalVotosP = (int)$stV->fetchColumn();
            }

            $totalComsP = 0;
            if (!empty($colsComs) && isset($colsComs['publicacion_id'])) {
                $stCm = $pdo->prepare("SELECT COUNT(*) FROM comentarios WHERE publicacion_id = :pid");
                $stCm->execute(['pid' => $pid]);
                $totalComsP = (int)$stCm->fetchColumn();
            }

            $fechaVal = $colFechaP !== null ? ($rowP[$colFechaP] ?? null) : null;
            $postsBase[] = [
                'id' => $pid,
                'usuario_id' => $uidAutor,
                'juego_id' => $jidPost,
                'comunidad_id' => $cidPost,
                'titulo' => (string)($rowP[$colTitP] ?? ('Publicación #' . $pid)),
                'contenido' => $colContP !== null ? (string)($rowP[$colContP] ?? '') : '',
                'fecha' => $fechaVal,
                'fecha_ts' => $fechaVal ? (strtotime((string)$fechaVal) ?: 0) : 0,
                'etiqueta_foro' => $colEtqP !== null ? trim((string)($rowP[$colEtqP] ?? '')) : '',
                'autor_nombre' => $autorNombre,
                'foro_nombre' => $foroNombre,
                'foro_slug' => $foroSlug,
                'foro_icono_img' => $foroIconoImg,
                'juego_titulo' => $juegoTitulo,
                'juego_imagen' => $juegoImagen,
                'total_votos' => $totalVotosP,
                'total_comentarios' => $totalComsP,
                'num_fotos' => $numFotosP,
                'num_videos' => $numVideosP,
            ];
        }
    } catch (Throwable $e) {
        $postsBase = [];
    }
}

// Contadores para Dónde (sobre los posts que cumplen fecha)
$cntDondeTodo = 0;
$cntDondeJuegos = 0;
$cntDondeForos = 0;
$cntDondeMios = 0;

$postsTrasFechaYDonde = [];
foreach ($postsBase as $pr) {
    if (!bsCumpleFecha($pr['fecha'], $fechaFiltro)) {
        continue;
    }

    $esDeForo = ((int)$pr['comunidad_id'] > 0);
    $esDeMiForo = $esDeForo && isset($misComunidades[(int)$pr['comunidad_id']]);

    $cntDondeTodo++;
    if ($esDeForo) {
        $cntDondeForos++;
        if ($esDeMiForo) $cntDondeMios++;
    } else {
        $cntDondeJuegos++;
    }

    if ($donde === 'juegos' && $esDeForo) continue;
    if ($donde === 'foros' && !$esDeForo) continue;
    if ($donde === 'mios' && !$esDeMiForo) continue;

    $postsTrasFechaYDonde[] = $pr;
}

// Contadores para Contenido y Etiquetas (antes de filtrar por fotos/vídeo/etiqueta)
$cntConFotos = 0;
$cntConVideo = 0;
$conteoEtiquetas = [];
foreach ($postsTrasFechaYDonde as $pr) {
    if ((int)$pr['num_fotos'] > 0) $cntConFotos++;
    if ((int)$pr['num_videos'] > 0) $cntConVideo++;
    if ($pr['etiqueta_foro'] !== '') {
        $conteoEtiquetas[$pr['etiqueta_foro']] = ($conteoEtiquetas[$pr['etiqueta_foro']] ?? 0) + 1;
    }
}
arsort($conteoEtiquetas);

// Aplicar filtros finales de Contenido y Etiqueta
$postsRes = [];
$etqLower = mb_strtolower($etiquetaFiltro, 'UTF-8');
foreach ($postsTrasFechaYDonde as $pr) {
    if ($conFotos && (int)$pr['num_fotos'] <= 0) continue;
    if ($conVideo && (int)$pr['num_videos'] <= 0) continue;
    if ($etqLower !== '' && mb_strtolower($pr['etiqueta_foro'], 'UTF-8') !== $etqLower) continue;
    $postsRes[] = $pr;
}

// Ordenar publicaciones según el filtro elegido
usort($postsRes, function ($a, $b) use ($orden, $qLower) {
    if ($orden === 'recientes') {
        return ($b['fecha_ts'] <=> $a['fecha_ts']) ?: ($b['id'] <=> $a['id']);
    }
    if ($orden === 'votadas') {
        return ($b['total_votos'] <=> $a['total_votos'])
            ?: ($b['fecha_ts'] <=> $a['fecha_ts'])
            ?: ($b['id'] <=> $a['id']);
    }
    if ($qLower !== '') {
        $aEnTit = str_contains(mb_strtolower($a['titulo'], 'UTF-8'), $qLower) ? 1 : 0;
        $bEnTit = str_contains(mb_strtolower($b['titulo'], 'UTF-8'), $qLower) ? 1 : 0;
        if ($aEnTit !== $bEnTit) return $bEnTit <=> $aEnTit;
    }
    return (($b['total_votos'] + $b['total_comentarios']) <=> ($a['total_votos'] + $a['total_comentarios']))
        ?: ($b['fecha_ts'] <=> $a['fecha_ts'])
        ?: ($b['id'] <=> $a['id']);
});

// 4. Usuarios (se muestran en Todo el sitio o en la pestaña Usuarios)
$usuariosRes = [];
if (!empty($colsU) && ($donde === 'todo' || $tab === 'usuarios')) {
    $colUserNom = isset($colsU['usuario']) ? 'usuario' : (isset($colsU['nombre']) ? 'nombre' : 'id');
    $colAvatarU = isset($colsU['avatar']) ? 'avatar' : (isset($colsU['foto']) ? 'foto' : (isset($colsU['foto_perfil']) ? 'foto_perfil' : null));
    $selAvatarU = $colAvatarU !== null ? "COALESCE(u.`{$colAvatarU}`, '') AS avatar" : "'' AS avatar";
    $selNivel = isset($colsU['nivel']) ? 'COALESCE(u.nivel, 1)' : '1';
    $subPostsU = (!empty($colsP) && isset($colsP['usuario_id']))
        ? "(SELECT COUNT(*) FROM publicaciones pu WHERE pu.usuario_id = u.id" . (isset($colsP['estado_moderacion']) ? " AND COALESCE(pu.estado_moderacion, 'aprobada') NOT IN ('eliminada', 'eliminado', 'rechazada', 'rechazado')" : "") . ")"
        : "0";

    try {
        $sqlU = "
            SELECT u.id,
                   u.`{$colUserNom}` AS usuario,
                   {$selAvatarU},
                   {$selNivel} AS nivel,
                   {$subPostsU} AS total_posts
            FROM usuarios u
        ";
        $paramsU = [];
        if ($q !== '') {
            $sqlU .= " WHERE u.`{$colUserNom}` LIKE :qu0";
            $paramsU['qu0'] = $like;
        }
        $sqlU .= " ORDER BY total_posts DESC, u.id ASC";
        $stmtU = $pdo->prepare($sqlU);
        $stmtU->execute($paramsU);
        $usuariosRes = $stmtU->fetchAll();
    } catch (Throwable $e) {
        $usuariosRes = [];
    }
}

$cntJuegos = count($juegosRes);
$cntForos = count($forosRes);
$cntPosts = count($postsRes);
$cntUsuarios = count($usuariosRes);
$cntTotal = $cntJuegos + $cntForos + $cntPosts + $cntUsuarios;

$itemsPaginar = match ($tab) {
    'juegos'        => $juegosRes,
    'foros'         => $forosRes,
    'publicaciones' => $postsRes,
    'usuarios'      => $usuariosRes,
    default         => $postsRes,
};

$totalPaginable = count($itemsPaginar);
$totalPaginas = max(1, (int)ceil($totalPaginable / $porPagina));
if ($pagina > $totalPaginas) $pagina = $totalPaginas;
$offset = ($pagina - 1) * $porPagina;
$itemsPaginaActual = array_slice($itemsPaginar, $offset, $porPagina);
$mostrandoDesde = $totalPaginable > 0 ? ($offset + 1) : 0;
$mostrandoHasta = min($totalPaginable, $offset + count($itemsPaginaActual));

$urlActual = bsBuildUrl(['pag' => $pagina]);

// Chips de filtros activos
$chipsActivos = [];
if ($orden === 'recientes') {
    $chipsActivos[] = ['label' => 'Más recientes', 'url' => bsBuildUrl(['orden' => 'relevancia', 'pag' => 1])];
} elseif ($orden === 'votadas') {
    $chipsActivos[] = ['label' => 'Más votadas', 'url' => bsBuildUrl(['orden' => 'relevancia', 'pag' => 1])];
}
if ($donde === 'juegos') {
    $chipsActivos[] = ['label' => 'Solo juegos', 'url' => bsBuildUrl(['donde' => 'todo', 'pag' => 1])];
} elseif ($donde === 'foros') {
    $chipsActivos[] = ['label' => 'Solo foros', 'url' => bsBuildUrl(['donde' => 'todo', 'pag' => 1])];
} elseif ($donde === 'mios') {
    $chipsActivos[] = ['label' => 'Mis foros', 'url' => bsBuildUrl(['donde' => 'todo', 'pag' => 1])];
}
if ($conFotos) {
    $chipsActivos[] = ['label' => 'Con fotos', 'url' => bsBuildUrl(['fotos' => '', 'pag' => 1])];
}
if ($conVideo) {
    $chipsActivos[] = ['label' => 'Con vídeo', 'url' => bsBuildUrl(['video' => '', 'pag' => 1])];
}
if ($fechaFiltro !== 'cualquiera') {
    $lblFecha = match ($fechaFiltro) { 'hoy' => 'Hoy', 'semana' => 'Esta semana', default => 'Este mes' };
    $chipsActivos[] = ['label' => $lblFecha, 'url' => bsBuildUrl(['fecha' => 'cualquiera', 'pag' => 1])];
}
if ($etiquetaFiltro !== '') {
    $chipsActivos[] = ['label' => $etiquetaFiltro, 'url' => bsBuildUrl(['etiqueta' => '', 'pag' => 1])];
}

$vStyle  = @filemtime('css/style.css') ?: 1;
$vBuscar = @filemtime('css/buscar.css') ?: 1;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Resultados para <?= htmlspecialchars($q !== '' ? $q : 'todo') ?> - ForoXogo</title>
    <link rel="stylesheet" href="css/style.css?v=<?= $vStyle ?>">
    <link rel="stylesheet" href="css/buscar.css?v=<?= $vBuscar ?>">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main class="bs-main">
        <div class="bs-top-search-wrap">
            <form method="GET" action="buscar.php" class="bs-search-form">
                <?php if ($tab !== 'todo'): ?><input type="hidden" name="tab" value="<?= htmlspecialchars($tab) ?>"><?php endif; ?>
                <?php if ($orden !== 'relevancia'): ?><input type="hidden" name="orden" value="<?= htmlspecialchars($orden) ?>"><?php endif; ?>
                <?php if ($donde !== 'todo'): ?><input type="hidden" name="donde" value="<?= htmlspecialchars($donde) ?>"><?php endif; ?>
                <?php if ($conFotos): ?><input type="hidden" name="fotos" value="1"><?php endif; ?>
                <?php if ($conVideo): ?><input type="hidden" name="video" value="1"><?php endif; ?>
                <?php if ($fechaFiltro !== 'cualquiera'): ?><input type="hidden" name="fecha" value="<?= htmlspecialchars($fechaFiltro) ?>"><?php endif; ?>
                <?php if ($etiquetaFiltro !== ''): ?><input type="hidden" name="etiqueta" value="<?= htmlspecialchars($etiquetaFiltro) ?>"><?php endif; ?>

                <span class="bs-search-ico">&#128269;</span>
                <input
                    type="search"
                    name="q"
                    id="bsInputPrincipal"
                    class="bs-search-input"
                    value="<?= htmlspecialchars($q) ?>"
                    placeholder="Buscar juegos, foros, publicaciones o usuarios..."
                >
                <?php if ($q !== ''): ?>
                    <a href="<?= htmlspecialchars(bsBuildUrl(['q' => '', 'pag' => 1])) ?>" class="bs-search-clear" title="Limpiar búsqueda">&times;</a>
                <?php endif; ?>
            </form>
        </div>

        <div class="bs-cabecera">
            <h1 class="bs-titulo">
                <?= $q !== '' ? ('Resultados para &laquo;' . htmlspecialchars($q) . '&raquo;') : 'Explorar resultados' ?>
            </h1>
            <p class="bs-subtitulo">
                <?= number_format($cntTotal, 0, ',', '.') ?> resultados encontrados
            </p>
        </div>

        <nav class="bs-tabs-bar" aria-label="Categorías de búsqueda">
            <a href="<?= htmlspecialchars(bsBuildUrl(['tab' => 'todo', 'pag' => 1])) ?>" class="bs-tab-link <?= $tab === 'todo' ? 'active' : '' ?>">
                Todo <span class="bs-tab-count">(<?= $cntTotal ?>)</span>
            </a>
            <a href="<?= htmlspecialchars(bsBuildUrl(['tab' => 'juegos', 'pag' => 1])) ?>" class="bs-tab-link <?= $tab === 'juegos' ? 'active' : '' ?>">
                Juegos <span class="bs-tab-count">(<?= $cntJuegos ?>)</span>
            </a>
            <a href="<?= htmlspecialchars(bsBuildUrl(['tab' => 'foros', 'pag' => 1])) ?>" class="bs-tab-link <?= $tab === 'foros' ? 'active' : '' ?>">
                Foros <span class="bs-tab-count">(<?= $cntForos ?>)</span>
            </a>
            <a href="<?= htmlspecialchars(bsBuildUrl(['tab' => 'publicaciones', 'pag' => 1])) ?>" class="bs-tab-link <?= $tab === 'publicaciones' ? 'active' : '' ?>">
                Publicaciones <span class="bs-tab-count">(<?= $cntPosts ?>)</span>
            </a>
            <a href="<?= htmlspecialchars(bsBuildUrl(['tab' => 'usuarios', 'pag' => 1])) ?>" class="bs-tab-link <?= $tab === 'usuarios' ? 'active' : '' ?>">
                Usuarios <span class="bs-tab-count">(<?= $cntUsuarios ?>)</span>
            </a>
        </nav>

        <div class="bs-layout">
            <aside class="bs-filtros-card">
                <div class="bs-filtros-cab">
                    <h2 class="bs-filtros-titulo">Filtros</h2>
                    <a href="buscar.php?q=<?= urlencode($q) ?>&amp;tab=<?= urlencode($tab) ?>" class="bs-limpiar-link">Limpiar todo</a>
                </div>

                <form method="GET" action="buscar.php" id="bsFormFiltros">
                    <input type="hidden" name="q" value="<?= htmlspecialchars($q) ?>">
                    <input type="hidden" name="tab" value="<?= htmlspecialchars($tab) ?>">

                    <div class="bs-filtro-grupo">
                        <span class="bs-filtro-lbl">Ordenar por</span>
                        <label class="bs-radio-item">
                            <input type="radio" name="orden" value="relevancia" <?= $orden === 'relevancia' ? 'checked' : '' ?>>
                            <span>Relevancia</span>
                        </label>
                        <label class="bs-radio-item">
                            <input type="radio" name="orden" value="recientes" <?= $orden === 'recientes' ? 'checked' : '' ?>>
                            <span>M&aacute;s recientes</span>
                        </label>
                        <label class="bs-radio-item">
                            <input type="radio" name="orden" value="votadas" <?= $orden === 'votadas' ? 'checked' : '' ?>>
                            <span>M&aacute;s votadas</span>
                        </label>
                    </div>

                    <div class="bs-filtro-grupo">
                        <span class="bs-filtro-lbl">D&oacute;nde</span>
                        <label class="bs-check-fila">
                            <span><input type="radio" name="donde" value="todo" <?= $donde === 'todo' ? 'checked' : '' ?>>Todo el sitio</span>
                            <span class="bs-filtro-cnt"><?= $cntDondeTodo ?></span>
                        </label>
                        <label class="bs-check-fila">
                            <span><input type="radio" name="donde" value="juegos" <?= $donde === 'juegos' ? 'checked' : '' ?>>Solo juegos</span>
                            <span class="bs-filtro-cnt"><?= $cntDondeJuegos ?></span>
                        </label>
                        <label class="bs-check-fila">
                            <span><input type="radio" name="donde" value="foros" <?= $donde === 'foros' ? 'checked' : '' ?>>Solo foros</span>
                            <span class="bs-filtro-cnt"><?= $cntDondeForos ?></span>
                        </label>
                        <?php if ($uidActual > 0): ?>
                            <label class="bs-check-fila">
                                <span><input type="radio" name="donde" value="mios" <?= $donde === 'mios' ? 'checked' : '' ?>>Mis foros</span>
                                <span class="bs-filtro-cnt"><?= $cntDondeMios ?></span>
                            </label>
                        <?php endif; ?>
                    </div>

                    <div class="bs-filtro-grupo">
                        <span class="bs-filtro-lbl">Contenido</span>
                        <label class="bs-check-fila">
                            <span><input type="checkbox" name="fotos" value="1" <?= $conFotos ? 'checked' : '' ?>>Con fotos</span>
                            <span class="bs-filtro-cnt"><?= $cntConFotos ?></span>
                        </label>
                        <label class="bs-check-fila">
                            <span><input type="checkbox" name="video" value="1" <?= $conVideo ? 'checked' : '' ?>>Con v&iacute;deo</span>
                            <span class="bs-filtro-cnt"><?= $cntConVideo ?></span>
                        </label>
                    </div>

                    <div class="bs-filtro-grupo">
                        <span class="bs-filtro-lbl">Fecha</span>
                        <label class="bs-radio-item">
                            <input type="radio" name="fecha" value="cualquiera" <?= $fechaFiltro === 'cualquiera' ? 'checked' : '' ?>>
                            <span>Cualquiera</span>
                        </label>
                        <label class="bs-radio-item">
                            <input type="radio" name="fecha" value="hoy" <?= $fechaFiltro === 'hoy' ? 'checked' : '' ?>>
                            <span>Hoy</span>
                        </label>
                        <label class="bs-radio-item">
                            <input type="radio" name="fecha" value="semana" <?= $fechaFiltro === 'semana' ? 'checked' : '' ?>>
                            <span>Esta semana</span>
                        </label>
                        <label class="bs-radio-item">
                            <input type="radio" name="fecha" value="mes" <?= $fechaFiltro === 'mes' ? 'checked' : '' ?>>
                            <span>Este mes</span>
                        </label>
                    </div>

                    <?php if (!empty($conteoEtiquetas)): ?>
                        <div class="bs-filtro-grupo">
                            <span class="bs-filtro-lbl">Etiqueta del foro</span>
                            <label class="bs-check-fila">
                                <span>
                                    <input type="radio" name="etiqueta" value="" <?= $etiquetaFiltro === '' ? 'checked' : '' ?>>
                                    Todas
                                </span>
                            </label>
                            <?php foreach ($conteoEtiquetas as $etqNom => $etqCnt): ?>
                                <?php $activaEtq = (mb_strtolower($etiquetaFiltro, 'UTF-8') === mb_strtolower($etqNom, 'UTF-8')); ?>
                                <label class="bs-check-fila">
                                    <span>
                                        <input
                                            type="radio"
                                            name="etiqueta"
                                            value="<?= htmlspecialchars($etqNom) ?>"
                                            <?= $activaEtq ? 'checked' : '' ?>
                                        >
                                        <?= htmlspecialchars($etqNom) ?>
                                    </span>
                                    <span class="bs-filtro-cnt"><?= $etqCnt ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <button type="submit" class="bs-btn-aplicar">Aplicar filtros</button>
                    <div class="bs-filtros-resumen">
                        <?= $cntPosts ?> <?= $cntPosts === 1 ? 'publicación' : 'publicaciones' ?> con estos filtros
                    </div>
                </form>
            </aside>

            <div class="bs-resultados-col">
                <?php if (!empty($chipsActivos)): ?>
                    <div class="bs-active-filters">
                        <?php foreach ($chipsActivos as $chip): ?>
                            <a href="<?= htmlspecialchars($chip['url']) ?>" class="bs-active-chip" title="Quitar filtro">
                                <?= htmlspecialchars($chip['label']) ?> <span>&times;</span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if ($tab === 'todo'): ?>
                    <?php if (!empty($juegosRes)): ?>
                        <section class="bs-bloque-sec">
                            <div class="bs-sec-cab">
                                <h2 class="bs-sec-titulo">Juegos</h2>
                                <?php if ($cntJuegos > 2): ?>
                                    <a href="<?= htmlspecialchars(bsBuildUrl(['tab' => 'juegos', 'pag' => 1])) ?>" class="bs-ver-mas-link">
                                        Ver los <?= $cntJuegos ?> juegos
                                    </a>
                                <?php endif; ?>
                            </div>
                            <div class="bs-lista-vertical">
                                <?php foreach (array_slice($juegosRes, 0, 2) as $j): ?>
                                    <article class="bs-juego-card">
                                        <div class="bs-juego-izq">
                                            <?= bsRenderAvatar((string)($j['imagen'] ?? ''), bsSiglas((string)$j['titulo']), '', false) ?>
                                            <div>
                                                <h3 class="bs-juego-nombre"><?= htmlspecialchars((string)$j['titulo']) ?></h3>
                                                <div class="bs-juego-meta">
                                                    <?php if (!empty($j['genero'])): ?>
                                                        <span class="bs-badge-tag"><?= htmlspecialchars((string)$j['genero']) ?></span>
                                                    <?php endif; ?>
                                                    <span><?= (int)$j['total_posts'] ?> publicaciones</span>
                                                    <span>&middot; <?= (int)$j['total_foros'] ?> foros</span>
                                                </div>
                                            </div>
                                        </div>
                                        <a href="juego.php?id=<?= (int)$j['id'] ?>" class="bs-btn-ir">Ir al juego</a>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        </section>
                    <?php endif; ?>

                    <?php if (!empty($forosRes)): ?>
                        <section class="bs-bloque-sec">
                            <div class="bs-sec-cab">
                                <h2 class="bs-sec-titulo">Foros</h2>
                                <?php if ($cntForos > 2): ?>
                                    <a href="<?= htmlspecialchars(bsBuildUrl(['tab' => 'foros', 'pag' => 1])) ?>" class="bs-ver-mas-link">
                                        Ver los <?= $cntForos ?> foros
                                    </a>
                                <?php endif; ?>
                            </div>
                            <div class="bs-lista-vertical">
                                <?php foreach (array_slice($forosRes, 0, 2) as $f): ?>
                                    <?php
                                    $cidF = (int)$f['id'];
                                    $esMiembroF = isset($misComunidades[$cidF]);
                                    ?>
                                    <article class="bs-foro-card">
                                        <div class="bs-juego-izq">
                                            <?= bsRenderAvatar((string)($f['icono_img'] ?? ''), bsSiglas((string)($f['icono'] ?: $f['nombre'])), (string)($f['icono_color'] ?: '#8B5CF6'), false) ?>
                                            <div>
                                                <a href="foro.php?f=<?= urlencode((string)$f['slug']) ?>" class="bs-foro-nombre">
                                                    <?= htmlspecialchars((string)$f['nombre']) ?>
                                                </a>
                                                <div class="bs-juego-meta">
                                                    <span>f/<?= htmlspecialchars((string)$f['slug']) ?></span>
                                                    <span>&middot; <?= number_format((int)$f['total_miembros'], 0, ',', '.') ?> miembros</span>
                                                </div>
                                            </div>
                                        </div>

                                        <?php if ($uidActual > 0): ?>
                                            <form method="POST" style="margin:0;">
                                                <input type="hidden" name="accion" value="toggle_unirse_busqueda">
                                                <input type="hidden" name="comunidad_id" value="<?= $cidF ?>">
                                                <input type="hidden" name="volver_url" value="<?= htmlspecialchars($urlActual) ?>">
                                                <button type="submit" class="bs-btn-unir <?= $esMiembroF ? 'unido' : '' ?>">
                                                    <?= $esMiembroF ? 'Unido' : 'Unirse' ?>
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <a href="login.php" class="bs-btn-ir">Unirse</a>
                                        <?php endif; ?>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        </section>
                    <?php endif; ?>

                    <section class="bs-bloque-sec">
                        <div class="bs-sec-cab">
                            <h2 class="bs-sec-titulo">Publicaciones</h2>
                            <?php if ($cntPosts > $porPagina): ?>
                                <a href="<?= htmlspecialchars(bsBuildUrl(['tab' => 'publicaciones', 'pag' => 1])) ?>" class="bs-ver-mas-link">
                                    Ver las <?= $cntPosts ?> publicaciones
                                </a>
                            <?php endif; ?>
                        </div>

                        <?php if (empty($itemsPaginaActual)): ?>
                            <div class="bs-vacio">No se encontraron publicaciones con estos filtros.</div>
                        <?php else: ?>
                            <div class="bs-lista-vertical">
                                <?php foreach ($itemsPaginaActual as $p): ?>
                                    <?php
                                    $extracto = preg_replace('/\s+/', ' ', trim(strip_tags((string)$p['contenido'])));
                                    $extracto = mb_strimwidth($extracto, 0, 170, '...', 'UTF-8');
                                    ?>
                                    <article class="bs-post-card">
                                        <div class="bs-post-votos">
                                            <span class="bs-votos-num"><?= (int)$p['total_votos'] ?></span>
                                            <span class="bs-votos-lbl">votos</span>
                                        </div>
                                        <div class="bs-post-cuerpo">
                                            <div class="bs-post-meta">
                                                <?php if (!empty($p['comunidad_id']) && !empty($p['foro_nombre'])): ?>
                                                    <?php if (!empty($p['foro_icono_img'])): ?>
                                                        <img src="<?= htmlspecialchars((string)$p['foro_icono_img']) ?>" alt="<?= htmlspecialchars((string)$p['foro_nombre']) ?>" class="bs-chip-foro-img" onerror="this.style.display='none';">
                                                    <?php else: ?>
                                                        <span class="bs-chip-foro"><?= htmlspecialchars(bsSiglas((string)$p['foro_nombre'])) ?></span>
                                                    <?php endif; ?>
                                                    <span>f/<?= htmlspecialchars((string)$p['foro_slug']) ?></span>
                                                <?php elseif (!empty($p['juego_titulo'])): ?>
                                                    <?php if (!empty($p['juego_imagen'])): ?>
                                                        <img src="<?= htmlspecialchars((string)$p['juego_imagen']) ?>" alt="<?= htmlspecialchars((string)$p['juego_titulo']) ?>" class="bs-chip-foro-img" onerror="this.style.display='none';">
                                                    <?php else: ?>
                                                        <span class="bs-chip-foro"><?= htmlspecialchars(bsSiglas((string)$p['juego_titulo'])) ?></span>
                                                    <?php endif; ?>
                                                    <span><?= htmlspecialchars((string)$p['juego_titulo']) ?></span>
                                                <?php endif; ?>

                                                <?php if (!empty($p['etiqueta_foro'])): ?>
                                                    <span class="bs-chip-etq"><?= htmlspecialchars((string)$p['etiqueta_foro']) ?></span>
                                                <?php endif; ?>

                                                <span>
                                                    &middot; <?= htmlspecialchars((string)$p['autor_nombre']) ?>
                                                    &middot; <?= htmlspecialchars(bsTiempoRelativo($p['fecha'] ?? null)) ?>
                                                </span>
                                            </div>

                                            <h3 class="bs-post-titulo">
                                                <a href="publicacion.php?id=<?= (int)$p['id'] ?>"><?= htmlspecialchars((string)$p['titulo']) ?></a>
                                            </h3>
                                            <p class="bs-post-extracto"><?= htmlspecialchars($extracto) ?></p>

                                            <div class="bs-post-pie">
                                                <span><?= (int)$p['total_comentarios'] ?> comentarios</span>
                                                <?php if ((int)$p['num_fotos'] > 0): ?>
                                                    <span class="bs-chip-media"><?= (int)$p['num_fotos'] ?> <?= (int)$p['num_fotos'] === 1 ? 'foto' : 'fotos' ?></span>
                                                <?php endif; ?>
                                                <?php if ((int)$p['num_videos'] > 0): ?>
                                                    <span class="bs-chip-media">V&iacute;deo</span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </section>

                    <?php if (!empty($usuariosRes)): ?>
                        <section class="bs-bloque-sec">
                            <div class="bs-sec-cab">
                                <h2 class="bs-sec-titulo">Usuarios</h2>
                                <?php if ($cntUsuarios > 2): ?>
                                    <a href="<?= htmlspecialchars(bsBuildUrl(['tab' => 'usuarios', 'pag' => 1])) ?>" class="bs-ver-mas-link">
                                        Ver los <?= $cntUsuarios ?> usuarios
                                    </a>
                                <?php endif; ?>
                            </div>
                            <div class="bs-lista-vertical">
                                <?php foreach (array_slice($usuariosRes, 0, 2) as $u): ?>
                                    <?php $urlPerf = ($uidActual > 0 && $uidActual === (int)$u['id']) ? 'perfil.php' : ('ver-perfil.php?id=' . (int)$u['id']); ?>
                                    <article class="bs-user-card">
                                        <div class="bs-juego-izq">
                                            <?= bsRenderAvatar((string)($u['avatar'] ?? ''), bsSiglas((string)$u['usuario']), '', true) ?>
                                            <div>
                                                <a href="<?= htmlspecialchars($urlPerf) ?>" class="bs-user-nombre">
                                                    <?= htmlspecialchars((string)$u['usuario']) ?>
                                                </a>
                                                <div class="bs-juego-meta">
                                                    <span>Nivel <?= (int)$u['nivel'] ?></span>
                                                    <span>&middot; <?= (int)$u['total_posts'] ?> publicaciones</span>
                                                </div>
                                            </div>
                                        </div>
                                        <a href="<?= htmlspecialchars($urlPerf) ?>" class="bs-btn-ir">Ver perfil</a>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        </section>
                    <?php endif; ?>

                <?php elseif ($tab === 'juegos'): ?>
                    <section class="bs-bloque-sec">
                        <h2 class="bs-sec-titulo" style="margin-bottom:12px;">Juegos (<?= $cntJuegos ?>)</h2>
                        <?php if (empty($itemsPaginaActual)): ?>
                            <div class="bs-vacio">No hay juegos que coincidan con la búsqueda.</div>
                        <?php else: ?>
                            <div class="bs-lista-vertical">
                                <?php foreach ($itemsPaginaActual as $j): ?>
                                    <article class="bs-juego-card">
                                        <div class="bs-juego-izq">
                                            <?= bsRenderAvatar((string)($j['imagen'] ?? ''), bsSiglas((string)$j['titulo']), '', false) ?>
                                            <div>
                                                <h3 class="bs-juego-nombre"><?= htmlspecialchars((string)$j['titulo']) ?></h3>
                                                <div class="bs-juego-meta">
                                                    <?php if (!empty($j['genero'])): ?>
                                                        <span class="bs-badge-tag"><?= htmlspecialchars((string)$j['genero']) ?></span>
                                                    <?php endif; ?>
                                                    <span><?= (int)$j['total_posts'] ?> publicaciones</span>
                                                    <span>&middot; <?= (int)$j['total_foros'] ?> foros</span>
                                                </div>
                                            </div>
                                        </div>
                                        <a href="juego.php?id=<?= (int)$j['id'] ?>" class="bs-btn-ir">Ir al juego</a>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </section>

                <?php elseif ($tab === 'foros'): ?>
                    <section class="bs-bloque-sec">
                        <h2 class="bs-sec-titulo" style="margin-bottom:12px;">Foros (<?= $cntForos ?>)</h2>
                        <?php if (empty($itemsPaginaActual)): ?>
                            <div class="bs-vacio">No hay foros que coincidan con la búsqueda.</div>
                        <?php else: ?>
                            <div class="bs-lista-vertical">
                                <?php foreach ($itemsPaginaActual as $f): ?>
                                    <?php
                                    $cidF = (int)$f['id'];
                                    $esMiembroF = isset($misComunidades[$cidF]);
                                    ?>
                                    <article class="bs-foro-card">
                                        <div class="bs-juego-izq">
                                            <?= bsRenderAvatar((string)($f['icono_img'] ?? ''), bsSiglas((string)($f['icono'] ?: $f['nombre'])), (string)($f['icono_color'] ?: '#8B5CF6'), false) ?>
                                            <div>
                                                <a href="foro.php?f=<?= urlencode((string)$f['slug']) ?>" class="bs-foro-nombre">
                                                    <?= htmlspecialchars((string)$f['nombre']) ?>
                                                </a>
                                                <div class="bs-juego-meta">
                                                    <span>f/<?= htmlspecialchars((string)$f['slug']) ?></span>
                                                    <span>&middot; <?= number_format((int)$f['total_miembros'], 0, ',', '.') ?> miembros</span>
                                                </div>
                                            </div>
                                        </div>

                                        <?php if ($uidActual > 0): ?>
                                            <form method="POST" style="margin:0;">
                                                <input type="hidden" name="accion" value="toggle_unirse_busqueda">
                                                <input type="hidden" name="comunidad_id" value="<?= $cidF ?>">
                                                <input type="hidden" name="volver_url" value="<?= htmlspecialchars($urlActual) ?>">
                                                <button type="submit" class="bs-btn-unir <?= $esMiembroF ? 'unido' : '' ?>">
                                                    <?= $esMiembroF ? 'Unido' : 'Unirse' ?>
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <a href="login.php" class="bs-btn-ir">Unirse</a>
                                        <?php endif; ?>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </section>

                <?php elseif ($tab === 'publicaciones'): ?>
                    <section class="bs-bloque-sec">
                        <h2 class="bs-sec-titulo" style="margin-bottom:12px;">Publicaciones (<?= $cntPosts ?>)</h2>
                        <?php if (empty($itemsPaginaActual)): ?>
                            <div class="bs-vacio">No hay publicaciones con estos filtros.</div>
                        <?php else: ?>
                            <div class="bs-lista-vertical">
                                <?php foreach ($itemsPaginaActual as $p): ?>
                                    <?php
                                    $extracto = preg_replace('/\s+/', ' ', trim(strip_tags((string)$p['contenido'])));
                                    $extracto = mb_strimwidth($extracto, 0, 170, '...', 'UTF-8');
                                    ?>
                                    <article class="bs-post-card">
                                        <div class="bs-post-votos">
                                            <span class="bs-votos-num"><?= (int)$p['total_votos'] ?></span>
                                            <span class="bs-votos-lbl">votos</span>
                                        </div>
                                        <div class="bs-post-cuerpo">
                                            <div class="bs-post-meta">
                                                <?php if (!empty($p['comunidad_id']) && !empty($p['foro_nombre'])): ?>
                                                    <?php if (!empty($p['foro_icono_img'])): ?>
                                                        <img src="<?= htmlspecialchars((string)$p['foro_icono_img']) ?>" alt="<?= htmlspecialchars((string)$p['foro_nombre']) ?>" class="bs-chip-foro-img" onerror="this.style.display='none';">
                                                    <?php else: ?>
                                                        <span class="bs-chip-foro"><?= htmlspecialchars(bsSiglas((string)$p['foro_nombre'])) ?></span>
                                                    <?php endif; ?>
                                                    <span>f/<?= htmlspecialchars((string)$p['foro_slug']) ?></span>
                                                <?php elseif (!empty($p['juego_titulo'])): ?>
                                                    <?php if (!empty($p['juego_imagen'])): ?>
                                                        <img src="<?= htmlspecialchars((string)$p['juego_imagen']) ?>" alt="<?= htmlspecialchars((string)$p['juego_titulo']) ?>" class="bs-chip-foro-img" onerror="this.style.display='none';">
                                                    <?php else: ?>
                                                        <span class="bs-chip-foro"><?= htmlspecialchars(bsSiglas((string)$p['juego_titulo'])) ?></span>
                                                    <?php endif; ?>
                                                    <span><?= htmlspecialchars((string)$p['juego_titulo']) ?></span>
                                                <?php endif; ?>

                                                <?php if (!empty($p['etiqueta_foro'])): ?>
                                                    <span class="bs-chip-etq"><?= htmlspecialchars((string)$p['etiqueta_foro']) ?></span>
                                                <?php endif; ?>

                                                <span>
                                                    &middot; <?= htmlspecialchars((string)$p['autor_nombre']) ?>
                                                    &middot; <?= htmlspecialchars(bsTiempoRelativo($p['fecha'] ?? null)) ?>
                                                </span>
                                            </div>

                                            <h3 class="bs-post-titulo">
                                                <a href="publicacion.php?id=<?= (int)$p['id'] ?>"><?= htmlspecialchars((string)$p['titulo']) ?></a>
                                            </h3>
                                            <p class="bs-post-extracto"><?= htmlspecialchars($extracto) ?></p>

                                            <div class="bs-post-pie">
                                                <span><?= (int)$p['total_comentarios'] ?> comentarios</span>
                                                <?php if ((int)$p['num_fotos'] > 0): ?>
                                                    <span class="bs-chip-media"><?= (int)$p['num_fotos'] ?> <?= (int)$p['num_fotos'] === 1 ? 'foto' : 'fotos' ?></span>
                                                <?php endif; ?>
                                                <?php if ((int)$p['num_videos'] > 0): ?>
                                                    <span class="bs-chip-media">V&iacute;deo</span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </section>

                <?php elseif ($tab === 'usuarios'): ?>
                    <section class="bs-bloque-sec">
                        <h2 class="bs-sec-titulo" style="margin-bottom:12px;">Usuarios (<?= $cntUsuarios ?>)</h2>
                        <?php if (empty($itemsPaginaActual)): ?>
                            <div class="bs-vacio">No hay usuarios que coincidan con la búsqueda.</div>
                        <?php else: ?>
                            <div class="bs-lista-vertical">
                                <?php foreach ($itemsPaginaActual as $u): ?>
                                    <?php $urlPerf = ($uidActual > 0 && $uidActual === (int)$u['id']) ? 'perfil.php' : ('ver-perfil.php?id=' . (int)$u['id']); ?>
                                    <article class="bs-user-card">
                                        <div class="bs-juego-izq">
                                            <?= bsRenderAvatar((string)($u['avatar'] ?? ''), bsSiglas((string)$u['usuario']), '', true) ?>
                                            <div>
                                                <a href="<?= htmlspecialchars($urlPerf) ?>" class="bs-user-nombre">
                                                    <?= htmlspecialchars((string)$u['usuario']) ?>
                                                </a>
                                                <div class="bs-juego-meta">
                                                    <span>Nivel <?= (int)$u['nivel'] ?></span>
                                                    <span>&middot; <?= (int)$u['total_posts'] ?> publicaciones</span>
                                                </div>
                                            </div>
                                        </div>
                                        <a href="<?= htmlspecialchars($urlPerf) ?>" class="bs-btn-ir">Ver perfil</a>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>

                <?php if ($totalPaginable > 0): ?>
                    <div class="bs-paginacion-wrap">
                        <div class="bs-paginacion-info">
                            Mostrando <?= $mostrandoDesde ?>&ndash;<?= $mostrandoHasta ?> de <?= $totalPaginable ?>
                        </div>

                        <?php if ($totalPaginas > 1): ?>
                            <div class="bs-paginacion-btns">
                                <?php if ($pagina > 1): ?>
                                    <a href="<?= htmlspecialchars(bsBuildUrl(['pag' => $pagina - 1])) ?>" class="bs-page-btn">Anterior</a>
                                <?php endif; ?>

                                <?php for ($i = 1; $i <= $totalPaginas; $i++): ?>
                                    <?php if ($i <= 3 || $i === $totalPaginas || abs($i - $pagina) <= 1): ?>
                                        <a href="<?= htmlspecialchars(bsBuildUrl(['pag' => $i])) ?>" class="bs-page-btn <?= $i === $pagina ? 'active' : '' ?>">
                                            <?= $i ?>
                                        </a>
                                    <?php elseif ($i === 4 && $pagina > 4): ?>
                                        <span class="bs-filtro-cnt">&hellip;</span>
                                    <?php endif; ?>
                                <?php endfor; ?>

                                <?php if ($pagina < $totalPaginas): ?>
                                    <a href="<?= htmlspecialchars(bsBuildUrl(['pag' => $pagina + 1])) ?>" class="bs-page-btn">Siguiente</a>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <?php include 'includes/footer.php'; ?>

    <script src="js/buscar.js"></script>
</body>
</html>