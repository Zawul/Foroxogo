<?php
session_start();
require_once 'api/config/db.php';

if (!isset($_SESSION['usuario_activo']['id'])) {
    header('Location: login.php');
    exit;
}

$error = $_GET['error'] ?? '';
$mensajesError = [
    'campos'       => 'El nombre y el identificador de la comunidad son obligatorios.',
    'slug_ocupado' => 'Ese identificador (f/...) ya está en uso por otra comunidad.',
];
$errorTexto = $mensajesError[$error] ?? '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Crear comunidad - ForoXogo</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/editar-perfil.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>

    <main class="ep-main">
        <a href="foros.php" class="ep-volver">&larr; Volver a foros</a>

        <div class="ep-encabezado">
            <h1 class="ep-titulo">Crear una comunidad</h1>
            <p class="ep-subtitulo">Abre un espacio propio para debatir, compartir guías y moderar tu comunidad.</p>
        </div>

        <?php if ($errorTexto !== ''): ?>
            <div class="ep-alerta ep-alerta-error"><?= htmlspecialchars($errorTexto) ?></div>
        <?php endif; ?>

        <div class="ep-grid">
            <!-- Vista previa -->
            <aside class="ep-preview-col">
                <div class="ep-preview-card">
                    <span class="ep-preview-etiqueta">VISTA PREVIA</span>
                    <div class="ep-preview-avatar-wrap">
                        <div id="prevForoIcono" class="ep-preview-inicial" style="border-radius:18px;">CM</div>
                    </div>
                    <h2 id="prevForoNombre" class="ep-preview-nombre">Constructores de Minecraft</h2>
                    <span id="prevForoSlug" class="ep-preview-nivel">f/constructores &middot; Pública</span>
                    <p id="prevForoDesc" class="ep-preview-bio ep-bio-vacia">La descripción de tu comunidad aparecerá aquí.</p>
                </div>
            </aside>

            <!-- Formulario -->
            <form action="api/comunidades/crear.php" method="POST" class="ep-form-card">
                <section class="ep-seccion">
                    <h2 class="ep-seccion-titulo">Datos de la comunidad</h2>

                    <div class="ep-campo">
                        <label for="nombre">Nombre de la comunidad</label>
                        <input type="text" id="nombre" name="nombre" maxlength="100" placeholder="Ej. Constructores de Minecraft" required>
                    </div>

                    <div class="ep-campo">
                        <label for="slug">Identificador en la URL (f/...)</label>
                        <input type="text" id="slug" name="slug" maxlength="50" pattern="[a-z0-9\-]+" placeholder="Ej. constructores" required>
                        <small class="ep-ayuda">Solo letras minúsculas, números y guiones.</small>
                    </div>

                    <div class="ep-campo">
                        <label for="icono">Siglas del icono (2-3 letras)</label>
                        <input type="text" id="icono" name="icono" maxlength="3" value="FX" required>
                    </div>

                    <div class="ep-campo">
                        <label for="descripcion">Descripción</label>
                        <textarea id="descripcion" name="descripcion" rows="4" maxlength="400" placeholder="Explica de qué trata esta comunidad..."></textarea>
                    </div>

                    <div class="ep-campo">
                        <label for="normas">Normas iniciales (una por línea)</label>
                        <textarea id="normas" name="normas" rows="4" placeholder="Respeta a los demás miembros.&#10;Usa un título claro y la etiqueta correcta.&#10;Sin spam ni publicidad."></textarea>
                    </div>

                    <label class="ep-checkbox">
                        <input type="checkbox" id="es_privada" name="es_privada" value="1">
                        <span>Comunidad privada (requiere aprobación para publicar)</span>
                    </label>
                </section>

                <div class="ep-acciones">
                    <a href="foros.php" class="ep-btn-cancelar">Cancelar</a>
                    <button type="submit" class="ep-btn-guardar">Crear comunidad</button>
                </div>
            </form>
        </div>
    </main>

    <?php include 'includes/footer.php'; ?>

    <script>
    (function () {
        const nombre = document.getElementById('nombre');
        const slug = document.getElementById('slug');
        const icono = document.getElementById('icono');
        const desc = document.getElementById('descripcion');
        const privada = document.getElementById('es_privada');

        const prevNombre = document.getElementById('prevForoNombre');
        const prevSlug = document.getElementById('prevForoSlug');
        const prevIcono = document.getElementById('prevForoIcono');
        const prevDesc = document.getElementById('prevForoDesc');

        let slugEditadoManual = false;
        slug.addEventListener('input', () => { slugEditadoManual = true; actualizar(); });

        function actualizar() {
            const n = nombre.value.trim() || 'Nueva comunidad';
            if (!slugEditadoManual) {
                slug.value = n.toLowerCase()
                    .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
                    .replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
            }
            prevNombre.textContent = n;
            prevSlug.textContent = `f/${slug.value || 'comunidad'} · ${privada.checked ? 'Privada' : 'Pública'}`;
            prevIcono.textContent = (icono.value.trim() || n.slice(0, 2)).toUpperCase();

            if (desc.value.trim() !== '') {
                prevDesc.textContent = desc.value;
                prevDesc.classList.remove('ep-bio-vacia');
            } else {
                prevDesc.textContent = 'La descripción de tu comunidad aparecerá aquí.';
                prevDesc.classList.add('ep-bio-vacia');
            }
        }

        [nombre, icono, desc, privada].forEach(el => el.addEventListener('input', actualizar));
        privada.addEventListener('change', actualizar);
    })();
    </script>
</body>
</html>