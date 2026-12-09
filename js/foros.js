    document.addEventListener('DOMContentLoaded', () => {
        const grid = document.getElementById('fxsGridForos');
        if (!grid) return;

        const cards = Array.from(grid.querySelectorAll('.fxs-card'));
        const buscarInput = document.getElementById('fxsBuscarInput');
        const ordenSelect = document.getElementById('fxsOrdenSelect');
        const filtroBtns = document.querySelectorAll('#fxsFiltrosGrupo .fxs-filtro-btn');
        const btnCargar = document.getElementById('fxsBtnCargarMas');
        const wrapCargar = document.getElementById('fxsCargarWrap');
        const vacioFiltrado = document.getElementById('fxsVacioFiltrado');

        let filtroActivo = 'todos';
        let limiteVisible = 6;

        function normalizarTexto(str) {
            return (str || '')
                .toString()
                .normalize('NFD')
                .replace(/[\u0300-\u036f]/g, '')
                .toLowerCase()
                .trim();
        }

        cards.forEach((card) => {
            const titulo = card.querySelector('.fxs-card-titulo')?.textContent || '';
            const slug = card.querySelector('.fxs-card-slug')?.textContent || '';
            const desc = card.querySelector('.fxs-card-desc')?.textContent || '';
            card.dataset.buscarTexto = normalizarTexto(`${titulo} ${slug} ${desc} ${card.dataset.nombre || ''}`);
        });

        function cumpleFiltro(card) {
            if (filtroActivo === 'mios') return card.dataset.miembro === '1';
            if (filtroActivo === 'general') return card.dataset.general === '1';
            return true;
        }

        function actualizarVista() {
            const q = normalizarTexto(buscarInput ? buscarInput.value : '');
            const orden = ordenSelect ? ordenSelect.value : 'populares';

            const coincidencias = cards.filter((card) => {
                if (!cumpleFiltro(card)) return false;
                if (q !== '' && !card.dataset.buscarTexto.includes(q)) return false;
                return true;
            });

            coincidencias.sort((a, b) => {
                if (orden === 'recientes') return Number(b.dataset.fecha || 0) - Number(a.dataset.fecha || 0);
                if (orden === 'alfabetico') {
                    return normalizarTexto(a.querySelector('.fxs-card-titulo')?.textContent || '')
                        .localeCompare(normalizarTexto(b.querySelector('.fxs-card-titulo')?.textContent || ''), 'es');
                }
                return Number(b.dataset.miembros || 0) - Number(a.dataset.miembros || 0);
            });

            const hayBusquedaOFiltro = q !== '' || filtroActivo !== 'todos';
            const tope = hayBusquedaOFiltro ? coincidencias.length : limiteVisible;

            cards.forEach((c) => {
                c.style.display = 'none';
                c.hidden = true;
            });

            coincidencias.slice(0, tope).forEach((c) => {
                grid.appendChild(c);
                c.style.display = '';
                c.hidden = false;
            });

            if (vacioFiltrado) {
                vacioFiltrado.style.display = coincidencias.length === 0 ? 'block' : 'none';
            }
            if (wrapCargar) {
                wrapCargar.style.display = (!hayBusquedaOFiltro && limiteVisible < coincidencias.length) ? 'flex' : 'none';
            }
        }

        filtroBtns.forEach((btn) => {
            btn.addEventListener('click', () => {
                filtroBtns.forEach((b) => b.classList.remove('active'));
                btn.classList.add('active');
                filtroActivo = btn.dataset.filtro || 'todos';
                actualizarVista();
            });
        });

        if (buscarInput) {
            buscarInput.addEventListener('input', actualizarVista);
            buscarInput.addEventListener('keyup', actualizarVista);
            buscarInput.addEventListener('search', actualizarVista);
        }

        ordenSelect?.addEventListener('change', actualizarVista);

        btnCargar?.addEventListener('click', () => {
            limiteVisible += 6;
            actualizarVista();
        });

        actualizarVista();
    });