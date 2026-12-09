document.addEventListener('DOMContentLoaded', function () {
    var mainEl = document.getElementById('modMain') || document.querySelector('.mod-main');
    var iconoInicial = mainEl ? (mainEl.dataset.iconoInicial || '') : '';
    var portadaInicial = mainEl ? (mainEl.dataset.portadaInicial || '') : '';
    var mapaPriv = { publico: 'Público', restringido: 'Restringido', privado: 'Privado' };

    var navBtns = document.querySelectorAll('.mod-nav-btn');
    var secciones = document.querySelectorAll('.js-sec');

    navBtns.forEach(function (btn) {
        btn.addEventListener('click', function () {
            var sec = btn.dataset.sec;
            navBtns.forEach(function (b) { b.classList.toggle('active', b === btn); });
            secciones.forEach(function (el) {
                var lista = (el.dataset.en || '').split(/\s+/);
                el.hidden = !lista.includes(sec);
            });
        });
    });

    var modNombre = document.getElementById('modNombre');
    var modDesc = document.getElementById('modDesc');
    var modJuego = document.getElementById('fxGsSearch');
    var colorInput = document.getElementById('modColorInput');

    var pvBanner = document.getElementById('modPvBanner');
    var pvSiglas = document.getElementById('modPvSiglas');
    var pvIconoImg = document.getElementById('modPvIconoImg');
    var pvNombre = document.getElementById('modPvNombre');
    var pvJuego = document.getElementById('modPvJuego');
    var pvDesc = document.getElementById('modPvDesc');
    var pvPriv = document.getElementById('modPvPriv');

    function obtenerSiglasMod(txt) {
        var p = txt.trim().split(/\s+/).filter(Boolean);
        if (p.length >= 2) return (p[0][0] + p[1][0]).toUpperCase();
        return (txt.trim().slice(0, 2) || 'FX').toUpperCase();
    }

    if (modNombre) {
        modNombre.addEventListener('input', function () {
            var v = modNombre.value.trim();
            if (pvNombre) pvNombre.textContent = v || 'Nombre de tu comunidad';
            if (pvSiglas) pvSiglas.textContent = obtenerSiglasMod(v);
        });
    }

    if (modDesc) {
        modDesc.addEventListener('input', function () {
            if (pvDesc) pvDesc.textContent = modDesc.value.trim() || 'Aquí aparecerá la descripción de tu comunidad.';
        });
    }

    if (modJuego) {
        var syncJuegoPv = function () {
            if (pvJuego) pvJuego.textContent = modJuego.value.trim() || 'General';
        };
        modJuego.addEventListener('input', syncJuegoPv);
        var gsList = document.getElementById('fxGsList');
        if (gsList) {
            gsList.addEventListener('click', function () { setTimeout(syncJuegoPv, 30); });
        }
    }

    document.querySelectorAll('#modColoresGrid .cc-color-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var col = btn.dataset.color;
            if (colorInput) colorInput.value = col;
            document.querySelectorAll('#modColoresGrid .cc-color-btn').forEach(function (b) { b.classList.toggle('activo', b === btn); });
            if (pvBanner) pvBanner.style.backgroundColor = col;
        });
    });

    document.querySelectorAll('#modPrivLista input[type="radio"]').forEach(function (r) {
        r.addEventListener('change', function () {
            document.querySelectorAll('#modPrivLista .cc-radio-card').forEach(function (c) { c.classList.toggle('activo', c.contains(r)); });
            if (pvPriv) pvPriv.textContent = mapaPriv[r.value] || 'Público';
        });
    });

    var modIconoFile = document.getElementById('modIconoFile');
    if (modIconoFile) {
        modIconoFile.addEventListener('change', function (e) {
            var f = e.target.files && e.target.files[0];
            var lbl = document.getElementById('modIconoNom');
            if (!f) {
                if (lbl) lbl.textContent = 'Sin cambios';
                if (iconoInicial) {
                    if (pvIconoImg) {
                        pvIconoImg.src = iconoInicial;
                        pvIconoImg.hidden = false;
                    }
                    if (pvSiglas) pvSiglas.hidden = true;
                } else {
                    if (pvIconoImg) pvIconoImg.hidden = true;
                    if (pvSiglas) pvSiglas.hidden = false;
                }
                return;
            }
            if (lbl) lbl.textContent = f.name;
            if (pvIconoImg) {
                pvIconoImg.src = URL.createObjectURL(f);
                pvIconoImg.hidden = false;
            }
            if (pvSiglas) pvSiglas.hidden = true;
        });
    }

    var modPortadaFile = document.getElementById('modPortadaFile');
    if (modPortadaFile) {
        modPortadaFile.addEventListener('change', function (e) {
            var f = e.target.files && e.target.files[0];
            var lbl = document.getElementById('modPortadaNom');
            if (!f) {
                if (lbl) lbl.textContent = 'Sin cambios';
                if (pvBanner) pvBanner.style.backgroundImage = portadaInicial ? "url('" + portadaInicial + "')" : '';
                return;
            }
            if (lbl) lbl.textContent = f.name;
            if (pvBanner) pvBanner.style.backgroundImage = "url('" + URL.createObjectURL(f) + "')";
        });
    }

    // Normas dinámicas con confirmación
    var listaNormas = document.getElementById('modNormasLista');
    var btnAddNorma = document.getElementById('modBtnAnadirNorma');
    var boxNuevaNorma = document.getElementById('modNuevaNormaBox');
    var inputNuevaNorma = document.getElementById('modInputNuevaNorma');
    var btnConfirmarNorma = document.getElementById('modBtnConfirmarNorma');
    var btnCancelarNorma = document.getElementById('modBtnCancelarNorma');
    var cntNormas = document.getElementById('modNormasCnt');

    function renumerarNormas() {
        if (!listaNormas) return;
        var filas = listaNormas.querySelectorAll('.cc-norma-fila');
        for (var i = 0; i < filas.length; i++) {
            var num = filas[i].querySelector('.cc-norma-num');
            if (num) num.textContent = String(i + 1);
        }
        if (cntNormas) cntNormas.textContent = filas.length + ' / 8';
        if (btnAddNorma) btnAddNorma.disabled = filas.length >= 8;
    }

    function vincularBorradoNorma(btn) {
        btn.addEventListener('click', function () {
            var fila = btn.closest('.cc-norma-fila');
            if (fila) fila.remove();
            renumerarNormas();
        });
    }

    function confirmarNuevaNorma() {
        if (!listaNormas || !inputNuevaNorma) return;
        var texto = inputNuevaNorma.value.trim();
        if (!texto) return;
        if (listaNormas.querySelectorAll('.cc-norma-fila').length >= 8) return;

        var fila = document.createElement('div');
        fila.className = 'cc-norma-fila';

        var num = document.createElement('span');
        num.className = 'cc-norma-num';

        var input = document.createElement('input');
        input.type = 'text';
        input.name = 'normas[]';
        input.className = 'cc-input';
        input.maxLength = 200;
        input.value = texto;

        var btnDel = document.createElement('button');
        btnDel.type = 'button';
        btnDel.className = 'cc-norma-del';
        btnDel.setAttribute('aria-label', 'Eliminar norma');
        btnDel.innerHTML = '&times;';

        vincularBorradoNorma(btnDel);

        fila.appendChild(num);
        fila.appendChild(input);
        fila.appendChild(btnDel);
        listaNormas.appendChild(fila);

        inputNuevaNorma.value = '';
        if (boxNuevaNorma) boxNuevaNorma.hidden = true;
        renumerarNormas();
    }

    if (listaNormas && btnAddNorma) {
        btnAddNorma.addEventListener('click', function (ev) {
            ev.preventDefault();
            if (listaNormas.querySelectorAll('.cc-norma-fila').length >= 8) return;
            if (boxNuevaNorma) {
                boxNuevaNorma.hidden = false;
                if (inputNuevaNorma) inputNuevaNorma.focus();
            }
        });

        if (btnConfirmarNorma) {
            btnConfirmarNorma.addEventListener('click', function (ev) {
                ev.preventDefault();
                confirmarNuevaNorma();
            });
        }

        if (btnCancelarNorma) {
            btnCancelarNorma.addEventListener('click', function () {
                if (inputNuevaNorma) inputNuevaNorma.value = '';
                if (boxNuevaNorma) boxNuevaNorma.hidden = true;
            });
        }

        if (inputNuevaNorma) {
            inputNuevaNorma.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    confirmarNuevaNorma();
                }
            });
        }

        listaNormas.querySelectorAll('.cc-norma-del').forEach(vincularBorradoNorma);
        renumerarNormas();
    }

    // Etiquetas dinámicas con confirmación
    var etqWrap = document.getElementById('modEtiquetasWrap');
    var btnNuevaEtq = document.getElementById('modBtnNuevaEtq');
    var boxNuevaEtq = document.getElementById('modNuevaEtqBox');
    var inputNuevaEtq = document.getElementById('modInputNuevaEtq');

    function agregarEtiqueta() {
        if (!etqWrap || !btnNuevaEtq || !inputNuevaEtq) return;
        var txt = inputNuevaEtq.value.trim();
        if (!txt) return;
        var span = document.createElement('span');
        span.className = 'cc-etiqueta-chip';
        span.appendChild(document.createTextNode(txt + ' '));

        var hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.name = 'etiquetas[]';
        hidden.value = txt;

        var btnX = document.createElement('button');
        btnX.type = 'button';
        btnX.className = 'js-del-etiqueta';
        btnX.setAttribute('aria-label', 'Quitar');
        btnX.innerHTML = '&times;';

        span.appendChild(hidden);
        span.appendChild(btnX);
        etqWrap.insertBefore(span, btnNuevaEtq);

        inputNuevaEtq.value = '';
        if (boxNuevaEtq) boxNuevaEtq.hidden = true;
    }

    if (etqWrap && btnNuevaEtq) {
        etqWrap.addEventListener('click', function (e) {
            if (e.target.classList.contains('js-del-etiqueta')) {
                var chip = e.target.closest('.cc-etiqueta-chip');
                if (chip) chip.remove();
            }
        });
        btnNuevaEtq.addEventListener('click', function () {
            if (boxNuevaEtq) boxNuevaEtq.hidden = false;
            if (inputNuevaEtq) inputNuevaEtq.focus();
        });
        var btnGuardarEtq = document.getElementById('modBtnGuardarEtq');
        if (btnGuardarEtq) btnGuardarEtq.addEventListener('click', agregarEtiqueta);
        var btnCancelarEtq = document.getElementById('modBtnCancelarEtq');
        if (btnCancelarEtq) {
            btnCancelarEtq.addEventListener('click', function () {
                if (inputNuevaEtq) inputNuevaEtq.value = '';
                if (boxNuevaEtq) boxNuevaEtq.hidden = true;
            });
        }
        if (inputNuevaEtq) {
            inputNuevaEtq.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    agregarEtiqueta();
                }
            });
        }
    }

    var modal = document.getElementById('modConfirmModal');
    var modalTexto = document.getElementById('modConfirmTexto');
    var btnCancel = document.getElementById('modConfirmCancelar');
    var btnOk = document.getElementById('modConfirmAceptar');
    var formPendiente = null;

    function cerrarModal() {
        if (modal) modal.hidden = true;
        formPendiente = null;
    }

    document.querySelectorAll('.js-confirm-form').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            if (form.dataset.confirmado === '1') return;
            e.preventDefault();
            formPendiente = form;
            if (modalTexto) modalTexto.textContent = form.dataset.confirmMsg || '¿Confirmar esta acción?';
            if (modal) modal.hidden = false;
        });
    });

    if (btnCancel) btnCancel.addEventListener('click', cerrarModal);
    if (btnOk) {
        btnOk.addEventListener('click', function () {
            if (!formPendiente) return;
            var f = formPendiente;
            f.dataset.confirmado = '1';
            cerrarModal();
            f.submit();
        });
    }
    if (modal) {
        modal.addEventListener('click', function (e) { if (e.target === modal) cerrarModal(); });
    }
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && modal && !modal.hidden) cerrarModal();
    });
});