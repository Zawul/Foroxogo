<?php
session_start();
require_once 'api/config/db.php';

if (!isset($_SESSION['usuario_activo'])) {
    header('Location: login.php');
    exit;
}

$uid = (int)$_SESSION['usuario_activo']['id'];

$stmt = $pdo->prepare("
    SELECT id, usuario, correo, avatar, bio, fecha_registro,
           mostrar_comunidades_perfil, mostrar_insignias_perfil
    FROM usuarios
    WHERE id = :uid
    LIMIT 1
");
$stmt->execute(['uid' => $uid]);
$usuario = $stmt->fetch();

if (!$usuario) {
    session_destroy();
    header('Location: login.php');
    exit;
}

// Comunidades del usuario para configurar visibilidad individual
$stmtComsEd = $pdo->prepare("
    SELECT c.id, c.slug, c.nombre, c.icono, c.icono_color, cm.rol, cm.visible_en_perfil
    FROM comunidad_miembros cm
    INNER JOIN comunidades c ON cm.comunidad_id = c.id
    WHERE cm.usuario_id = :uid AND cm.expulsado = 0
    ORDER BY (cm.rol = 'creador') DESC, c.nombre ASC
");
$stmtComsEd->execute(['uid' => $uid]);
$comunidadesUsuario = $stmtComsEd->fetchAll();

$stmtPubs = $pdo->prepare("SELECT COUNT(*) FROM publicaciones WHERE usuario_id = :uid");
$stmtPubs->execute(['uid' => $uid]);
$totalPubs = (int)$stmtPubs->fetchColumn();

$stmtComms = $pdo->prepare("SELECT COUNT(*) FROM comentarios WHERE usuario_id = :uid");
$stmtComms->execute(['uid' => $uid]);
$totalComms = (int)$stmtComms->fetchColumn();

$stmtVotos = $pdo->prepare("
    SELECT COALESCE(SUM(v.tipo), 0)
    FROM votos v
    INNER JOIN publicaciones p ON p.id = v.publicacion_id
    WHERE p.usuario_id = :uid
");
$stmtVotos->execute(['uid' => $uid]);
$votosRecibidos = (int)$stmtVotos->fetchColumn();

$xpTotal = ($totalPubs * 20) + ($totalComms * 5) + max(0, $votosRecibidos * 2);
$nivel = (int)floor($xpTotal / 100) + 1;

$rangos = [
    1 => 'Novato',
    2 => 'Explorador',
    3 => 'Aventurero',
    4 => 'Estratega',
    5 => 'Veterano',
    7 => 'Leyenda',
];
$rangoNombre = 'Novato';
foreach ($rangos as $lvl => $nombreRango) {
    if ($nivel >= $lvl) {
        $rangoNombre = $nombreRango;
    }
}

$nombreActual = $usuario['usuario'];
$correoActual = $usuario['correo'] ?? '';
$bioActual = $usuario['bio'] ?? '';
$avatarActual = $usuario['avatar'] ?? '';
$inicialAvatar = mb_strtoupper(mb_substr($nombreActual, 0, 2, 'UTF-8'), 'UTF-8');
$mostrarComunidades = (int)($usuario['mostrar_comunidades_perfil'] ?? 1) === 1;
$mostrarInsignias = (int)($usuario['mostrar_insignias_perfil'] ?? 1) === 1;

$mesesEs = [
    1 => 'enero', 2 => 'febrero', 3 => 'marzo', 4 => 'abril',
    5 => 'mayo', 6 => 'junio', 7 => 'julio', 8 => 'agosto',
    9 => 'septiembre', 10 => 'octubre', 11 => 'noviembre', 12 => 'diciembre'
];
$tsRegistro = !empty($usuario['fecha_registro']) ? strtotime($usuario['fecha_registro']) : time();
$miembroDesde = 'Miembro desde ' . $mesesEs[(int)date('n', $tsRegistro)] . ' de ' . date('Y', $tsRegistro);

$errorMsg = '';
if (isset($_GET['error'])) {
    $errores = [
        'usuario_invalido'     => 'El nombre de usuario debe tener al menos 3 caracteres.',
        'usuario_ocupado'      => 'Ese nombre de usuario ya está en uso.',
        'correo_invalido'      => 'Introduce un correo electrónico válido.',
        'correo_ocupado'       => 'Ese correo electrónico ya está en uso.',
        'password_incompleta'  => 'Para cambiar la contraseña debes rellenar la actual, la nueva y repetirla.',
        'password_actual_mal'  => 'La contraseña actual no es correcta.',
        'password_no_coincide' => 'La nueva contraseña y su repetición no coinciden.',
        'password_corta'       => 'La nueva contraseña debe tener al menos 6 caracteres.',
        'formato_imagen'       => 'Formato de imagen no válido. Usa JPG, PNG, WEBP o GIF.',
    ];
    $errorMsg = $errores[$_GET['error']] ?? 'No se pudieron guardar los cambios.';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar perfil - ForoXogo</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/editar-perfil.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main class="ep-main">
        <a href="perfil.php" class="ep-volver">&larr; Volver al perfil</a>

        <div class="ep-encabezado">
            <h1 class="ep-titulo">Editar perfil</h1>
            <p class="ep-subtitulo">Cambia cómo te ve la comunidad de ForoXogo.</p>
        </div>

        <?php if ($errorMsg !== ''): ?>
            <div class="ep-alerta ep-alerta-error"><?= htmlspecialchars($errorMsg) ?></div>
        <?php endif; ?>

        <div class="ep-grid">
            <!-- Columna izquierda: vista previa fija -->
            <aside class="ep-preview-col">
                <div class="ep-preview-card">
                    <span class="ep-preview-etiqueta">VISTA PREVIA</span>

                    <div id="previewAvatarWrap" class="ep-preview-avatar-wrap">
                        <?php if ($avatarActual !== ''): ?>
                            <img id="previewAvatarImg" src="<?= htmlspecialchars($avatarActual) ?>" alt="Avatar de <?= htmlspecialchars($nombreActual) ?>" class="ep-preview-img">
                            <div id="previewAvatarInicial" class="ep-preview-inicial" style="display:none;"><?= htmlspecialchars($inicialAvatar) ?></div>
                        <?php else: ?>
                            <img id="previewAvatarImg" src="" alt="Avatar de <?= htmlspecialchars($nombreActual) ?>" class="ep-preview-img" style="display:none;">
                            <div id="previewAvatarInicial" class="ep-preview-inicial"><?= htmlspecialchars($inicialAvatar) ?></div>
                        <?php endif; ?>
                    </div>

                    <h2 id="previewNombre" class="ep-preview-nombre"><?= htmlspecialchars($nombreActual) ?></h2>
                    <span class="ep-preview-nivel">Nivel <?= $nivel ?> &middot; <?= htmlspecialchars($rangoNombre) ?></span>

                    <p id="previewBio" class="ep-preview-bio <?= $bioActual === '' ? 'ep-bio-vacia' : '' ?>">
                        <?= htmlspecialchars($bioActual !== '' ? $bioActual : 'Aún no has escrito una biografía.') ?>
                    </p>

                    <div class="ep-preview-pie"><?= htmlspecialchars($miembroDesde) ?></div>
                </div>
            </aside>

            <!-- Columna derecha: formulario -->
            <form action="api/usuarios/editar-perfil.php" method="POST" enctype="multipart/form-data" class="ep-form-card">
                <input type="hidden" name="origen" value="pagina">

                <!-- Información básica -->
                <section class="ep-seccion">
                    <h2 class="ep-seccion-titulo">Información básica</h2>
                    <p class="ep-seccion-desc">Tu nombre es público y aparece en todas tus publicaciones.</p>

                    <div class="ep-campo">
                        <label for="usuario">Nombre de usuario</label>
                        <input
                            type="text"
                            id="usuario"
                            name="usuario"
                            value="<?= htmlspecialchars($nombreActual) ?>"
                            minlength="3"
                            maxlength="50"
                            required
                            autofocus
                        >
                        <small class="ep-ayuda">Mínimo 3 caracteres. Debe ser único.</small>
                    </div>

                    <div class="ep-campo">
                        <label for="correo">Correo electrónico</label>
                        <input
                            type="email"
                            id="correo"
                            name="correo"
                            value="<?= htmlspecialchars($correoActual) ?>"
                            maxlength="120"
                            required
                        >
                    </div>

                    <div class="ep-campo">
                        <label for="bio">Biografía</label>
                        <textarea
                            id="bio"
                            name="bio"
                            rows="4"
                            maxlength="280"
                            placeholder="Cuéntale a la comunidad a qué juegas, qué géneros te gustan o qué buscas..."
                        ><?= htmlspecialchars($bioActual) ?></textarea>
                        <div class="ep-contador-fila">
                            <span id="bioContador" class="ep-contador"><?= mb_strlen($bioActual, 'UTF-8') ?> / 280</span>
                        </div>
                    </div>
                </section>

                <hr class="ep-separador">

                <!-- Foto de perfil -->
                <section class="ep-seccion">
                    <h2 class="ep-seccion-titulo">Foto de perfil</h2>
                    <p class="ep-seccion-desc">Sube una imagen o pega un enlace. Si no pones ninguna, se usa tu inicial.</p>

                    <label for="avatar_file" class="ep-dropzone">
                        <span class="ep-dropzone-icono">&#8679;</span>
                        <span class="ep-dropzone-textos">
                            <strong>Subir foto desde tu equipo</strong>
                            <small>JPG, PNG, WEBP o GIF</small>
                        </span>
                        <span class="ep-dropzone-btn">Browse...</span>
                        <span id="archivoNombre" class="ep-archivo-nombre">No file selected.</span>
                        <input type="file" id="avatar_file" name="avatar_file" accept="image/jpeg,image/png,image/webp,image/gif" hidden>
                    </label>

                    <div class="ep-campo">
                        <label for="avatar_url">O enlace (URL) de imagen</label>
                        <input
                            type="url"
                            id="avatar_url"
                            name="avatar_url"
                            value="<?= htmlspecialchars(str_starts_with($avatarActual, 'http') ? $avatarActual : '') ?>"
                            placeholder="https://..."
                        >
                    </div>

                    <label class="ep-checkbox">
                        <input type="checkbox" id="eliminar_avatar" name="eliminar_avatar" value="1">
                        <span>Restaurar avatar inicial (quitar foto actual)</span>
                    </label>
                </section>

                <hr class="ep-separador">

                <!-- Privacidad de comunidades e insignias -->
                <section class="ep-seccion">
                    <h2 class="ep-seccion-titulo">Privacidad de comunidades</h2>
                    <p class="ep-seccion-desc">Elige qué comunidades pueden ver los demás en tu perfil. Seguirás siendo miembro de todas.</p>

                    <div class="ep-priv-general-box">
                        <div>
                            <div class="ep-priv-titulo">Mostrar mis comunidades en mi perfil</div>
                            <div class="ep-priv-desc">Si lo desactivas, el bloque «Comunidades» no aparece en tu perfil público.</div>
                        </div>
                        <label class="ep-switch">
                            <input
                                type="checkbox"
                                id="mostrar_comunidades_perfil"
                                name="mostrar_comunidades_perfil"
                                value="1"
                                <?= $mostrarComunidades ? 'checked' : '' ?>
                            >
                            <span class="ep-switch-slider"></span>
                        </label>
                    </div>

                    <div class="ep-priv-general-box">
                        <div>
                            <div class="ep-priv-titulo">Mostrar mis insignias en mi perfil</div>
                            <div class="ep-priv-desc">Si lo desactivas, se ocultará el bloque «Insignias» en tu perfil público.</div>
                        </div>
                        <label class="ep-switch">
                            <input
                                type="checkbox"
                                id="mostrar_insignias_perfil"
                                name="mostrar_insignias_perfil"
                                value="1"
                                <?= $mostrarInsignias ? 'checked' : '' ?>
                            >
                            <span class="ep-switch-slider"></span>
                        </label>
                    </div>

                    <div class="ep-subseccion-label">Ocultar comunidades concretas</div>

                    <?php if (empty($comunidadesUsuario)): ?>
                        <p class="ep-seccion-desc">Aún no perteneces a ninguna comunidad.</p>
                    <?php else: ?>
                        <div class="ep-com-priv-lista">
                            <?php foreach ($comunidadesUsuario as $com): ?>
                                <?php
                                    // visible_en_perfil = 1 -> Pública (switch apagado = no oculta)
                                    // visible_en_perfil = 0 -> Oculta (switch encendido = oculta)
                                    $estaOculta = ((int)$com['visible_en_perfil'] === 0);
                                    $siglas = mb_strtoupper(mb_substr($com['icono'] ?: $com['nombre'], 0, 2, 'UTF-8'), 'UTF-8');
                                    $color = $com['icono_color'] ?: '#8B5CF6';
                                    $cidItem = (int)$com['id'];
                                ?>
                                <div class="ep-com-priv-fila <?= $estaOculta ? 'oculta-activa' : '' ?>" data-com-fila="<?= $cidItem ?>">
                                    <div class="ep-com-priv-izq">
                                        <span class="ep-com-priv-icono" style="background-color: <?= htmlspecialchars($color) ?>;">
                                            <?= htmlspecialchars($siglas) ?>
                                        </span>
                                        <div class="ep-com-priv-textos">
                                            <div class="ep-com-priv-nombre"><?= htmlspecialchars($com['nombre']) ?></div>
                                            <div class="ep-com-priv-slug">f/<?= htmlspecialchars($com['slug']) ?></div>
                                        </div>
                                    </div>

                                    <div class="ep-com-priv-der">
                                        <span class="ep-rol-tag <?= $com['rol'] === 'moderador' ? 'cyan' : ($com['rol'] === 'miembro' ? 'gris' : '') ?>">
                                            <?= ucfirst($com['rol']) ?>
                                        </span>

                                        <span class="ep-estado-visibilidad <?= $estaOculta ? 'oculta' : '' ?>">
                                            <?= $estaOculta ? 'Oculta' : 'Pública' ?>
                                        </span>

                                        <label class="ep-switch" aria-label="Ocultar <?= htmlspecialchars($com['nombre']) ?> en mi perfil">
                                            <input
                                                type="checkbox"
                                                class="ep-toggle-ocultar-com"
                                                name="comunidades_ocultas[]"
                                                value="<?= $cidItem ?>"
                                                <?= $estaOculta ? 'checked' : '' ?>
                                            >
                                            <span class="ep-switch-slider"></span>
                                        </label>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <p class="ep-priv-nota">
                        Ocultar una comunidad solo la quita de tu perfil: no cambia si el foro es público ni tus permisos en él.
                    </p>
                </section>

                <hr class="ep-separador">

                <!-- Seguridad -->
                <section class="ep-seccion">
                    <h2 class="ep-seccion-titulo">Seguridad</h2>
                    <p class="ep-seccion-desc">Deja estos tres campos vacíos si no quieres cambiar tu contraseña.</p>

                    <div class="ep-campo">
                        <label for="password_actual">Contraseña actual</label>
                        <input
                            type="password"
                            id="password_actual"
                            name="password_actual"
                            autocomplete="current-password"
                            placeholder="Introduce tu contraseña actual"
                        >
                    </div>

                    <div class="ep-campo">
                        <label for="nueva_password">Nueva contraseña</label>
                        <input
                            type="password"
                            id="nueva_password"
                            name="nueva_password"
                            autocomplete="new-password"
                            minlength="6"
                            placeholder="Mínimo 6 caracteres"
                        >
                    </div>

                    <div class="ep-campo">
                        <label for="repetir_password">Repetir nueva contraseña</label>
                        <input
                            type="password"
                            id="repetir_password"
                            name="repetir_password"
                            autocomplete="new-password"
                            minlength="6"
                            placeholder="Repite la nueva contraseña"
                        >
                        <small id="estadoPasswordMsg" class="ep-ayuda"></small>
                    </div>
                </section>

                <div class="ep-acciones">
                    <a href="perfil.php" class="ep-btn-cancelar">Cancelar</a>
                    <button type="submit" class="ep-btn-guardar">Guardar cambios</button>
                </div>
            </form>
        </div>
    </main>

    <?php include 'includes/footer.php'; ?>

    <script>
    (function () {
        const inputUsuario = document.getElementById('usuario');
        const inputBio = document.getElementById('bio');
        const bioContador = document.getElementById('bioContador');
        const inputFile = document.getElementById('avatar_file');
        const archivoNombre = document.getElementById('archivoNombre');
        const inputUrl = document.getElementById('avatar_url');
        const checkEliminar = document.getElementById('eliminar_avatar');

        const previewNombre = document.getElementById('previewNombre');
        const previewBio = document.getElementById('previewBio');
        const previewImg = document.getElementById('previewAvatarImg');
        const previewInicial = document.getElementById('previewAvatarInicial');

        const inputPassActual = document.getElementById('password_actual');
        const inputPassNueva = document.getElementById('nueva_password');
        const inputPassRepetir = document.getElementById('repetir_password');
        const estadoPassMsg = document.getElementById('estadoPasswordMsg');

        const inicialBase = <?= json_encode($inicialAvatar) ?>;
        const avatarActual = <?= json_encode($avatarActual) ?>;

        function actualizarInicial() {
            const texto = (inputUsuario.value || '').trim();
            previewInicial.textContent = texto.length >= 2
                ? texto.slice(0, 2).toUpperCase()
                : (texto.length === 1 ? texto.toUpperCase() : inicialBase);
        }

        function mostrarImagen(src) {
            if (src) {
                previewImg.src = src;
                previewImg.style.display = 'block';
                previewInicial.style.display = 'none';
            } else {
                previewImg.removeAttribute('src');
                previewImg.style.display = 'none';
                previewInicial.style.display = 'flex';
            }
        }

        inputUsuario.addEventListener('input', () => {
            const val = inputUsuario.value.trim();
            previewNombre.textContent = val !== '' ? val : 'Usuario';
            actualizarInicial();
        });

        inputBio.addEventListener('input', () => {
            const len = inputBio.value.length;
            bioContador.textContent = `${len} / 280`;

            if (inputBio.value.trim() !== '') {
                previewBio.textContent = inputBio.value;
                previewBio.classList.remove('ep-bio-vacia');
            } else {
                previewBio.textContent = 'Aún no has escrito una biografía.';
                previewBio.classList.add('ep-bio-vacia');
            }
        });

        inputFile.addEventListener('change', () => {
            const file = inputFile.files && inputFile.files[0];
            if (!file) {
                archivoNombre.textContent = 'No file selected.';
                return;
            }
            checkEliminar.checked = false;
            archivoNombre.textContent = file.name;
            const reader = new FileReader();
            reader.onload = (e) => mostrarImagen(e.target.result);
            reader.readAsDataURL(file);
        });

        inputUrl.addEventListener('input', () => {
            const url = inputUrl.value.trim();
            if (url !== '') {
                checkEliminar.checked = false;
                mostrarImagen(url);
            } else if (!inputFile.files || !inputFile.files[0]) {
                mostrarImagen(avatarActual || '');
            }
        });

        checkEliminar.addEventListener('change', () => {
            if (checkEliminar.checked) {
                inputFile.value = '';
                archivoNombre.textContent = 'No file selected.';
                inputUrl.value = '';
                mostrarImagen('');
            } else {
                const url = inputUrl.value.trim();
                mostrarImagen(url !== '' ? url : (avatarActual || ''));
            }
        });

        // Actualizar etiqueta Pública / Oculta en vivo al cambiar cada interruptor
        document.querySelectorAll('.ep-toggle-ocultar-com').forEach(toggle => {
            toggle.addEventListener('change', () => {
                const fila = toggle.closest('.ep-com-priv-fila');
                const estadoEl = fila ? fila.querySelector('.ep-estado-visibilidad') : null;
                const oculta = toggle.checked;
                if (fila) fila.classList.toggle('oculta-activa', oculta);
                if (estadoEl) {
                    estadoEl.textContent = oculta ? 'Oculta' : 'Pública';
                    estadoEl.classList.toggle('oculta', oculta);
                }
            });
        });

        function comprobarCoincidenciaPass() {
            if (!inputPassNueva || !inputPassRepetir || !estadoPassMsg) return;

            const nueva = inputPassNueva.value;
            const repetir = inputPassRepetir.value;

            if (nueva === '' && repetir === '') {
                estadoPassMsg.textContent = '';
                estadoPassMsg.style.color = '#94A3B8';
                return;
            }

            if (nueva.length > 0 && nueva.length < 6) {
                estadoPassMsg.textContent = 'La nueva contraseña debe tener al menos 6 caracteres.';
                estadoPassMsg.style.color = '#f87171';
                return;
            }

            if (repetir !== '' && nueva !== repetir) {
                estadoPassMsg.textContent = 'Las contraseñas nuevas no coinciden.';
                estadoPassMsg.style.color = '#f87171';
                return;
            }

            if (nueva !== '' && nueva === repetir) {
                estadoPassMsg.textContent = 'Las contraseñas nuevas coinciden.';
                estadoPassMsg.style.color = '#34d399';
            }
        }

        if (inputPassNueva) inputPassNueva.addEventListener('input', comprobarCoincidenciaPass);
        if (inputPassRepetir) inputPassRepetir.addEventListener('input', comprobarCoincidenciaPass);
        if (inputPassActual) {
            inputPassActual.addEventListener('input', comprobarCoincidenciaPass);
        }
    })();
    </script>
</body>
</html>