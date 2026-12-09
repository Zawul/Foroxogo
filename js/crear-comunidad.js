    document.addEventListener('DOMContentLoaded', () => {
        const inputNombre = document.getElementById('ccNombre');
        const inputSlug = document.getElementById('ccSlug');
        const inputDesc = document.getElementById('ccDesc');
        const inputJuego = document.getElementById('fxGsSearch');
        const inputColor = document.getElementById('ccColorInput');
        const slugEstado = document.getElementById('ccSlugEstado');

        const pvBanner = document.getElementById('pvBanner');
        const pvSiglas = document.getElementById('pvSiglas');
        const pvIconoImg = document.getElementById('pvIconoImg');
        const pvNombre = document.getElementById('pvNombre');
        const pvSlug = document.getElementById('pvSlug');
        const pvJuego = document.getElementById('pvJuego');
        const pvDesc = document.getElementById('pvDesc');
        const pvPriv = document.getElementById('pvPriv');

        let slugManual = Boolean(inputSlug && inputSlug.value.trim() !== '');
        let slugTimer = null;

        function limpiarSlug(txt) {
            return txt
                .toLowerCase()
                .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
                .replace(/[^a-z0-9]+/g, '-')
                .replace(/^-+|-+$/g, '')
                .slice(0, 40);
        }

        function obtenerSiglas(txt) {
            const p = txt.trim().split(/\s+/).filter(Boolean);
            if (p.length >= 2) return (p[0][0] + p[1][0]).toUpperCase();
            return (txt.trim().slice(0, 2) || 'CM').toUpperCase();
        }

        function comprobarSlugServidor(val) {
            clearTimeout(slugTimer);
            if (!val || val.length < 3) {
                slugEstado.className = 'cc-ayuda';
                slugEstado.textContent = 'Mínimo 3 caracteres · solo minúsculas, números y guiones.';
                return;
            }
            slugTimer = setTimeout(async () => {
                try {
                    const res = await fetch(`crear-comunidad.php?check_slug=${encodeURIComponent(val)}`);
                    const data = await res.json();
                    if (data.disponible) {
                        slugEstado.className = 'cc-ayuda ok';
                        slugEstado.textContent = 'Disponible · solo minúsculas, números y guiones. No se podrá cambiar después.';
                    } else {
                        slugEstado.className = 'cc-ayuda error';
                        slugEstado.textContent = `f/${data.slug} ya existe. Prueba con otra dirección.`;
                    }
                } catch (_) {}
            }, 300);
        }

        // Nombre -> contador, siglas y slug automático
        if (inputNombre) {
            inputNombre.addEventListener('input', () => {
                const v = inputNombre.value;
                document.getElementById('ccNombreCnt').textContent = v.length;
                pvNombre.textContent = v.trim() || 'Nombre de tu comunidad';
                pvSiglas.textContent = obtenerSiglas(v);

                if (!slugManual && inputSlug) {
                    const s = limpiarSlug(v);
                    inputSlug.value = s;
                    pvSlug.textContent = 'f/' + (s || 'tu-foro');
                    comprobarSlugServidor(s);
                }
            });
        }

        if (inputSlug) {
            inputSlug.addEventListener('input', () => {
                slugManual = true;
                const s = limpiarSlug(inputSlug.value);
                inputSlug.value = s;
                pvSlug.textContent = 'f/' + (s || 'tu-foro');
                comprobarSlugServidor(s);
            });
        }

        if (inputDesc) {
            inputDesc.addEventListener('input', () => {
                const v = inputDesc.value;
                document.getElementById('ccDescCnt').textContent = v.length;
                pvDesc.textContent = v.trim() || 'Aquí aparecerá la descripción de tu comunidad.';
            });
        }

        // Actualizar juego en vista previa (al escribir o al elegir del desplegable)
        if (inputJuego) {
            const actualizarJuegoPv = () => {
                pvJuego.textContent = inputJuego.value.trim() || 'General';
            };
            inputJuego.addEventListener('input', actualizarJuegoPv);
            document.getElementById('fxGsList')?.addEventListener('click', () => setTimeout(actualizarJuegoPv, 30));
        }

        // Paleta de colores
        document.querySelectorAll('#ccColoresGrid .cc-color-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                const col = btn.dataset.color;
                inputColor.value = col;
                document.querySelectorAll('#ccColoresGrid .cc-color-btn').forEach((b) => b.classList.toggle('activo', b === btn));
                pvBanner.style.backgroundColor = col;
            });
        });

        // Vista previa de Icono y Portada
        const fileIcono = document.getElementById('ccIconoFile');
        const lblIcono = document.getElementById('ccIconoNombre');
        if (fileIcono) {
            fileIcono.addEventListener('change', () => {
                const f = fileIcono.files && fileIcono.files[0];
                if (!f) {
                    lblIcono.textContent = 'Sin archivo';
                    pvIconoImg.hidden = true;
                    pvSiglas.hidden = false;
                    return;
                }
                lblIcono.textContent = f.name;
                const url = URL.createObjectURL(f);
                pvIconoImg.src = url;
                pvIconoImg.hidden = false;
                pvSiglas.hidden = true;
            });
        }

        const filePortada = document.getElementById('ccPortadaFile');
        const lblPortada = document.getElementById('ccPortadaNombre');
        if (filePortada) {
            filePortada.addEventListener('change', () => {
                const f = filePortada.files && filePortada.files[0];
                if (!f) {
                    lblPortada.textContent = 'Sin archivo';
                    pvBanner.style.backgroundImage = '';
                    return;
                }
                lblPortada.textContent = f.name;
                pvBanner.style.backgroundImage = `url('${URL.createObjectURL(f)}')`;
            });
        }

        // Privacidad (tarjetas radio)
        const mapaPriv = { publico: 'Público', restringido: 'Restringido', privado: 'Privado' };
        document.querySelectorAll('#ccPrivacidadLista input[type="radio"]').forEach((radio) => {
            radio.addEventListener('change', () => {
                document.querySelectorAll('#ccPrivacidadLista .cc-radio-card').forEach((c) => {
                    c.classList.toggle('activo', c.contains(radio));
                });
                pvPriv.textContent = mapaPriv[radio.value] || 'Público';
            });
        });

        // Normas dinámicas (máximo 8)
        const normasLista = document.getElementById('ccNormasLista');
        const btnAnadirNorma = document.getElementById('ccBtnAnadirNorma');
        const normasCnt = document.getElementById('ccNormasCnt');

        function refrescarNormas() {
            const filas = normasLista.querySelectorAll('.cc-norma-fila');
            filas.forEach((f, idx) => {
                f.querySelector('.cc-norma-num').textContent = idx + 1;
            });
            normasCnt.textContent = `${filas.length} / 8`;
            btnAnadirNorma.disabled = filas.length >= 8;
        }

        if (normasLista && btnAnadirNorma) {
            normasLista.addEventListener('click', (e) => {
                if (e.target.classList.contains('cc-norma-del')) {
                    e.target.closest('.cc-norma-fila')?.remove();
                    refrescarNormas();
                }
            });

            btnAnadirNorma.addEventListener('click', () => {
                if (normasLista.querySelectorAll('.cc-norma-fila').length >= 8) return;
                const div = document.createElement('div');
                div.className = 'cc-norma-fila';
                div.innerHTML = `
                    <span class="cc-norma-num"></span>
                    <input type="text" name="normas[]" class="cc-input" maxlength="200" placeholder="Escribe una norma...">
                    <button type="button" class="cc-norma-del" aria-label="Eliminar norma">&times;</button>
                `;
                normasLista.appendChild(div);
                refrescarNormas();
                div.querySelector('input')?.focus();
            });
            refrescarNormas();
        }

        // Etiquetas de publicación (inline, sin prompt)
        const etqWrap = document.getElementById('ccEtiquetasWrap');
        const btnNuevaEtq = document.getElementById('ccBtnNuevaEtiqueta');
        const boxNuevaEtq = document.getElementById('ccNuevaEtiquetaBox');
        const inputNuevaEtq = document.getElementById('ccInputNuevaEtiqueta');
        const btnGuardarEtq = document.getElementById('ccBtnGuardarEtiqueta');
        const btnCancelarEtq = document.getElementById('ccBtnCancelarEtiqueta');

        function agregarEtiqueta() {
            const txt = inputNuevaEtq.value.trim();
            if (!txt) return;
            const span = document.createElement('span');
            span.className = 'cc-etiqueta-chip';
            span.appendChild(document.createTextNode(txt + ' '));

            const hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = 'etiquetas[]';
            hidden.value = txt;

            const btnX = document.createElement('button');
            btnX.type = 'button';
            btnX.className = 'js-del-etiqueta';
            btnX.innerHTML = '&times;';

            span.appendChild(hidden);
            span.appendChild(btnX);
            etqWrap.insertBefore(span, btnNuevaEtq);

            inputNuevaEtq.value = '';
            boxNuevaEtq.hidden = true;
        }

        if (etqWrap && btnNuevaEtq) {
            etqWrap.addEventListener('click', (e) => {
                if (e.target.classList.contains('js-del-etiqueta')) {
                    e.target.closest('.cc-etiqueta-chip')?.remove();
                }
            });
            btnNuevaEtq.addEventListener('click', () => {
                boxNuevaEtq.hidden = false;
                inputNuevaEtq.focus();
            });
            btnGuardarEtq.addEventListener('click', agregarEtiqueta);
            btnCancelarEtq.addEventListener('click', () => {
                inputNuevaEtq.value = '';
                boxNuevaEtq.hidden = true;
            });
            inputNuevaEtq.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    agregarEtiqueta();
                }
            });
        }
    });