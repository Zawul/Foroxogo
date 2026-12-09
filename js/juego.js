
    document.addEventListener('DOMContentLoaded', () => {
        const tabBtns = document.querySelectorAll('.jp-tab-btn');
        const tabPanels = document.querySelectorAll('.jp-tab-panel');

        function activarTab(nombre) {
            tabBtns.forEach((b) => b.classList.toggle('active', b.dataset.tab === nombre));
            tabPanels.forEach((p) => {
                p.hidden = p.id !== `tab-${nombre}`;
            });
        }

        tabBtns.forEach((btn) => {
            btn.addEventListener('click', () => activarTab(btn.dataset.tab));
        });

        const btnVerTodosForos = document.getElementById('btnVerTodosForos');
        if (btnVerTodosForos) {
            btnVerTodosForos.addEventListener('click', () => {
                activarTab('foros');
                document.querySelector('.jp-tabs-nav')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            });
        }

        // Abrir publicación al pulsar en cualquier parte libre de la fila
        document.querySelectorAll('#listaPostsJuego .jp-post-row').forEach((row) => {
            row.style.cursor = 'pointer';
            row.addEventListener('click', (e) => {
                if (e.target.closest('a, button')) return;
                const destino = row.dataset.href;
                if (destino) window.location.href = destino;
            });
        });

        const btnSeguir = document.getElementById('btnSeguirJuego');
        const contadorSeg = document.getElementById('contadorSeguidores');

        function formatearCifra(n) {
            if (n >= 1000000) return (n / 1000000).toFixed(1).replace(/\.0$/, '') + 'M';
            if (n >= 1000) return (n / 1000).toFixed(1).replace(/\.0$/, '') + 'K';
            return String(n);
        }

        if (btnSeguir) {
            btnSeguir.addEventListener('click', async () => {
                const jid = parseInt(btnSeguir.dataset.juegoId || '0', 10);
                if (!jid) return;

                btnSeguir.disabled = true;
                try {
                    const res = await fetch('api/juegos/seguir.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ juego_id: jid })
                    });
                    const data = await res.json();

                    if (res.status === 401) {
                        window.location.href = 'login.php';
                        return;
                    }
                    if (!data.ok) throw new Error(data.error || 'Error al actualizar seguimiento.');

                    btnSeguir.textContent = data.seguido ? 'Siguiendo' : 'Seguir';
                    btnSeguir.classList.toggle('siguiendo', Boolean(data.seguido));
                    btnSeguir.setAttribute('aria-pressed', data.seguido ? 'true' : 'false');
                    if (contadorSeg && typeof data.total_seguidores === 'number') {
                        contadorSeg.textContent = formatearCifra(data.total_seguidores);
                    }
                } catch (err) {
                    alert(err.message);
                } finally {
                    btnSeguir.disabled = false;
                }
            });
        }

        document.querySelectorAll('.jp-btn-unirse').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const cid = btn.dataset.foroId;
                if (!cid) return;

                btn.disabled = true;
                try {
                    const body = new URLSearchParams({
                        accion_foro: 'toggle_miembro',
                        comunidad_id: cid
                    });
                    const res = await fetch(window.location.href, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: body.toString()
                    });
                    const data = await res.json();

                    if (res.status === 401) {
                        window.location.href = 'login.php';
                        return;
                    }
                    if (!data.ok) throw new Error(data.error || 'No se pudo actualizar tu membresía.');

                    document.querySelectorAll(`.jp-btn-unirse[data-foro-id="${cid}"]`).forEach((b) => {
                        b.textContent = data.unido ? 'Unido' : 'Unirse';
                        b.classList.toggle('unido', Boolean(data.unido));
                    });
                    document.querySelectorAll(`[data-foro-miembros="${cid}"]`).forEach((el) => {
                        el.textContent = Number(data.total_miembros).toLocaleString('es-ES');
                    });
                } catch (err) {
                    alert(err.message);
                } finally {
                    btn.disabled = false;
                }
            });
        });

        const listaPosts = document.getElementById('listaPostsJuego');
        const filtroBtns = document.querySelectorAll('#filtrosTipoPost .jp-pill');
        const selectOrden = document.getElementById('selectOrdenPosts');
        const btnCargarPosts = document.getElementById('btnCargarMasPosts');
        const wrapCargar = document.getElementById('wrapCargarPosts');
        const vacioFiltro = document.getElementById('vacioFiltroPosts');

        if (listaPosts) {
            const todasLasFilas = Array.from(listaPosts.querySelectorAll('.jp-post-row'));
            let filtroActual = 'todas';
            let limiteVisible = 6;

            function aplicarFiltrosYOrden() {
                const orden = selectOrden ? selectOrden.value : 'recientes';

                const filtradas = todasLasFilas.filter((row) => {
                    if (filtroActual === 'juego') return row.dataset.origen === 'juego';
                    if (filtroActual === 'foros') return row.dataset.origen === 'foros';
                    if (filtroActual === 'video') return row.dataset.video === '1';
                    if (filtroActual === 'fotos') return row.dataset.fotos === '1';
                    return true;
                });

                filtradas.sort((a, b) => {
                    if (orden === 'votos') return Number(b.dataset.votos) - Number(a.dataset.votos);
                    if (orden === 'comentarios') return Number(b.dataset.comentarios) - Number(a.dataset.comentarios);
                    return Number(b.dataset.fecha) - Number(a.dataset.fecha);
                });

                todasLasFilas.forEach((row) => {
                    row.hidden = true;
                });

                filtradas.forEach((row, idx) => {
                    listaPosts.appendChild(row);
                    row.hidden = idx >= limiteVisible;
                });

                if (vacioFiltro) {
                    vacioFiltro.style.display = filtradas.length === 0 ? 'block' : 'none';
                }
                if (wrapCargar) {
                    wrapCargar.style.display = filtradas.length > limiteVisible ? 'flex' : 'none';
                }
            }

            filtroBtns.forEach((btn) => {
                btn.addEventListener('click', () => {
                    filtroActual = btn.dataset.filtro || 'todas';
                    limiteVisible = 6;
                    filtroBtns.forEach((b) => b.classList.toggle('active', b === btn));
                    aplicarFiltrosYOrden();
                });
            });

            if (selectOrden) {
                selectOrden.addEventListener('change', aplicarFiltrosYOrden);
            }

            if (btnCargarPosts) {
                btnCargarPosts.addEventListener('click', () => {
                    limiteVisible += 6;
                    aplicarFiltrosYOrden();
                });
            }

            aplicarFiltrosYOrden();
        }
    });