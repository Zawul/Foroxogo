document.addEventListener("DOMContentLoaded", () => {
    // 1. Votación asíncrona sin recargar página ni ventanas emergentes
    document.querySelectorAll(".btn-upvote, .btn-downvote").forEach(btn => {
        btn.addEventListener("click", async () => {
            const postId = btn.dataset.id;
            const tipo = btn.dataset.tipo;

            try {
                const res = await fetch("api/publicaciones/votar.php", {
                    method: "POST",
                    headers: { "Content-Type": "application/json" },
                    body: JSON.stringify({ publicacion_id: postId, tipo: tipo })
                });

                if (res.status === 401) {
                    window.location.href = "login.php";
                    return;
                }

                const data = await res.json();
                if (data.status === "ok") {
                    const article = btn.closest(".post");
                    const countEl = article.querySelector(".vote-count");
                    const btnUp = article.querySelector(".btn-upvote");
                    const btnDown = article.querySelector(".btn-downvote");

                    countEl.textContent = data.total_votos;

                    btnUp.style.backgroundColor = data.voto_actual === 1 ? "#8B5CF6" : "#0F111A";
                    btnUp.style.color = data.voto_actual === 1 ? "white" : "#E2E8F0";
                    btnUp.style.borderColor = data.voto_actual === 1 ? "#8B5CF6" : "#2D3348";

                    btnDown.style.backgroundColor = data.voto_actual === -1 ? "#ef4444" : "#0F111A";
                    btnDown.style.color = data.voto_actual === -1 ? "white" : "#E2E8F0";
                    btnDown.style.borderColor = data.voto_actual === -1 ? "#ef4444" : "#2D3348";
                }
            } catch (err) {
                console.error("Error al votar:", err);
            }
        });
    });

    // 2. Buscador dinámico en tiempo real (solo activo en juegos.php y publicaciones.php)
    const searchInput = document.getElementById("global-search");
    if (searchInput) {
        searchInput.addEventListener("input", (e) => {
            const texto = e.target.value.toLowerCase().trim();

            // Filtrado en juegos.php
            const gameCards = document.querySelectorAll("#juegos-container .game-card");
            if (gameCards.length > 0) {
                let visibles = 0;
                gameCards.forEach(card => {
                    const contenido = card.textContent.toLowerCase();
                    const coincide = contenido.includes(texto);
                    card.style.display = coincide ? "" : "none";
                    if (coincide) visibles++;
                });

                const emptyMsg = document.getElementById("no-games-msg");
                if (emptyMsg) emptyMsg.style.display = visibles === 0 ? "block" : "none";
            }

            // Filtrado en publicaciones.php
            const postCards = document.querySelectorAll("#publicaciones-container .post");
            if (postCards.length > 0) {
                let visibles = 0;
                postCards.forEach(post => {
                    const contenido = post.textContent.toLowerCase();
                    const coincide = contenido.includes(texto);
                    post.style.display = coincide ? "flex" : "none";
                    if (coincide) visibles++;
                });

                const emptyMsg = document.getElementById("no-posts-msg");
                if (emptyMsg) emptyMsg.style.display = visibles === 0 ? "block" : "none";
            }
        });
    }

    // 3. Mostrar/ocultar formularios de respuesta anidada en publicacion.php
    document.querySelectorAll(".btn-toggle-reply").forEach(btn => {
        btn.addEventListener("click", () => {
            const targetId = btn.dataset.target;
            const formContainer = document.getElementById(targetId);
            if (formContainer) {
                formContainer.style.display = formContainer.style.display === "none" ? "block" : "none";
            }
        });
    });
});