(function () {
    const form = document.querySelector('.ep-form-card');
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

    const inicialBase = form ? (form.dataset.inicialBase || 'US') : 'US';
    const avatarActual = form ? (form.dataset.avatarActual || '') : '';

    function actualizarInicial() {
        if (!inputUsuario || !previewInicial) return;
        const texto = (inputUsuario.value || '').trim();
        previewInicial.textContent = texto.length >= 2
            ? texto.slice(0, 2).toUpperCase()
            : (texto.length === 1 ? texto.toUpperCase() : inicialBase);
    }

    function mostrarImagen(src) {
        if (!previewImg || !previewInicial) return;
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

    if (inputUsuario) {
        inputUsuario.addEventListener('input', () => {
            const val = inputUsuario.value.trim();
            if (previewNombre) previewNombre.textContent = val !== '' ? val : 'Usuario';
            actualizarInicial();
        });
    }

    if (inputBio) {
        inputBio.addEventListener('input', () => {
            const len = inputBio.value.length;
            if (bioContador) bioContador.textContent = `${len} / 280`;

            if (previewBio) {
                if (inputBio.value.trim() !== '') {
                    previewBio.textContent = inputBio.value;
                    previewBio.classList.remove('ep-bio-vacia');
                } else {
                    previewBio.textContent = 'Aún no has escrito una biografía.';
                    previewBio.classList.add('ep-bio-vacia');
                }
            }
        });
    }

    if (inputFile) {
        inputFile.addEventListener('change', () => {
            const file = inputFile.files && inputFile.files[0];
            if (!file) {
                if (archivoNombre) archivoNombre.textContent = 'No file selected.';
                return;
            }
            if (checkEliminar) checkEliminar.checked = false;
            if (archivoNombre) archivoNombre.textContent = file.name;
            const reader = new FileReader();
            reader.onload = (e) => mostrarImagen(e.target && e.target.result ? e.target.result : '');
            reader.readAsDataURL(file);
        });
    }

    if (inputUrl) {
        inputUrl.addEventListener('input', () => {
            const url = inputUrl.value.trim();
            if (url !== '') {
                if (checkEliminar) checkEliminar.checked = false;
                mostrarImagen(url);
            } else if (!inputFile || !inputFile.files || !inputFile.files[0]) {
                mostrarImagen(avatarActual || '');
            }
        });
    }

    if (checkEliminar) {
        checkEliminar.addEventListener('change', () => {
            if (checkEliminar.checked) {
                if (inputFile) inputFile.value = '';
                if (archivoNombre) archivoNombre.textContent = 'No file selected.';
                if (inputUrl) inputUrl.value = '';
                mostrarImagen('');
            } else {
                const url = inputUrl ? inputUrl.value.trim() : '';
                mostrarImagen(url !== '' ? url : (avatarActual || ''));
            }
        });
    }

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
    if (inputPassActual) inputPassActual.addEventListener('input', comprobarCoincidenciaPass);
})();