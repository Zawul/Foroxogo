        document.addEventListener("DOMContentLoaded", () => {
            const tabBtns = document.querySelectorAll(".pf-tab-btn");
            const tabPanels = document.querySelectorAll(".pf-tab-panel");
            const selectOrden = document.getElementById("selectOrdenPerfil");

            tabBtns.forEach((btn) => {
                btn.addEventListener("click", () => {
                    const tab = btn.dataset.tab;
                    tabBtns.forEach((b) => b.classList.toggle("active", b === btn));
                    tabPanels.forEach((p) => {
                        p.hidden = p.id !== `tab-${tab}`;
                    });
                    if (selectOrden) {
                        selectOrden.style.visibility = tab === "publicaciones" ? "visible" : "hidden";
                    }
                });
            });

            const listaPosts = document.getElementById("listaPostsPerfil");
            const btnCargarPosts = document.getElementById("btnCargarMasPostsPerfil");
            const wrapCargar = document.getElementById("wrapCargarPostsPerfil");

            if (listaPosts) {
                const filas = Array.from(listaPosts.querySelectorAll(".pf-post-row"));
                let limite = 3;

                function refrescarPosts() {
                    const criterio = selectOrden ? selectOrden.value : "recientes";
                    const ordenadas = [...filas].sort((a, b) => {
                        if (criterio === "votos") return Number(b.dataset.votos) - Number(a.dataset.votos);
                        if (criterio === "comentarios") return Number(b.dataset.comentarios) - Number(a.dataset.comentarios);
                        return Number(b.dataset.fecha) - Number(a.dataset.fecha);
                    });

                    ordenadas.forEach((fila, i) => {
                        listaPosts.appendChild(fila);
                        fila.hidden = i >= limite;
                    });

                    if (wrapCargar) {
                        wrapCargar.style.display = ordenadas.length > limite ? "flex" : "none";
                    }
                }

                if (selectOrden) {
                    selectOrden.addEventListener("change", refrescarPosts);
                }
                if (btnCargarPosts) {
                    btnCargarPosts.addEventListener("click", () => {
                        limite += 3;
                        refrescarPosts();
                    });
                }

                refrescarPosts();
            }

            const btnCompartir = document.getElementById("btn-compartir-perfil");
            const avisoCopiado = document.getElementById("copiado-aviso");

            if (btnCompartir) {
                btnCompartir.addEventListener("click", async () => {
                    try {
                        await navigator.clipboard.writeText(btnCompartir.dataset.url || window.location.href);
                    } catch (e) {
                        console.error("No se pudo copiar el enlace:", e);
                    }
                    if (avisoCopiado) {
                        avisoCopiado.hidden = false;
                        setTimeout(() => { avisoCopiado.hidden = true; }, 2200);
                    }
                });
            }
        });