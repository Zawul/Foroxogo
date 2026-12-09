<?php
session_start();
require_once 'api/config/db.php';

$uidActual = isset($_SESSION['usuario_activo']['id']) ? (int)$_SESSION['usuario_activo']['id'] : 0;
if ($uidActual <= 0) {
    header('Location: login.php');
    exit;
}

function ccGenerarSlug(string $texto): string {
    $s = mb_strtolower(trim($texto), 'UTF-8');
    $s = strtr($s, [
        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
        'ü' => 'u', 'ñ' => 'n', 'ç' => 'c',
    ]);
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    return trim((string)$s, '-');
}

function ccSiglas(string $texto): string {
    $palabras = preg_split('/\s+/u', trim($texto)) ?: [];
    if (count($palabras) >= 2) {
        return mb_strtoupper(mb_substr($palabras[0], 0, 1, 'UTF-8') . mb_substr($palabras[1], 0, 1, 'UTF-8'), 'UTF-8');
    }
    return mb_strtoupper(mb_substr($texto ?: 'FX', 0, 2, 'UTF-8'), 'UTF-8');
}

function ccSubirImagen(string $campo, string $prefijo): ?string {
    if (!isset($_FILES[$campo]) || ($_FILES[$campo]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return null;
    }
    $tmp = $_FILES[$campo]['tmp_name'];
    $size = (int)($_FILES[$campo]['size'] ?? 0);
    if ($size <= 0 || $size > 5 * 1024 * 1024) {
        return null;
    }
    $finfo = @finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? finfo_file($finfo, $tmp) : '';
    if ($finfo) finfo_close($finfo);

    $exts = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];
    if (!isset($exts[$mime])) {
        return null;
    }

    $dirAbs = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'comunidades';
    if (!is_dir($dirAbs)) {
        @mkdir($dirAbs, 0775, true);
    }
    $nombreArchivo = $prefijo . '_' . uniqid() . '.' . $exts[$mime];
    $destinoAbs = $dirAbs . DIRECTORY_SEPARATOR . $nombreArchivo;
    if (move_uploaded_file($tmp, $destinoAbs)) {
        return 'img/comunidades/' . $nombreArchivo;
    }
    return null;
}

// Comprobación AJAX de disponibilidad de slug
if (isset($_GET['check_slug'])) {
    header('Content-Type: application/json; charset=utf-8');
    $sCheck = ccGenerarSlug((string)$_GET['check_slug']);
    if (strlen($sCheck) < 3) {
        echo json_encode(['ok' => false, 'disponible' => false, 'slug' => $sCheck]);
        exit;
    }
    $stmtS = $pdo->prepare("SELECT 1 FROM comunidades WHERE slug = :slug LIMIT 1");
    $stmtS->execute(['slug' => $sCheck]);
    echo json_encode(['ok' => true, 'disponible' => !$stmtS->fetchColumn(), 'slug' => $sCheck]);
    exit;
}

// Preselección de juego
$juegoPreId = isset($_POST['juego_id']) ? (int)$_POST['juego_id'] : (int)($_GET['juego_id'] ?? 0);
$juegoPreTitulo = '';
if ($juegoPreId > 0) {
    $stmtJPre = $pdo->prepare("SELECT id, titulo FROM juegos WHERE id = :jid LIMIT 1");
    $stmtJPre->execute(['jid' => $juegoPreId]);
    $rowJPre = $stmtJPre->fetch();
    if ($rowJPre) {
        $juegoPreTitulo = (string)$rowJPre['titulo'];
    } else {
        $juegoPreId = 0;
    }
}

$paletaColores = ['#8B5CF6', '#C8103E', '#0A7A8F', '#B85400', '#167938', '#1D4ED8', '#475569'];

$nombre = trim((string)($_POST['nombre'] ?? ''));
$slugInput = trim((string)($_POST['slug'] ?? ''));
$descripcion = trim((string)($_POST['descripcion'] ?? ''));
$iconoColor = trim((string)($_POST['icono_color'] ?? '#8B5CF6'));
$privacidad = (string)($_POST['privacidad'] ?? 'publico');
$revisarPrimeros = $_SERVER['REQUEST_METHOD'] === 'POST' ? (isset($_POST['revisar_primeros_posts']) ? 1 : 0) : 1;
$permitirMedia = $_SERVER['REQUEST_METHOD'] === 'POST' ? (isset($_POST['permitir_media']) ? 1 : 0) : 1;
$aceptaNormas = isset($_POST['acepta_normas']);

$normasForm = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? array_values(array_filter(array_map('trim', (array)($_POST['normas'] ?? [])), fn($x) => $x !== ''))
    : ['Respeta a los demás miembros.', 'Usa un título claro y la etiqueta correcta.', 'Sin spam ni publicidad.'];

$etiquetasForm = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? array_values(array_filter(array_map('trim', (array)($_POST['etiquetas'] ?? [])), fn($x) => $x !== ''))
    : ['Build', 'Tutorial', 'Duda', 'Meme'];

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $slugFinal = ccGenerarSlug($slugInput !== '' ? $slugInput : $nombre);

    if (!in_array($privacidad, ['publico', 'restringido', 'privado'], true)) {
        $privacidad = 'publico';
    }
    if (!in_array($iconoColor, $paletaColores, true)) {
        $iconoColor = '#8B5CF6';
    }

    if ($nombre === '' || mb_strlen($nombre, 'UTF-8') < 3 || mb_strlen($nombre, 'UTF-8') > 40) {
        $error = 'El nombre de la comunidad debe tener entre 3 y 40 caracteres.';
    } elseif (strlen($slugFinal) < 3 || strlen($slugFinal) > 40) {
        $error = 'La dirección del foro debe tener entre 3 y 40 caracteres (minúsculas, números y guiones).';
    } elseif (mb_strlen($descripcion, 'UTF-8') > 300) {
        $error = 'La descripción no puede superar los 300 caracteres.';
    } elseif (!$aceptaNormas) {
        $error = 'Debes aceptar las normas de ForoXogo para crear la comunidad.';
    } else {
        $stmtDup = $pdo->prepare("SELECT id FROM comunidades WHERE slug = :slug LIMIT 1");
        $stmtDup->execute(['slug' => $slugFinal]);
        if ($stmtDup->fetch()) {
            $error = 'La dirección f/' . $slugFinal . ' ya está en uso. Elige otra.';
        } else {
            $rutaIconoImg = ccSubirImagen('icono_img', 'ico');
            $rutaPortadaImg = ccSubirImagen('portada_img', 'banner');
            $siglasFinal = ccSiglas($nombre);

            $colsCom = [];
            foreach ($pdo->query("SHOW COLUMNS FROM comunidades")->fetchAll() as $col) {
                $colsCom[$col['Field']] = true;
            }

            $datosInsert = [
                'slug'        => $slugFinal,
                'nombre'      => $nombre,
                'descripcion' => $descripcion,
                'icono'       => $siglasFinal,
                'icono_color' => $iconoColor,
            ];

            if (isset($colsCom['juego_id'])) $datosInsert['juego_id'] = $juegoPreId > 0 ? $juegoPreId : null;
            if (isset($colsCom['icono_img'])) $datosInsert['icono_img'] = $rutaIconoImg;
            if (isset($colsCom['portada_img'])) $datosInsert['portada_img'] = $rutaPortadaImg;
            if (isset($colsCom['privacidad'])) $datosInsert['privacidad'] = $privacidad;
            if (isset($colsCom['privada'])) $datosInsert['privada'] = ($privacidad === 'privado') ? 1 : 0;
            if (isset($colsCom['revisar_primeros_posts'])) $datosInsert['revisar_primeros_posts'] = $revisarPrimeros;
            if (isset($colsCom['permitir_media'])) $datosInsert['permitir_media'] = $permitirMedia;
            if (isset($colsCom['etiquetas_json'])) {
                $datosInsert['etiquetas_json'] = json_encode(array_slice($etiquetasForm, 0, 12), JSON_UNESCAPED_UNICODE);
            }
            if (isset($colsCom['creador_id'])) $datosInsert['creador_id'] = $uidActual;
            if (isset($colsCom['creado_en'])) $datosInsert['creado_en'] = date('Y-m-d H:i:s');

            $pdo->beginTransaction();
            try {
                $colsSql = implode(', ', array_keys($datosInsert));
                $valsSql = implode(', ', array_map(fn($c) => ':' . $c, array_keys($datosInsert)));
                $stmtIns = $pdo->prepare("INSERT INTO comunidades ({$colsSql}) VALUES ({$valsSql})");
                $stmtIns->execute($datosInsert);
                $nuevaComId = (int)$pdo->lastInsertId();

                $pdo->prepare("
                    INSERT INTO comunidad_miembros (comunidad_id, usuario_id, rol, expulsado)
                    VALUES (:cid, :uid, 'creador', 0)
                ")->execute(['cid' => $nuevaComId, 'uid' => $uidActual]);

                if (!empty($normasForm)) {
                    try {
                        $stmtNorma = $pdo->prepare("
                            INSERT INTO comunidad_normas (comunidad_id, orden, texto)
                            VALUES (:cid, :orden, :texto)
                        ");
                        foreach (array_slice($normasForm, 0, 8) as $idx => $txtNorma) {
                            $stmtNorma->execute([
                                'cid'   => $nuevaComId,
                                'orden' => $idx + 1,
                                'texto' => mb_substr($txtNorma, 0, 255, 'UTF-8'),
                            ]);
                        }
                    } catch (Throwable $e) {
                        // Si la tabla de normas difiere, no bloquea la creación
                    }
                }

                $pdo->commit();
                header('Location: foro.php?f=' . urlencode($slugFinal));
                exit;
            } catch (Throwable $e) {
                $pdo->rollBack();
                $error = 'No se pudo crear la comunidad: ' . $e->getMessage();
            }
        }
    }
}

$vStyle = @filemtime('css/style.css') ?: 1;
$vCc    = @filemtime('css/crear-comunidad.css') ?: 1;
$vRawg  = @filemtime('js/rawg-juegos.js') ?: 1;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Crear comunidad - ForoXogo</title>
    <link rel="stylesheet" href="css/style.css?v=<?= $vStyle ?>">
    <link rel="stylesheet" href="css/crear-comunidad.css?v=<?= $vCc ?>">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main class="cc-main">
        <a href="foros.php" class="cc-volver">&larr; Todos los foros</a>

        <header class="cc-header">
            <h1 class="cc-titulo">Crear comunidad</h1>
            <p class="cc-subtitulo">Tu foro, tus normas y tus moderadores. Podrás cambiar todo esto más adelante.</p>
        </header>

        <?php if ($error !== ''): ?>
            <div class="cc-alerta-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <div class="cc-layout">
            <!-- Columna izquierda: formulario por tarjetas -->
            <form method="POST" enctype="multipart/form-data" id="formCrearComunidad" class="cc-form-col">
                <!-- 1. Información básica -->
                <section class="cc-card">
                    <h2 class="cc-card-titulo">Información básica</h2>
                    <p class="cc-card-desc">Lo primero que verá la gente al encontrar tu foro.</p>

                    <div class="cc-campo">
                        <label for="ccNombre" class="cc-label">Nombre de la comunidad</label>
                        <input
                            type="text"
                            id="ccNombre"
                            name="nombre"
                            class="cc-input"
                            maxlength="40"
                            required
                            placeholder="Ej. Constructores de Minecraft"
                            value="<?= htmlspecialchars($nombre) ?>"
                        >
                        <div class="cc-contador"><span id="ccNombreCnt"><?= mb_strlen($nombre, 'UTF-8') ?></span> / 40</div>
                    </div>

                    <div class="cc-campo">
                        <label for="ccSlug" class="cc-label">Dirección del foro</label>
                        <div class="cc-slug-grupo">
                            <span class="cc-slug-prefijo">f/</span>
                            <input
                                type="text"
                                id="ccSlug"
                                name="slug"
                                class="cc-input"
                                maxlength="40"
                                required
                                placeholder="constructores"
                                value="<?= htmlspecialchars($slugInput) ?>"
                            >
                        </div>
                        <div id="ccSlugEstado" class="cc-ayuda ok">Disponible &middot; solo minúsculas, números y guiones. No se podrá cambiar después.</div>
                    </div>

                    <div class="cc-campo">
                        <label for="fxGsSearch" class="cc-label">Juego asociado</label>
                        <div id="fxGameSelect" class="fx-gs-root">
                            <input
                                type="text"
                                id="fxGsSearch"
                                class="cc-input"
                                placeholder="Busca un juego (ej. Minecraft) o déjalo vacío para «General»"
                                autocomplete="off"
                                value="<?= htmlspecialchars($juegoPreTitulo) ?>"
                            >
                            <input
                                type="hidden"
                                name="juego_id"
                                id="juegoIdLocal"
                                value="<?= $juegoPreId > 0 ? $juegoPreId : '' ?>"
                            >
                            <div id="fxGsDropdown" class="fx-gs-dropdown" hidden>
                                <ul id="fxGsList" class="fx-gs-list" role="listbox"></ul>
                            </div>
                        </div>
                        <div class="cc-ayuda">Tu foro aparecerá también en la página de ese juego. Elige «General» si no es de uno concreto.</div>
                    </div>

                    <div class="cc-campo">
                        <label for="ccDesc" class="cc-label">Descripción</label>
                        <textarea
                            id="ccDesc"
                            name="descripcion"
                            class="cc-textarea"
                            maxlength="300"
                            placeholder="Builds, granjas, Meme y trucos para sobrevivir y construir."
                        ><?= htmlspecialchars($descripcion) ?></textarea>
                        <div class="cc-contador"><span id="ccDescCnt"><?= mb_strlen($descripcion, 'UTF-8') ?></span> / 300</div>
                    </div>
                </section>

                <!-- 2. Apariencia -->
                <section class="cc-card">
                    <h2 class="cc-card-titulo">Apariencia</h2>
                    <p class="cc-card-desc">Un icono y un color para reconocer tu foro de un vistazo.</p>

                    <div class="cc-campo">
                        <span class="cc-label">Color del foro</span>
                        <input type="hidden" name="icono_color" id="ccColorInput" value="<?= htmlspecialchars($iconoColor) ?>">
                        <div class="cc-colores-grid" id="ccColoresGrid">
                            <?php foreach ($paletaColores as $colHex): ?>
                                <button
                                    type="button"
                                    class="cc-color-btn <?= $iconoColor === $colHex ? 'activo' : '' ?>"
                                    data-color="<?= htmlspecialchars($colHex) ?>"
                                    style="background-color: <?= htmlspecialchars($colHex) ?>;"
                                    aria-label="Seleccionar color <?= htmlspecialchars($colHex) ?>"
                                ></button>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="cc-uploads-grid">
                        <div class="cc-campo">
                            <span class="cc-label">Icono (opcional)</span>
                            <label class="cc-upload-drop">
                                <span class="cc-upload-ico">&#8679;</span>
                                <span class="cc-upload-btn-fake">Subir</span>
                                <span class="cc-upload-nombre" id="ccIconoNombre">Sin archivo</span>
                                <input type="file" name="icono_img" id="ccIconoFile" accept="image/jpeg,image/png,image/webp,image/gif" hidden>
                            </label>
                            <div class="cc-ayuda">Sin imagen se usan las iniciales.</div>
                        </div>

                        <div class="cc-campo">
                            <span class="cc-label">Portada (opcional)</span>
                            <label class="cc-upload-drop">
                                <span class="cc-upload-ico">&#8679;</span>
                                <span class="cc-upload-btn-fake">Subir</span>
                                <span class="cc-upload-nombre" id="ccPortadaNombre">Sin archivo</span>
                                <input type="file" name="portada_img" id="ccPortadaFile" accept="image/jpeg,image/png,image/webp,image/gif" hidden>
                            </label>
                            <div class="cc-ayuda">Sin imagen se usa el color.</div>
                        </div>
                    </div>
                </section>

                <!-- 3. Privacidad -->
                <section class="cc-card">
                    <h2 class="cc-card-titulo">Privacidad</h2>
                    <p class="cc-card-desc">Decide quién puede ver y participar.</p>

                    <div class="cc-radio-lista" id="ccPrivacidadLista">
                        <label class="cc-radio-card <?= $privacidad === 'publico' ? 'activo' : '' ?>">
                            <input type="radio" name="privacidad" value="publico" <?= $privacidad === 'publico' ? 'checked' : '' ?>>
                            <div>
                                <div class="cc-radio-titulo">Público</div>
                                <div class="cc-radio-desc">Cualquiera puede ver el foro y publicar en él.</div>
                            </div>
                        </label>

                        <label class="cc-radio-card <?= $privacidad === 'restringido' ? 'activo' : '' ?>">
                            <input type="radio" name="privacidad" value="restringido" <?= $privacidad === 'restringido' ? 'checked' : '' ?>>
                            <div>
                                <div class="cc-radio-titulo">Restringido</div>
                                <div class="cc-radio-desc">Cualquiera puede verlo, pero solo los miembros aprobados publican.</div>
                            </div>
                        </label>

                        <label class="cc-radio-card <?= $privacidad === 'privado' ? 'activo' : '' ?>">
                            <input type="radio" name="privacidad" value="privado" <?= $privacidad === 'privado' ? 'checked' : '' ?>>
                            <div>
                                <div class="cc-radio-titulo">Privado</div>
                                <div class="cc-radio-desc">Solo los miembros invitados pueden verlo y participar.</div>
                            </div>
                        </label>
                    </div>

                    <div class="cc-toggle-fila">
                        <div>
                            <div class="cc-toggle-titulo">Revisar las primeras publicaciones</div>
                            <div class="cc-toggle-desc">Un moderador aprueba las publicaciones de los miembros nuevos.</div>
                        </div>
                        <label class="cc-switch">
                            <input type="checkbox" name="revisar_primeros_posts" value="1" <?= $revisarPrimeros ? 'checked' : '' ?>>
                            <span class="cc-slider"></span>
                        </label>
                    </div>

                    <div class="cc-toggle-fila">
                        <div>
                            <div class="cc-toggle-titulo">Permitir fotos y vídeos</div>
                            <div class="cc-toggle-desc">Los miembros podrán adjuntar archivos multimedia.</div>
                        </div>
                        <label class="cc-switch">
                            <input type="checkbox" name="permitir_media" value="1" <?= $permitirMedia ? 'checked' : '' ?>>
                            <span class="cc-slider"></span>
                        </label>
                    </div>
                </section>

                <!-- 4. Normas -->
                <section class="cc-card">
                    <h2 class="cc-card-titulo">Normas</h2>
                    <p class="cc-card-desc">Se mostrarán en el foro y al crear una publicación. Máximo 8.</p>

                    <div class="cc-normas-lista" id="ccNormasLista">
                        <?php foreach ($normasForm as $i => $nTexto): ?>
                            <div class="cc-norma-fila">
                                <span class="cc-norma-num"><?= $i + 1 ?></span>
                                <input type="text" name="normas[]" class="cc-input" maxlength="200" value="<?= htmlspecialchars($nTexto) ?>" placeholder="Escribe una norma...">
                                <button type="button" class="cc-norma-del" aria-label="Eliminar norma">&times;</button>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="cc-normas-pie">
                        <button type="button" id="ccBtnAnadirNorma" class="cc-btn-anadir-norma">+ Añadir norma</button>
                        <span class="cc-contador" id="ccNormasCnt"><?= count($normasForm) ?> / 8</span>
                    </div>
                </section>

                <!-- 5. Etiquetas de publicación -->
                <section class="cc-card">
                    <h2 class="cc-card-titulo">Etiquetas de publicación</h2>
                    <p class="cc-card-desc">Los miembros elegirán una al publicar. Ayudan a filtrar el contenido.</p>

                    <div class="cc-etiquetas-wrap" id="ccEtiquetasWrap">
                        <?php foreach ($etiquetasForm as $etq): ?>
                            <span class="cc-etiqueta-chip">
                                <?= htmlspecialchars($etq) ?>
                                <input type="hidden" name="etiquetas[]" value="<?= htmlspecialchars($etq) ?>">
                                <button type="button" class="js-del-etiqueta" aria-label="Quitar etiqueta">&times;</button>
                            </span>
                        <?php endforeach; ?>
                        <button type="button" id="ccBtnNuevaEtiqueta" class="cc-btn-nueva-etiqueta">+ Nueva etiqueta</button>
                    </div>

                    <div id="ccNuevaEtiquetaBox" class="cc-nueva-etiqueta-box" hidden>
                        <input type="text" id="ccInputNuevaEtiqueta" class="cc-input" maxlength="24" placeholder="Ej. Guía, Debate...">
                        <button type="button" id="ccBtnGuardarEtiqueta" class="cc-btn-anadir-norma">Añadir</button>
                        <button type="button" id="ccBtnCancelarEtiqueta" class="cc-norma-del" aria-label="Cancelar">&times;</button>
                    </div>
                </section>

                <!-- 6. Aviso de creador y envío -->
                <section class="cc-card">
                    <div class="cc-aviso-creador">
                        Serás el <strong>creador</strong> y moderador principal. Podrás nombrar más moderadores desde el panel de moderación.
                    </div>

                    <label class="cc-check-normas">
                        <input type="checkbox" name="acepta_normas" id="ccAceptaNormas" value="1" <?= $aceptaNormas ? 'checked' : '' ?> required>
                        <span>Acepto las normas de ForoXogo y me responsabilizo de moderar mi comunidad.</span>
                    </label>

                    <div class="cc-acciones-pie">
                        <a href="foros.php" class="cc-btn-cancelar">Cancelar</a>
                        <button type="submit" id="ccBtnSubmit" class="cc-btn-crear">Crear comunidad</button>
                    </div>
                </section>
            </form>

            <!-- Columna derecha: VISTA PREVIA en vivo -->
            <aside class="cc-preview-col">
                <div class="cc-preview-label">Vista previa</div>
                <div class="cc-preview-card">
                    <div id="pvBanner" class="cc-preview-banner" style="background-color: <?= htmlspecialchars($iconoColor) ?>;">
                        <span id="pvSiglas" class="cc-preview-siglas"><?= htmlspecialchars(ccSiglas($nombre ?: 'CM')) ?></span>
                        <img id="pvIconoImg" class="cc-preview-icono-img" src="" alt="Vista previa del icono" hidden>
                    </div>
                    <div class="cc-preview-body">
                        <h3 id="pvNombre" class="cc-preview-nombre"><?= htmlspecialchars($nombre ?: 'Nombre de tu comunidad') ?></h3>
                        <div id="pvSlug" class="cc-preview-slug">f/<?= htmlspecialchars($slugInput ?: 'tu-foro') ?></div>
                        <span id="pvJuego" class="cc-preview-juego"><?= htmlspecialchars($juegoPreTitulo ?: 'General') ?></span>
                        <p id="pvDesc" class="cc-preview-desc"><?= htmlspecialchars($descripcion ?: 'Aquí aparecerá la descripción de tu comunidad.') ?></p>
                        <div class="cc-preview-pie">
                            <span><strong>1</strong> miembro</span>
                            <span id="pvPriv" class="cc-preview-priv"><?= ucfirst($privacidad === 'publico' ? 'Público' : $privacidad) ?></span>
                        </div>
                    </div>
                </div>
                <div class="cc-preview-nota">Así aparecerá en la lista de foros.</div>
            </aside>
        </div>
    </main>

    <?php include 'includes/footer.php'; ?>

    <script src="js/rawg-juegos.js?v=<?= $vRawg ?>"></script>
    <script src="js/crear-comunidad.js"></script>
</body>
</html>