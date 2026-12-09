    document.addEventListener('DOMContentLoaded', () => {
        const formFiltros = document.getElementById('formFiltrosJuegos');
        const inputCategoria = document.getElementById('inputCategoria');
        const inputBuscar = document.getElementById('inputBuscarJuego');
        const selectOrden = document.getElementById('selectOrdenJuego');
        const pillsCat = document.querySelectorAll('.jg-cat-pill');
        const btnCargarMas = document.getElementById('btnCargarMasJuegos');

        pillsCat.forEach((pill) => {
            pill.addEventListener('click', () => {
                if (inputCategoria) {
                    inputCategoria.value = pill.dataset.categoria || 'Todos';
                }
                if (formFiltros) formFiltros.submit();
            });
        });

        if (selectOrden && formFiltros) {
            selectOrden.addEventListener('change', () => formFiltros.submit());
        }

        if (inputBuscar && formFiltros) {
            let timerBuscar = null;
            inputBuscar.addEventListener('input', () => {
                clearTimeout(timerBuscar);
                timerBuscar = setTimeout(() => formFiltros.submit(), 350);
            });
        }

        if (btnCargarMas) {
            btnCargarMas.addEventListener('click', () => {
                const ocultas = Array.from(document.querySelectorAll('#gridJuegos .jg-card[data-extra="1"][hidden]'));
                ocultas.slice(0, 6).forEach((card) => {
                    card.hidden = false;
                    card.style.display = '';
                });
                const restantes = document.querySelectorAll('#gridJuegos .jg-card[data-extra="1"][hidden]').length;
                if (restantes === 0) {
                    btnCargarMas.parentElement.remove();
                }
            });
        }

        document.querySelectorAll('.jg-btn-seguir').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const juegoId = parseInt(btn.dataset.juegoId || '0', 10);
                if (!juegoId) return;

                btn.disabled = true;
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

                    btn.textContent = data.seguido ? 'Siguiendo' : 'Seguir';
                    btn.classList.toggle('siguiendo', Boolean(data.seguido));
                    btn.setAttribute('aria-pressed', data.seguido ? 'true' : 'false');
                } catch (err) {
                    alert(err.message);
                } finally {
                    btn.disabled = false;
                }
            });
        });
    });