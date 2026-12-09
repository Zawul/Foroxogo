    document.addEventListener('DOMContentLoaded', () => {
        const tabBtns = document.querySelectorAll('.pf-tab-btn');
        const tabPanels = document.querySelectorAll('.pf-tab-panel');
        const selectOrden = document.getElementById('selectOrdenPerfil');

        tabBtns.forEach((btn) => {
            btn.addEventListener('click', () => {
                const tab = btn.dataset.tab;
                tabBtns.forEach((b) => b.classList.toggle('active', b === btn));
                tabPanels.forEach((p) => {
                    p.hidden = p.id !== `tab-${tab}`;
                });
                if (selectOrden) {
                    selectOrden.style.visibility = tab === 'publicaciones' ? 'visible' : 'hidden';
                }
            });
        });

        const listaPosts = document.getElementById('listaPostsPerfil');
        const btnCargarPosts = document.getElementById('btnCargarMasPostsPerfil');
        const wrapCargar = document.getElementById('wrapCargarPostsPerfil');

        if (listaPosts) {
            const filas = Array.from(listaPosts.querySelectorAll('.pf-post-row'));
            let limite = 3;

            function refrescarPosts() {
                const criterio = selectOrden ? selectOrden.value : 'recientes';
                const ordenadas = [...filas].sort((a, b) => {
                    if (criterio === 'votos') return Number(b.dataset.votos) - Number(a.dataset.votos);
                    if (criterio === 'comentarios') return Number(b.dataset.comentarios) - Number(a.dataset.comentarios);
                    return Number(b.dataset.fecha) - Number(a.dataset.fecha);
                });

                ordenadas.forEach((fila, i) => {
                    listaPosts.appendChild(fila);
                    fila.hidden = i >= limite;
                });

                if (wrapCargar) {
                    wrapCargar.style.display = ordenadas.length > limite ? 'flex' : 'none';
                }
            }

            if (selectOrden) {
                selectOrden.addEventListener('change', refrescarPosts);
            }
            if (btnCargarPosts) {
                btnCargarPosts.addEventListener('click', () => {
                    limite += 3;
                    refrescarPosts();
                });
            }

            refrescarPosts();
        }

        // Modal propio de confirmación para eliminar publicación
        const confirmModal = document.getElementById('pfConfirmModal');
        const confirmTexto = document.getElementById('pfConfirmTexto');
        const btnConfirmCancelar = document.getElementById('pfConfirmCancelar');
        const btnConfirmAceptar = document.getElementById('pfConfirmAceptar');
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
                    confirmTexto.textContent = form.dataset.confirmMsg || '¿Seguro que quieres eliminar esta publicación?';
                }
                if (confirmModal) {
                    confirmModal.hidden = false;
                }
            });
        });

        if (btnConfirmCancelar) {
            btnConfirmCancelar.addEventListener('click', cerrarConfirmModal);
        }

        if (btnConfirmAceptar) {
            btnConfirmAceptar.addEventListener('click', () => {
                if (!formPendienteEliminar) return;
                const form = formPendienteEliminar;
                form.dataset.confirmado = '1';
                cerrarConfirmModal();
                form.submit();
            });
        }

        if (confirmModal) {
            confirmModal.addEventListener('click', (e) => {
                if (e.target === confirmModal) cerrarConfirmModal();
            });
        }

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && confirmModal && !confirmModal.hidden) {
                cerrarConfirmModal();
            }
        });

        // Compartir
        const btnCompartir = document.getElementById('btnCompartirPerfil');
        const toast = document.getElementById('pfToast');
        if (btnCompartir) {
            btnCompartir.addEventListener('click', async () => {
                try {
                    await navigator.clipboard.writeText(window.location.href);
                } catch (_) {}
                if (toast) {
                    toast.hidden = false;
                    setTimeout(() => { toast.hidden = true; }, 2200);
                }
            });
        }
    });