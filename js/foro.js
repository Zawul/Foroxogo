    document.addEventListener('DOMContentLoaded', () => {
        const tabBtns = document.querySelectorAll('.fr-tab-btn');
        const tabPanels = document.querySelectorAll('.fr-tab-panel');
        tabBtns.forEach((btn) => {
            btn.addEventListener('click', () => {
                const tab = btn.dataset.tab;
                tabBtns.forEach((b) => b.classList.toggle('active', b === btn));
                tabPanels.forEach((p) => { p.hidden = p.id !== `tab-${tab}`; });
            });
        });

        const listaPosts = document.getElementById('listaPostsForo');
        const filtroBtns = document.querySelectorAll('#filtrosForoPosts .fr-pill');
        const vacioFiltro = document.getElementById('vacioFiltroForo');

        if (listaPosts) {
            const filas = Array.from(listaPosts.querySelectorAll('.fr-post-row'));

            function aplicarFiltro(tipo) {
                let visibles = filas.filter((row) => {
                    if (tipo === 'fijadas') return row.dataset.fijada === '1';
                    if (tipo === 'reportadas') return Number(row.dataset.reportes) > 0;
                    if (tipo.startsWith('etq:')) {
                        return row.dataset.etiqueta === tipo.slice(4);
                    }
                    return true;
                });

                visibles.sort((a, b) => {
                    if (tipo === 'populares') return Number(b.dataset.votos) - Number(a.dataset.votos);
                    if (Number(b.dataset.fijada) !== Number(a.dataset.fijada)) {
                        return Number(b.dataset.fijada) - Number(a.dataset.fijada);
                    }
                    return Number(b.dataset.fecha) - Number(a.dataset.fecha);
                });

                filas.forEach((r) => { r.hidden = true; });
                visibles.forEach((r) => {
                    listaPosts.appendChild(r);
                    r.hidden = false;
                });

                if (vacioFiltro) vacioFiltro.style.display = visibles.length === 0 ? 'block' : 'none';
            }

            filtroBtns.forEach((btn) => {
                btn.addEventListener('click', () => {
                    filtroBtns.forEach((b) => b.classList.remove('active'));
                    btn.classList.add('active');
                    aplicarFiltro(btn.dataset.filtro);
                });
            });
        }

        const btnSol = document.getElementById('btnToggleSolicitud');
        if (btnSol && btnSol.dataset.solicitada === '1') {
            btnSol.addEventListener('mouseenter', () => {
                btnSol.textContent = 'Cancelar solicitud';
            });
            btnSol.addEventListener('mouseleave', () => {
                btnSol.textContent = 'Solicitud enviada';
            });
        }

        const btnModHeader = document.getElementById('btnToggleModerar');
        const cajasMod = document.querySelectorAll('.js-mod-tools');
        let modVisible = true;

        if (btnModHeader) {
            btnModHeader.addEventListener('click', () => {
                modVisible = !modVisible;
                cajasMod.forEach((c) => { c.hidden = !modVisible; });
                btnModHeader.classList.toggle('activo', modVisible);
            });
        }

        const modal = document.getElementById('frConfirmModal');
        const modalTexto = document.getElementById('frConfirmTexto');
        const btnCancel = document.getElementById('frConfirmCancelar');
        const btnOk = document.getElementById('frConfirmAceptar');
        let formPendiente = null;

        function cerrarModal() {
            if (modal) modal.hidden = true;
            formPendiente = null;
        }

        document.querySelectorAll('.js-confirm-form').forEach((form) => {
            form.addEventListener('submit', (e) => {
                if (form.dataset.confirmado === '1') return;
                e.preventDefault();
                formPendiente = form;
                if (modalTexto) modalTexto.textContent = form.dataset.confirmMsg || '¿Confirmar esta acción?';
                if (modal) modal.hidden = false;
            });
        });

        if (btnCancel) btnCancel.addEventListener('click', cerrarModal);
        if (btnOk) {
            btnOk.addEventListener('click', () => {
                if (!formPendiente) return;
                const f = formPendiente;
                f.dataset.confirmado = '1';
                cerrarModal();
                f.submit();
            });
        }
        if (modal) {
            modal.addEventListener('click', (e) => { if (e.target === modal) cerrarModal(); });
        }
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && modal && !modal.hidden) cerrarModal();
        });
    });