document.addEventListener('DOMContentLoaded', () => {
    const mainEl = document.getElementById('pdMain') || document.querySelector('.pd-main');
    const publicacionId = parseInt(mainEl?.dataset.publicacionId || '0', 10);
    const comunidadId = parseInt(mainEl?.dataset.comunidadId || '0', 10);
    let votoActual = parseInt(mainEl?.dataset.miVoto || '0', 10);

    const aviso = document.getElementById('pdAviso');
    function mostrarAviso(texto) {
        if (!aviso) return;
        aviso.textContent = texto;
        aviso.style.display = 'block';
    }

    // Reproductor de vídeo real + ampliar / pantalla completa
    const player = document.getElementById('pdVideoPlayer');
    const videoEl = document.getElementById('pdVideoElemento');
    if (player && videoEl) {
        const respaldoDuracion = parseInt(player.dataset.duracionRespaldo, 10) || 42;
        const btnPlay = document.getElementById('btnPlayVideo');
        const barra = document.getElementById('barraProgresoVideo');
        const tiempoActualEl = document.getElementById('tiempoActualVideo');
        const duracionTotalEl = document.getElementById('duracionTotalVideo');
        const btnAmpliar = document.getElementById('btnAmpliarVideo');

        function fmt(s) {
            const seg = Math.max(0, Math.floor(Number(s) || 0));
            const m = Math.floor(seg / 60);
            const r = seg % 60;
            return `${m}:${String(r).padStart(2, '0')}`;
        }

        function getDuracionReal() {
            return Number.isFinite(videoEl.duration) && videoEl.duration > 0
                ? videoEl.duration
                : respaldoDuracion;
        }

        function sincControles() {
            const dur = getDuracionReal();
            if (barra) {
                barra.max = String(dur);
                barra.value = String(videoEl.currentTime || 0);
            }
            if (tiempoActualEl) tiempoActualEl.textContent = fmt(videoEl.currentTime || 0);
            if (duracionTotalEl) duracionTotalEl.textContent = fmt(dur);
            const enPausa = videoEl.paused;
            if (btnPlay) btnPlay.innerHTML = enPausa ? '&#9654;' : '&#10074;&#10074;';
            player.classList.toggle('reproduciendo', !enPausa);
        }

        videoEl.addEventListener('loadedmetadata', sincControles);
        videoEl.addEventListener('timeupdate', sincControles);
        videoEl.addEventListener('play', sincControles);
        videoEl.addEventListener('pause', sincControles);
        videoEl.addEventListener('ended', sincControles);

        btnPlay?.addEventListener('click', (e) => {
            e.stopPropagation();
            if (videoEl.paused) {
                videoEl.play().catch(() => {});
            } else {
                videoEl.pause();
            }
        });

        videoEl.addEventListener('click', () => {
            if (videoEl.paused) {
                videoEl.play().catch(() => {});
            } else {
                videoEl.pause();
            }
        });

        barra?.addEventListener('input', () => {
            videoEl.currentTime = parseFloat(barra.value) || 0;
            if (tiempoActualEl) tiempoActualEl.textContent = fmt(videoEl.currentTime);
        });

        function esModoGrande() {
            return Boolean(document.fullscreenElement) || player.classList.contains('ampliado');
        }

        function actualizarIconoAmpliar() {
            if (!btnAmpliar) return;
            const grande = esModoGrande();
            btnAmpliar.innerHTML = grande ? '&#10005;' : '&#9974;';
            btnAmpliar.setAttribute('aria-label', grande ? 'Reducir vídeo' : 'Ampliar vídeo');
            btnAmpliar.title = grande ? 'Reducir vídeo (Esc)' : 'Ampliar vídeo';
        }

        btnAmpliar?.addEventListener('click', async (e) => {
            e.stopPropagation();
            try {
                if (document.fullscreenElement) {
                    await document.exitFullscreen();
                    player.classList.remove('ampliado');
                } else if (player.classList.contains('ampliado')) {
                    player.classList.remove('ampliado');
                } else if (player.requestFullscreen) {
                    await player.requestFullscreen();
                } else {
                    player.classList.toggle('ampliado');
                }
            } catch (_) {
                player.classList.toggle('ampliado');
            }
            actualizarIconoAmpliar();
        });

        document.addEventListener('fullscreenchange', () => {
            if (!document.fullscreenElement) {
                player.classList.remove('ampliado');
            }
            actualizarIconoAmpliar();
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && player.classList.contains('ampliado')) {
                player.classList.remove('ampliado');
                actualizarIconoAmpliar();
            }
        });

        sincControles();
    }

    // Miniaturas de fotos
    const visorFoto = document.getElementById('fotoVisorPrincipal');
    document.querySelectorAll('.pd-foto-thumb').forEach((thumb) => {
        thumb.addEventListener('click', () => {
            document.querySelectorAll('.pd-foto-thumb').forEach((t) => t.classList.remove('active'));
            thumb.classList.add('active');
            if (visorFoto && thumb.dataset.fotoSrc) {
                visorFoto.src = thumb.dataset.fotoSrc;
            }
        });
    });

    // Lightbox
    const lightbox = document.getElementById('pdLightbox');
    const lightboxImg = document.getElementById('pdLightboxImg');
    const btnCerrarLightbox = document.getElementById('pdLightboxCerrar');

    function abrirLightbox(src, altText) {
        if (!lightbox || !lightboxImg || !src) return;
        lightboxImg.src = src;
        lightboxImg.alt = altText || 'Imagen ampliada';
        lightbox.style.display = 'flex';
    }

    function cerrarLightbox() {
        if (!lightbox || !lightboxImg) return;
        lightbox.style.display = 'none';
        lightboxImg.src = '';
    }

    if (visorFoto) {
        visorFoto.addEventListener('click', () => {
            abrirLightbox(visorFoto.currentSrc || visorFoto.src, visorFoto.alt);
        });
    }

    document.querySelectorAll('.pd-com-img').forEach((imgCom) => {
        imgCom.addEventListener('click', () => {
            abrirLightbox(imgCom.currentSrc || imgCom.src, imgCom.alt);
        });
    });

    btnCerrarLightbox?.addEventListener('click', cerrarLightbox);
    if (lightbox) {
        lightbox.addEventListener('click', (e) => {
            if (e.target === lightbox || e.target === lightboxImg) cerrarLightbox();
        });
    }
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && lightbox && lightbox.style.display === 'flex') cerrarLightbox();
    });

    // Votos con estado visual en las flechas
    const btnUp = document.querySelector('.pd-btn-accion[data-voto="1"]');
    const btnDown = document.querySelector('.pd-btn-accion[data-voto="-1"]');

    function actualizarEstadoFlechas(nuevoVoto) {
        votoActual = nuevoVoto;
        if (btnUp) {
            btnUp.classList.toggle('activo-up', votoActual === 1);
            btnUp.setAttribute('aria-pressed', votoActual === 1 ? 'true' : 'false');
        }
        if (btnDown) {
            btnDown.classList.toggle('activo-down', votoActual === -1);
            btnDown.setAttribute('aria-pressed', votoActual === -1 ? 'true' : 'false');
        }
    }

    actualizarEstadoFlechas(votoActual);

    document.querySelectorAll('.pd-btn-accion[data-voto]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const tipo = parseInt(btn.dataset.voto, 10);
            if (!publicacionId) return;

            try {
                const res = await fetch('api/votos/votar.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ publicacion_id: publicacionId, tipo })
                });
                const data = await res.json();
                if (data.ok && typeof data.total !== 'undefined') {
                    const contadorEl = document.getElementById('contadorVotos');
                    if (contadorEl) contadorEl.textContent = data.total;
                    const estadoServidor = typeof data.mi_voto !== 'undefined'
                        ? parseInt(data.mi_voto, 10)
                        : (votoActual === tipo ? 0 : tipo);
                    actualizarEstadoFlechas(estadoServidor);
                } else {
                    mostrarAviso(data.mensaje || 'No se pudo registrar el voto.');
                }
            } catch (_) {
                mostrarAviso('No se pudo contactar con el servidor al votar.');
            }
        });
    });

    // Abrir / cerrar formularios de respuesta en cualquier nivel
    document.querySelectorAll('.pd-btn-responder').forEach((btn) => {
        btn.addEventListener('click', () => {
            const cid = btn.dataset.responderId;
            const formResp = document.getElementById(`formRespuesta-${cid}`);
            if (!formResp) return;

            const estabaOculto = formResp.hidden;
            document.querySelectorAll('.pd-form-respuesta').forEach((f) => { f.hidden = true; });
            formResp.hidden = !estabaOculto;

            if (!formResp.hidden) {
                formResp.querySelector('textarea')?.focus();
            }
        });
    });

    document.querySelectorAll('.pd-btn-cancelar-resp').forEach((btn) => {
        btn.addEventListener('click', () => {
            const cid = btn.dataset.cancelarResp;
            const formResp = document.getElementById(`formRespuesta-${cid}`);
            if (formResp) formResp.hidden = true;
        });
    });

    // Modal propio de confirmación para eliminar publicación o comentario
    const confirmModal = document.getElementById('pdConfirmModal');
    const confirmTexto = document.getElementById('pdConfirmTexto');
    const btnConfirmCancelar = document.getElementById('pdConfirmCancelar');
    const btnConfirmAceptar = document.getElementById('pdConfirmAceptar');
    let formPendienteEliminar = null;

    function cerrarConfirmModal() {
        if (!confirmModal) return;
        confirmModal.hidden = true;
        formPendienteEliminar = null;
    }

    document.querySelectorAll('.js-confirm-form').forEach((form) => {
        form.addEventListener('submit', (e) => {
            if (form.dataset.confirmado === '1') return;
            e.preventDefault();
            formPendienteEliminar = form;
            if (confirmTexto) {
                confirmTexto.textContent = form.dataset.confirmMsg || '¿Seguro que quieres eliminar este elemento?';
            }
            if (confirmModal) {
                confirmModal.hidden = false;
            }
        });
    });

    btnConfirmCancelar?.addEventListener('click', cerrarConfirmModal);

    btnConfirmAceptar?.addEventListener('click', () => {
        if (!formPendienteEliminar) return;
        const form = formPendienteEliminar;
        form.dataset.confirmado = '1';
        cerrarConfirmModal();
        form.submit();
    });

    confirmModal?.addEventListener('click', (e) => {
        if (e.target === confirmModal) cerrarConfirmModal();
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && confirmModal && !confirmModal.hidden) {
            cerrarConfirmModal();
        }
    });

    // Compartir
    const btnCompartir = document.getElementById('btnCompartirPost');
    btnCompartir?.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(window.location.href);
            mostrarAviso('Enlace de la publicación copiado al portapapeles.');
        } catch (_) {
            mostrarAviso(window.location.href);
        }
    });

    // Reportar
    const btnReportar = document.getElementById('btnReportarPost');
    btnReportar?.addEventListener('click', async () => {
        if (!publicacionId) return;
        btnReportar.disabled = true;
        try {
            const res = await fetch('api/comunidades/accion.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    accion: 'reportar_publicacion',
                    publicacion_id: publicacionId,
                    comunidad_id: comunidadId,
                    motivo: 'Contenido reportado desde el detalle de publicación'
                })
            });
            const data = await res.json();
            mostrarAviso(data.mensaje || data.error || (data.ok ? 'Publicación reportada.' : 'No se pudo enviar el reporte.'));
        } catch (_) {
            mostrarAviso('No se pudo contactar con el servidor para enviar el reporte.');
        } finally {
            btnReportar.disabled = false;
        }
    });

    // Adjunto en comentario con validación de peso
    const inputAdjCom = document.getElementById('inputAdjuntoCom');
    const nombreAdjCom = document.getElementById('nombreAdjuntoCom');
    const seccionComentarios = document.getElementById('seccionComentarios');

    function mostrarErrorComentario(msg) {
        if (!seccionComentarios) return;
        let box = document.getElementById('pdErrorAdjuntoJs');
        if (!box) {
            box = document.createElement('div');
            box.id = 'pdErrorAdjuntoJs';
            box.className = 'pd-alerta error';
            const formCom = seccionComentarios.querySelector('.pd-form-comentario');
            if (formCom) seccionComentarios.insertBefore(box, formCom);
            else seccionComentarios.appendChild(box);
        }
        box.textContent = msg;
        box.style.display = 'block';
    }

    function limpiarErrorComentario() {
        const box = document.getElementById('pdErrorAdjuntoJs');
        if (box) {
            box.textContent = '';
            box.style.display = 'none';
        }
    }

    if (inputAdjCom && nombreAdjCom) {
        inputAdjCom.addEventListener('change', () => {
            limpiarErrorComentario();
            const f = inputAdjCom.files && inputAdjCom.files[0];
            if (!f) {
                nombreAdjCom.style.display = 'none';
                nombreAdjCom.textContent = '';
                return;
            }

            const esVideo = f.type.startsWith('video/') || /\.(mp4|webm)$/i.test(f.name);
            const maxBytes = esVideo ? (50 * 1024 * 1024) : (5 * 1024 * 1024);
            const maxLabel = esVideo ? '50 MB' : '5 MB';

            if (f.size > maxBytes) {
                const mb = (f.size / (1024 * 1024)).toFixed(2);
                inputAdjCom.value = '';
                nombreAdjCom.style.display = 'none';
                nombreAdjCom.textContent = '';
                mostrarErrorComentario(`El archivo "${f.name}" pesa ${mb} MB y supera el límite máximo de ${maxLabel}.`);
                return;
            }

            nombreAdjCom.textContent = `Adjunto: ${f.name}`;
            nombreAdjCom.style.display = 'block';
        });
    }
});