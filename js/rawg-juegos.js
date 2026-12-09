// js/rawg-juegos.js
const RAWG_API_KEY = 'a7b5861ca8b94d21a7bff1f3d2df9cff';
const RAWG_BASE_URL = 'https://api.rawg.io/api';
const ENDPOINT_LISTAR_JUEGOS = 'api/juegos/listar.php';
const ENDPOINT_GUARDAR_JUEGO = 'api/juegos/guardar_rawg.php';

const PAGE_SIZE_MAX = 40;
const MAX_PAGINAS_SELECT_AUTO = 20;
const PAGINAS_POR_LOTE_CATALOGO = 3;

function normalizarTitulo(texto = '') {
    return String(texto).trim().toLowerCase();
}

function limpiarDescripcionRawg(htmlStr = '') {
    const div = document.createElement('div');
    div.innerHTML = htmlStr;
    return (div.textContent || div.innerText || '')
        .replace(/\n{3,}/g, '\n\n')
        .trim();
}

async function obtenerJuegosLocales() {
    try {
        const res = await fetch(ENDPOINT_LISTAR_JUEGOS);
        if (!res.ok) return [];
        const data = await res.json();
        if (!data.ok || !Array.isArray(data.juegos)) return [];

        return data.juegos.map((j) => ({
            id: Number(j.id),
            name: j.titulo || 'Sin título',
            background_image: j.imagen || 'img/default-game.jpg',
            released: j.fecha_lanzamiento || '',
            categoria: j.categoria || '',
            es_local: true
        }));
    } catch (err) {
        console.error('Error al cargar juegos locales:', err);
        return [];
    }
}

async function obtenerPaginaJuegosRawg(page = 1, pageSize = PAGE_SIZE_MAX, query = '', signal = undefined) {
    const params = new URLSearchParams({
        key: RAWG_API_KEY,
        page: String(page),
        page_size: String(pageSize)
    });
    if (query) {
        params.set('search', query);
    }

    const res = await fetch(`${RAWG_BASE_URL}/games?${params.toString()}`, { signal });
    if (!res.ok) throw new Error(`Error al cargar juegos de RAWG (HTTP ${res.status})`);
    return await res.json();
}

async function obtenerDetalleJuegoRawg(rawgId) {
    const url = `${RAWG_BASE_URL}/games/${encodeURIComponent(rawgId)}?key=${encodeURIComponent(RAWG_API_KEY)}`;
    const res = await fetch(url);
    if (!res.ok) throw new Error(`Error al obtener detalle de RAWG (HTTP ${res.status})`);
    return await res.json();
}

async function sincronizarJuegoEnBD(juegoOrId) {
    const base = (typeof juegoOrId === 'object' && juegoOrId !== null)
        ? juegoOrId
        : { id: juegoOrId };

    let detalle = base;
    try {
        detalle = await obtenerDetalleJuegoRawg(base.id);
    } catch (err) {
        console.warn('No se pudo obtener el detalle completo de RAWG, usando datos básicos:', err);
    }

    const payload = {
        titulo: detalle.name || base.name || '',
        categoria: detalle.genres?.[0]?.name || base.genres?.[0]?.name || base.categoria || 'General',
        descripcion: limpiarDescripcionRawg(detalle.description || detalle.description_raw || ''),
        imagen: detalle.background_image || base.background_image || '',
        fecha_lanzamiento: detalle.released || base.released || ''
    };

    const res = await fetch(ENDPOINT_GUARDAR_JUEGO, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
    });

    const rawText = await res.text();
    let data = null;
    try {
        data = JSON.parse(rawText);
    } catch (_) {
        throw new Error('El servidor devolvió una respuesta no válida al registrar el juego.');
    }

    if (!res.ok || !data.ok || !data.juego || !data.juego.id) {
        throw new Error(data.error || 'No se pudo guardar el juego en la base de datos.');
    }
    return data.juego;
}

async function toggleSeguirJuego(juegoId, btnEl) {
    btnEl.disabled = true;
    try {
        const res = await fetch('api/juegos/seguir.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ juego_id: juegoId })
        });
        const data = await res.json();

        if (res.status === 401) {
            window.location.href = 'login.php';
            return;
        }
        if (!data.ok) {
            throw new Error(data.error || 'No se pudo actualizar el seguimiento.');
        }

        btnEl.textContent = data.seguido ? 'Siguiendo' : 'Seguir';
        btnEl.classList.toggle('active', data.seguido);
    } catch (err) {
        alert(err.message);
    } finally {
        btnEl.disabled = false;
    }
}

document.addEventListener('DOMContentLoaded', async () => {
    if (!RAWG_API_KEY || RAWG_API_KEY === 'TU_API_KEY_DE_RAWG') return;

    const promesaLocales = obtenerJuegosLocales();

    // =========================================================================
    // A) BUSCADOR DE JUEGOS CON DESPLEGABLE (crear-publicacion.php)
    // =========================================================================
    const root = document.getElementById('fxGameSelect');
    const dropdown = document.getElementById('fxGsDropdown');
    const searchInput = document.getElementById('fxGsSearch');
    const listEl = document.getElementById('fxGsList');
    const hiddenInput = document.getElementById('juegoIdLocal');

    if (root && dropdown && searchInput && listEl) {
        const form = root.closest('form');
        const btnSubmit = form ? form.querySelector('button[type="submit"]') : null;

        let abierto = false;
        let selectedKey = null;
        let promesaSyncActual = null;
        let syncToken = 0;

        let juegosLocales = [];
        const titulosLocales = new Set();
        let localesListos = false;

        promesaLocales.then((lista) => {
            juegosLocales = lista;
            lista.forEach((j) => titulosLocales.add(normalizarTitulo(j.name)));
            localesListos = true;
        });

        let paginaGeneral = 1;
        let hayMasGeneral = true;
        let cargandoGeneral = false;
        let loopActivo = false;
        const juegosGenerales = [];
        const idsGenerales = new Set();

        let queryActual = '';
        let paginaBusqueda = 1;
        let hayMasBusqueda = false;
        let cargandoMasBusqueda = false;
        let searchReqId = 0;
        let searchTimer = null;
        let abortSearch = null;
        const titulosMostradosBusqueda = new Set();

        function mostrarErrorJuego(mensaje) {
            if (!form) return;
            let alerta = document.getElementById('cpErrorPesoJs');
            if (!alerta) {
                alerta = document.createElement('div');
                alerta.id = 'cpErrorPesoJs';
                alerta.className = 'cp-alerta-error';
                form.parentNode.insertBefore(alerta, form);
            }
            alerta.textContent = mensaje;
            alerta.style.display = 'block';
        }

        function limpiarErrorJuego() {
            const alerta = document.getElementById('cpErrorPesoJs');
            if (alerta) {
                alerta.textContent = '';
                alerta.style.display = 'none';
            }
        }

        function claveJuego(juego) {
            return (juego.es_local ? 'local_' : 'rawg_') + juego.id;
        }

        function crearElementoJuego(juego) {
            const key = claveJuego(juego);
            const li = document.createElement('li');
            li.className = 'fx-gs-item' + (key === selectedKey ? ' selected' : '');
            li.setAttribute('role', 'option');

            const img = document.createElement('img');
            img.className = 'fx-gs-thumb';
            img.src = juego.background_image || 'img/default-game.jpg';
            img.alt = juego.name || 'Juego';
            img.loading = 'lazy';

            const info = document.createElement('div');
            info.className = 'fx-gs-info';

            const title = document.createElement('span');
            title.className = 'fx-gs-title';
            title.textContent = juego.name || 'Sin título';

            const meta = document.createElement('span');
            meta.className = 'fx-gs-meta';
            meta.textContent = juego.released ? juego.released.slice(0, 4) : (juego.categoria || 'Sin fecha');

            info.appendChild(title);
            info.appendChild(meta);
            li.appendChild(img);
            li.appendChild(info);

            li.addEventListener('click', () => seleccionarJuego(juego));
            return li;
        }

        function anadirALista(juegos) {
            const frag = document.createDocumentFragment();
            juegos.forEach((j) => frag.appendChild(crearElementoJuego(j)));
            listEl.appendChild(frag);
        }

        function pintarListadoGeneral() {
            listEl.innerHTML = '';
            anadirALista(juegosLocales);
            anadirALista(juegosGenerales);
        }

        function seleccionarJuego(juego) {
            limpiarErrorJuego();
            selectedKey = claveJuego(juego);
            searchInput.value = juego.name;
            cerrarDropdown();

            if (juego.es_local) {
                promesaSyncActual = null;
                if (hiddenInput) hiddenInput.value = juego.id;
                return;
            }

            const tokenActual = ++syncToken;
            if (hiddenInput) hiddenInput.value = '';
            if (btnSubmit) btnSubmit.disabled = true;

            const tarea = (async () => {
                try {
                    const juegoLocal = await sincronizarJuegoEnBD(juego);
                    if (tokenActual !== syncToken) return false;

                    if (hiddenInput) hiddenInput.value = juegoLocal.id;

                    const norm = normalizarTitulo(juegoLocal.titulo || juego.name);
                    if (!titulosLocales.has(norm)) {
                        titulosLocales.add(norm);
                        juegosLocales.unshift({
                            id: Number(juegoLocal.id),
                            name: juegoLocal.titulo || juego.name,
                            background_image: juegoLocal.imagen || juego.background_image || 'img/default-game.jpg',
                            released: juegoLocal.fecha_lanzamiento || juego.released || '',
                            categoria: juegoLocal.categoria || juego.categoria || '',
                            es_local: true
                        });
                    }
                    return true;
                } catch (err) {
                    if (tokenActual === syncToken) {
                        if (hiddenInput) hiddenInput.value = '';
                        mostrarErrorJuego(err.message || 'No se pudo registrar el juego seleccionado.');
                    }
                    console.error(err);
                    return false;
                } finally {
                    if (tokenActual === syncToken) {
                        if (btnSubmit) btnSubmit.disabled = false;
                        promesaSyncActual = null;
                    }
                }
            })();

            promesaSyncActual = tarea;
        }

        if (form) {
            form.addEventListener('submit', async (e) => {
                const modoInput = document.getElementById('campoModo');
                const esModoJuego = !modoInput || modoInput.value === 'juego';
                if (!esModoJuego || !promesaSyncActual) return;

                e.preventDefault();
                e.stopImmediatePropagation();

                const ok = await promesaSyncActual;
                if (ok && hiddenInput && parseInt(hiddenInput.value, 10) > 0) {
                    if (typeof form.requestSubmit === 'function') {
                        form.requestSubmit();
                    } else {
                        form.submit();
                    }
                }
            }, true);
        }

        async function cargarSiguientePaginaGeneral() {
            if (cargandoGeneral || !hayMasGeneral) return false;
            cargandoGeneral = true;

            try {
                const data = await obtenerPaginaJuegosRawg(paginaGeneral, PAGE_SIZE_MAX);
                const nuevos = [];

                (data.results || []).forEach((j) => {
                    const norm = normalizarTitulo(j.name);
                    if (!idsGenerales.has(j.id) && !titulosLocales.has(norm)) {
                        idsGenerales.add(j.id);
                        juegosGenerales.push(j);
                        nuevos.push(j);
                    }
                });

                if (queryActual === '' && nuevos.length > 0) {
                    anadirALista(nuevos);
                }

                hayMasGeneral = Boolean(data.next) && paginaGeneral < MAX_PAGINAS_SELECT_AUTO;
                paginaGeneral++;
                return hayMasGeneral;
            } catch (err) {
                console.error('Error cargando catálogo RAWG:', err);
                return false;
            } finally {
                cargandoGeneral = false;
            }
        }

        async function iniciarCargaProgresivaMientrasAbierto() {
            if (loopActivo) return;
            loopActivo = true;

            while (abierto && queryActual === '' && hayMasGeneral) {
                const seguir = await cargarSiguientePaginaGeneral();
                if (!seguir) break;
                await new Promise((r) => setTimeout(r, 350));
            }

            loopActivo = false;
        }

        function pintarCoincidenciasLocales(query) {
            listEl.innerHTML = '';
            titulosMostradosBusqueda.clear();

            const qNorm = normalizarTitulo(query);
            const coincidencias = juegosLocales.filter((j) => normalizarTitulo(j.name).includes(qNorm));

            coincidencias.forEach((j) => titulosMostradosBusqueda.add(normalizarTitulo(j.name)));
            anadirALista(coincidencias);
        }

        async function buscarEnRawg(query, reset = true) {
            if (reset) {
                if (abortSearch) abortSearch.abort();
                abortSearch = new AbortController();
                searchReqId++;
                paginaBusqueda = 1;
                hayMasBusqueda = true;
                cargandoMasBusqueda = false;
            } else {
                if (cargandoMasBusqueda || !hayMasBusqueda) return;
                if (!abortSearch) abortSearch = new AbortController();
            }

            const reqIdActual = searchReqId;
            const signalActual = abortSearch.signal;
            cargandoMasBusqueda = true;

            try {
                const data = await obtenerPaginaJuegosRawg(
                    paginaBusqueda,
                    PAGE_SIZE_MAX,
                    query,
                    signalActual
                );

                if (reqIdActual !== searchReqId) return;

                const resultados = (data.results || []).filter((j) => {
                    const norm = normalizarTitulo(j.name);
                    if (titulosMostradosBusqueda.has(norm)) return false;
                    titulosMostradosBusqueda.add(norm);
                    return true;
                });

                if (resultados.length > 0) {
                    anadirALista(resultados);
                }

                hayMasBusqueda = Boolean(data.next);
                paginaBusqueda++;
            } catch (err) {
                if (err.name !== 'AbortError') {
                    console.error('Error buscando en RAWG:', err);
                }
            } finally {
                if (reqIdActual === searchReqId) {
                    cargandoMasBusqueda = false;
                }
            }
        }

        async function abrirDropdown() {
            if (abierto) return;
            abierto = true;
            dropdown.hidden = false;

            if (!localesListos) {
                await promesaLocales;
            }
            if (!abierto) return;

            const q = searchInput.value.trim();
            if (q === '') {
                queryActual = '';
                if (listEl.children.length === 0) {
                    pintarListadoGeneral();
                }
                iniciarCargaProgresivaMientrasAbierto();
            } else if (q !== queryActual || listEl.children.length === 0) {
                queryActual = q;
                pintarCoincidenciasLocales(q);
                buscarEnRawg(q, true);
            }
        }

        function cerrarDropdown() {
            abierto = false;
            dropdown.hidden = true;
        }

        searchInput.addEventListener('focus', abrirDropdown);
        searchInput.addEventListener('click', abrirDropdown);

        document.addEventListener('click', (e) => {
            if (abierto && !root.contains(e.target)) {
                cerrarDropdown();
            }
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && abierto) {
                cerrarDropdown();
            }
        });

        searchInput.addEventListener('input', async () => {
            clearTimeout(searchTimer);
            syncToken++;
            promesaSyncActual = null;
            if (btnSubmit) btnSubmit.disabled = false;
            if (hiddenInput) hiddenInput.value = '';
            selectedKey = null;

            if (!localesListos) {
                await promesaLocales;
            }

            const q = searchInput.value.trim();
            queryActual = q;

            if (!abierto) {
                abierto = true;
                dropdown.hidden = false;
            }

            if (q === '') {
                if (abortSearch) abortSearch.abort();
                searchReqId++;
                cargandoMasBusqueda = false;
                pintarListadoGeneral();
                iniciarCargaProgresivaMientrasAbierto();
                return;
            }

            pintarCoincidenciasLocales(q);

            searchTimer = setTimeout(() => {
                buscarEnRawg(q, true);
            }, 300);
        });

        listEl.addEventListener('scroll', () => {
            const cercaDelFinal = listEl.scrollTop + listEl.clientHeight >= listEl.scrollHeight - 80;
            if (!cercaDelFinal) return;

            if (queryActual !== '') {
                buscarEnRawg(queryActual, false);
            } else if (!loopActivo && hayMasGeneral) {
                iniciarCargaProgresivaMientrasAbierto();
            }
        });
    }

    // =========================================================================
    // B) CATÁLOGO DE JUEGOS: PRIMERO BD LOCAL, LUEGO RAWG (juegos.php)
    // =========================================================================
    const contenedorCatalogo = document.getElementById('catalogoJuegosRawg');
    if (contenedorCatalogo) {
        let paginaActual = 1;
        let cargando = false;
        let hayMas = true;
        const idsRawgPintados = new Set();
        const titulosPintados = new Set();

        const btnCargarMas = document.createElement('button');
        btnCargarMas.type = 'button';
        btnCargarMas.textContent = 'Cargar más juegos';
        btnCargarMas.style.cssText = 'display:block;margin:24px auto;padding:12px 24px;cursor:pointer;';

        function pintarTarjetas(juegos) {
            const frag = document.createDocumentFragment();

            juegos.forEach((j) => {
                const norm = normalizarTitulo(j.name);
                if (titulosPintados.has(norm)) return;
                if (!j.es_local && idsRawgPintados.has(j.id)) return;

                titulosPintados.add(norm);
                if (!j.es_local) idsRawgPintados.add(j.id);

                const card = document.createElement('article');
                card.className = 'juego-card';
                card.style.cursor = 'pointer';

                const img = document.createElement('img');
                img.src = j.background_image || 'img/default-game.jpg';
                img.alt = j.name || 'Juego';
                img.loading = 'lazy';
                img.style.cssText = 'width:100%;height:160px;object-fit:cover;';

                const h3 = document.createElement('h3');
                h3.textContent = j.name || 'Sin título';

                const small = document.createElement('small');
                small.textContent = j.released || j.categoria || 'Sin fecha';

                card.appendChild(img);
                card.appendChild(h3);
                card.appendChild(small);

                card.addEventListener('click', async () => {
                    if (j.es_local) {
                        window.location.href = `juego.php?id=${j.id}`;
                        return;
                    }
                    card.style.opacity = '0.6';
                    try {
                        const juegoLocal = await sincronizarJuegoEnBD(j);
                        window.location.href = `juego.php?id=${juegoLocal.id}`;
                    } catch (err) {
                        card.style.opacity = '1';
                        alert(err.message);
                    }
                });

                frag.appendChild(card);
            });

            contenedorCatalogo.appendChild(frag);
        }

        async function cargarSiguienteLote() {
            if (cargando || !hayMas) return;
            cargando = true;
            btnCargarMas.disabled = true;
            btnCargarMas.textContent = 'Cargando más juegos...';

            try {
                const peticiones = [];
                for (let i = 0; i < PAGINAS_POR_LOTE_CATALOGO; i++) {
                    peticiones.push(obtenerPaginaJuegosRawg(paginaActual + i, PAGE_SIZE_MAX));
                }

                const respuestas = await Promise.all(peticiones);

                respuestas.forEach((data) => {
                    pintarTarjetas(data.results || []);
                    if (!data.next) hayMas = false;
                });

                paginaActual += PAGINAS_POR_LOTE_CATALOGO;

                if (hayMas) {
                    btnCargarMas.disabled = false;
                    btnCargarMas.textContent = `Cargar más juegos (${titulosPintados.size} mostrados)`;
                } else {
                    btnCargarMas.remove();
                }
            } catch (err) {
                btnCargarMas.disabled = false;
                btnCargarMas.textContent = 'Reintentar cargar más';
            } finally {
                cargando = false;
            }
        }

        contenedorCatalogo.innerHTML = '';
        const locales = await promesaLocales;
        if (locales.length > 0) {
            pintarTarjetas(locales);
        }

        contenedorCatalogo.insertAdjacentElement('afterend', btnCargarMas);
        btnCargarMas.addEventListener('click', cargarSiguienteLote);

        window.addEventListener('scroll', () => {
            if (!hayMas || cargando) return;
            const cercaDelFinal = (window.innerHeight + window.scrollY) >= (document.body.offsetHeight - 600);
            if (cercaDelFinal) {
                cargarSiguienteLote();
            }
        });

        await cargarSiguienteLote();
    }
});