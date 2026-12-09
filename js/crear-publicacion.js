document.addEventListener('DOMContentLoaded', () => {
    const MAX_IMG_BYTES = 5 * 1024 * 1024;
    const MAX_VID_BYTES = 50 * 1024 * 1024;
    const MAX_ARCHIVOS = 6;

    const formEl = document.getElementById('formCrearPublicacion');
    let forosData = [];
    if (formEl && formEl.dataset.foros) {
        try {
            const parsed = JSON.parse(formEl.dataset.foros);
            if (Array.isArray(parsed)) forosData = parsed;
        } catch (_) {
            forosData = [];
        }
    }

    const campoModo = document.getElementById('campoModo');
    const modoBtns = document.querySelectorAll('.cp-modo-btn');

    const bloqueJuego = document.getElementById('bloqueJuego');
    const bloqueForo = document.getElementById('bloqueForo');
    const bloqueOpcionesForo = document.getElementById('bloqueOpcionesForo');
    const sideConsejosJuego = document.getElementById('sideConsejosJuego');
    const sideNormasForo = document.getElementById('sideNormasForo');

    const juegoIdLocal = document.getElementById('juegoIdLocal');
    const campoTipoJuego = document.getElementById('campoTipoJuego');
    const pillsTipoJuego = document.querySelectorAll('#pillsTipoJuego .cp-pill');

    const foroSelect = document.getElementById('comunidad_id');
    const bloqueEtiquetaForo = document.getElementById('bloqueEtiquetaForo');
    const pillsEtiquetaForo = document.getElementById('pillsEtiquetaForo');
    const campoEtiquetaForo = document.getElementById('campoEtiquetaForo');

    const foroIconoPreview = document.getElementById('foroIconoPreview');
    const avisoModeracionForo = document.getElementById('avisoModeracionForo');
    const sideForoIcono = document.getElementById('sideForoIcono');
    const sideForoNombre = document.getElementById('sideForoNombre');
    const sideForoMiembros = document.getElementById('sideForoMiembros');
    const listaNormasForo = document.getElementById('listaNormasForo');
    const btnEnviar = document.getElementById('btnEnviarPublicacion');

    const contenidoTa = document.getElementById('contenido');
    const contadorContenido = document.getElementById('contadorContenido');

    const zonaDrop = document.getElementById('zonaDropArchivos');
    const btnElegir = document.getElementById('btnElegirArchivos');
    const inputArchivos = document.getElementById('inputArchivos');
    const textoCount = document.getElementById('textoArchivosCount');
    const listaMiniaturas = document.getElementById('listaMiniaturas');

    let archivosSeleccionados = [];

    function mostrarErrorPeso(mensaje) {
        if (!formEl) return;
        let alerta = document.getElementById('cpErrorPesoJs');
        if (!alerta) {
            alerta = document.createElement('div');
            alerta.id = 'cpErrorPesoJs';
            alerta.className = 'cp-alerta-error';
            formEl.parentNode.insertBefore(alerta, formEl);
        }
        alerta.textContent = mensaje;
        alerta.style.display = 'block';
        alerta.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function ocultarErrorPeso() {
        const alerta = document.getElementById('cpErrorPesoJs');
        if (alerta) {
            alerta.textContent = '';
            alerta.style.display = 'none';
        }
    }

    function validarPesoArchivo(file) {
        const esVideo = (file.type && file.type.startsWith('video/')) || /\.(mp4|webm)$/i.test(file.name);
        const maxBytes = esVideo ? MAX_VID_BYTES : MAX_IMG_BYTES;
        const maxLabel = esVideo ? '50 MB' : '5 MB';

        if (file.size > maxBytes) {
            const mb = (file.size / (1024 * 1024)).toFixed(2);
            return `El archivo "${file.name}" pesa ${mb} MB y supera el límite máximo de ${maxLabel}.`;
        }
        return null;
    }

    function syncInputFiles() {
        if (!inputArchivos || typeof DataTransfer === 'undefined') return;
        const dt = new DataTransfer();
        archivosSeleccionados.forEach((f) => dt.items.add(f));
        inputArchivos.files = dt.files;
    }

    function renderMiniaturas() {
        if (!listaMiniaturas || !textoCount) return;
        listaMiniaturas.innerHTML = '';

        if (archivosSeleccionados.length === 0) {
            textoCount.textContent = 'No files selected.';
            return;
        }

        textoCount.textContent = `${archivosSeleccionados.length} archivo(s) seleccionado(s).`;

        archivosSeleccionados.forEach((file, idx) => {
            const card = document.createElement('div');
            card.className = 'cp-miniatura-item';

            const esVideo = (file.type && file.type.startsWith('video/')) || /\.(mp4|webm)$/i.test(file.name);
            const url = URL.createObjectURL(file);

            if (esVideo) {
                const vid = document.createElement('video');
                vid.src = url;
                vid.muted = true;
                vid.playsInline = true;
                vid.className = 'cp-miniatura-media';
                vid.addEventListener('loadedmetadata', () => URL.revokeObjectURL(url), { once: true });
                card.appendChild(vid);
            } else {
                const img = document.createElement('img');
                img.src = url;
                img.alt = file.name;
                img.className = 'cp-miniatura-media';
                img.addEventListener('load', () => URL.revokeObjectURL(url), { once: true });
                card.appendChild(img);
            }

            const pie = document.createElement('div');
            pie.className = 'cp-miniatura-pie';

            const nombre = document.createElement('span');
            nombre.className = 'cp-miniatura-nombre';
            nombre.textContent = file.name;

            const btnQuitar = document.createElement('button');
            btnQuitar.type = 'button';
            btnQuitar.className = 'cp-miniatura-quitar';
            btnQuitar.textContent = '×';
            btnQuitar.title = 'Quitar archivo';
            btnQuitar.addEventListener('click', () => {
                ocultarErrorPeso();
                archivosSeleccionados.splice(idx, 1);
                syncInputFiles();
                renderMiniaturas();
            });

            pie.appendChild(nombre);
            pie.appendChild(btnQuitar);
            card.appendChild(pie);
            listaMiniaturas.appendChild(card);
        });
    }

    function agregarArchivos(nuevosFiles) {
        ocultarErrorPeso();
        const lista = Array.from(nuevosFiles || []);
        if (!lista.length) return;

        for (const f of lista) {
            const errorPeso = validarPesoArchivo(f);
            if (errorPeso) {
                mostrarErrorPeso(errorPeso);
                if (inputArchivos) inputArchivos.value = '';
                syncInputFiles();
                renderMiniaturas();
                return;
            }
        }

        if (archivosSeleccionados.length + lista.length > MAX_ARCHIVOS) {
            mostrarErrorPeso(`Solo puedes adjuntar hasta ${MAX_ARCHIVOS} archivos por publicación.`);
            if (inputArchivos) inputArchivos.value = '';
            syncInputFiles();
            return;
        }

        archivosSeleccionados = archivosSeleccionados.concat(lista);
        syncInputFiles();
        renderMiniaturas();
    }

    function renderEtiquetasForo(etiquetas) {
        if (!bloqueEtiquetaForo || !pillsEtiquetaForo || !campoEtiquetaForo) return;
        const lista = Array.isArray(etiquetas) ? etiquetas : [];
        pillsEtiquetaForo.innerHTML = '';

        if (lista.length === 0) {
            bloqueEtiquetaForo.style.display = 'none';
            campoEtiquetaForo.value = '';
            return;
        }

        bloqueEtiquetaForo.style.display = '';
        let actual = campoEtiquetaForo.value;
        if (!lista.includes(actual)) {
            actual = lista[0];
            campoEtiquetaForo.value = actual;
        }

        lista.forEach((etq) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'cp-pill' + (etq === actual ? ' active' : '');
            btn.dataset.etiquetaForo = etq;
            btn.textContent = etq;
            btn.addEventListener('click', () => {
                pillsEtiquetaForo.querySelectorAll('.cp-pill').forEach((p) => p.classList.remove('active'));
                btn.classList.add('active');
                campoEtiquetaForo.value = etq;
            });
            pillsEtiquetaForo.appendChild(btn);
        });
    }

    function actualizarForoSeleccionado() {
        if (!foroSelect || !forosData.length) return;
        const cid = parseInt(foroSelect.value, 10);
        const foro = forosData.find((x) => parseInt(x.id, 10) === cid) || forosData[0];
        if (!foro) return;

        if (foroIconoPreview) {
            foroIconoPreview.textContent = foro.siglas;
            foroIconoPreview.style.backgroundColor = foro.icono_color;
        }
        if (sideForoIcono) {
            sideForoIcono.textContent = foro.siglas;
            sideForoIcono.style.backgroundColor = foro.icono_color;
        }
        if (sideForoNombre) {
            sideForoNombre.textContent = `f/${foro.slug}`;
        }
        if (sideForoMiembros) {
            sideForoMiembros.textContent = `${foro.miembros_fmt} miembros`;
        }
        if (avisoModeracionForo) {
            avisoModeracionForo.style.display = foro.aprobacion ? 'block' : 'none';
        }

        renderEtiquetasForo(foro.etiquetas || []);

        if (listaNormasForo) {
            listaNormasForo.innerHTML = '';
            const normas = foro.normas || [];
            if (normas.length > 0) {
                normas.forEach((norma) => {
                    const li = document.createElement('li');
                    li.textContent = norma;
                    listaNormasForo.appendChild(li);
                });
            } else {
                const li = document.createElement('li');
                li.textContent = 'Este foro aún no tiene normas registradas.';
                listaNormasForo.appendChild(li);
            }
        }
    }

    function setModo(nuevoModo) {
        if (nuevoModo === 'foro' && !forosData.length) return;
        if (campoModo) campoModo.value = nuevoModo;

        modoBtns.forEach((btn) => {
            btn.classList.toggle('active', btn.dataset.modo === nuevoModo);
        });

        const esForo = nuevoModo === 'foro';
        if (bloqueJuego) bloqueJuego.style.display = esForo ? 'none' : '';
        if (bloqueForo) bloqueForo.style.display = esForo ? '' : 'none';
        if (bloqueOpcionesForo) bloqueOpcionesForo.style.display = esForo ? '' : 'none';
        if (sideConsejosJuego) sideConsejosJuego.style.display = esForo ? 'none' : '';
        if (sideNormasForo) sideNormasForo.style.display = esForo ? '' : 'none';
        if (btnEnviar) btnEnviar.textContent = esForo ? 'Publicar en el foro' : 'Publicar';

        if (foroSelect) foroSelect.required = esForo;

        if (esForo) {
            actualizarForoSeleccionado();
        }
    }

    modoBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            setModo(btn.dataset.modo || 'juego');
        });
    });

    pillsTipoJuego.forEach((pill) => {
        pill.addEventListener('click', () => {
            pillsTipoJuego.forEach((p) => p.classList.remove('active'));
            pill.classList.add('active');
            if (campoTipoJuego) campoTipoJuego.value = pill.dataset.tipoJuego || 'Discusión';
        });
    });

    foroSelect?.addEventListener('change', actualizarForoSeleccionado);

    if (contenidoTa && contadorContenido) {
        const actContador = () => {
            contadorContenido.textContent = `${contenidoTa.value.length} / 5000`;
        };
        contenidoTa.addEventListener('input', actContador);
        actContador();
    }

    if (btnElegir && inputArchivos) {
        btnElegir.addEventListener('click', () => inputArchivos.click());
        inputArchivos.addEventListener('change', () => {
            agregarArchivos(inputArchivos.files);
        });
    }

    if (zonaDrop) {
        ['dragenter', 'dragover'].forEach((ev) => {
            zonaDrop.addEventListener(ev, (e) => {
                e.preventDefault();
                zonaDrop.classList.add('dragover');
            });
        });
        ['dragleave', 'drop'].forEach((ev) => {
            zonaDrop.addEventListener(ev, (e) => {
                e.preventDefault();
                zonaDrop.classList.remove('dragover');
            });
        });
        zonaDrop.addEventListener('drop', (e) => {
            const dt = e.dataTransfer;
            if (dt && dt.files && dt.files.length) {
                agregarArchivos(dt.files);
            }
        });
    }

    formEl?.addEventListener('submit', (e) => {
        ocultarErrorPeso();

        if (campoModo && campoModo.value === 'juego') {
            const jid = juegoIdLocal ? parseInt(juegoIdLocal.value, 10) : 0;
            if (!jid || jid <= 0) {
                e.preventDefault();
                mostrarErrorPeso('Selecciona un juego de la lista antes de publicar.');
                return;
            }
        }

        for (const f of archivosSeleccionados) {
            const errorPeso = validarPesoArchivo(f);
            if (errorPeso) {
                e.preventDefault();
                mostrarErrorPeso(errorPeso);
                return;
            }
        }
    });

    setModo(campoModo ? campoModo.value : 'juego');
});